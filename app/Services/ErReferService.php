<?php

namespace App\Services;

use App\Models\ErRefer;
use App\Models\ErReferCall;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\User;
use App\Models\Ward;
use App\Support\ThaiDate;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * กติกาธุรกิจของโมดูล "ติดตามผู้ป่วย Refer out" (ห้องฉุกเฉิน) — ไม่ใช้ AI ใดๆ
 *
 * - ติดตามครั้งที่ 1 ภายใน 48 ชม. หลัง Refer (กำหนดแก้ได้ เกิน 48 ชม. = เตือนอย่างเดียว)
 * - ผู้ป่วยที่ไม่ใช่กำลังพล: ครั้งที่ 1 จำหน่าย/เสียชีวิต → ปิดเคส · Admit/ยังไม่ทราบ → ไม่ปิด ต้องนัดติดตามซ้ำ
 * - กำลังพล: ต้องติดตามครั้งที่ 2 (พยาบาลเลือกวันเอง ไม่มีเกณฑ์/ไม่คำนวณเกินกำหนด) จึงปิดเคสแบบ "ครบ" · เสียชีวิตปิดได้ทันที
 * - "ติดต่อไม่ได้" = retry นัดติดต่อซ้ำ ไม่นับเป็นครั้งที่ และไม่ทำให้ลำดับเลื่อน
 * - ส่งต่อเยี่ยมบ้านแค่ "สร้างใบส่งต่อสถานะรอตรวจสอบ" — ไม่สร้างแผน/กำหนดเยี่ยม ทีมเยี่ยมบ้านยืนยันแผนเอง (human-in-the-loop)
 */
class ErReferService
{
    public function __construct(private readonly ZoneResolver $zoneResolver)
    {
    }

    // ------------------------------------------------------------------ create

    /**
     * @param  array<string, mixed>  $data  ข้อมูลที่ผ่าน StoreErReferRequest แล้ว
     * @param  array<int, array{role: string, name: string}>  $doctors  แพทย์เวรที่ตัดแถวว่างแล้ว
     */
    public function create(array $data, array $doctors, User $by): ErRefer
    {
        $referredAt = Carbon::parse($data['referred_at']);
        $zone = $this->resolveZone($data);

        $unit = ($data['military_unit'] ?? null) === 'other'
            ? ($data['military_unit_other'] ?? null)
            : ($data['military_unit'] ?? null);
        if (($data['patient_status'] ?? Referral::PATIENT_STATUS_CIVILIAN) === Referral::PATIENT_STATUS_CIVILIAN) {
            $unit = null;
        }

        $allergic = ($data['drug_allergy'] ?? null) === ErRefer::ALLERGY_ALLERGIC;

        return ErRefer::create([
            'hn' => trim($data['hn']),
            'patient_name' => trim($data['patient_name']),
            'age' => $data['age'],
            'id_card' => $data['id_card'] ?? null,
            'patient_status' => $data['patient_status'],
            'military_unit' => $unit,
            'coverage_type' => $data['coverage_type'] ?? null,
            'drug_allergy' => $data['drug_allergy'],
            'drug_allergy_detail' => $allergic ? ($data['drug_allergy_detail'] ?? null) : null,
            'address_line' => $data['address_line'] ?? null,
            'sub_district' => $data['sub_district'] ?? null,
            'district' => $data['district'] ?? null,
            'province' => $data['province'] ?? null,
            'zone' => $zone,
            'relative_name' => $data['relative_name'] ?? null,
            'relative_relation' => $data['relative_relation'] ?? null,
            'contact_phone' => $data['contact_phone'] ?? null,
            'refer_type' => $data['refer_type'],
            'destination_hospital' => trim($data['destination_hospital']),
            'referred_at' => $referredAt,
            'er_shift' => $data['er_shift'] ?? ErRefer::shiftForTime($data['er_visit_time']),
            'er_visit_time' => $data['er_visit_time'],
            'doctors' => $doctors,
            'chief_complaint' => $data['chief_complaint'],
            'diagnosis' => $data['diagnosis'],
            'underlying_disease' => $data['underlying_disease'] ?? null,
            'prior_care_status' => $data['prior_care_status'] ?? null,
            'prior_care_hospital' => $data['prior_care_hospital'] ?? null,
            'refer_reason' => $data['refer_reason'],
            'first_due_at' => ! empty($data['first_due_at'])
                ? Carbon::parse($data['first_due_at'])
                : $referredAt->copy()->addHours(ErRefer::FIRST_FOLLOW_UP_HOURS),
            'status' => ErRefer::STATUS_FOLLOWING,
            'created_by' => $by->id,
        ]);
    }

