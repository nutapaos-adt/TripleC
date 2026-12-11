<?php

namespace Database\Seeders;

use App\Models\CaseType;
use App\Models\FollowUpPlan;
use App\Models\FollowUpRecord;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\SatisfactionSurvey;
use App\Models\User;
use App\Models\Ward;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * ข้อมูลตัวอย่าง "สมมติทั้งหมด" สำหรับอัดคลิป/ทำสไลด์นำเสนอ (Demo Day) — ไม่มีข้อมูลผู้ป่วยจริง
 * ใช้กับฐานข้อมูลแยก: DB_DATABASE=database/demo.sqlite php artisan migrate:fresh --seed --seeder=PitchDemoSeeder
 * (ผลลัพธ์คงที่ทุกครั้งที่รัน — ใช้ mt_srand)
 */
class PitchDemoSeeder extends Seeder
{
    private const FIRST = ['สมชาย', 'สมหญิง', 'วิชัย', 'วันดี', 'ประเสริฐ', 'สุดา', 'บุญมี', 'มาลี', 'อนันต์', 'จันทร์เพ็ญ', 'ธีรพงษ์', 'ศิริพร', 'สมบัติ', 'รัตนา', 'ปรีชา', 'นงลักษณ์', 'ชาติชาย', 'พิมพ์ใจ', 'วีระ', 'อรทัย'];

    private const LAST = ['ตัวอย่าง', 'ทดสอบ', 'สมมติ', 'ใจดี', 'รักสงบ', 'มั่นคง', 'เจริญสุข', 'แสนดี'];

    private const SUBDISTRICTS = [['ท่าทอง', 'เมือง', 'พิษณุโลก'], ['บ้านคลอง', 'เมือง', 'พิษณุโลก'], ['วังน้ำคู้', 'เมือง', 'พิษณุโลก'], ['อรัญญิก', 'เมือง', 'พิษณุโลก'], ['บางระกำ', 'บางระกำ', 'พิษณุโลก'], ['พรหมพิราม', 'พรหมพิราม', 'พิษณุโลก']];

