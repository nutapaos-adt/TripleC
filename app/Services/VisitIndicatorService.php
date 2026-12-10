<?php

namespace App\Services;

use App\Models\FollowUpPlan;
use App\Models\FollowUpRecord;
use App\Models\Referral;
use App\Support\PalliativeAssessment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * ตัวชี้วัดงานเยี่ยมบ้านรายเดือน (ตารางสรุปตัวชี้วัดปีงบประมาณ + กราฟแนวโน้ม) ของหน้า "สรุปข้อมูลสำคัญงานเยี่ยมบ้าน"
 *
 * ทุกค่า "คำนวณจากข้อมูลที่ระบบมีอยู่จริง" — ตัวชี้วัดที่เดือนนั้นไม่มีข้อมูลให้คำนวณคืนค่า null (หน้าจอแสดง "–")
 * นิยามที่ตกลงกับทีม (prototypes/v7-visit-summary/MANIFEST.md):
 *   K040/K041  มารดา <20 ปี ณ วันคลอด / ทารก <2,500 กรัม — เคสหลังคลอดในเขต ไม่นับรายที่ข้อมูลไม่ครบ
 *   K042       สร้างใบส่งต่อภายใน 5 วันทำการ (จันทร์-ศุกร์) หลังวันที่จำหน่าย — ไม่นับรายที่ไม่มีวันที่จำหน่าย
 *   K043       ราย (ใบส่งต่อ) ที่ทีมติ๊ก "เกิดภาวะแทรกซ้อนหลังจำหน่าย" ในการเยี่ยมเดือนนั้น
 *   K046-K048  จำนวนครั้งที่พยาบาลยืนยัน "พบความเสี่ยง" / ติ๊ก "ผู้ป่วยดูแลตนเองไม่ถูกต้อง" ของเคส DM / COPD
 *   K053       เยี่ยม Palliative ที่กรอก PPS + ESAS + INHOMESSS ครบ ÷ เยี่ยม Palliative ทั้งหมด
 *   K058/K059  Palliative ที่ปิดเคสด้วยเหตุผล "เสียชีวิต" (นับเป็นเสียชีวิตอย่างสงบ)
 *   Re-admit   ใบส่งต่อที่พยาบาลตอบ "ใช่" ÷ ใบส่งต่อที่ผู้ป่วยจำหน่ายแล้ว
 */
class VisitIndicatorService
{
    public const FISCAL_MONTHS = 12;

    /** @var array<string, array<string, mixed>> */
    protected array $cache = [];

    public function __construct(protected VisitReportService $reports) {}

    /** ปีงบประมาณ (ค.ศ. ของเดือน ต.ค. ที่เริ่มปี) ที่เดือนนี้อยู่ใน */
    public static function fiscalStart(Carbon $month): Carbon
    {
        $startYear = (int) $month->format('n') >= 10 ? $month->year : $month->year - 1;

        return Carbon::create($startYear, 10, 1)->startOfMonth();
    }

