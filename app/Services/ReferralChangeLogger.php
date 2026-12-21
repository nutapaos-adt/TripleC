<?php

namespace App\Services;

use App\Models\Referral;
use App\Models\ReferralEditLog;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * บันทึกประวัติการแก้ไขใบส่งต่อ: ถ่ายภาพข้อมูลก่อนแก้ (snapshot) แล้วเทียบกับหลังแก้ เก็บเฉพาะช่องที่เปลี่ยนจริง
 *
 * ใช้ได้แม้ยังไม่ได้สร้างตาราง referral_edit_logs บนเซิร์ฟเวอร์ (production รัน SQL ทีหลังการอัปโหลดไฟล์ได้) —
 * ถ้าไม่มีตาราง ระบบแก้ไขข้อมูลได้ตามปกติ เพียงแต่ยังไม่เก็บ/ไม่แสดงประวัติ
 */
class ReferralChangeLogger
{
    private const MAX_LENGTH = 200;

    public static function tableExists(): bool
    {
        try {
            return Schema::hasTable('referral_edit_logs');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, string>  [ชื่อช่อง => ค่าที่แสดง]
     */
    public function snapshot(Referral $referral): array
    {
        $referral = $referral->fresh(['patient', 'caseType']);
        $patient = $referral->patient;
        $summary = $referral->confirmed_summary ?? [];
        $zoneText = fn (?string $z) => match ($z) {'in_area' => 'ในเขต', 'out_area' => 'นอกเขต', default => null};
        $date = fn ($d) => $d instanceof Carbon ? $d->format('Y-m-d') : ($d ? (string) $d : null);

        $fields = [
            'ชื่อ-สกุล' => $patient->name,
            'เลขบัตรประชาชน' => $patient->national_id,
            'วันเดือนปีเกิด' => $date($patient->dob),
            'เบอร์โทรผู้ป่วย' => $patient->phone,
            'ที่อยู่' => $patient->address,
            'ตำบล/แขวง' => $patient->sub_district,
            'อำเภอ/เขต' => $patient->district,
            'จังหวัด' => $patient->province,
            'เขตพื้นที่' => $zoneText($referral->zone),
            'แหล่งที่มา' => $referral->source_detail ?: $referral->source_type,
            'ประเภทเคส' => $referral->caseType?->name,
            'กลุ่มความรุนแรง' => $referral->severityLabel(),
            'PPS Score เริ่มต้น' => $referral->initial_pps_score,
            'ผู้ดูแลหลัก' => $referral->caregiver_name,
            'ความสัมพันธ์ผู้ดูแล' => $referral->caregiver_relationship,
            'เบอร์โทรผู้ดูแล' => $referral->caregiver_phone,
            'สถานะผู้ป่วย' => $referral->patientStatusLabel(),
            'หน่วยต้นสังกัด' => $referral->military_unit,
            'สิทธิการรักษา' => $referral->coverage_type,
            'ความยินยอมในการเยี่ยมบ้าน' => $referral->visitConsentLabel(),
            'ประวัติแพ้ยา' => $referral->drugAllergyText(),
            'การวินิจฉัยโรค' => $referral->diagnosis,
            'โรคประจำตัว' => $referral->underlying_disease,
            'ประวัติการผ่าตัด' => $referral->surgery_history,
            'วันที่ผ่าตัด' => $date($referral->surgery_date),
            'อุปกรณ์ของผู้ป่วย' => implode(', ', (array) $referral->equipment),
            'Clinical tracer' => implode(', ', (array) $referral->clinical_tracers),
            'สัญญาณชีพก่อนกลับบ้าน' => $referral->dischargeVitalsText(),
            'วันที่ Admit' => $date($referral->admit_date),
            'วันที่จำหน่าย' => $date($referral->discharge_date),
            'วันที่พบผู้ป่วย' => $date($referral->encounter_date),
            'วันที่นัดติดตามอาการ' => $date($referral->opd_followup_date),
            'ชื่อแพทย์เจ้าของไข้' => $referral->attending_physician,
            'บันทึกอาการและสถานการณ์ผู้ป่วย' => $referral->raw_notes,
            'สรุปสภาพผู้ป่วย (แผนดูแล)' => $summary['patient_type'] ?? null,
            'ปัญหาหลัก (แผนดูแล)' => $summary['main_problem'] ?? null,
            'ประเด็นที่ต้องติดตาม (แผนดูแล)' => implode('; ', (array) ($summary['risk_signals'] ?? [])),
        ];

        return array_map(fn ($v) => $v === null || $v === '' ? '—' : $this->limit((string) $v), $fields);
    }

    /**
     * เทียบกับ snapshot ก่อนแก้ แล้วบันทึกเฉพาะช่องที่เปลี่ยน (ไม่เปลี่ยนเลย = ไม่บันทึก)
     *
     * @param  array<string, string>  $before
     * @return array<int, array{label: string, from: string, to: string}>  รายการที่เปลี่ยน (ว่างถ้าไม่มี)
     */
    public function record(Referral $referral, array $before, ?User $user): array
    {
        $after = $this->snapshot($referral);
        $changes = [];

        foreach ($after as $label => $to) {
            $from = $before[$label] ?? '—';

            if ($from !== $to) {
                $changes[] = ['label' => $label, 'from' => $from, 'to' => $to];
            }
        }

        if ($changes === []) {
            return [];
        }

        // บันทึกลง log ไฟล์เสมอ (ใช้ตรวจย้อนหลังผ่าน FTP ได้แม้ยังไม่มีตาราง) — ไม่มีข้อมูลระบุตัวผู้ป่วยนอกจาก referral id
        Log::info('referral.edited', ['referral_id' => $referral->id, 'user_id' => $user?->id, 'fields' => array_column($changes, 'label')]);

        if (self::tableExists()) {
            try {
                ReferralEditLog::create(['referral_id' => $referral->id, 'user_id' => $user?->id, 'changes' => $changes]);
            } catch (\Throwable $e) {
                report($e); // เก็บประวัติไม่สำเร็จต้องไม่ทำให้การแก้ข้อมูลล้มเหลว
            }
        }

        return $changes;
    }

    private function limit(string $value): string
    {
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);

        return mb_strlen($value) > self::MAX_LENGTH ? mb_substr($value, 0, self::MAX_LENGTH - 1).'…' : $value;
    }
}