    public function run(): void
    {
        mt_srand(2569);
        Carbon::setTestNow(); // ใช้เวลาจริง

        $this->call([WardSeeder::class, CaseTypeSeeder::class, DemoUserSeeder::class]);

        $team = User::where('role', User::ROLE_HOME_VISIT_TEAM)->first();
        $admin = User::where('role', User::ROLE_ADMIN)->first() ?? $team;
        $wards = Ward::pluck('id')->all();
        $types = CaseType::pluck('id', 'slug');
        $today = now()->startOfDay();
        $start = Carbon::create(2026, 10, 1);

        // ตัวเลือกผสม: [slug, น้ำหนัก, โรคประจำตัว, วินิจฉัย]
        $mix = [
            ['med', 30, 'เบาหวาน (DM), ความดันโลหิตสูง (HT)', 'Pneumonia'],
            ['med', 12, 'COPD, ความดันโลหิตสูง (HT)', 'COPD exacerbation'],
            ['med', 10, 'ความดันโลหิตสูง (HT)', 'Stroke with right hemiplegia'],
            ['postpartum', 18, null, 'หลังคลอดปกติ'],
            ['ortho', 12, 'ความดันโลหิตสูง (HT)', 'Post TKA'],
            ['palliative-care', 10, 'มะเร็งระยะสุดท้าย', 'Advanced cancer'],
            ['surg', 8, null, 'Post op wound care'],
        ];
        $bag = [];
        foreach ($mix as $i => $m) {
            for ($k = 0; $k < $m[1]; $k++) {
                $bag[] = $i;
            }
        }

        $surveyCount = 0;
        for ($n = 0; $n < 72; $n++) {
            [$slug, , $disease, $dx] = $mix[$bag[mt_rand(0, count($bag) - 1)]];
            $created = $start->copy()->addDays(mt_rand(0, (int) $start->diffInDays($today) - 3))->setTime(mt_rand(8, 15), mt_rand(0, 59));
            if ($created->isWeekend()) {
                $created->addDays($created->isSaturday() ? 2 : 1);
            }
            $inArea = mt_rand(1, 100) <= 68;
            $sub = self::SUBDISTRICTS[$inArea ? mt_rand(0, 3) : mt_rand(4, 5)];
            $isPostpartum = $slug === 'postpartum';
            $isPal = $slug === 'palliative-care';
            $dob = $isPostpartum ? Carbon::create(mt_rand(1990, 2008), mt_rand(1, 12), mt_rand(1, 28)) : Carbon::create(mt_rand(1938, 1985), mt_rand(1, 12), mt_rand(1, 28));
            $discharge = $created->copy()->subDays(mt_rand(1, 9))->startOfDay();
            if (mt_rand(1, 10) === 1) {
                $discharge = null;
            }

            $patient = Patient::create([
                'hn' => (string) (6600100 + $n),
                'name' => (in_array($slug, ['postpartum'], true) ? 'นางสาว' : (mt_rand(0, 1) ? 'นาย' : 'นาง')).self::FIRST[$n % 20].' '.self::LAST[$n % 8],
                'dob' => $dob->toDateString(),
                'phone' => '08'.mt_rand(10000000, 99999999),
                'address' => (10 + $n).' หมู่ '.mt_rand(1, 9),
                'sub_district' => $sub[0], 'district' => $sub[1], 'province' => $sub[2],
                'zone' => $inArea ? 'in_area' : 'out_area',
            ]);

            $severity = $isPal ? 'palliative' : ['green', 'green', 'yellow', 'yellow', 'red'][mt_rand(0, 4)];
            $referral = Referral::create([
                'patient_id' => $patient->id, 'case_type_id' => $types[$slug], 'source_type' => 'ward', 'ward_id' => $wards[mt_rand(0, count($wards) - 1)],
                'created_by' => $team->id, 'raw_notes' => 'ผู้ป่วยกลับบ้าน ขอติดตามอาการและการดูแลตนเอง',
                'diagnosis' => $dx, 'underlying_disease' => $disease, 'patient_status' => ['civilian', 'civilian', 'civilian', 'military', 'military_family'][mt_rand(0, 4)],
                'zone' => $inArea ? 'in_area' : 'out_area', 'severity_group' => $severity,
                'admit_date' => $discharge?->copy()->subDays(mt_rand(2, 8))->toDateString(), 'discharge_date' => $discharge?->toDateString(),
                'clinical_tracers' => $disease && str_contains($disease, 'เบาหวาน') ? ['DM'] : ($isPostpartum ? ['มารดา/ทารกหลังคลอด'] : ($isPal ? ['Palliative'] : [])),
                'status' => Referral::STATUS_PLAN_CONFIRMED, 'confirmed_by' => $team->id, 'confirmed_at' => $created->copy()->addHours(3),
                'confirmed_summary' => ['patient_type' => $dx, 'main_problem' => 'ติดตามอาการและการดูแลตนเองที่บ้าน', 'risk_signals' => ['ติดตามอาการ']],
                'initial_pps_score' => $isPal ? mt_rand(3, 7) * 10 : null,
            ]);
            $referral->created_at = $created;
            if (Referral::readmitSupported() && $discharge) {
                $referral->readmit_28d = mt_rand(1, 100) <= 9;
            }
            $referral->save();

            // นัดครั้งที่ 1: ครบกำหนดตามกลุ่ม แล้วเยี่ยม ~86% (ที่ครบกำหนดแล้ว)
            $deadline = Referral::SEVERITY_FIRST_VISIT_DEADLINE_DAYS[$severity] ?? 14;
            $due = $created->copy()->addDays(min($deadline, mt_rand(3, 14)))->startOfDay();
            $visits = $isPal ? mt_rand(1, 3) : 1;
            for ($v = 1; $v <= $visits; $v++) {
                $dueV = $due->copy()->addDays(($v - 1) * 14);
                $planDone = $dueV->lte($today) && mt_rand(1, 100) <= 88;
                $plan = FollowUpPlan::create([
                    'referral_id' => $referral->id, 'plan_number' => $v, 'method' => $v === 1 ? 'home_visit' : 'phone_call',
                    'due_date' => $dueV->toDateString(), 'status' => $planDone ? FollowUpPlan::STATUS_DONE : FollowUpPlan::STATUS_SCHEDULED,
                ]);
                if (! $planDone) {
                    continue;
                }
                $visitedAt = $dueV->copy()->addDays(mt_rand(-2, 2) > 1 ? 1 : 0)->setTime(mt_rand(9, 15), mt_rand(0, 59));
                if ($visitedAt->gt(now())) {
                    $visitedAt = now()->subHours(2);
                }
                $risk = mt_rand(1, 100) <= 16;
                $complication = $discharge && mt_rand(1, 100) <= 6 ? ['complication_note' => 'แผลผ่าตัดบวมแดง มีไข้ต่ำๆ'] : [];
                $selfCare = [];
                if (str_contains((string) $disease, 'เบาหวาน') && mt_rand(1, 100) <= 12) {
                    $selfCare = ['self_care_note' => 'ฉีดอินซูลินผิดขนาด'];
                } elseif (str_contains((string) $disease, 'COPD') && mt_rand(1, 100) <= 15) {
                    $selfCare = ['self_care_note' => 'พ่นยาไม่ถูกวิธี'];
                }
                $decision = $v < $visits ? 'repeat' : (mt_rand(1, 100) <= 62 ? 'repeat' : (mt_rand(1, 100) <= 55 ? 'close' : 'refer'));
                $confirmed = $visitedAt->lt($today->copy()->subDay()) || mt_rand(0, 1);

                $record = [
                    'follow_up_plan_id' => $plan->id, 'method' => $plan->method, 'performed_by' => $team->id, 'visited_at' => $visitedAt,
                    'raw_notes' => 'ผู้ป่วยรู้สึกตัวดี รับประทานอาหารได้ ญาติดูแลใกล้ชิด',
                    'general_appearance' => 'รู้สึกตัวดี ช่วยเหลือตนเองได้',
                    'vital_signs' => ['bp' => mt_rand(110, 150).'/'.mt_rand(65, 90), 'pr' => mt_rand(66, 96), 'rr' => mt_rand(16, 22), 'temp' => 36.4 + mt_rand(0, 12) / 10, 'spo2' => mt_rand(94, 99)],
                    'weight_kg' => mt_rand(48, 82), 'height_cm' => mt_rand(150, 175), 'risk_flag' => $risk,
                ] + $complication + $selfCare;

                if ($isPal) {
                    $record += [
                        'pps_score' => max(10, ($referral->initial_pps_score ?? 50) - ($v - 1) * 10),
                        'palliative_assessment' => ['qol' => mt_rand(60, 100), 'esas' => ['pain' => mt_rand(0, 6), 'fatigue' => mt_rand(2, 7), 'appetite' => mt_rand(1, 6)], 'inh' => ['nutrition' => mt_rand(1, 4), 'housing' => mt_rand(2, 4), 'caregiver' => mt_rand(2, 4)]],
                    ];
                }
                if ($isPostpartum) {
                    $record += ['postpartum_assessment' => ['visit_no' => 1, 'case' => [
                        'delivery' => 'normal', 'baby_sex' => mt_rand(0, 1) ? 'f' : 'm', 'gravida' => mt_rand(1, 3),
                        'delivery_date' => $discharge?->copy()->subDays(mt_rand(0, 2))->toDateString() ?? $created->copy()->subDays(4)->toDateString(),
                        'birth_weight_g' => mt_rand(1, 100) <= 7 ? mt_rand(2100, 2490) : mt_rand(2700, 3600),
                    ], 'feeding' => 'exclusive', 'mother' => ['fever' => 'no', 'milk' => 'normal'], 'baby' => ['fever' => 'no', 'jaundice' => 'no']]];
                }
                if ($confirmed) {
                    $record += ['nurse_decision' => $decision, 'decision_notes' => 'ประเมินแล้ว สอดคล้องกับผลวิเคราะห์ AI', 'confirmed_by' => $team->id, 'confirmed_at' => $visitedAt->copy()->addHours(2)];
                }
                FollowUpRecord::create($record);

                if ($confirmed && $decision === 'close' && $v === $visits) {
                    $referral->status = Referral::STATUS_CLOSED;
                    $referral->closed_at = $visitedAt->copy()->addHours(2);
                    if (Referral::closeReasonSupported()) {
                        $referral->close_reason = $isPal && mt_rand(1, 100) <= 40 ? Referral::CLOSE_REASON_DECEASED : ['recovered', 'recovered', 'transferred', 'declined'][mt_rand(0, 3)];
                    }
                } else {
                    $referral->status = Referral::STATUS_IN_PROGRESS;
                }
                $referral->save();

                // แบบประเมินความพึงพอใจ (ในเขตเป็นหลัก)
                if (($inArea || $isPal) && mt_rand(1, 100) <= 42) {
                    $scores = [];
                    for ($q = 1; $q <= 10; $q++) {
                        $scores['q'.$q] = mt_rand(1, 100) <= 78 ? 5 : 4;
                    }
                    SatisfactionSurvey::create(['referral_id' => $referral->id, 'mode' => 'staff', 'respondent_type' => 'patient', 'submitted_at' => $visitedAt->copy()->addDays(1)] + $scores);
                    $surveyCount++;
                }
            }
        }

        // เคส "รอตรวจสอบแผน" ไว้โชว์ขั้นตอนรับเคส (ยังไม่ยืนยัน)
        foreach ([['นางทดลอง ระบบรับเคส', 'Pneumonia', 'med'], ['นายสาธิต หน้างาน', 'Post TKA', 'ortho']] as $i => [$name, $dx, $slug]) {
            $p = Patient::create(['hn' => '66009'.$i.'0', 'name' => $name, 'dob' => '1950-05-0'.($i + 1), 'phone' => '0812345670', 'address' => '99 หมู่ 5', 'sub_district' => 'ท่าทอง', 'district' => 'เมือง', 'province' => 'พิษณุโลก', 'zone' => 'in_area']);
            Referral::create([
                'patient_id' => $p->id, 'case_type_id' => $types[$slug], 'source_type' => 'ward', 'ward_id' => $wards[0], 'created_by' => $team->id,
                'raw_notes' => 'ผู้ป่วยสูงอายุ อยู่กับญาติ ต้องการติดตามการกินยาและแผลผ่าตัดหลังกลับบ้าน', 'diagnosis' => $dx, 'underlying_disease' => 'เบาหวาน (DM), ความดันโลหิตสูง (HT)',
                'patient_status' => 'civilian', 'zone' => 'in_area', 'status' => Referral::STATUS_PENDING_REVIEW, 'discharge_date' => now()->subDays(2)->toDateString(), 'admit_date' => now()->subDays(8)->toDateString(),
            ]);
        }
        $this->command?->info("PitchDemoSeeder: referrals=".Referral::count().", records=".FollowUpRecord::count().", surveys={$surveyCount}");
    }
}