    /**
     * ตารางตัวชี้วัดทั้งปีงบประมาณ
     *
     * @return array{months: array<int, array{key: string, label: string, is_future: bool}>, rows: array<int, array<string, mixed>>}
     */
    public function fiscalYearTable(Carbon $month): array
    {
        $fyStart = self::fiscalStart($month);
        $currentMonth = now()->startOfMonth();

        $months = [];
        $metrics = [];
        for ($i = 0; $i < self::FISCAL_MONTHS; $i++) {
            $m = $fyStart->copy()->addMonths($i);
            $future = $m->gt($currentMonth);
            $months[] = ['key' => $m->format('Y-m'), 'month' => $m->copy(), 'is_future' => $future];
            $metrics[$i] = $future ? null : $this->monthMetrics($m);
        }

        $satisfaction = $this->reports->satisfactionTrend($fyStart->copy()->addMonths(11)->min($currentMonth)->max($fyStart));
        $satisfactionByMonth = collect($satisfaction['months'] ?? [])->keyBy('month');

        $pick = fn (string $key) => array_map(fn ($mm) => $mm === null ? null : ($mm[$key] ?? null), $metrics);
        $sat = fn (string $field) => array_map(
            fn ($mo) => $mo['is_future'] ? null : (($satisfactionByMonth->get($mo['key'])[$field] ?? null) !== null ? (float) $satisfactionByMonth->get($mo['key'])[$field] : null),
            $months
        );

        $def = fn (string $code, string $name, string $target, ?string $cmp, float|int $num, bool $percent, array $values, ?string $note = null) => compact('code', 'name', 'target', 'cmp', 'num', 'percent', 'values', 'note');

        $rows = [
            $def('K040', 'ร้อยละของมารดาคลอดบุตรอายุน้อยกว่า 20 ปี(ในเขต)', '≤ 15%', 'le', 15, true, $pick('k040'), 'อายุ ณ วันที่คลอด · ไม่นับรายที่ไม่มีวันเกิดหรือวันที่คลอด'),
            $def('K041', 'ร้อยละทารกแรกเกิดน้ำหนักน้อยกว่า 2,500 กรัม(ในเขต)', '≤ 8%', 'le', 8, true, $pick('k041'), 'จากน้ำหนักแรกคลอดที่บันทึกตอนเยี่ยม · ไม่นับรายที่ยังไม่บันทึก'),
            $def('K042', 'ร้อยละการส่งเยี่ยมผ่านระบบภายใน 5 วันหลังจำหน่าย (ประสิทธิภาพการดูแลไร้รอยต่อ)', '≥ 100%', 'ge', 100, true, $pick('k042'), 'นับวันทำการ (จันทร์-ศุกร์) จากวันที่จำหน่ายถึงวันที่สร้างใบส่งต่อ · ไม่นับรายที่ไม่มีวันที่จำหน่าย'),
            $def('K043', 'อุบัติการณ์การเกิดภาวะแทรกซ้อนที่บ้าน (คุณภาพการวางแผนจำหน่าย:ทั้งหมด / คุณภาพการเยี่ยมบ้าน:ในเขต)', '0 ราย', 'eq', 0, false, $pick('k043'), 'นับจากช่อง "เกิดภาวะแทรกซ้อนหลังจำหน่าย (ระบุ)" ในแบบบันทึกผล · เริ่มสะสมตั้งแต่วันที่อัปช่องนี้'),
            $def('K044', 'ร้อยละการตอบกลับการเยี่ยมบ้านภายใน 14 วัน จากการส่งเยี่ยมบ้านทั้งหมด (ประสิทธิภาพการดูแลไร้รอยต่อ)', '> 80%', 'gt', 80, true, $pick('k044')),
            $def('K045', 'อัตราการเยี่ยมด่วนในเขตได้รับการเยี่ยมใน 5 วัน (ประสิทธิภาพการดูแลไร้รอยต่อ)', '≥ 100%', 'ge', 100, true, $pick('k045')),
            $def('K046', 'อุบัติการณ์ความเสี่ยงที่พบจากจำนวนการเยี่ยมบ้าน (คุณภาพการดูแลต่อเนื่อง)', '0 ครั้ง', 'eq', 0, false, $pick('k046'), 'นับการเยี่ยมที่พยาบาลยืนยันว่าพบความเสี่ยง (ช่อง "พบความเสี่ยง" ตอนยืนยันการตัดสินใจ)'),
            $def('K047', 'อุบัติการณ์เยี่ยมบ้านที่พบผู้ป่วย DM ดูแลตนเองไม่ถูกต้อง (คุณภาพการดูแลต่อเนื่อง)', '0 ครั้ง', 'eq', 0, false, $pick('k047'), 'นับจากช่อง "ผู้ป่วยดูแลตนเองไม่ถูกต้อง" ของเคสที่เป็น DM · เริ่มสะสมตั้งแต่วันที่อัปช่องนี้'),
            $def('K048', 'อุบัติการณ์เยี่ยมบ้านที่พบผู้ป่วย COPD ดูแลตนเองไม่ถูกต้อง (คุณภาพการดูแลต่อเนื่อง)', '0 ครั้ง', 'eq', 0, false, $pick('k048'), 'นับจากช่อง "ผู้ป่วยดูแลตนเองไม่ถูกต้อง" ของเคสที่เป็น COPD · เริ่มสะสมตั้งแต่วันที่อัปช่องนี้'),
            $def('K049', 'อัตราความพึงพอใจของผู้รับบริการเยี่ยมบ้าน', '> 80%', 'gt', 80, true, $sat('in_area_percent')),
            $def('K050', 'อัตราความพึงพอใจของผู้ป่วยและญาติต่อการดูแลผู้ป่วยแบบประคับประคอง', '> 80%', 'gt', 80, true, $sat('palliative_percent'), 'จากแบบประเมินความพึงพอใจของเคส Palliative (หรือค่าที่กรอกเอง)'),
            $def('K051', 'จำนวนผู้ป่วยที่ได้รับการดูแลแบบประคับประคองที่บ้าน', '- (ติดตามค่า)', null, 0, false, $pick('k051')),
            $def('K052', 'จำนวนผู้ป่วยที่ได้รับการดูแลแบบประคับประคองที่บ้าน (รายใหม่)', '- (ติดตามค่า)', null, 0, false, $pick('k052')),
            $def('K053', 'ร้อยละของผู้ป่วยได้รับบริการดูแลแบบประคับประคองตามแนวทางการดูแล', '≥ 100%', 'ge', 100, true, $pick('k053'), 'นับการเยี่ยม Palliative ที่กรอกแบบประเมินครบหมวดหลัก (PPS, ESAS, INHOMESSS) ÷ การเยี่ยม Palliative ทั้งหมดในเดือน'),
            $def('K054', 'จำนวนผู้ป่วย Palliative Care ทั้งหมด', '- (ติดตามค่า)', null, 0, false, $pick('k054')),
            $def('K055', 'PPS V2 70-100%', '- (ติดตามค่า)', null, 0, false, $pick('k055'), 'PPS ล่าสุดของผู้ป่วยแต่ละรายที่ได้รับการเยี่ยมในเดือนนั้น'),
            $def('K056', 'PPS V2 40-60%', '- (ติดตามค่า)', null, 0, false, $pick('k056')),
            $def('K057', 'PPS V2 10-30%', '- (ติดตามค่า)', null, 0, false, $pick('k057')),
            $def('K058', 'จำนวนผู้ป่วยที่ได้รับการดูแลแบบประคับประคองเสียชีวิตในเดือน/ปีนั้น (Cop Palliative)', '- (ติดตามค่า)', null, 0, false, $pick('k058'), 'นับเคส Palliative ที่พยาบาลปิดเคสด้วยเหตุผล "เสียชีวิต" ในเดือนนั้น'),
            $def('K059', 'ร้อยละของผู้ป่วยระยะสุดท้ายเสียชีวิตอย่างสงบ', '≥ 100%', 'ge', 100, true, $pick('k059'), 'เคส Palliative ที่ปิดด้วยเหตุผล "เสียชีวิต" นับเป็นเสียชีวิตอย่างสงบ · เดือนที่ไม่มีผู้เสียชีวิตแสดง "–"'),
            $def('unit_first', 'เยี่ยมครั้งแรกทันกำหนด (5/14/30 วันตามกลุ่มความเร่งด่วน) — ตัวชี้วัดของหน่วยงาน', '—', null, 0, true, $pick('first_on_time')),
            $def('unit_30', 'ร้อยละการเยี่ยมครั้งแรกภายใน 30 วัน จากการส่งเยี่ยมบ้านทั้งหมด — ตัวชี้วัดของหน่วยงาน', '> 80%', 'gt', 80, true, $pick('within30')),
            $def('unit_sched', 'ติดตามตรงนัด — ตัวชี้วัดของหน่วยงาน', '—', null, 0, true, $pick('on_schedule'), 'นัดที่ครบกำหนดในเดือนนั้นและเยี่ยม/โทรภายในวันนัดหรือก่อนวันนัด'),
            $def('unit_readmit', 'เข้ารักษาซ้ำใน 28 วันหลังจำหน่าย — ตัวชี้วัดของหน่วยงาน', '—', null, 0, true, $pick('readmit'), 'จากคำตอบของพยาบาลตอนยืนยันแผน · นับเฉพาะที่ตึกของเราส่งมา'),
        ];

        // ค่าเฉลี่ย (เฉพาะแถวที่เป็นร้อยละ) = เฉลี่ยของเดือนที่มีค่า
        foreach ($rows as &$row) {
            $have = array_values(array_filter($row['values'], fn ($v) => $v !== null));
            $row['average'] = $row['percent'] && $have ? (int) round(array_sum($have) / count($have)) : null;
            $row['has_data'] = $have !== [];
        }
        unset($row);

        return ['months' => $months, 'rows' => $rows];
    }

