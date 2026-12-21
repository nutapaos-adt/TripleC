<?php

namespace App\Services;

use App\Models\DmCopdHiddenCase;
use App\Models\FollowUpPlan;
use App\Models\FollowUpRecord;
use App\Models\Referral;
use App\Models\SatisfactionManualScore;
use App\Models\SatisfactionSurvey;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Collection;

class VisitReportService
{
    public function __construct(protected AiService $aiService)
    {
    }

    /**
     * สรุปตัวเลขงานเยี่ยมบ้านในช่วงเวลาหนึ่ง ใช้กับหน้า "สรุปข้อมูลสำคัญงานเยี่ยมบ้าน"
     *
     * $periodType: 'month' (periodValue เช่น '2026-09'), 'quarter' (เช่น '2026-Q4'),
     * 'year' (เช่น '2026' — ปีงบประมาณ)
     *
     * @return array<string, mixed>
     */
    public function periodSummary(string $periodType, string $periodValue): array
    {
        [$start, $end] = $this->resolvePeriodRange($periodType, $periodValue);

        $referrals = Referral::query()
            ->notSuperseded()
            ->whereBetween('created_at', [$start, $end])
            ->get();

        return $this->buildSummary($referrals, $start, $end);
    }

    /**
     * สรุปตัวเลข + ทะเบียนรายเคส + แนวโน้มความพึงพอใจ ของเดือนหนึ่งๆ ใช้กับหน้า "รายงานประจำเดือน"
     *
     * @return array<string, mixed>
     */
    public function monthlyReport(Carbon $month): array
    {
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();

        $referrals = Referral::query()
            ->notSuperseded()
            ->whereBetween('created_at', [$start, $end])
            ->with(['patient', 'ward', 'caseType'])
            ->get();

        $summary = $this->buildSummary($referrals, $start, $end);
        $summary['case_log'] = $this->buildCaseLog($referrals);
        $summary['continuing_log'] = $this->buildContinuingLog($start, $end);
        $summary['satisfaction_trend'] = $this->buildSatisfactionTrend($month);
        $summary['visit_timeliness_table'] = $this->withContinuingBreakdown($this->buildVisitTimelinessTable($referrals, $month), $start, $end);

        return $summary;
    }

    /**
     * เคสที่มีโรคประจำตัว DM หรือ COPD และมีผลเยี่ยม/โทรติดตามที่มีข้อความบันทึกในเดือนนั้น (เยี่ยมแล้วเท่านั้น) — ยังไม่เรียก AI (เร็ว)
     * หน้ารายงานใช้แสดงรายชื่อทันที แล้วค่อยให้ AI สรุปทีละเคสแบบเบื้องหลัง (ดู dmCopdCaseResult)
     *
     * @return Collection<int, array{referral: Referral, records: Collection<int, FollowUpRecord>, patient_name: string, disease_tag: string}>
     */
    public function dmCopdCases(Carbon $month): Collection
    {
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();

        $referrals = Referral::query()
            ->notSuperseded()
            ->whereBetween('created_at', [$start, $end])
            ->where(function ($q) {
                $q->whereRaw('LOWER(underlying_disease) LIKE ?', ['%dm%'])
                    ->orWhereRaw('LOWER(underlying_disease) LIKE ?', ['%copd%']);
            })
            ->with('patient')
            ->get();

        // เคสที่ผู้ใช้เลือกลบออกจากรายงานเดือนนี้แล้ว ไม่แสดงและไม่ส่งให้ AI ตรวจ (ประหยัดเวลา)
        $hiddenIds = DmCopdHiddenCase::query()->where('report_month', $start->toDateString())->pluck('referral_id')->all();

        $cases = collect();

        foreach ($referrals as $referral) {
            if (in_array($referral->id, $hiddenIds, true)) {
                continue;
            }

            $records = FollowUpRecord::query()
                ->whereHas('plan', fn ($q) => $q->where('referral_id', $referral->id))
                ->whereNotNull('raw_notes')
                ->where('raw_notes', '!=', '')
                ->whereBetween('visited_at', [$start, $end])
                ->get();

            // ดักจับภาวะแทรกซ้อนจาก "ผลการติดตามที่ไปเยี่ยมบ้านแล้ว" เท่านั้น — เคสที่ยังไม่มีผลเยี่ยมไม่เข้าเกณฑ์
            if ($records->isEmpty()) {
                continue;
            }

            $diseaseText = mb_strtolower((string) $referral->underlying_disease);
            $hasDm = str_contains($diseaseText, 'dm');
            $hasCopd = str_contains($diseaseText, 'copd');
            $diseaseTag = match (true) {
                $hasDm && $hasCopd => 'DM/COPD',
                $hasDm => 'DM',
                $hasCopd => 'COPD',
                default => '-',
            };

            $cases->push([
                'referral' => $referral,
                'records' => $records,
                'patient_name' => self::shortName((string) $referral->patient?->name) ?: 'ผู้ป่วย #'.$referral->id,
                'disease_tag' => $diseaseTag,
            ]);
        }

        return $cases;
    }

    /**
     * เคสที่ผู้ใช้ลบออกจากส่วนที่ 3 ของรายงานเดือนนี้ (ให้กู้คืนได้) — ชื่อแบบย่อ + กลุ่มโรค
     *
     * @return array<int, array{referral_id: int, patient_name: string, disease_tag: string}>
     */
    public function hiddenDmCopdCases(Carbon $month): array
    {
        return DmCopdHiddenCase::query()
            ->where('report_month', $month->copy()->startOfMonth()->toDateString())
            ->with('referral.patient')
            ->get()
            ->map(function (DmCopdHiddenCase $hidden) {
                $referral = $hidden->referral;
                $disease = mb_strtolower((string) $referral?->underlying_disease);

                return [
                    'referral_id' => $hidden->referral_id,
                    'patient_name' => self::shortName((string) $referral?->patient?->name) ?: 'ผู้ป่วย #'.$hidden->referral_id,
                    'disease_tag' => match (true) {
                        str_contains($disease, 'dm') && str_contains($disease, 'copd') => 'DM/COPD',
                        str_contains($disease, 'dm') => 'DM',
                        str_contains($disease, 'copd') => 'COPD',
                        default => '-',
                    },
                ];
            })
            ->all();
    }

