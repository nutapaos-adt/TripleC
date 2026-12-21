<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreErReferCallRequest;
use App\Http\Requests\StoreErReferRequest;
use App\Models\ErRefer;
use App\Models\ErReferCall;
use App\Models\Referral;
use App\Models\User;
use App\Models\Ward;
use App\Services\ErReferService;
use App\Services\ZoneResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * "ติดตามผู้ป่วย Refer out" ของห้องฉุกเฉิน — สิทธิ์: แอดมิน หรือ ward_staff ของ ward "ห้องฉุกเฉิน" (middleware EnsureCanUseErRefer บน route)
 * กติกาธุรกิจทั้งหมดอยู่ที่ ErReferService / ErRefer — controller นี้แค่ส่งข้อมูลให้ view (ดู docs/design/ER_REFER_OUT_VIEW_CONTRACT.md)
 * ไม่ใช้ AI และไม่มี PHI ใน URL (ใช้ id ในเส้นทาง + POST เท่านั้น เหมือนหน้า referrals เดิม)
 */
class ErReferController extends Controller
{
    private const CLOSED_WINDOW_DAYS = 90;

    public function __construct(private readonly ErReferService $service)
    {
    }

    public function index(Request $request): View
    {
        if (! ErRefer::supported()) {
            return view('er-refers.index', ['supported' => false]);
        }

        $filter = (string) $request->query('status', 'all');
        $search = trim(mb_substr((string) $request->query('q', ''), 0, 60));
        $period = in_array($request->query('period'), ['month', 'quarter', 'fy'], true) ? $request->query('period') : 'month';

        $query = ErRefer::query()->with('calls')->orderByDesc('referred_at');
        if ($search !== '') {
            $query->search($search);
        } else {
            // รายการไม่ค้นหา: ที่ยังติดตามอยู่ทั้งหมด + ที่ปิดแล้วในช่วง 90 วันล่าสุด (ค้นหา = ค้นทั้งหมด)
            $query->where(fn ($q) => $q->where('status', ErRefer::STATUS_FOLLOWING)
                ->orWhere('closed_at', '>=', now()->subDays(self::CLOSED_WINDOW_DAYS)));
        }

        $all = $query->get();

        $counts = array_fill_keys(array_keys(ErRefer::DISPLAY_STATUSES), 0);
        foreach ($all as $case) {
            $counts[$case->displayStatus()]++;
        }
        $counts['all'] = $all->count();

        $cases = $all
            ->filter(fn (ErRefer $c) => $filter === 'all' || $c->displayStatus() === $filter)
            ->sortBy(fn (ErRefer $c) => [$c->displayStatusOrder(), $c->nextDueAt()?->timestamp ?? PHP_INT_MAX])
            ->values();

        $overdue = $all->filter(fn (ErRefer $c) => $c->displayStatus() === ErRefer::DS_OVERDUE);

        return view('er-refers.index', [
            'supported' => true,
            'cases' => $cases,
            'counts' => $counts,
            'statusFilter' => $filter,
            'search' => $search,
            'displayStatuses' => ErRefer::DISPLAY_STATUSES,
            'overdueCases' => $overdue->sortBy(fn (ErRefer $c) => $c->nextDueAt()?->timestamp)->values(),
            'worstOverdueHours' => (float) $overdue->max(fn (ErRefer $c) => $c->overdueHours()),
            'awaitingSecondUnscheduled' => $all->filter(fn (ErRefer $c) => $c->displayStatus() === ErRefer::DS_AWAITING_SECOND && $c->second_due_at === null)->count(),
            'readyToForwardCount' => $all->filter(fn (ErRefer $c) => $c->canForwardToHomeVisit())->count(),
            'summaryPeriod' => $period,
            'summary' => $this->service->summary($period),
            'periodOptions' => ['month' => 'เดือนนี้', 'quarter' => 'ไตรมาสนี้', 'fy' => 'ปีงบประมาณ '.ErReferService::fiscalYearBe(now())],
            'typeLabels' => ErRefer::TYPE_LABELS,
        ]);
    }

