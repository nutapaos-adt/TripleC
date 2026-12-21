<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\Referral;
use App\Services\VisitIndicatorService;
use App\Services\VisitReportService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class VisitSummaryController extends Controller
{
    protected const THAI_MONTHS = [
        1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน',
        5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม',
        9 => 'กันยายน', 10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม',
    ];

    public function show(Request $request, VisitReportService $reportService, VisitIndicatorService $indicators): View
    {
        $periodType = $request->query('period_type', 'month');

        if (! in_array($periodType, ['month', 'quarter', 'year'], true)) {
            $periodType = 'month';
        }

        $defaultValue = match ($periodType) {
            'quarter' => $this->currentFiscalQuarterValue(),
            'year' => (string) $this->currentFiscalYear(),
            default => now()->format('Y-m'),
        };

        $periodValue = $request->query('period_value', $defaultValue);

        $options = match ($periodType) {
            'quarter' => $this->quarterOptions(),
            'year' => $this->yearOptions(),
            default => $this->monthOptions(),
        };

        // ถ้าค่าที่ส่งมาไม่อยู่ในรายการตัวเลือก (เช่น พิมพ์ query string มาเอง) ให้ fallback เป็นค่าเริ่มต้น
        if (! array_key_exists($periodValue, $options)) {
            $periodValue = $defaultValue;
        }

        $summary = $reportService->periodSummary($periodType, $periodValue);

        return view('reports.visit-summary', [
            'periodType' => $periodType,
            'periodValue' => $periodValue,
            'periodLabel' => $options[$periodValue] ?? $periodValue,
            'monthOptions' => $this->monthOptions(),
            'quarterOptions' => $this->quarterOptions(),
            'yearOptions' => $this->yearOptions(),
            'summary' => $summary,
            'vs' => $this->chartData($summary, $periodType, $reportService, $indicators),
        ]);
    }

    /**
     * ข้อมูลกราฟ/ตัวชี้วัดของหน้าสรุป (ส่งเป็น JSON ให้สคริปต์วาดกราฟ) — null = ไม่มีข้อมูลให้คำนวณ แสดงเป็น "–"
     *
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    protected function chartData(array $summary, string $periodType, VisitReportService $reportService, VisitIndicatorService $indicators): array
    {
        $thaiShort = [1 => 'ม.ค.', 2 => 'ก.พ.', 3 => 'มี.ค.', 4 => 'เม.ย.', 5 => 'พ.ค.', 6 => 'มิ.ย.', 7 => 'ก.ค.', 8 => 'ส.ค.', 9 => 'ก.ย.', 10 => 'ต.ค.', 11 => 'พ.ย.', 12 => 'ธ.ค.'];
        $end = $summary['period_end']->copy()->min(now())->startOfMonth();

        $period = $indicators->periodMetrics($summary['period_start'], $summary['period_end']);
        $previous = $periodType === 'month' ? $indicators->monthMetrics($end->copy()->subMonth()) : null;
        $trend = $indicators->trend($end, 6);
        $fy = $indicators->fiscalYearTable($end);

        $activeNow = Referral::query()->notSuperseded()->whereNotNull('confirmed_at')->where('status', '!=', Referral::STATUS_CLOSED)->count();

        $satMonths = collect($reportService->satisfactionTrend($end)['months'] ?? [])->filter(fn ($m) => ! ($m['is_future'] ?? false))->values();

        $delta = fn (?int $now, ?int $before) => ($now !== null && $before !== null) ? $now - $before : null;

        return [
            'monthLabels' => array_map(fn ($t) => $thaiShort[(int) $t['month']->format('n')], $trend),
            'trend' => [
                'in' => array_map(fn ($t) => $t['sent_in'], $trend),
                'out' => array_map(fn ($t) => $t['sent_out'], $trend),
                'total' => array_map(fn ($t) => $t['sent_total'], $trend),
                'onSchedule' => array_map(fn ($t) => $t['on_schedule'], $trend),
                'risk' => array_map(fn ($t) => $t['risk_pct'], $trend),
                'firstOnTime' => array_map(fn ($t) => $t['first_on_time'], $trend),
            ],
            'kpi' => [
                'total' => $summary['total_referrals'],
                'totalDelta' => $previous ? $summary['total_referrals'] - $previous['sent_total'] : null,
                'active' => $activeNow,
                'firstOnTime' => $period['first_on_time'],
                'firstOnTimeDelta' => $previous ? $delta($period['first_on_time'], $previous['first_on_time']) : null,
                'onSchedule' => $period['on_schedule'],
                'onScheduleDelta' => $previous ? $delta($period['on_schedule'], $previous['on_schedule']) : null,
                'onScheduleTotal' => $period['on_schedule_total'],
            ],
            'timely' => $summary['timeliness'],
            'compare' => ['urgent5' => $period['k045'], 'within14' => $period['within14'], 'within30' => $period['within30']],
            'zone' => ['in' => $summary['in_area_count'], 'out' => $summary['out_area_count'], 'outResponded' => $summary['out_area_responded_count'], 'notVisited' => $summary['not_yet_visited_count'], 'total' => $summary['total_referrals']],
            'wards' => array_map(fn ($r) => [$r['name'], $r['count']], $summary['ward_breakdown']),
            'caseTypes' => array_map(fn ($r) => [$r['name'], $r['count']], $summary['case_type_breakdown']),
            'statuses' => array_map(fn ($r) => [$r['label'], $r['count']], $summary['patient_status_breakdown']),
            'tracers' => array_map(fn ($r) => [$r['tag'], $r['count']], $summary['clinical_tracer_breakdown']),
            'decisions' => $period['decisions'],
            'readmit' => ['supported' => Referral::readmitSupported(), 'count' => $period['readmit_count'], 'of' => $period['discharged_count'], 'pct' => $period['readmit']],
            'risk' => ['count' => $period['k046'], 'visits' => $period['visits'], 'pct' => $period['risk_pct']],
            'satisfaction' => ['labels' => $satMonths->map(fn ($m) => $thaiShort[(int) substr($m['month'], 5, 2)])->all(), 'values' => $satMonths->map(fn ($m) => $m['in_area_percent'])->all()],
            'palliative' => ['total' => $period['k054'], 'new' => $period['k052'], 'pps' => [$period['k055'], $period['k056'], $period['k057']], 'deceased' => $period['k058'], 'peaceful' => $period['k059']],
            'table' => [
                'months' => array_map(fn ($m) => ['label' => $thaiShort[(int) $m['month']->format('n')].' '.(($m['month']->year + 543) % 100), 'future' => $m['is_future']], $fy['months']),
                'rows' => $fy['rows'],
            ],
        ];
    }

    /**
     * ตัวเลือกเดือนย้อนหลัง 12 เดือน (รวมเดือนปัจจุบัน) key = 'Y-m', value = ป้ายกำกับภาษาไทย
     *
     * @return array<string, string>
     */
    protected function monthOptions(): array
    {
        $options = [];

        for ($i = 11; $i >= 0; $i--) {
            $month = now()->copy()->subMonths($i)->startOfMonth();
            $options[$month->format('Y-m')] = $this->monthLabel($month);
        }

        return $options;
    }

    /**
     * ตัวเลือกไตรมาสงบประมาณย้อนหลัง 4 ไตรมาส (รวมไตรมาสปัจจุบัน) key = 'YYYY-QN'
     *
     * @return array<string, string>
     */
    protected function quarterOptions(): array
    {
        [$fiscalYear, $quarter] = $this->currentFiscalYearAndQuarter();

        $options = [];
        $fy = $fiscalYear;
        $q = $quarter;

        for ($i = 3; $i >= 0; $i--) {
            $options[$fy.'-Q'.$q] = $this->quarterLabel($fy, $q);

            $q--;
            if ($q < 1) {
                $q = 4;
                $fy--;
            }
        }

        // เรียงจากเก่าไปใหม่ (loop ด้านบนไล่จากปัจจุบันย้อนหลัง จึงต้อง reverse)
        return array_reverse($options, true);
    }

    /**
     * ตัวเลือกปีงบประมาณ: ปีปัจจุบัน + ปีก่อนหน้า key = 'YYYY' (เลขปีงบประมาณตามที่ periodSummary รับ)
     *
     * @return array<string, string>
     */
    protected function yearOptions(): array
    {
        $currentFy = $this->currentFiscalYear();

        return [
            (string) ($currentFy - 1) => $this->yearLabel($currentFy - 1),
            (string) $currentFy => $this->yearLabel($currentFy),
        ];
    }

    protected function monthLabel(Carbon $month): string
    {
        return self::THAI_MONTHS[(int) $month->format('n')].' '.($month->year + 543);
    }

    protected function quarterLabel(int $fiscalYear, int $quarter): string
    {
        $ranges = [
            1 => ['ต.ค.', 'ธ.ค.', $fiscalYear - 1],
            2 => ['ม.ค.', 'มี.ค.', $fiscalYear],
            3 => ['เม.ย.', 'มิ.ย.', $fiscalYear],
            4 => ['ก.ค.', 'ก.ย.', $fiscalYear],
        ];

        [$fromLabel, $toLabel, $calendarYear] = $ranges[$quarter];
        $shortBe = ($calendarYear + 543) % 100;

        return "ไตรมาส {$quarter} ปีงบประมาณ ".($fiscalYear + 543)." ({$fromLabel}–{$toLabel} {$shortBe})";
    }

    protected function yearLabel(int $fiscalYear): string
    {
        $startBe = ($fiscalYear - 1 + 543) % 100;
        $endBe = ($fiscalYear + 543) % 100;

        return 'ปีงบประมาณ '.($fiscalYear + 543)." (ต.ค. {$startBe}–ก.ย. {$endBe})";
    }

    /**
     * ปีงบประมาณ (เลข ค.ศ.) ของ "วันนี้" — ต.ค.-ธ.ค. นับเป็นปีงบประมาณถัดไป
     */
    protected function currentFiscalYear(): int
    {
        [$fy] = $this->currentFiscalYearAndQuarter();

        return $fy;
    }

    /**
     * @return array{0: int, 1: int} [ปีงบประมาณ, ไตรมาส]
     */
    protected function currentFiscalYearAndQuarter(): array
    {
        $now = now();
        $month = (int) $now->format('n');
        $year = (int) $now->format('Y');

        return match (true) {
            $month >= 10 => [$year + 1, 1],
            $month <= 3 => [$year, 2],
            $month <= 6 => [$year, 3],
            default => [$year, 4],
        };
    }

    protected function currentFiscalQuarterValue(): string
    {
        [$fy, $q] = $this->currentFiscalYearAndQuarter();

        return $fy.'-Q'.$q;
    }
}