    /**
     * ตัวเลขรายเดือนสำหรับกราฟแนวโน้ม n เดือนล่าสุดที่จบที่เดือนที่เลือก (เก่า → ใหม่)
     *
     * @return array<int, array<string, mixed>>
     */
    public function trend(Carbon $endMonth, int $months = 6): array
    {
        $out = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $m = $endMonth->copy()->startOfMonth()->subMonths($i);
            $out[] = ['month' => $m] + $this->monthMetrics($m);
        }

        return $out;
    }

    /**
     * ตัวชี้วัดทั้งหมดของเดือนหนึ่ง (null = เดือนนั้นไม่มีข้อมูลให้คำนวณ)
     *
     * @return array<string, mixed>
     */
    public function monthMetrics(Carbon $month): array
    {
        return $this->periodMetrics($month->copy()->startOfMonth(), $month->copy()->endOfMonth());
    }

    /**
     * ตัวชี้วัดของช่วงวันที่ใดก็ได้ (เดือน/ไตรมาส/ปีงบประมาณ) — นิยามเดียวกับรายเดือน
     *
     * @return array<string, mixed>
     */
    public function periodMetrics(Carbon $start, Carbon $end): array
    {
        $key = $start->format('Y-m-d').'|'.$end->format('Y-m-d');
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }

        $start = $start->copy()->startOfDay();
        $end = $end->copy()->endOfDay();

        $sent = Referral::query()->notSuperseded()->whereBetween('created_at', [$start, $end])->with(['patient', 'caseType'])->get();
        $firstPlans = FollowUpPlan::query()->whereIn('referral_id', $sent->pluck('id'))->where('plan_number', 1)->with('record')->get()->keyBy('referral_id');

        $daysToFirstVisit = function (Referral $r) use ($firstPlans): ?int {
            $visitedAt = $firstPlans->get($r->id)?->record?->visited_at;

            return $visitedAt ? (int) $r->created_at->copy()->startOfDay()->diffInDays($visitedAt->copy()->startOfDay()) : null;
        };

        $pct = fn (int $num, int $den): ?int => $den > 0 ? (int) round($num / $den * 100) : null;

        // --- ทันกำหนด (5/14/30 วันตามกลุ่มความเร่งด่วน) ---
        $onTime = 0;
        $classified = 0;
        foreach ($sent as $r) {
            $deadline = Referral::SEVERITY_FIRST_VISIT_DEADLINE_DAYS[$r->severity_group] ?? null;
            if ($deadline === null) {
                continue;
            }
            $classified++;
            $d = $daysToFirstVisit($r);
            if ($d !== null && $d <= $deadline) {
                $onTime++;
            }
        }
        $within14 = $sent->filter(fn ($r) => ($d = $daysToFirstVisit($r)) !== null && $d <= 14)->count();
        $within30 = $sent->filter(fn ($r) => ($d = $daysToFirstVisit($r)) !== null && $d <= 30)->count();
        $urgentIn = $sent->filter(fn ($r) => $r->severity_group === Referral::SEVERITY_RED && $r->zone === 'in_area');
        $urgentInOnTime = $urgentIn->filter(fn ($r) => ($d = $daysToFirstVisit($r)) !== null && $d <= 5)->count();

        // --- K040 / K041 เคสหลังคลอดในเขต ---
        $pp = $sent->filter(fn ($r) => $r->isPostpartum() && $r->zone === 'in_area');
        $ppCases = $pp->mapWithKeys(fn ($r) => [$r->id => $this->postpartumCase($r)]);
        $k040Den = 0;
        $k040Num = 0;
        $k041Den = 0;
        $k041Num = 0;
        foreach ($pp as $r) {
            $case = $ppCases[$r->id];
            $delivery = ! empty($case['delivery_date']) ? Carbon::parse($case['delivery_date']) : null;
            if ($r->patient?->dob && $delivery) {
                $k040Den++;
                if ($r->patient->dob->diffInYears($delivery) < 20) {
                    $k040Num++;
                }
            }
            if (! empty($case['birth_weight_g'])) {
                $k041Den++;
                if ((int) $case['birth_weight_g'] < 2500) {
                    $k041Num++;
                }
            }
        }

        // --- K042 ส่งเยี่ยมภายใน 5 วันทำการหลังจำหน่าย ---
        $withDischarge = $sent->filter(fn ($r) => $r->discharge_date !== null);
        $k042Num = $withDischarge->filter(fn ($r) => self::workingDaysBetween($r->discharge_date, $r->created_at) <= 5)->count();

        // --- เยี่ยมที่เกิดในเดือนนี้ (ตามวันที่เยี่ยม) ---
        $records = FollowUpRecord::query()
            ->whereBetween('visited_at', [$start, $end])
            ->with('plan.referral.caseType')
            ->get()
            ->filter(fn (FollowUpRecord $rec) => $rec->plan?->referral !== null);

        $complicationRefs = FollowUpRecord::complicationSupported()
            ? $records->filter(fn ($rec) => trim((string) $rec->complication_note) !== '')->map(fn ($rec) => $rec->plan->referral_id)->unique()->count()
            : null;
        $selfCare = FollowUpRecord::selfCareSupported()
            ? $records->filter(fn ($rec) => trim((string) $rec->self_care_note) !== '')
            : null;
        $hasDisease = fn (FollowUpRecord $rec, string $needle) => str_contains(mb_strtolower((string) $rec->plan->referral->underlying_disease), $needle);

        $palRecords = $records->filter(fn ($rec) => $rec->plan->referral->isPalliative());
        $k053Num = $palRecords->filter(fn ($rec) => $this->palliativeComplete($rec))->count();

        $latestPps = $palRecords->sortBy('visited_at')->groupBy(fn ($rec) => $rec->plan->referral_id)
            ->map(fn (Collection $g) => $g->pluck('pps_score')->filter(fn ($v) => $v !== null)->last())
            ->filter(fn ($v) => $v !== null);

        $palAll = Referral::query()->notSuperseded()
            ->where('created_at', '<=', $end)
            ->where(fn ($q) => $q->whereNull('closed_at')->orWhere('closed_at', '>=', $start))
            ->with('caseType')->get()->filter(fn ($r) => $r->isPalliative());
        $deceased = Referral::closeReasonSupported()
            ? Referral::query()->notSuperseded()->where('close_reason', Referral::CLOSE_REASON_DECEASED)->whereBetween('closed_at', [$start, $end])->with('caseType')->get()->filter(fn ($r) => $r->isPalliative())->count()
            : null;

        // --- ติดตามตรงนัด ---
        $duePlans = FollowUpPlan::query()
            ->whereBetween('due_date', [$start->toDateString(), $end->toDateString()])
            ->where('status', '!=', FollowUpPlan::STATUS_CANCELLED)
            ->with('record')
            ->get()
            ->filter(fn ($p) => $p->record || $p->due_date->lt(today()));
        $onSchedule = $duePlans->filter(fn ($p) => $p->record && $p->record->visited_at && $p->record->visited_at->copy()->startOfDay()->lte($p->due_date->copy()->startOfDay()))->count();

        // --- Re-admit ---
        $readmit = null;
        if (Referral::readmitSupported()) {
            $readmit = $pct($withDischarge->filter(fn ($r) => $r->readmit_28d === true)->count(), $withDischarge->count());
        }

        $decisionRecords = FollowUpRecord::query()->whereNotNull('nurse_decision')->whereBetween('confirmed_at', [$start, $end])->get();

        return $this->cache[$key] = [
            'sent_total' => $sent->count(),
            'sent_in' => $sent->where('zone', 'in_area')->count(),
            'sent_out' => $sent->where('zone', 'out_area')->count(),
            'first_on_time' => $pct($onTime, $classified),
            'within14' => $pct($within14, $sent->count()),
            'within30' => $pct($within30, $sent->count()),
            'k044' => $pct($within14, $sent->count()),
            'k045' => $pct($urgentInOnTime, $urgentIn->count()),
            'k040' => $pct($k040Num, $k040Den),
            'k040_missing' => $pp->count() - $k040Den,
            'k041' => $pct($k041Num, $k041Den),
            'k041_missing' => $pp->count() - $k041Den,
            'k042' => $pct($k042Num, $withDischarge->count()),
            'k042_missing' => $sent->count() - $withDischarge->count(),
            'k043' => $complicationRefs,
            'k046' => $records->filter(fn ($rec) => $rec->risk_flag && $rec->confirmed_at)->count(),
            'k047' => $selfCare?->filter(fn ($rec) => $hasDisease($rec, 'dm'))->count(),
            'k048' => $selfCare?->filter(fn ($rec) => $hasDisease($rec, 'copd'))->count(),
            'k051' => $palRecords->isEmpty() ? null : $palRecords->pluck('plan.referral_id')->unique()->count(),
            'k052' => $sent->filter(fn ($r) => $r->isPalliative())->count() ?: null,
            'k053' => $pct($k053Num, $palRecords->count()),
            'k054' => $palAll->count() ?: null,
            'k055' => $latestPps->isEmpty() ? null : $latestPps->filter(fn ($v) => $v >= 70)->count(),
            'k056' => $latestPps->isEmpty() ? null : $latestPps->filter(fn ($v) => $v >= 40 && $v <= 60)->count(),
            'k057' => $latestPps->isEmpty() ? null : $latestPps->filter(fn ($v) => $v >= 10 && $v <= 30)->count(),
            'k058' => $deceased,
            'k059' => $deceased ? 100 : null,
            'on_schedule' => $pct($onSchedule, $duePlans->count()),
            'on_schedule_total' => $duePlans->count(),
            'readmit' => $readmit,
            'readmit_count' => $withDischarge->filter(fn ($r) => $r->readmit_28d === true)->count(),
            'discharged_count' => $withDischarge->count(),
            'risk_pct' => $records->count() > 0 ? $pct($records->filter(fn ($rec) => $rec->risk_flag && $rec->confirmed_at)->count(), $records->count()) : null,
            'visits' => $records->count(),
            'decisions' => [
                'repeat' => $decisionRecords->where('nurse_decision', FollowUpRecord::DECISION_REPEAT)->count(),
                'refer' => $decisionRecords->where('nurse_decision', FollowUpRecord::DECISION_REFER)->count(),
                'close' => $decisionRecords->where('nurse_decision', FollowUpRecord::DECISION_CLOSE)->count(),
            ],
        ];
    }

    /** ข้อมูลทั่วไปของมารดา/ทารก (วันคลอด น้ำหนักแรกคลอด …) จากการเยี่ยมล่าสุดที่มีข้อมูล */
    protected function postpartumCase(Referral $referral): array
    {
        $records = FollowUpRecord::query()
            ->whereHas('plan', fn ($q) => $q->where('referral_id', $referral->id))
            ->whereNotNull('postpartum_assessment')
            ->get()
            ->sortByDesc(fn ($rec) => $rec->plan?->plan_number ?? 0);

        $merged = [];
        foreach ($records as $rec) {
            foreach ((array) ($rec->postpartum_assessment['case'] ?? []) as $k => $v) {
                if (! array_key_exists($k, $merged) && $v !== null && $v !== '') {
                    $merged[$k] = $v;
                }
            }
        }

        return $merged;
    }

    /** กรอกแบบประเมิน Palliative ครบหมวดหลักหรือไม่: PPS + ESAS + INHOMESSS */
    protected function palliativeComplete(FollowUpRecord $rec): bool
    {
        $pal = (array) $rec->palliative_assessment;
        $esas = array_filter((array) ($pal['esas'] ?? []), fn ($v) => $v !== null && $v !== '');
        $inh = array_filter((array) ($pal['inh'] ?? []), fn ($v) => $v !== null && $v !== '');

        return $rec->pps_score !== null && $esas !== [] && $inh !== [];
    }

    /** จำนวนวันทำการ (จันทร์-ศุกร์) นับจากวันถัดจาก $from ถึง $to (ไม่นับเสาร์-อาทิตย์; วันหยุดนักขัตฤกษ์ไม่หัก) */
    public static function workingDaysBetween(Carbon $from, Carbon $to): int
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();
        if ($to->lte($from)) {
            return 0;
        }

        $days = 0;
        for ($d = $from->copy()->addDay(); $d->lte($to); $d->addDay()) {
            if (! $d->isWeekend()) {
                $days++;
            }
        }

        return $days;
    }
}