    public function create(): View|RedirectResponse
    {
        if ($redirect = $this->unsupportedRedirect()) {
            return $redirect;
        }

        $now = now();

        return view('er-refers.create', [
            'options' => $this->formOptions(),
            'defaults' => [
                'referred_at' => $now->copy()->subMinutes(90)->format('Y-m-d\TH:i'),
                'er_visit_time' => $now->copy()->subMinutes(90)->format('H:i'),
                'first_due_hours' => ErRefer::FIRST_FOLLOW_UP_HOURS,
                'doctors' => [['role' => ErRefer::ROLE_STAFF, 'name' => ''], ['role' => ErRefer::ROLE_INTERN, 'name' => '']],
            ],
        ]);
    }

    public function store(StoreErReferRequest $request): RedirectResponse
    {
        if ($redirect = $this->unsupportedRedirect()) {
            return $redirect;
        }

        $erRefer = $this->service->create($request->validated(), $request->cleanDoctors(), Auth::user());

        return redirect()
            ->route('er-refers.show', $erRefer->id)
            ->with('status', 'บันทึก Refer ของ '.$erRefer->patient_name.' แล้ว — ตั้งกำหนดติดตามครั้งที่ 1 เวลา '.$erRefer->first_due_at->format('d/m/').($erRefer->first_due_at->year + 543).' '.$erRefer->first_due_at->format('H:i').' น.')
            ->with('first_due_exceeds_standard', $erRefer->firstDueExceedsStandard());
    }

    public function show(string $erRefer): View|RedirectResponse
    {
        if ($redirect = $this->unsupportedRedirect()) {
            return $redirect;
        }

        $case = $this->findCase($erRefer);

        return view('er-refers.show', [
            'erRefer' => $case,
            'timeline' => $case->timelineEvents(),
            'displayStatus' => $case->displayStatus(),
            'nextDueAt' => $case->nextDueAt(),
            'nextSequence' => $case->nextSequence(),
            'homeVisitState' => $case->homeVisitState(),
        ]);
    }

    /** หน้าบันทึกผลติดตาม — เคสที่ปิดแล้วยังเปิดได้ (view ซ่อนฟอร์ม แสดงปุ่มส่งต่อเยี่ยมบ้านแทน) */
    public function callCreate(string $erRefer): View|RedirectResponse
    {
        if ($redirect = $this->unsupportedRedirect()) {
            return $redirect;
        }

        $case = $this->findCase($erRefer);

        return view('er-refers.call', [
            'erRefer' => $case,
            'displayStatus' => $case->displayStatus(),
            'nextSequence' => $case->nextSequence(),
            'nextDueAt' => $case->nextDueAt(),
            'homeVisitState' => $case->homeVisitState(),
            'callerOptions' => $this->callerOptions(),
            'defaultCaller' => Auth::user()->name,
            'defaults' => [
                'called_at' => now()->format('Y-m-d\TH:i'),
                'retry_in_hours' => 4,
                'admit_recall_in_hours' => 24,
            ],
            'retryReasons' => ErReferCall::RETRY_REASONS,
            'outcomeLabels' => ErRefer::OUTCOME_LABELS,
            'safetyLabels' => ErReferCall::SAFETY_LABELS,
            'problemLabels' => ErReferCall::PROBLEM_LABELS,
        ]);
    }