    /** เขตจากตำบล (ZoneResolver) — ตรวจไม่ได้ หรือผู้ใช้ติ๊ก "ปรับเขตเอง" ใช้ค่าที่เลือก เหมือนใบส่งต่อเยี่ยมบ้านปกติ */
    public function resolveZone(array $data): string
    {
        $detected = $this->zoneResolver->resolve(
            $data['sub_district'] ?? null,
            $data['district'] ?? null,
            $data['province'] ?? null,
            $data['address_line'] ?? null,
        );

        if (empty($data['zone_override']) && $detected !== null) {
            return $detected;
        }

        return $data['zone'];
    }

    // ------------------------------------------------------------------ record a call

    /**
     * บันทึกการติดตามหนึ่งครั้ง (followup หรือ retry) และปรับสถานะเคสตามกติกา
     *
     * @param  array<string, mixed>  $data  ข้อมูลที่ผ่าน StoreErReferCallRequest แล้ว
     *
     * @throws ValidationException เมื่อผิดกติกา เช่น ปิดเคสแล้ว / ครั้งที่ 2 ของผู้ป่วยที่ไม่ใช่กำลังพล / ขาดวันนัดซ้ำ
     */
    public function recordCall(ErRefer $erRefer, array $data, User $by): ErReferCall
    {
        return DB::transaction(function () use ($erRefer, $data, $by) {
            /** @var ErRefer $er */
            $er = ErRefer::query()->whereKey($erRefer->getKey())->lockForUpdate()->firstOrFail();
            $er->load('calls');

            if ($er->isClosed()) {
                $this->fail('kind', 'เคสนี้ปิดการติดตามแล้ว บันทึกการติดตามเพิ่มไม่ได้');
            }

            $calledAt = Carbon::parse($data['called_at']);
            $common = [
                'er_refer_id' => $er->id,
                'called_at' => $calledAt,
                'caller_user_id' => $by->id,
                'caller_name' => trim((string) ($data['caller_name'] ?? '')) ?: $by->name,
                'informant_name' => $data['informant_name'] ?? null,
                'informant_position' => $data['informant_position'] ?? null,
                'destination_phone' => $data['destination_phone'] ?? null,
            ];

            if (($data['kind'] ?? null) === ErReferCall::KIND_RETRY) {
                return $this->recordRetry($er, $common, $data);
            }

            return $this->recordFollowup($er, $common, $data, $calledAt);
        });
    }

    private function recordRetry(ErRefer $er, array $common, array $data): ErReferCall
    {
        if (empty($data['next_due_at'])) {
            $this->fail('next_due_at', 'กรุณาเลือกวัน-เวลาติดต่อซ้ำ');
        }
        $next = Carbon::parse($data['next_due_at']);

        $note = trim(implode(' — ', array_filter([trim((string) ($data['retry_reason'] ?? '')), trim((string) ($data['note'] ?? ''))])));

        $call = ErReferCall::create($common + [
            'kind' => ErReferCall::KIND_RETRY,
            'sequence' => null,
            'note' => $note !== '' ? $note : null,
            'next_due_at' => $next,
        ]);

        // ไม่แตะ outcome/ลำดับ — แค่ตั้งนัดติดต่อซ้ำ (ทุกสถานะผู้ป่วย)
        $er->forceFill(['retry_due_at' => $next])->save();

        return $call;
    }