    /**
     * ชื่อแบบย่อสำหรับรายงาน: "นายรักชาติ ยิ่งยง" → "นาย รักชาติ ย." (คำนำหน้า + ชื่อ + อักษรแรกของนามสกุล)
     * ถ้ามีคำเดียว (ไม่มีนามสกุล) คืนเฉพาะคำนำหน้า + ชื่อ
     */
    public static function shortName(string $fullName): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $fullName));

        if ($name === '') {
            return '';
        }

        $title = '';
        // คำนำหน้า: คำเต็ม (นาย/นาง/นางสาว/เด็กชาย/เด็กหญิง/ว่าที่…) หรือตัวย่อที่มีจุด เช่น น.ส. ด.ช. พ.ท. ร.ต.อ. นพ. พญ. ภก.
        if (preg_match('/^((?:ว่าที่\s*)?(?:นางสาว|เด็กชาย|เด็กหญิง|นาย|นาง|(?:[ก-ฮ]{1,3}\.)+))\s*(.*)$/u', $name, $m)) {
            $title = $m[1];
            $name = trim($m[2]);
        }

        $parts = explode(' ', $name);
        $given = $parts[0];
        $initial = count($parts) > 1 ? mb_substr(end($parts), 0, 1).'.' : '';

        return trim(implode(' ', array_filter([$title, $given, $initial])));
    }

    /**
     * คีย์แคชของผลสแกนต่อเคส — ผูกกับเดือน บันทึกที่ใช้ และโรคประจำตัว ถ้าบันทึกเปลี่ยนจะสแกนใหม่เอง
     * (เปลี่ยนเลข v เมื่อแก้พรอมต์/กติกาการสแกน เพื่อไม่ให้ใช้ผลเก่า)
     */
    protected function dmCopdCacheKey(array $case, Carbon $month): string
    {
        $fingerprint = md5(
            $case['records']->pluck('raw_notes')->implode("\n").'|'.$case['referral']->underlying_disease
        );

        return 'dm_copd_scan:v5:'.$case['referral']->id.':'.$month->format('Y-m').':'.$fingerprint;
    }

    /**
     * ผลสแกนที่เคยทำไว้แล้ว (ถ้ามี) — คืน null ถ้ายังไม่เคยสแกนเคสนี้
     *
     * @return array{summary: string, processed: bool}|null
     */
    public function cachedDmCopdResult(array $case, Carbon $month): ?array
    {
        return Cache::get($this->dmCopdCacheKey($case, $month));
    }

    /**
     * ให้ AI สรุปภาวะแทรกซ้อนของ 1 เคส (ถ้าเรียก AI ไม่สำเร็จ หรือ AI ตอบกลับมาแบบที่แปลผลเป็น JSON ไม่ได้ (parse_error)
     * จะคืนข้อความ fallback ที่ระบุชัดเจนว่า "ประมวลผลไม่ได้" — ต้องไม่ปนกับ "ไม่พบภาวะแทรกซ้อน" (ผลลบจริง)
     * ดู CLAUDE.md เรื่อง parse_error fallback contract) `processed: false` คือสัญญาณให้ view render ต่างจากผลลบจริง
     * ผลที่ประมวลผลสำเร็จจะถูกแคชไว้ ไม่เรียก AI ซ้ำทุกครั้งที่เปิดรายงาน; ผลที่ล้มเหลวไม่ถูกแคช เพื่อให้ลองใหม่ได้
     *
     * @return array{summary: string, processed: bool}
     */
    public function dmCopdCaseResult(array $case, Carbon $month): array
    {
        if ($cached = $this->cachedDmCopdResult($case, $month)) {
            return $cached;
        }

        // เครื่อง AI ประมวลผลได้ทีละคำขอ — ถ้าเปิด/รีโหลดหน้ารายงานซ้ำ คำขอเดิมจะต่อคิวซ้อนกันจนช้ามาก
        // จึงล็อกต่อเคส: ถ้าเคสนี้กำลังถูกตรวจอยู่แล้ว ไม่สั่ง AI ซ้ำ (ล็อกหมดอายุเองใน 3 นาที กันค้างถ้ากระบวนการเดิมตาย)
        $lock = null;
        try {
            $lock = Cache::lock('dm_copd_scan_running:'.$case['referral']->id, 180);

            if (! $lock->get()) {
                return [
                    'summary' => 'AI กำลังตรวจเคสนี้อยู่จากหน้ารายงานอื่นที่เปิดค้างไว้ — รอสักครู่แล้วโหลดหน้านี้ใหม่',
                    'processed' => false,
                    'has_complication' => false,
                ];
            }
        } catch (\Throwable $e) {
            report($e); // แคชไม่รองรับล็อก — ทำงานต่อโดยไม่ล็อก
            $lock = null;
        }

        try {
            if ($cached = $this->cachedDmCopdResult($case, $month)) {
                return $cached;
            }

            return $this->analyzeDmCopdCase($case, $month);
        } finally {
            $lock?->release();
        }
    }

    /**
     * @return array{summary: string, processed: bool, has_complication: bool}
     */
    protected function analyzeDmCopdCase(array $case, Carbon $month): array
    {
        $processed = true;
        $hasComplication = false;

        try {
            $analysis = $this->aiService->summarizeDmCopdComplication($case['referral'], $case['records']);
            $hasComplication = (bool) ($analysis['has_complication'] ?? false);

            if ($analysis['parse_error'] ?? false) {
                // AI ตอบกลับมาแปลเป็น JSON ไม่ได้ — ต้องไม่แสดงเป็น "ไม่พบภาวะแทรกซ้อน" (ผลลบปลอม)
                $summary = 'AI ไม่สามารถแปลผลลัพธ์เป็นข้อมูลที่ใช้ได้ในครั้งนี้ กรุณาตรวจสอบบันทึกการเยี่ยมด้วยตนเอง';
                $processed = false;
            } else {
                $summary = $analysis['summary'] ?? null;

                // แสดงข้อความหลักฐานจากบันทึกต่อท้าย ให้ผู้อ่านรายงานตรวจสอบได้ว่า AI อ้างอิงอะไร
                if (! empty($summary) && ! empty($analysis['evidence']) && ($analysis['has_complication'] ?? false)) {
                    $summary .= ' — จากบันทึก: "'.trim($analysis['evidence']).'"';
                }

                if (empty($summary)) {
                    $summary = ($analysis['has_complication'] ?? false)
                        ? 'พบสัญญาณภาวะแทรกซ้อน (AI ไม่ได้ระบุรายละเอียดเพิ่มเติม)'
                        : 'ไม่พบสัญญาณภาวะแทรกซ้อนที่ชัดเจนจากบันทึกการเยี่ยม';
                }
            }
        } catch (\Throwable $e) {
            report($e);
            $summary = 'ไม่สามารถประมวลผลได้ (เรียกใช้ AI ไม่สำเร็จ)';
            $processed = false;
        }

        // has_complication=false + processed=true คือ "ตรวจแล้วไม่พบ" — หน้ารายงานจะไม่แสดงเคสนั้น
        $result = ['summary' => $summary, 'processed' => $processed, 'has_complication' => $processed && $hasComplication];

        if ($processed) {
            Cache::put($this->dmCopdCacheKey($case, $month), $result, now()->addDays(60));
        }

        return $result;
    }

    /**
     * เคสที่มีโรคประจำตัว DM หรือ COPD ในเดือนนั้น พร้อมสรุปภาวะแทรกซ้อนจาก AI ครบทุกเคส (เรียก AI ทีละเคสที่ยังไม่แคช)
     * หน้ารายงานไม่เรียกฟังก์ชันนี้แล้ว (ช้า) แต่ใช้ dmCopdCases + dmCopdCaseResult ทีละเคสแทน — คงไว้สำหรับใช้ซ้ำ/ทดสอบ
     *
     * @return array<int, array{patient_name: string, disease_tag: string, summary: string, processed: bool}>
     */
    public function dmCopdComplications(Carbon $month): array
    {
        return $this->dmCopdCases($month)
            ->map(fn (array $case) => [
                'patient_name' => $case['patient_name'],
                'disease_tag' => $case['disease_tag'],
            ] + $this->dmCopdCaseResult($case, $month))
            ->all();
    }

    /**
     * คำนวณช่วง [start, end] (รวมปลายทาง) จาก periodType/periodValue
     *
     * หมายเหตุเรื่องปีงบประมาณไทย: ทำงานด้วยปี ค.ศ. ล้วนๆ โดยถือว่าเลขปีที่รับเข้ามาคือ "เลขปีงบประมาณ"
     * ตรงตัว (ไม่แปลง พ.ศ./ค.ศ.) — ปีงบประมาณ N เริ่ม 1 ต.ค. ของปี (N-1) ถึง 30 ก.ย. ของปี N
     * ไตรมาส 1 (ต.ค.-ธ.ค.) จึงตกอยู่ในปีปฏิทิน (N-1) ส่วนไตรมาส 2-4 ตกอยู่ในปีปฏิทิน N
     * การแปลงเป็น พ.ศ. สำหรับแสดงผล เป็นหน้าที่ของ view/controller ไม่ใช่ service นี้
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function resolvePeriodRange(string $periodType, string $periodValue): array
    {
        return match ($periodType) {
            'quarter' => $this->resolveQuarterRange($periodValue),
            'year' => $this->resolveYearRange($periodValue),
            default => $this->resolveMonthRange($periodValue),
        };
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function resolveMonthRange(string $periodValue): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $periodValue.'-01')->startOfMonth();

        return [$start->copy(), $start->copy()->endOfMonth()];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function resolveQuarterRange(string $periodValue): array
    {
        [$fiscalYear, $quarter] = explode('-Q', $periodValue);
        $fiscalYear = (int) $fiscalYear;
        $quarter = (int) $quarter;

        // Q1 = ต.ค.-ธ.ค. ของปี (fiscalYear-1), Q2 = ม.ค.-มี.ค., Q3 = เม.ย.-มิ.ย., Q4 = ก.ค.-ก.ย. ของปี fiscalYear
        $startMonth = match ($quarter) {
            1 => Carbon::create($fiscalYear - 1, 10, 1),
            2 => Carbon::create($fiscalYear, 1, 1),
            3 => Carbon::create($fiscalYear, 4, 1),
            default => Carbon::create($fiscalYear, 7, 1),
        };

        $start = $startMonth->startOfMonth();
        $end = $start->copy()->addMonths(2)->endOfMonth();

        return [$start, $end];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function resolveYearRange(string $periodValue): array
    {
        $fiscalYear = (int) $periodValue;

        $start = Carbon::create($fiscalYear - 1, 10, 1)->startOfMonth();
        $end = Carbon::create($fiscalYear, 9, 1)->endOfMonth();

        return [$start, $end];
    }

    /**
     * @param  Collection<int, Referral>  $referrals
     * @return array<string, mixed>
     */
    protected function buildSummary(Collection $referrals, Carbon $start, Carbon $end): array
    {
        $total = $referrals->count();
        $inArea = $referrals->where('zone', 'in_area');
        $outArea = $referrals->where('zone', 'out_area');

        // ยังไม่ได้รับการเยี่ยม = ทุกรายที่ยังไม่มีผลเยี่ยม/โทรครั้งแรกบันทึกไว้ (ไม่ว่าจะยืนยันแผนแล้วหรือยัง ไม่ว่ากลุ่มใด)
        $visitedIds = $this->firstVisitedReferralIds($referrals);
        $notYetVisited = $referrals->reject(fn ($referral) => $visitedIds->contains($referral->id));

        return [
            'period_start' => $start,
            'period_end' => $end,
            'total_referrals' => $total,
            'in_area_count' => $inArea->count(),
            'out_area_count' => $outArea->count(),
            'not_yet_visited_count' => $notYetVisited->count(),
            'not_yet_visited_in_area' => $notYetVisited->where('zone', 'in_area')->count(),
            'not_yet_visited_out_area' => $notYetVisited->where('zone', 'out_area')->count(),
            'timeliness' => $this->buildTimeliness($referrals),
            'urgency_breakdown' => $this->buildUrgencyBreakdown($referrals),
            'case_type_breakdown' => $this->buildCaseTypeBreakdown($referrals),
            'patient_status_breakdown' => $this->buildPatientStatusBreakdown($referrals),
            'ward_breakdown' => $this->buildWardBreakdown($referrals),
            'clinical_tracer_breakdown' => $this->buildTracerBreakdown($referrals),
            'out_area_responded_count' => $this->countOutAreaResponded($outArea),
            'out_area_no_response_count' => $outArea->count() - $this->countOutAreaResponded($outArea),
        ];
    }

    /**
     * id ของใบส่งต่อที่ "มีผลเยี่ยม/โทรครั้งแรก" บันทึกไว้แล้ว (นัดครั้งที่ 1 มีบันทึกผลที่ยังไม่ถูกลบ)
     *
     * @param  Collection<int, Referral>  $referrals
     * @return Collection<int, int>
     */
    protected function firstVisitedReferralIds(Collection $referrals): Collection
    {
        if ($referrals->isEmpty()) {
            return collect();
        }

        return FollowUpPlan::query()
            ->whereIn('referral_id', $referrals->pluck('id'))
            ->where('plan_number', 1)
            ->whereHas('record', fn ($q) => $q->whereNotNull('visited_at'))
            ->pluck('referral_id');
    }

    /**
     * เคสนอกเขตที่ "มีการตอบกลับ" คือมีบันทึกผลติดตาม (FollowUpRecord) อย่างน้อย 1 ครั้งในระบบ ไม่ว่าจะเยี่ยม
     * จริงหรือโทรติดตาม — ที่เหลือถือว่า "ไม่พบการตอบกลับในระบบ" ตามที่ visit-summary.html กำหนด
     *
     * @param  Collection<int, Referral>  $outArea
     */
    protected function countOutAreaResponded(Collection $outArea): int
    {
        $referralIds = $outArea->pluck('id');

        if ($referralIds->isEmpty()) {
            return 0;
        }

        return FollowUpRecord::query()
            ->join('follow_up_plans', 'follow_up_plans.id', '=', 'follow_up_records.follow_up_plan_id')
            ->whereNull('follow_up_records.deleted_at')
            ->whereIn('follow_up_plans.referral_id', $referralIds)
            ->distinct()
            ->pluck('follow_up_plans.referral_id')
            ->count();
    }

    /**
     * นับจำนวนเคสที่เยี่ยมครั้งแรก (plan_number = 1) ทันภายใน 5/14/30 วันนับจากวันที่ส่งต่อ (created_at) —
     * "ทันใน 5 วัน (ด่วน)" นับเฉพาะกลุ่มความรุนแรงแดง (ด่วน), "ทันใน 14/30 วัน"/"เกิน 30 วัน" นับเฉพาะกลุ่ม
     * เขียว/เหลือง (ทั่วไป) ตามเกณฑ์ที่แต่ละกลุ่มใช้จริง — เคสด่วนที่ไม่ทัน 5 วันจะไม่ถูกนับใน 4 ช่องนี้
     * (ดูรายละเอียดเต็มได้จากตาราง "ความทันเวลาแยกตามความเร่งด่วน" ที่ใช้ buildUrgencyBreakdown() แทน) เช่นกัน
     * Palliative/ไม่ระบุกลุ่มก็ไม่นับใน 4 ช่องนี้ "ยังไม่ได้เยี่ยมครั้งแรก" เป็นช่องเดียวที่นับทุกกลุ่มรวมกัน
     *
     * @param  Collection<int, Referral>  $referrals
     * @return array{within_5: int, within_14: int, within_30: int, over_30: int, not_visited: int}
     */
    protected function buildTimeliness(Collection $referrals): array
    {
        $referralIds = $referrals->pluck('id');

        $buckets = [
            'within_5' => 0,
            'within_14' => 0,
            'within_30' => 0,
            'over_30' => 0,
            'not_visited' => 0,
        ];

        if ($referralIds->isEmpty()) {
            return $buckets;
        }

        $firstPlans = FollowUpPlan::query()
            ->whereIn('referral_id', $referralIds)
            ->where('plan_number', 1)
            ->with('record')
            ->get()
            ->keyBy('referral_id');

        foreach ($referrals as $referral) {
            $plan = $firstPlans->get($referral->id);
            $record = $plan?->record;

            if (! $record || ! $record->visited_at) {
                $buckets['not_visited']++;

                continue;
            }

            $days = $referral->created_at->diffInDays($record->visited_at);

            if ($referral->severity_group === Referral::SEVERITY_RED) {
                if ($days <= 5) {
                    $buckets['within_5']++;
                }

                continue;
            }

            if ($referral->severity_group === null || $referral->severity_group === Referral::SEVERITY_PALLIATIVE) {
                continue;
            }

            match (true) {
                $days <= 14 => $buckets['within_14']++,
                $days <= 30 => $buckets['within_30']++,
                default => $buckets['over_30']++,
            };
        }

        return $buckets;
    }

    /**
     * ตารางความทันเวลาแยกตามความเร่งด่วน (ด่วน = กลุ่ม 3 บ้านแดง เกณฑ์ 5 วัน, ทั่วไป = กลุ่ม 1/2 เขียว/เหลือง
     * เกณฑ์ 14/30 วัน ตาม Referral::SEVERITY_FIRST_VISIT_DEADLINE_DAYS) × เขต (ในเขต/นอกเขต) ตามที่
     * monthly-visit-report.html/visit-summary.html กำหนด — Palliative ไม่มีเกณฑ์วันตายตัว (ใช้ PPS Score
     * กำหนดรอบเยี่ยมเอง) จึงไม่รวมอยู่ในตารางนี้ เช่นเดียวกับเคสที่ยังไม่ระบุกลุ่มความรุนแรง
     *
     * @param  Collection<int, Referral>  $referrals
     * @return array<string, array<string, int>>
     */
    protected function buildUrgencyBreakdown(Collection $referrals): array
    {
        $result = [
            'urgent' => ['in_area' => ['on_time' => 0, 'late' => 0], 'out_area' => ['on_time' => 0, 'late' => 0]],
            'general' => ['in_area' => ['on_time' => 0, 'late' => 0], 'out_area' => ['on_time' => 0, 'late' => 0]],
        ];

        $referralIds = $referrals->pluck('id');

        if ($referralIds->isEmpty()) {
            return $result;
        }

        $firstPlans = FollowUpPlan::query()
            ->whereIn('referral_id', $referralIds)
            ->where('plan_number', 1)
            ->with('record')
            ->get()
            ->keyBy('referral_id');

        foreach ($referrals as $referral) {
            $deadlineDays = Referral::SEVERITY_FIRST_VISIT_DEADLINE_DAYS[$referral->severity_group] ?? null;

            if ($deadlineDays === null) {
                continue; // Palliative หรือยังไม่ระบุกลุ่ม — ไม่เข้าตารางนี้
            }

            $urgencyKey = $referral->severity_group === Referral::SEVERITY_RED ? 'urgent' : 'general';
            $zoneKey = $referral->zone === 'in_area' ? 'in_area' : 'out_area';

            $plan = $firstPlans->get($referral->id);
            $record = $plan?->record;
            $visitedAt = $record?->visited_at;

            $onTime = $visitedAt && $referral->created_at->diffInDays($visitedAt) <= $deadlineDays;

            $result[$urgencyKey][$zoneKey][$onTime ? 'on_time' : 'late']++;
        }

        return $result;
    }

    /**
     * ตารางความทันเวลา×เขต ของรายงานประจำเดือน §1 — กระทบยอดกับ "จำนวนการส่งเยี่ยม" ได้เสมอ:
     *   จำนวนการส่งเยี่ยม = จำนวนเยี่ยมจริง + รอเยี่ยมทั้งหมด
     *   จำนวนเยี่ยมจริง = ด่วน (ทัน 5 วัน + ไม่ทัน) + ทั่วไป (14 + 30 + เกิน 30 วัน) + Palliative
     * - เยี่ยมจริง: ทุกเคสที่มีผลเยี่ยม/โทรครั้งแรกบันทึกไว้ นับวันจากวันที่ส่งต่อ (created_at) ถึงวันที่เยี่ยมจริง:
     *   ด่วน (บ้านแดง) ≤5 วัน = ทัน, ทั่วไป (เหลือง+เขียว) ≤14 / ≤30 / เกิน 30 วัน
     * - Palliative (key unclassified): เยี่ยมแล้วแต่ไม่มีเกณฑ์วันตายตัว (Palliative และใบส่งต่อเดิมที่ไม่ระบุกลุ่ม) จัดทัน/ไม่ทันไม่ได้
     * - รอเยี่ยมทั้งหมด: ทุกเคสที่ยังไม่มีผลเยี่ยมครั้งแรก (ทุกกลุ่ม รวมที่ยังรอยืนยันแผน มีนัดเดือนนี้ และเดือนหน้า)
     *
     * @param  Collection<int, Referral>  $referrals
     * @return array<string, array{total_referred: int, visited_actual: int, waiting: int, unclassified: int, urgent: array{on_time: int, late: int, total: int}, general: array{within_14: int, within_30: int, over_30: int, total: int}}>
     */
    protected function buildVisitTimelinessTable(Collection $referrals, Carbon $month): array
    {
        $emptyRow = fn () => [
            'total_referred' => 0,
            'visited_actual' => 0,
            'waiting' => 0,
            'unclassified' => 0,
            'urgent' => ['on_time' => 0, 'late' => 0, 'total' => 0],
            'general' => ['within_14' => 0, 'within_30' => 0, 'over_30' => 0, 'total' => 0],
        ];

        $rows = ['in_area' => $emptyRow(), 'out_area' => $emptyRow(), 'combined' => $emptyRow()];

        foreach ($referrals as $referral) {
            $zoneKey = $referral->zone === 'in_area' ? 'in_area' : 'out_area';
            $rows[$zoneKey]['total_referred']++;
            $rows['combined']['total_referred']++;
        }

        $referralIds = $referrals->pluck('id');

        if ($referralIds->isEmpty()) {
            return $rows;
        }

        $firstPlans = FollowUpPlan::query()
            ->whereIn('referral_id', $referralIds)
            ->where('plan_number', 1)
            ->with('record')
            ->get()
            ->keyBy('referral_id');

        foreach ($referrals as $referral) {
            $zoneKey = $referral->zone === 'in_area' ? 'in_area' : 'out_area';

            $visitedAt = $firstPlans->get($referral->id)?->record?->visited_at;

            // ยังไม่ได้เยี่ยม → "รอเยี่ยมทั้งหมด" (ทุกกลุ่ม รวม Palliative และเคสที่ยังไม่ระบุกลุ่ม)
            if (! $visitedAt) {
                foreach ([$zoneKey, 'combined'] as $target) {
                    $rows[$target]['waiting']++;
                }

                continue;
            }

            if (! array_key_exists($referral->severity_group, Referral::SEVERITY_FIRST_VISIT_DEADLINE_DAYS)) {
                // เยี่ยมแล้วแต่เป็น Palliative (หรือยังไม่ระบุกลุ่ม) — ไม่มีเกณฑ์วันตายตัว จัดทัน/ไม่ทันไม่ได้ นับเป็นเยี่ยมจริง
                // แยกไว้ในคอลัมน์ Palliative
                foreach ([$zoneKey, 'combined'] as $target) {
                    $rows[$target]['unclassified']++;
                    $rows[$target]['visited_actual']++;
                }

                continue;
            }

            $isUrgent = $referral->severity_group === Referral::SEVERITY_RED;

            $days = $referral->created_at->diffInDays($visitedAt);

            $bucket = $isUrgent
                ? ($days <= 5 ? 'on_time' : 'late')
                : match (true) {
                    $days <= 14 => 'within_14',
                    $days <= 30 => 'within_30',
                    default => 'over_30',
                };

            $category = $isUrgent ? 'urgent' : 'general';

            foreach ([$zoneKey, 'combined'] as $target) {
                $rows[$target][$category][$bucket]++;
                $rows[$target][$category]['total']++;
                $rows[$target]['visited_actual']++;
            }
        }

        return $rows;
    }

    /**
     * @param  Collection<int, Referral>  $referrals
     * @return array<int, array{case_type_id: ?int, name: string, count: int}>
     */
    protected function buildCaseTypeBreakdown(Collection $referrals): array
    {
        return $referrals
            ->load('caseType')
            ->groupBy('case_type_id')
            ->map(function (Collection $group, $caseTypeId) {
                return [
                    'case_type_id' => $caseTypeId !== '' ? $caseTypeId : null,
                    'name' => $group->first()->caseType?->name ?? 'ยังไม่ระบุ',
                    'count' => $group->count(),
                ];
            })
            ->sortByDesc('count')
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Referral>  $referrals
     * @return array<int, array{key: string, label: string, count: int}>
     */
    protected function buildPatientStatusBreakdown(Collection $referrals): array
    {
        return $referrals
            ->groupBy('patient_status')
            ->map(fn (Collection $group, $status) => [
                'key' => $status,
                'label' => Referral::PATIENT_STATUS_LABELS[$status] ?? ($status ?: 'ไม่ระบุ'),
                'count' => $group->count(),
            ])
            ->sortByDesc('count')
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Referral>  $referrals
     * @return array<int, array{ward_id: ?int, name: string, count: int}>
     */
    protected function buildWardBreakdown(Collection $referrals): array
    {
        return $referrals
            ->load('ward')
            ->groupBy('ward_id')
            ->map(function (Collection $group, $wardId) {
                return [
                    'ward_id' => $wardId !== '' ? $wardId : null,
                    'name' => $group->first()->ward?->name ?? 'ไม่ระบุ',
                    'count' => $group->count(),
                ];
            })
            ->sortByDesc('count')
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Referral>  $referrals
     * @return array<int, array{tag: string, count: int}>
     */
    protected function buildTracerBreakdown(Collection $referrals): array
    {
        $counts = [];

        foreach ($referrals as $referral) {
            $tags = $referral->clinical_tracers ?? [];

            if (! is_array($tags)) {
                continue;
            }

            foreach ($tags as $tag) {
                if ($tag === null || $tag === '') {
                    continue;
                }

                $counts[$tag] = ($counts[$tag] ?? 0) + 1;
            }
        }

        arsort($counts);

        return collect($counts)
            ->map(fn ($count, $tag) => ['tag' => $tag, 'count' => $count])
            ->values()
            ->all();
    }

    /**
     * ทะเบียนตอบกลับเยี่ยมบ้านรายเคส (ครั้งที่ 1) สำหรับ "ทะเบียนตอบกลับเยี่ยมบ้าน" ของรายงานประจำเดือน
     * แสดงเฉพาะเคสที่ได้รับการเยี่ยม/โทรครั้งแรกแล้ว (มีผลการเยี่ยมบันทึกไว้) — เคสที่ยังไม่ได้เยี่ยมไม่แสดงในทะเบียนนี้
     *
     * @param  Collection<int, Referral>  $referrals
     * @return array<int, array<string, mixed>>
     */
    protected function buildCaseLog(Collection $referrals): array
    {
        $referralIds = $referrals->pluck('id');

        if ($referralIds->isEmpty()) {
            return [];
        }

        $firstPlans = FollowUpPlan::query()
            ->whereIn('referral_id', $referralIds)
            ->where('plan_number', 1)
            ->with('record')
            ->get()
            ->keyBy('referral_id');

        $rows = [];

        foreach ($referrals as $referral) {
            $plan = $firstPlans->get($referral->id);
            $record = $plan?->record;

            $dueDate = $plan?->due_date;
            $visitedAt = $record?->visited_at;

            if (! $visitedAt) {
                continue; // ยังไม่ได้เยี่ยม — ไม่แสดงในทะเบียนตอบกลับ
            }

            $onTime = null;
            if ($dueDate && $visitedAt) {
                $onTime = ! $visitedAt->copy()->startOfDay()->gt($dueDate->copy()->startOfDay());
            }

            $rows[] = [
                'referral_id' => $referral->id,
                'patient_name' => $referral->patient?->name ?? '-',
                'patient_age' => $referral->patient?->dob ? $referral->patient->dob->age : null,
                'ward_name' => $referral->ward?->name ?? 'ไม่ระบุ',
                'on_time' => $onTime,
                'due_date' => $dueDate,
                'visited_at' => $visitedAt,
                'zone' => $referral->zone,
                'diagnosis' => $referral->diagnosis,
                'underlying_disease' => $referral->underlying_disease,
                'surgery_history' => $referral->surgery_history,
                'surgery_date' => $referral->surgery_date,
                'equipment' => $referral->equipment ?? [],
                'drug_allergy' => $referral->drugAllergyText(),
                'drug_allergy_is_yes' => $referral->drug_allergy_status === Referral::DRUG_ALLERGY_YES,
                'ward_concern' => $referral->raw_notes,
                'visit_result' => $record?->raw_notes,
            ];
        }

        return $rows;
    }

    /**
     * เติมตัวเลขแยก "ครั้งแรก / ต่อเนื่อง" ให้ตารางส่วนที่ 1 (จำนวนการส่งเยี่ยม และ จำนวนเยี่ยมจริง) — คอลัมน์อื่นของตารางไม่แตะ
     *
     * - ครั้งแรก = ใบส่งต่อที่ส่งมาในเดือนนี้ (ค่าเดิมของตาราง: total_referred / visited_actual)
     * - ต่อเนื่อง (ส่งเยี่ยม) = ใบส่งต่อที่ส่งมาก่อนเดือนนี้และยังอยู่ในการดูแลของเดือนนี้ (มีนัดครบกำหนดหรือมีผลเยี่ยม/โทรในเดือนนี้)
     *   — นิยามเดียวกับช่อง "เยี่ยมต่อเนื่อง" บนแดชบอร์ด (DashboardMonthlyService)
     * - ต่อเนื่อง (เยี่ยมจริง) = ใบส่งต่อที่ส่งมาก่อนเดือนนี้ และมีผลเยี่ยม/โทรบันทึกในเดือนนี้ (ผู้ป่วย 1 ราย นับ 1)
     *
     * เพิ่มคีย์: sent_first, sent_continuing, sent_total, done_first, done_continuing, done_total ในแต่ละแถว (in_area / out_area / combined)
     *
     * @param  array<string, array<string, mixed>>  $table
     * @return array<string, array<string, mixed>>
     */
    protected function withContinuingBreakdown(array $table, Carbon $start, Carbon $end): array
    {
        $zoneOf = fn (Referral $referral) => $referral->zone === 'in_area' ? 'in_area' : 'out_area';

        $continuingSent = app(DashboardMonthlyService::class)->query($start, $end, 'continuing')->get(['id', 'zone'])->groupBy($zoneOf);

        $continuingDone = Referral::query()
            ->where('created_at', '<', $start)
            ->whereHas('followUpPlans.record', fn ($q) => $q->whereBetween('visited_at', [$start, $end]))
            ->get(['id', 'zone'])
            ->groupBy($zoneOf);

        foreach (['in_area', 'out_area'] as $zone) {
            $table[$zone]['sent_continuing'] = $continuingSent->get($zone, collect())->count();
            $table[$zone]['done_continuing'] = $continuingDone->get($zone, collect())->count();
        }
        $table['combined']['sent_continuing'] = $table['in_area']['sent_continuing'] + $table['out_area']['sent_continuing'];
        $table['combined']['done_continuing'] = $table['in_area']['done_continuing'] + $table['out_area']['done_continuing'];

        foreach (['in_area', 'out_area', 'combined'] as $key) {
            $table[$key]['sent_first'] = $table[$key]['total_referred'];
            $table[$key]['sent_total'] = $table[$key]['sent_first'] + $table[$key]['sent_continuing'];
            $table[$key]['done_first'] = $table[$key]['visited_actual'];
            $table[$key]['done_total'] = $table[$key]['done_first'] + $table[$key]['done_continuing'];
        }

        return $table;
    }

    /**
     * เคสที่ส่งต่อ "ก่อนเดือนนี้" แต่มีการเยี่ยม/โทรบันทึกไว้ในเดือนนี้ (ส่งต่อเดือนก่อนแล้วเพิ่งเยี่ยมครั้งแรก หรือเยี่ยมครั้งที่ 2 ขึ้นไป)
     * — ทะเบียน 6.1 นับตามเดือนที่ส่งต่อ จึงไม่เห็นเคสกลุ่มนี้ ส่วน 6.2 นี้แสดงผลเยี่ยม/โทรทุกครั้งที่บันทึกในเดือนนั้น (เรียงตามวันที่เยี่ยม)
     *
     * @return array<int, array<string, mixed>>
     */
    protected function buildContinuingLog(Carbon $start, Carbon $end): array
    {
        $records = FollowUpRecord::query()
            ->whereBetween('visited_at', [$start, $end])
            ->whereHas('plan.referral', fn ($q) => $q->where('created_at', '<', $start))
            ->with(['plan.referral.patient', 'plan.referral.ward'])
            ->orderBy('visited_at')
            ->get()
            ->groupBy(fn (FollowUpRecord $record) => $record->plan->referral_id);

        $rows = [];

        foreach ($records as $referralRecords) {
            $referral = $referralRecords->first()->plan->referral;

            $visitResult = $referralRecords->map(fn (FollowUpRecord $record) => 'ครั้งที่ '.$record->plan->plan_number
                .' · '.\App\Support\ThaiDate::date($record->visited_at)
                .' · '.($record->method === 'home_visit' ? 'เยี่ยมบ้าน' : 'โทรติดตาม')
                .': '.(trim((string) $record->raw_notes) !== '' ? trim((string) $record->raw_notes) : 'ไม่มีบันทึก'))->implode("\n\n");

            $rows[] = [
                'kind' => 'continuing',
                'referral_id' => $referral->id,
                'patient_name' => $referral->patient?->name ?? '-',
                'patient_age' => $referral->patient?->dob ? $referral->patient->dob->age : null,
                'ward_name' => $referral->ward?->name ?? 'ไม่ระบุ',
                'on_time' => null,
                'due_date' => null,
                'referred_at' => $referral->created_at,
                'visit_count' => $referralRecords->count(),
                'visited_at' => $referralRecords->last()->visited_at,
                'zone' => $referral->zone,
                'diagnosis' => $referral->diagnosis,
                'underlying_disease' => $referral->underlying_disease,
                'surgery_history' => $referral->surgery_history,
                'surgery_date' => $referral->surgery_date,
                'equipment' => $referral->equipment ?? [],
                'drug_allergy' => $referral->drugAllergyText(),
                'drug_allergy_is_yes' => $referral->drug_allergy_status === Referral::DRUG_ALLERGY_YES,
                'ward_concern' => $referral->raw_notes,
                'visit_result' => $visitResult,
            ];
        }

        return $rows;
    }

    /**
     * ความพึงพอใจตามปีงบประมาณ (ต.ค.-ก.ย.) ที่เดือนที่เลือกอยู่ในนั้น — 2 แถวตามที่
     * monthly-visit-report.html กำหนดไว้: "ในเขต" (ผู้รับบริการในเขตทั่วไป) และ "ประคับประคอง"
     * (ผู้ป่วย/ญาติ Palliative Care) แปลงคะแนนเฉลี่ย (เต็ม 5) เป็นร้อยละเทียบกับเป้าหมายที่ผู้ดูแลระบบตั้งไว้
     * (80% ตามต้นแบบ) เดือนที่ยังไม่ถึงในปีงบประมาณนี้จะถูกคั่นด้วย is_future ไว้ให้ view แสดง "–" แยกจาก
     * เดือนที่ผ่านมาแล้วแต่ไม่มีแบบประเมินตอบเลย ("ไม่มี case")
     *
     * @return array{target_percent: int, months: array<int, array{month: string, in_area_percent: ?int, palliative_percent: ?int, is_future: bool}>, in_area_average_percent: ?int, palliative_average_percent: ?int}
     */
    public function satisfactionTrend(Carbon $month): array
    {
        return $this->buildSatisfactionTrend($month);
    }

    protected function buildSatisfactionTrend(Carbon $month): array
    {
        $targetPercent = 80;
        $fiscalYearStartYear = (int) $month->format('n') >= 10 ? $month->year : $month->year - 1;
        $fiscalStart = Carbon::create($fiscalYearStartYear, 10, 1)->startOfMonth();

        $months = [];
        $inAreaScores = [];
        $palliativeScores = [];

        // ร้อยละที่ผู้ใช้กรอกเอง (ใช้เฉพาะเดือนที่ไม่มีแบบประเมินในระบบ) key = 'Y-m|audience'
        $manualScores = SatisfactionManualScore::query()
            ->with('enteredBy')
            ->whereBetween('report_month', [$fiscalStart->toDateString(), $fiscalStart->copy()->addMonths(11)->toDateString()])
            ->get()
            ->keyBy(fn (SatisfactionManualScore $m) => Carbon::parse($m->report_month)->format('Y-m').'|'.$m->audience);
        $usedManual = [];
        $lastShownMonth = $month->copy()->startOfMonth()->min(now()->startOfMonth());

        for ($i = 0; $i < 12; $i++) {
            $periodMonth = $fiscalStart->copy()->addMonths($i);

            // แสดงถึงเดือนที่เลือกในรายงานเท่านั้น (รายงานเดือน ต.ค. ไม่โชว์/ไม่เฉลี่ยข้อมูล พ.ย. เป็นต้นไป) และไม่เกินเดือนปัจจุบัน
            if ($periodMonth->startOfMonth()->gt($lastShownMonth)) {
                $months[] = [
                    'month' => $periodMonth->format('Y-m'), 'in_area_percent' => null, 'palliative_percent' => null,
                    'in_area_manual' => false, 'palliative_manual' => false, 'is_future' => true,
                ];

                continue;
            }

            $start = $periodMonth->copy()->startOfMonth();
            $end = $periodMonth->copy()->endOfMonth();

            $surveys = SatisfactionSurvey::query()
                ->whereNotNull('submitted_at')
                ->whereBetween('submitted_at', [$start, $end])
                ->with('referral.caseType')
                ->get();

            $inAreaAverage = $this->averageOfSurveys(
                $surveys->filter(fn (SatisfactionSurvey $s) => $s->referral?->zone === 'in_area')
            );
            $palliativeAverage = $this->averageOfSurveys(
                $surveys->filter(fn (SatisfactionSurvey $s) => $s->referral?->isPalliative())
            );

            // เดือนที่ไม่มีแบบประเมินในระบบ ใช้ค่าที่ผู้ใช้กรอกเอง (แปลงร้อยละกลับเป็นคะแนนเต็ม 5 เพื่อรวมในค่าเฉลี่ยทั้งปี)
            $inAreaManual = $palliativeManual = false;
            $key = $periodMonth->format('Y-m');
            if ($inAreaAverage === null && ($manual = $manualScores->get($key.'|'.SatisfactionManualScore::AUDIENCE_IN_AREA))) {
                $inAreaAverage = $manual->percent / 100 * 5;
                $inAreaManual = true;
                $usedManual[] = $manual;
            }
            if ($palliativeAverage === null && ($manual = $manualScores->get($key.'|'.SatisfactionManualScore::AUDIENCE_PALLIATIVE))) {
                $palliativeAverage = $manual->percent / 100 * 5;
                $palliativeManual = true;
                $usedManual[] = $manual;
            }

            if ($inAreaAverage !== null) {
                $inAreaScores[] = $inAreaAverage;
            }
            if ($palliativeAverage !== null) {
                $palliativeScores[] = $palliativeAverage;
            }

            // เดือนนี้มีเคสแบบประคับประคองไหม (ส่งต่อเข้ามาในเดือนนั้น หรือมีผลเยี่ยม/โทรบันทึกในเดือนนั้น) — ไม่มีเคส ≠ มีเคสแต่ยังไม่ได้ประเมิน
            $isPalliativeCase = fn ($q) => $q->where('severity_group', Referral::SEVERITY_PALLIATIVE)
                ->orWhereHas('caseType', fn ($c) => $c->where('slug', 'palliative-care'));
            $palliativeHasCase = Referral::query()->notSuperseded()->whereBetween('created_at', [$start, $end])->where($isPalliativeCase)->exists()
                || FollowUpRecord::query()->whereBetween('visited_at', [$start, $end])->whereHas('plan.referral', $isPalliativeCase)->exists();

            $months[] = [
                'month' => $periodMonth->format('Y-m'),
                'palliative_has_case' => $palliativeHasCase,
                'in_area_percent' => $inAreaAverage !== null ? (int) round($inAreaAverage / 5 * 100) : null,
                'palliative_percent' => $palliativeAverage !== null ? (int) round($palliativeAverage / 5 * 100) : null,
                'in_area_manual' => $inAreaManual,
                'palliative_manual' => $palliativeManual,
                'is_future' => false,
            ];
        }

        return [
            'target_percent' => $targetPercent,
            'fiscal_year_be' => $fiscalYearStartYear + 1 + 543,
            'months' => $months,
            // เดือนที่ยังไม่มีข้อมูลในระบบและกรอกเองได้ (ไม่ใช่เดือนอนาคต) / รายการที่กรอกเองและกำลังถูกใช้อยู่ (ให้ลบได้)
            'manual_entries' => collect($usedManual)->map(fn (SatisfactionManualScore $m) => [
                'id' => $m->id, 'month' => Carbon::parse($m->report_month)->format('Y-m'), 'audience' => $m->audience,
                'percent' => $m->percent, 'note' => $m->note, 'by' => $m->enteredBy?->name,
            ])->all(),
            'fiscal_start' => $fiscalStart->format('Y-m'),
            'in_area_average_percent' => count($inAreaScores) ? (int) round(array_sum($inAreaScores) / count($inAreaScores) / 5 * 100) : null,
            'palliative_average_percent' => count($palliativeScores) ? (int) round(array_sum($palliativeScores) / count($palliativeScores) / 5 * 100) : null,
        ];
    }

    /**
     * @param  Collection<int, SatisfactionSurvey>  $surveys
     */
    protected function averageOfSurveys(Collection $surveys): ?float
    {
        $scores = $surveys
            ->map(fn (SatisfactionSurvey $s) => $s->averageScore())
            ->filter(fn ($v) => $v !== null);

        return $scores->isEmpty() ? null : round($scores->avg(), 2);
    }
}