    public function callStore(StoreErReferCallRequest $request, string $erRefer): RedirectResponse
    {
        if ($redirect = $this->unsupportedRedirect()) {
            return $redirect;
        }

        $case = $this->findCase($erRefer);
        $call = $this->service->recordCall($case, $request->validated(), Auth::user());
        $case->refresh()->load('calls');

        $message = match (true) {
            $call->kind === ErReferCall::KIND_RETRY => 'นัดติดต่อซ้ำของ '.$case->patient_name.' แล้ว — ไม่นับเป็นการติดตามครั้งที่ 2',
            $case->isClosed() => 'บันทึกผลติดตามครั้งที่ '.$call->sequence.' แล้ว — ปิดการติดตาม ('.(ErRefer::CLOSE_REASON_LABELS[$case->close_reason] ?? '').')',
            $case->displayStatus() === ErRefer::DS_AWAITING_SECOND => 'บันทึกผลติดตามครั้งที่ 1 แล้ว — กำลังพลรอติดตามครั้งที่ 2 ('.($case->second_due_at ? 'นัดไว้แล้ว' : 'ยังไม่ได้นัด — พยาบาลเลือกวันเอง').')',
            default => 'บันทึกผลการติดตามแล้ว — ตั้งกำหนดติดตามซ้ำ',
        };

        // จำหน่ายแล้วส่งต่อเยี่ยมบ้านได้ / กำลังพลรอนัดครั้งที่ 2 → อยู่หน้าบันทึกผลต่อ (เหมือน prototype) ที่เหลือกลับรายการ
        $stay = $case->canForwardToHomeVisit() || $case->displayStatus() === ErRefer::DS_AWAITING_SECOND;

        return redirect()
            ->route($stay ? 'er-refers.call.create' : 'er-refers.index', $stay ? [$case->id] : [])
            ->with('status', $message);
    }

    /** กำลังพล: พยาบาลเลือกวัน-เวลานัดติดตามครั้งที่ 2 เอง (ไม่มีเกณฑ์/ไม่คำนวณเกินกำหนดอัตโนมัติ) */
    public function secondDue(Request $request, string $erRefer): RedirectResponse
    {
        if ($redirect = $this->unsupportedRedirect()) {
            return $redirect;
        }

        $data = $request->validate(['second_due_at' => ['required', 'date']], [], ['second_due_at' => 'วัน-เวลานัดติดตามครั้งที่ 2']);
        $case = $this->service->setSecondDue($this->findCase($erRefer), Carbon::parse($data['second_due_at']));

        return redirect()
            ->route('er-refers.call.create', $case->id)
            ->with('status', 'บันทึกวันนัดติดตามครั้งที่ 2 ของ '.$case->patient_name.' แล้ว');
    }

    public function forward(string $erRefer): RedirectResponse
    {
        if ($redirect = $this->unsupportedRedirect()) {
            return $redirect;
        }

        $result = $this->service->forwardToHomeVisit($this->findCase($erRefer), Auth::user());
        $case = $this->findCase($erRefer);

        $message = 'ส่งต่อเยี่ยมบ้านของ '.$case->patient_name.' แล้ว — สร้างเคสรอตรวจสอบให้ทีมเยี่ยมบ้าน';
        if ($result['open_cases'] > 0) {
            $message .= ' (HN นี้มีใบส่งต่อเดิมที่ยังไม่ปิด '.$result['open_cases'].' ใบ — ทีมเยี่ยมบ้านเลือกรวม/แยกตอนยืนยันแผน)';
        }

        return redirect()
            ->route('er-refers.show', $case->id)
            ->with('status', $message)
            ->with('forwarded_referral_id', $result['referral']->id);
    }

    /** ใบสรุป A4 ของเคส (ข้อมูลครบ) */
    public function print(string $erRefer): View|RedirectResponse
    {
        if ($redirect = $this->unsupportedRedirect()) {
            return $redirect;
        }

        return view('er-refers.print', $this->printData($this->findCase($erRefer)));
    }

    /** ใบเปล่าสำหรับเขียนด้วยมือ */
    public function printBlank(): View|RedirectResponse
    {
        if ($redirect = $this->unsupportedRedirect()) {
            return $redirect;
        }

        return view('er-refers.print', $this->printData(null));
    }