    private function recordFollowup(ErRefer $er, array $common, array $data, Carbon $calledAt): ErReferCall
    {
        $requested = isset($data['sequence']) && $data['sequence'] !== '' ? (int) $data['sequence'] : null;

        if ($requested === 2 && ! $er->isMilitary()) {
            $this->fail('sequence', 'ติดตามครั้งที่ 2 ทำได้เฉพาะผู้ป่วยสถานะกำลังพล');
        }

        $sequence = $er->nextSequence();
        if ($sequence === null) {
            $this->fail('kind', 'เคสนี้ไม่มีการติดตามครั้งถัดไปแล้ว');
        }
        if ($requested !== null && $requested !== $sequence) {
            $this->fail('sequence', 'ลำดับการติดตามไม่ตรงกับสถานะเคส — ครั้งถัดไปคือครั้งที่ '.$sequence);
        }

        $outcome = $data['patient_outcome'] ?? null;
        if (! isset(ErRefer::OUTCOME_LABELS[$outcome])) {
            $this->fail('patient_outcome', 'กรุณาเลือกสถานะผู้ป่วยปัจจุบัน');
        }

        // Admit/ยังไม่ทราบ → ยังปิดการติดตามไม่ได้ ต้องนัดติดตามซ้ำเสมอ
        $needsNext = in_array($outcome, [ErRefer::OUTCOME_ADMIT, ErRefer::OUTCOME_UNKNOWN], true);
        if ($needsNext && empty($data['next_due_at'])) {
            $this->fail('next_due_at', 'ผู้ป่วยยัง Admit/ยังไม่ทราบสถานะ — กรุณาเลือกวัน-เวลานัดติดตามซ้ำ');
        }

        $call = ErReferCall::create($common + [
            'kind' => ErReferCall::KIND_FOLLOWUP,
            'sequence' => $sequence,
            'post_diagnosis' => $data['post_diagnosis'] ?? null,
            'transfer_safety' => $data['transfer_safety'] ?? null,
            'transfer_safety_note' => ($data['transfer_safety'] ?? null) === ErReferCall::SAFETY_INCIDENT ? ($data['transfer_safety_note'] ?? null) : null,
            'treatment_received' => $data['treatment_received'] ?? null,
            'patient_outcome' => $outcome,
            'ward_name' => $outcome === ErRefer::OUTCOME_ADMIT ? ($data['ward_name'] ?? null) : null,
            'problem_status' => $data['problem_status'] ?? null,
            'problem_note' => ($data['problem_status'] ?? null) === ErReferCall::PROBLEM_HAS ? ($data['problem_note'] ?? null) : null,
            'note' => $data['note'] ?? null,
            'next_due_at' => $needsNext ? Carbon::parse($data['next_due_at']) : null,
        ]);

        $changes = ['outcome' => $outcome, 'retry_due_at' => null];

        if ($outcome === ErRefer::OUTCOME_DIED) {
            // เสียชีวิตปิดได้ทันที (กำลังพลไม่ต้องติดตามครั้งที่ 2)
            $changes += $this->closeAttributes(ErRefer::CLOSE_REASON_DIED);
        } elseif ($outcome === ErRefer::OUTCOME_DISCHARGED) {
            if (! $er->isMilitary()) {
                $changes += $this->closeAttributes(ErRefer::CLOSE_REASON_DISCHARGED);
            } elseif ($sequence === 2) {
                $changes += $this->closeAttributes(ErRefer::CLOSE_REASON_COMPLETED);
            } elseif (! empty($data['second_due_at'])) {
                // กำลังพลครั้งที่ 1 จำหน่ายแล้ว → นัดครั้งที่ 2 ตามที่พยาบาลเลือก (ไม่มีเกณฑ์อัตโนมัติ)
                $changes['second_due_at'] = Carbon::parse($data['second_due_at']);
            }
        }

        $er->forceFill($changes)->save();

        return $call;
    }

    /** กำลังพลที่ติดตามครั้งที่ 1 จำหน่ายแล้ว — พยาบาลเลือกวัน-เวลานัดครั้งที่ 2 เอง (ไม่คำนวณ/ไม่เตือนเกินกำหนดอัตโนมัติ) */
    public function setSecondDue(ErRefer $erRefer, CarbonInterface $at): ErRefer
    {
        return DB::transaction(function () use ($erRefer, $at) {
            $er = ErRefer::query()->whereKey($erRefer->getKey())->lockForUpdate()->firstOrFail();
            $er->load('calls');

            if (! $er->isMilitary() || $er->nextSequence() !== 2) {
                $this->fail('second_due_at', 'นัดติดตามครั้งที่ 2 ได้เฉพาะผู้ป่วยกำลังพลที่ติดตามครั้งที่ 1 จำหน่ายแล้วและยังไม่ได้ครั้งที่ 2');
            }

            $er->forceFill(['second_due_at' => Carbon::instance($at)])->save();

            return $er;
        });
    }

