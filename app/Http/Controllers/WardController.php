<?php

namespace App\Http\Controllers;

use App\Models\FollowUpRecord;
use App\Models\Referral;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;

class WardController extends Controller
{
    /**
     * เคสที่ "ได้รับการเยี่ยม" แล้วอย่างน้อยหนึ่งครั้ง (มี follow-up record) — ใช้ร่วมกันทั้งทีมหอผู้ป่วยและทีมเยี่ยมบ้าน
     * แต่ทีมหอผู้ป่วยเห็นเฉพาะเคสของหอตัวเอง ส่วนทีมเยี่ยมบ้าน/แอดมินเห็นทุกหอ
     */
    public function visitResults(Request $request): View
    {
        $user = auth()->user();
        $outcome = $request->query('outcome');
        $year = $request->query('year');
        $month = $request->query('month');
        $q = trim((string) $request->query('q', ''));

        $referrals = Referral::query()
            ->whereHas('followUpPlans.record')
            ->resultsVisibleTo($user)
            ->when($q !== '', function ($query) use ($q) {
                $query->whereHas('patient', fn ($patientQuery) => $patientQuery->search($q));
            })
            ->with(['patient', 'caseType', 'followUpPlans.record'])
            ->get();

        // สร้างแถวข้อมูลจากผลบันทึกล่าสุดของแต่ละเคส (ไม่ใช่คอลัมน์ตรงบน referrals จึงคำนวณใน PHP)
        $rows = $referrals
            ->map(function (Referral $referral) {
                $latestRecord = $this->latestRecord($referral);
                $points = $latestRecord?->attentionPoints() ?? [];
                $isRisk = $latestRecord?->risk_flag === true || collect($points)->contains('level', 'critical');
                $isClosed = $referral->status === Referral::STATUS_CLOSED;

                return [
                    'referral' => $referral,
                    'latest_record' => $latestRecord,
                    'latest_plan' => $latestRecord?->plan,
                    'next_plan' => $referral->followUpPlans->where('status', 'scheduled')->sortBy('due_date')->first(),
                    'latest_visited_at' => $latestRecord?->visited_at,
                    'is_risk' => $isRisk,
                    'is_closed' => $isClosed,
                    'outcome' => $isRisk ? 'risk' : ($isClosed ? 'closed' : ($points !== [] ? 'watch' : 'normal')),
                ];
            })
            ->filter(fn (array $row) => $row['latest_visited_at'] !== null)
            ->when($year, fn (Collection $c) => $c->filter(fn (array $row) => $row['latest_visited_at']->year === (int) $year))
            ->when($month, fn (Collection $c) => $c->filter(fn (array $row) => $row['latest_visited_at']->month === (int) $month))
            ->sortByDesc(fn (array $row) => $row['latest_visited_at'])
            ->values();

        $counts = [
            'all' => $rows->count(),
            'risk' => $rows->where('outcome', 'risk')->count(),
            'watch' => $rows->where('outcome', 'watch')->count(),
            'normal' => $rows->where('outcome', 'normal')->count(),
            'closed' => $rows->where('outcome', 'closed')->count(),
        ];

        if (in_array($outcome, ['risk', 'watch', 'normal', 'closed'], true)) {
            $rows = $rows->where('outcome', $outcome)->values();
        }

        $perPage = 20;
        $currentPage = Paginator::resolveCurrentPage();
        $paginatedRows = new LengthAwarePaginator(
            $rows->forPage($currentPage, $perPage)->values(),
            $rows->count(),
            $perPage,
            $currentPage,
            ['path' => Paginator::resolveCurrentPath(), 'query' => $request->query()],
        );

        return view('ward.visit-results', [
            'rows' => $paginatedRows,
            'counts' => $counts,
            'outcome' => $outcome,
            'year' => $year,
            'month' => $month,
            'q' => $q,
        ]);
    }

    /**
     * ผลการเยี่ยม/โทรติดตามทุกครั้งของเคสหนึ่ง เรียงจากล่าสุด — หน้าอ่านอย่างเดียวไว้สื่อสารอาการผู้ป่วยหลังได้รับการเยี่ยมระหว่างหอผู้ป่วยกับทีมเยี่ยมบ้าน
     * ไม่แสดงร่างวิเคราะห์ของ AI และไม่มีปุ่มตัดสินใจ (การตัดสินใจเป็นของพยาบาลทีมเยี่ยมบ้านที่หน้าผลติดตาม)
     */
    public function showResults(Referral $referral): View
    {
        abort_unless($referral->resultsVisibleTo(auth()->user()), 403, 'ไม่มีสิทธิ์เข้าถึงผลการเยี่ยมของผู้ป่วยหน่วยงานอื่น');

        $referral->load(['patient', 'caseType', 'ward', 'followUpPlans.record.performer', 'followUpPlans.record.confirmer']);

        $visits = $referral->followUpPlans
            ->filter(fn ($plan) => $plan->record)
            ->sortByDesc(fn ($plan) => $plan->record->visited_at)
            ->values();

        abort_if($visits->isEmpty(), 404, 'เคสนี้ยังไม่มีผลการเยี่ยม');

        $nextPlan = $referral->followUpPlans->where('status', 'scheduled')->sortBy('due_date')->first();

        return view('ward.visit-result-detail', compact('referral', 'visits', 'nextPlan'));
    }

    private function latestRecord(Referral $referral): ?FollowUpRecord
    {
        return $referral->followUpPlans
            ->pluck('record')
            ->filter()
            ->sortByDesc('visited_at')
            ->first();
    }
}