    /** ตรวจเขตจากตำบล (JSON) — ใช้ ZoneResolver ตัวเดียวกับ referrals.zone-lookup */
    public function zoneLookup(Request $request, ZoneResolver $zoneResolver): JsonResponse
    {
        $detection = $zoneResolver->detect($request->query('sub_district'), $request->query('district'), $request->query('province'), $request->query('address'));

        return response()->json([
            'zone' => $detection['zone'],
            'reason' => $detection['reason'],
            'label' => match ($detection['zone']) {
                'in_area' => 'ระบบตรวจพบ: อยู่ในเขตรับผิดชอบ',
                'out_area' => 'ระบบตรวจพบ: อยู่นอกเขตรับผิดชอบ',
                default => 'ระบบตรวจเขตอัตโนมัติไม่ได้ — กรุณาเลือกเขตเองจากที่อยู่',
            },
        ]);
    }

    // ------------------------------------------------------------------ helpers

    private function findCase(string $id): ErRefer
    {
        abort_unless(ctype_digit($id), 404);

        return ErRefer::query()->with(['calls', 'creator', 'homeVisitReferral', 'homeVisitReferrer'])->findOrFail((int) $id);
    }

    /** ยังไม่มีตารางบนเซิร์ฟเวอร์ (production ต้องรัน SQL ก่อน) → กลับหน้ารายการซึ่งแสดงข้อความแจ้ง แทนที่จะ error 500 */
    private function unsupportedRedirect(): ?RedirectResponse
    {
        return ErRefer::supported() ? null : redirect()->route('er-refers.index');
    }

    private function printData(?ErRefer $case): array
    {
        return [
            'erRefer' => $case,
            'blank' => $case === null,
            'printedAt' => now(),
            'printedBy' => Auth::user()->name,
            // เปลี่ยนเป็นผลลัพธ์รายครั้ง (null = ยังไม่มี) ให้ใบพิมพ์ใช้เติมคอลัมน์ครั้งที่ 1/2
            'followup1' => $case?->followupCalls()->where('sequence', 1)->last(),
            'followup2' => $case?->followupCalls()->where('sequence', 2)->last(),
            // คอลัมน์ครั้งที่ 2 แสดงเฉพาะเมื่อมีการติดตามครั้งที่ 2 แล้ว (หรือมีนัดไว้) — ใบเปล่าและเคสที่ยังไม่ถึงครั้งที่ 2 ไม่แสดง
            'showSecondColumn' => $case !== null && $case->isMilitary()
                && ($case->second_due_at !== null || $case->followupCalls()->where('sequence', 2)->isNotEmpty()),
        ];
    }

    private function formOptions(): array
    {
        return [
            'patientStatuses' => Referral::PATIENT_STATUS_LABELS,
            'militaryRelatedStatuses' => Referral::militaryRelatedStatuses(),
            'militaryUnits' => ErRefer::MILITARY_UNIT_OPTIONS,
            'coverageTypes' => ErRefer::COVERAGE_OPTIONS,
            'allergies' => ErRefer::ALLERGY_LABELS,
            'referTypes' => ErRefer::TYPE_LABELS_LONG,
            'shifts' => ErRefer::SHIFT_LABELS,
            'priorCare' => ErRefer::PRIOR_CARE_LABELS,
            'relations' => ErRefer::RELATIVE_RELATIONS,
            'doctorRoles' => ErRefer::DOCTOR_ROLE_LABELS,
            'maxDoctors' => 8,
        ];
    }

    /** รายชื่อผู้ติดตาม (ผู้โทร) ที่เลือกได้: เจ้าหน้าที่หน่วยห้องฉุกเฉิน + ผู้ใช้ที่ล็อกอิน */
    private function callerOptions(): array
    {
        $erWardId = Ward::query()->where('name', Ward::EMERGENCY_ROOM_NAME)->value('id');
        $names = $erWardId
            ? User::query()->where('role', User::ROLE_WARD_STAFF)->where('ward_id', $erWardId)->orderBy('name')->pluck('name')->all()
            : [];

        return array_values(array_unique(array_merge([Auth::user()->name], $names)));
    }
}