    private function closeAttributes(string $reason): array
    {
        return ['status' => ErRefer::STATUS_CLOSED, 'closed_at' => now(), 'close_reason' => $reason, 'retry_due_at' => null];
    }

    // ------------------------------------------------------------------ forward to home-visit team

    /**
     * ส่งต่อให้ทีมเยี่ยมบ้าน: จับคู่/สร้าง Patient ตาม HN + สร้าง Referral สถานะ "รอตรวจสอบ" แหล่งที่มา = ห้องฉุกเฉิน
     * ห้ามข้ามขั้น: ไม่สร้างแผน/กำหนดเยี่ยม ไม่เรียก AI ไม่ยืนยันแผน — พยาบาลทีมเยี่ยมบ้านตรวจและยืนยันตามปกติ
     * ฟิลด์ที่ ER ไม่เก็บ (ประเภทเคส, กลุ่มความรุนแรง, ความยินยอมเยี่ยมบ้าน ฯลฯ) เว้นว่างให้ทีมเยี่ยมบ้านกรอก
     *
     * @return array{referral: Referral, open_cases: int}  open_cases = จำนวนใบส่งต่อเดิมของ HN นี้ที่ยังไม่ปิด (ไว้เตือน ให้ทีมเลือกรวม/แยกตอนยืนยันแผน)
     *
     * @throws ValidationException
     */
    public function forwardToHomeVisit(ErRefer $erRefer, User $by): array
    {
        return DB::transaction(function () use ($erRefer, $by) {
            $er = ErRefer::query()->whereKey($erRefer->getKey())->lockForUpdate()->firstOrFail();
            $er->load('calls');

            if (! $er->canForwardToHomeVisit()) {
                $this->fail('forward', $er->home_visit_referral_id !== null || $er->home_visit_referred_at !== null
                    ? 'เคสนี้ส่งต่อเยี่ยมบ้านไปแล้ว'
                    : 'เคสนี้ยังส่งต่อเยี่ยมบ้านไม่ได้ ('.($er->homeVisitNote() ?? 'ไม่ตรงเงื่อนไข').')');
            }

            if (in_array($er->patient_status, Referral::PATIENT_STATUSES_NEEDING_WIDE_COLUMN, true) && ! Referral::patientStatusWidened()) {
                $this->fail('forward', 'ฐานข้อมูลยังไม่รองรับสถานะผู้ป่วย "'.$er->patientStatusLabel().'" ในใบส่งต่อเยี่ยมบ้าน — ให้ผู้ดูแลระบบรัน SQL อัปเดตก่อน');
            }

            $patient = Patient::firstOrNew(['hn' => $er->hn]);
            $patient->fill(array_filter([
                'name' => $er->patient_name,
                'national_id' => $er->id_card,
                'address' => $er->address_line,
                'sub_district' => $er->sub_district,
                'district' => $er->district,
                'province' => $er->province,
            ], fn ($v) => $v !== null && $v !== ''));
            if (! $patient->phone && $er->contact_phone) {
                $patient->phone = $er->contact_phone;
            }
            $patient->zone = $er->zone;
            $patient->save();

            $openCases = Referral::openForPatient($patient->id)->count();

            $erWard = Ward::query()->where('name', Ward::EMERGENCY_ROOM_NAME)->first();

            $referral = Referral::create([
                'patient_id' => $patient->id,
                'case_type_id' => null,
                'source_type' => Referral::SOURCE_WARD,
                'source_detail' => Ward::EMERGENCY_ROOM_NAME,
                'ward_id' => $erWard?->id ?? $by->ward_id,
                'created_by' => $by->id,
                'raw_notes' => $this->homeVisitNotes($er),
                'caregiver_name' => $er->relative_name,
                'caregiver_phone' => $er->contact_phone,
                'caregiver_relationship' => $er->relative_relation,
                'patient_status' => $er->patient_status,
                'military_unit' => $er->military_unit,
                'coverage_type' => $er->coverage_type,
                'drug_allergy_status' => match ($er->drug_allergy) {
                    ErRefer::ALLERGY_ALLERGIC => Referral::DRUG_ALLERGY_YES,
                    ErRefer::ALLERGY_NONE => Referral::DRUG_ALLERGY_NONE,
                    default => Referral::DRUG_ALLERGY_UNKNOWN,
                },
                'drug_allergy_detail' => $er->hasDrugAllergy() ? $er->drug_allergy_detail : null,
                'diagnosis' => Str::limit((string) $er->diagnosis, 252, '...'),
                'underlying_disease' => $er->underlying_disease,
                'encounter_date' => $er->referred_at?->toDateString(),
                'zone' => $er->zone,
                'status' => Referral::STATUS_PENDING_REVIEW,
            ]);

            $er->forceFill([
                'home_visit_referral_id' => $referral->id,
                'home_visit_referred_at' => now(),
                'home_visit_referred_by' => $by->id,
            ])->save();

            return ['referral' => $referral, 'open_cases' => $openCases];
        });
    }

    /** ข้อความสรุปจาก ER ใส่ raw_notes ของใบส่งต่อ (ทีมเยี่ยมบ้านอ่านประกอบการตรวจสอบ) */
    private function homeVisitNotes(ErRefer $er): string
    {
        $lines = [
            'ส่งต่อจากห้องฉุกเฉิน (ER) — ผู้ป่วย Refer out ที่ ER ติดตามครบถ้วนและจำหน่ายแล้ว',
            'Refer ไป '.$er->destination_hospital.' ('.$er->referTypeLabel().') เมื่อ '.ThaiDate::dateTime($er->referred_at).' น.',
            'CC: '.$er->chief_complaint,
            'Dx (ER): '.$er->diagnosis,
        ];
        if ($er->underlying_disease) {
            $lines[] = 'U/D: '.$er->underlying_disease;
        }
        $lines[] = 'เหตุผลการส่งต่อ: '.$er->refer_reason;

        $followups = $er->followupCalls();
        if ($followups->isNotEmpty()) {
            $lines[] = 'ผลการติดตามโดย ER:';
            foreach ($followups as $call) {
                $parts = array_filter([
                    $call->outcomeLabel(),
                    $call->ward_name ? 'หอผู้ป่วย '.$call->ward_name : null,
                    $call->post_diagnosis ? 'Dx หลังส่งต่อ: '.$call->post_diagnosis : null,
                    $call->treatment_received ? 'การรักษา: '.$call->treatment_received : null,
                    $call->safetyText() ? 'ความปลอดภัย: '.$call->safetyText() : null,
                    $call->problemText() ? 'ปัญหาในการ Refer: '.$call->problemText() : null,
                ]);
                $lines[] = '- ครั้งที่ '.$call->sequence.' ('.ThaiDate::dateTime($call->called_at).' น. โดย '.$call->caller_name.'): '.implode(' | ', $parts);
            }
        }

        return implode("\n", $lines);
    }

    // ------------------------------------------------------------------ summary

    /** ปีงบประมาณไทยเริ่ม 1 ต.ค. — ปีงบ (พ.ศ.) ของวันที่ใดๆ */
    public static function fiscalYearBe(CarbonInterface $date): int
    {
        return (int) $date->format('Y') + 543 + ((int) $date->format('n') >= 10 ? 1 : 0);
    }

    /**
     * ช่วงเวลาของสรุป: month = เดือนปัจจุบัน · quarter = ไตรมาสของปีงบประมาณ (ต.ค.–ธ.ค. = ไตรมาส 1) · fy = ปีงบประมาณ (1 ต.ค.–30 ก.ย.)
     *
     * @return array{period: string, from: Carbon, to: Carbon, label: string, fiscal_year: int, quarter: ?int}
     */
    public function periodRange(string $period, ?CarbonInterface $now = null): array
    {
        $now = Carbon::instance($now ?? now());
        $fy = self::fiscalYearBe($now);
        $fyStart = Carbon::create($fy - 543 - 1, 10, 1)->startOfDay();

        if ($period === 'fy') {
            return ['period' => 'fy', 'from' => $fyStart, 'to' => $fyStart->copy()->addYear()->subDay()->endOfDay(), 'label' => 'ปีงบประมาณ '.$fy.' — 1 ต.ค. '.($fy - 543 - 1 + 543).' ถึง 30 ก.ย. '.$fy, 'fiscal_year' => $fy, 'quarter' => null];
        }

        if ($period === 'quarter') {
            $monthsSinceStart = ((int) $now->format('n') - 10 + 12) % 12;
            $quarter = intdiv($monthsSinceStart, 3) + 1;
            $from = $fyStart->copy()->addMonths(($quarter - 1) * 3);
            $to = $from->copy()->addMonths(3)->subDay()->endOfDay();

            return ['period' => 'quarter', 'from' => $from, 'to' => $to, 'label' => 'ไตรมาส '.$quarter.' ปีงบประมาณ '.$fy.' — '.$this->monthSpan($from, $to), 'fiscal_year' => $fy, 'quarter' => $quarter];
        }

        $from = $now->copy()->startOfMonth();
        $to = $now->copy()->endOfMonth();

        return ['period' => 'month', 'from' => $from, 'to' => $to, 'label' => 'เดือนนี้ — '.ThaiDate::monthYear($from), 'fiscal_year' => $fy, 'quarter' => null];
    }

    private function monthSpan(Carbon $from, Carbon $to): string
    {
        return ThaiDate::monthName((int) $from->format('n')).'–'.ThaiDate::monthName((int) $to->format('n')).' '.((int) $to->format('Y') + 543);
    }

    /**
     * สรุปการส่งต่อตามช่วงเวลา (นับตามวัน-เวลา Refer)
     *
     * @return array{
     *   period: string, label: string, from: Carbon, to: Carbon, fiscal_year: int, quarter: ?int,
     *   total: int, hospital_count: int,
     *   by_type: array<string, array{label: string, count: int, percent: int}>,
     *   by_hospital: array<int, array{hospital: string, total: int, by_type: array<string, int>}>,
     *   matrix: array<string, array<string, int>>
     * }
     */
    public function summary(string $period = 'month', ?CarbonInterface $now = null): array
    {
        $range = $this->periodRange($period, $now);

        $rows = ErRefer::query()
            ->whereBetween('referred_at', [$range['from'], $range['to']])
            ->get(['destination_hospital', 'refer_type']);

        $zero = array_fill_keys(array_keys(ErRefer::TYPE_LABELS), 0);
        $types = $zero;
        $matrix = [];
        foreach ($rows as $row) {
            $hospital = trim((string) $row->destination_hospital);
            $type = isset($types[$row->refer_type]) ? $row->refer_type : ErRefer::TYPE_OTHER;
            $matrix[$hospital] ??= $zero;
            $matrix[$hospital][$type]++;
            $types[$type]++;
        }

        $byHospital = collect($matrix)
            ->map(fn (array $counts, string $hospital) => ['hospital' => $hospital, 'total' => array_sum($counts), 'by_type' => $counts])
            ->sort(fn ($a, $b) => [$b['total'], $a['hospital']] <=> [$a['total'], $b['hospital']])
            ->values()->all();

        $total = $rows->count();
        $byType = [];
        foreach ($types as $key => $count) {
            $byType[$key] = ['label' => ErRefer::TYPE_LABELS[$key], 'count' => $count, 'percent' => $total ? (int) round($count * 100 / $total) : 0];
        }

        return $range + [
            'total' => $total,
            'hospital_count' => count($byHospital),
            'by_type' => $byType,
            'by_hospital' => $byHospital,
            'matrix' => collect($byHospital)->mapWithKeys(fn ($r) => [$r['hospital'] => $r['by_type']])->all(),
        ];
    }

    // ------------------------------------------------------------------ list helpers

    /** จำนวนเคสที่เกินกำหนดติดตามครั้งที่ 1 (ตัวเลขบน badge ในเมนู) — 0 ถ้ายังไม่มีตาราง; จำค่าไว้ตลอด request */
    public static function overdueCount(): int
    {
        if (! ErRefer::supported()) {
            return 0;
        }

        $request = request();
        $key = 'er_refer_overdue_count';
        if ($request->attributes->has($key)) {
            return (int) $request->attributes->get($key);
        }

        try {
            $count = ErRefer::query()
                ->following()
                ->whereNull('retry_due_at')
                ->where('first_due_at', '<', now())
                ->whereDoesntHave('calls', fn ($q) => $q->where('kind', ErReferCall::KIND_FOLLOWUP))
                ->count();
        } catch (\Throwable) {
            $count = 0;
        }
        $request->attributes->set($key, $count);

        return $count;
    }

    /** @throws ValidationException */
    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
