<?php

namespace App\Http\Controllers;

use App\Http\Requests\AmendFollowUpDecisionRequest;
use App\Http\Requests\ConfirmFollowUpDecisionRequest;
use App\Http\Requests\StoreFollowUpRecordRequest;
use App\Http\Requests\UpdateFollowUpRecordRequest;
use App\Http\Requests\VoidFollowUpRecordRequest;
use App\Models\FollowUpPlan;
use App\Models\FollowUpRecord;
use App\Models\Patient;
use App\Models\Referral;
use App\Services\FollowUpAnalysisRunner;
use App\Services\HealthFacilityFinder;
use App\Services\VisitPlanService;
use App\Services\ZoneResolver;
use App\Support\BarthelAdl;
use App\Support\PostpartumAssessment;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class FollowUpController extends Controller
{
    public function index(Request $request): View
    {
        $today = Carbon::today();
        $status = $request->query('status');
        $year = $request->query('year');
        $month = $request->query('month');
        $q = trim((string) $request->query('q', ''));

        $user = Auth::user();
        $notCancelled = fn ($query) => $query
            ->where('status', '!=', FollowUpPlan::STATUS_CANCELLED)
            ->whereHas('referral', fn ($referral) => $referral->visibleTo($user))
            ->when($q !== '', fn ($query) => $query->whereHas('referral.patient', fn ($patient) => $patient->search($q)));

        $counts = [
            'all' => FollowUpPlan::tap($notCancelled)->count(),
            'overdue' => FollowUpPlan::tap($notCancelled)
                ->where('status', FollowUpPlan::STATUS_SCHEDULED)
                ->whereDate('due_date', '<', $today)
                ->count(),
            'today' => FollowUpPlan::tap($notCancelled)
                ->where('status', FollowUpPlan::STATUS_SCHEDULED)
                ->whereDate('due_date', $today)
                ->count(),
            'scheduled' => FollowUpPlan::tap($notCancelled)
                ->where('status', FollowUpPlan::STATUS_SCHEDULED)
                ->whereDate('due_date', '>', $today)
                ->count(),
            'done' => FollowUpPlan::tap($notCancelled)
                ->where('status', FollowUpPlan::STATUS_DONE)
                ->count(),
        ];

        $query = FollowUpPlan::with(['referral.patient', 'referral.caseType', 'referral.followUpPlans.record'])
            ->tap($notCancelled);

        match ($status) {
            'overdue' => $query->where('status', FollowUpPlan::STATUS_SCHEDULED)->whereDate('due_date', '<', $today),
            'today' => $query->where('status', FollowUpPlan::STATUS_SCHEDULED)->whereDate('due_date', $today),
            'scheduled' => $query->where('status', FollowUpPlan::STATUS_SCHEDULED)->whereDate('due_date', '>', $today),
            'done' => $query->where('status', FollowUpPlan::STATUS_DONE),
            default => null,
        };

        if ($year) {
            $query->whereYear('due_date', $year);
        }

        if ($month) {
            $query->whereMonth('due_date', $month);
        }

        $plans = $query->orderBy('due_date')->paginate(20)->withQueryString();

        $availableYears = FollowUpPlan::tap($notCancelled)
            ->orderBy('due_date')
            ->pluck('due_date')
            ->map(fn ($date) => Carbon::parse((string) $date)->year)
            ->unique()
            ->values();

        return view('follow-up.index', compact('plans', 'counts', 'status', 'year', 'month', 'q', 'availableYears'));
    }

    public function createRecord(FollowUpPlan $plan): View
    {
        abort_if($plan->record()->exists(), 403, 'บันทึกผลติดตามครั้งนี้ไปแล้ว');
        abort_unless($plan->referral->isVisibleTo(Auth::user()), 403, 'ไม่มีสิทธิ์เข้าถึงใบส่งต่อของหน่วยงานอื่น');

        $plan->load(['referral.patient', 'referral.caseType']);

        // เคสหลังคลอด: ข้อมูลทั่วไปของมารดา/ทารก (วันคลอด น้ำหนักแรกคลอด วัคซีน ฯลฯ) เติมจากครั้งก่อนให้ — กรอกครั้งแรกครั้งเดียว
        $ppDefaults = $plan->referral->isPostpartum() ? $this->previousPostpartumCase($plan) : [];

        return view('follow-up.record', compact('plan', 'ppDefaults'));
    }

    public function storeRecord(StoreFollowUpRecordRequest $request, FollowUpPlan $plan, VisitPlanService $visitPlanService): RedirectResponse
    {
        abort_if($plan->record()->exists(), 403, 'บันทึกผลติดตามครั้งนี้ไปแล้ว');

        $data = $request->validated();
        $isVisit = $data['method'] === 'home_visit';
        $milestonePlan = null;
        $recordId = null;

        DB::transaction(function () use ($request, $data, $isVisit, $plan, $visitPlanService, &$milestonePlan, &$recordId) {
            $attributes = $this->recordAttributes($data, $plan, $isVisit);
            // ไม่แตะคอลัมน์ผลประเมิน Palliative ถ้าไม่มีข้อมูล (เคสอื่น/ไม่ได้กรอก)
            if (($attributes['palliative_assessment'] ?? null) === null) {
                unset($attributes['palliative_assessment']);
            }
            if (($attributes['postpartum_assessment'] ?? null) === null) {
                unset($attributes['postpartum_assessment']);
            }

            $photoPaths = [];
            foreach ($request->file('visit_photos', []) as $photo) {
                $photoPaths[] = $photo->store('follow-up-photos', 'local');
            }

            $record = FollowUpRecord::create([
                'follow_up_plan_id' => $plan->id,
                'method' => $data['method'],
                'performed_by' => Auth::id(),
                'visited_at' => $data['visited_at'] ?? now(),
                'pps_score' => $data['pps_score'] ?? null,
                'raw_notes' => $data['raw_notes'],
                ...$attributes,
                'photo_paths' => $photoPaths ?: null,
            ]);

            $plan->update(['status' => FollowUpPlan::STATUS_DONE]);
            $recordId = $record->id;
            $this->syncActualAddress($record);

            // เคส TKA/UKA: กำหนดนัดครั้งถัดไปตามเกณฑ์ให้ทันที (วันนัดนับจากวันผ่าตัด — ถ้าไม่มีวันผ่าตัดนับจากวันเยี่ยมครั้งที่ 1)
            $milestonePlan = $visitPlanService->scheduleMilestoneFollowUp($record);
        });

        // ให้ AI วิเคราะห์เบื้องหลังต่อทันทีหลังส่งหน้าตอบกลับ — พยาบาลไม่ต้องกดและไม่ต้องรอ ผลเป็นเพียงร่างให้พยาบาลยืนยัน
        // (ถ้าเซิร์ฟเวอร์ไม่รองรับการทำงานหลังตอบ หน้าตัดสินใจจะเริ่มให้เองเมื่อเปิด — ดู review.blade.php)
        if ($recordId && config('ai.auto_analyze')) {
            dispatch(fn () => app(FollowUpAnalysisRunner::class)->run(FollowUpRecord::find($recordId)))->afterResponse();
        }

        // ผู้ช่วยทีมเยี่ยมบ้านหยุดที่ขั้นบันทึก — เคสเข้าคิว "วิเคราะห์หลังเยี่ยม" (AI ร่างให้เบื้องหลัง) ให้พยาบาลวิเคราะห์/ตัดสินใจต่อ
        $message = 'บันทึกผลติดตามของ '.$plan->referral->patient->name.' เรียบร้อยแล้ว — ส่งเข้าคิว "วิเคราะห์หลังเยี่ยม" ให้พยาบาลแล้ว (AI กำลังร่างผลวิเคราะห์ให้เบื้องหลัง)';
        if ($milestonePlan) {
            $message .= ' — ระบบกำหนดนัดครั้งที่ '.$milestonePlan->plan_number.' วันที่ '.\App\Support\ThaiDate::date($milestonePlan->due_date).' ตามเกณฑ์ให้แล้ว';
        }

        return redirect()
            ->route('follow-up-plans.index')
            ->with('status', $message)
            ->with('status_action', ['label' => 'พยาบาล: ไปวิเคราะห์ผลเคสนี้ต่อ →', 'url' => route('follow-up-plans.review', $plan)]);
    }

    /**
     * แปลงข้อมูลจากฟอร์มบันทึกผล (ใช้ร่วมกันทั้งบันทึกใหม่และแก้ไข) เป็นค่าที่เก็บในตาราง follow_up_records
     * — ส่วนตรวจร่างกาย (สัญญาณชีพ น้ำหนัก ส่วนสูง ลักษณะทั่วไป) เก็บเฉพาะเมื่อลงพื้นที่เยี่ยมจริง
     *
     * @return array<string, mixed>
     */
    private function recordAttributes(array $data, FollowUpPlan $plan, bool $isVisit, ?FollowUpRecord $existing = null): array
    {        $vitalSigns = $isVisit ? array_filter([
            'bp' => $data['vs_bp'] ?? null,
            'pr' => $data['vs_pr'] ?? null,
            'rr' => $data['vs_rr'] ?? null,
            'temp' => $data['vs_temp'] ?? null,
            'spo2' => $data['vs_spo2'] ?? null,
        ], fn ($v) => $v !== null) : null;

        $tkaAssessment = array_filter([
            'wound' => $data['tka_wound'] ?? null,
            'wound_care' => $data['tka_wound_care'] ?? null,
            'wound_care_days' => $data['tka_wound_care_days'] ?? null,
            'wound_care_place' => $data['tka_wound_care_place'] ?? null,
            'pain_score' => $data['tka_pain_score'] ?? null,
            'adl_score' => $data['tka_adl_score'] ?? null,
            'walker' => $data['tka_walker'] ?? null,
            'walker_reason' => $data['tka_walker_reason'] ?? null,
            'flexion' => $data['tka_flexion'] ?? null,
            'fall' => $data['tka_fall'] ?? null,
            'fall_count' => $data['tka_fall_count'] ?? null,
            'home' => $data['tka_home'] ?? null,
            'home_risk_detail' => $data['tka_home_risk_detail'] ?? null,
            'exercise' => $data['tka_exercise'] ?? null,
            'other_findings' => $data['tka_other_findings'] ?? null,
        ], fn ($v) => $v !== null && $v !== []);

        // ADL บาร์เธล 10 ข้อ: เก็บเป็นรายการคะแนนตามลำดับข้อ 1–10 เมื่อตอบครบเท่านั้น (ตรวจครบแล้วใน StoreFollowUpRecordRequest)
        $adlInput = collect($data['adl'] ?? [])->filter(fn ($value) => $value !== null && $value !== '');
        $adlScores = $adlInput->count() === BarthelAdl::ITEM_COUNT
            ? collect(range(1, BarthelAdl::ITEM_COUNT))->map(fn ($n) => (int) $adlInput[$n])->all()
            : null;

        // แบบประเมิน Palliative Care — เก็บเฉพาะเคส Palliative (ไม่ใส่คีย์เลยถ้าไม่ใช่ เพื่อไม่แตะคอลัมน์ใหม่กับเคสอื่น)
        $palliative = $plan->referral->isPalliative() ? $this->palliativeAssessment($data['pal'] ?? [], $isVisit) : null;

        $attributes = [
            'general_appearance' => $isVisit ? ($data['general_appearance'] ?? null) : null,
            'vital_signs' => $vitalSigns ?: null,
            'weight_kg' => $isVisit ? ($data['weight_kg'] ?? null) : null,
            'height_cm' => $isVisit ? ($data['height_cm'] ?? null) : null,
            'tka_assessment' => $tkaAssessment ?: null,
            'adl_scores' => $adlScores,
        ];

        if ($plan->referral->isPalliative()) {
            $attributes['palliative_assessment'] = $palliative;
        }

        // แบบติดตามหลังคลอด — เก็บเฉพาะเคสหลังคลอด (ไม่ใส่คีย์เลยถ้าไม่ใช่ เพื่อไม่แตะคอลัมน์ใหม่กับเคสอื่น)
        if ($plan->referral->isPostpartum()) {
            $attributes['postpartum_assessment'] = $this->postpartumAssessment($data['pp'] ?? [], $plan);
        }

        // ที่อยู่จริงที่พบตอนเยี่ยม/โทร — ใส่คีย์ต่อเมื่อติ๊กว่าไม่ตรง (และฐานข้อมูลมีคอลัมน์แล้ว)
        if (! empty($data['addr_changed']) && FollowUpRecord::addressUpdateSupported()) {
            $attributes['address_update'] = $this->buildAddressUpdate($data, $plan, $existing);
        }

        // ภาวะแทรกซ้อนหลังจำหน่าย — ไม่ติ๊ก = ไม่พบ (ล้างค่าเดิมเมื่อแก้ไข) · ใส่คีย์ต่อเมื่อฐานข้อมูลมีคอลัมน์แล้ว
        if (FollowUpRecord::complicationSupported()) {
            $attributes['complication_note'] = ! empty($data['complication']) ? trim((string) ($data['complication_note'] ?? '')) : null;
        }

        // ผู้ป่วยดูแลตนเองไม่ถูกต้อง — ไม่ติ๊ก = ไม่พบ (ล้างค่าเดิมเมื่อแก้ไข) · ใส่คีย์ต่อเมื่อฐานข้อมูลมีคอลัมน์แล้ว
        if (FollowUpRecord::selfCareSupported()) {
            $attributes['self_care_note'] = ! empty($data['self_care']) ? trim((string) ($data['self_care_note'] ?? '')) : null;
        }

        return $attributes;
    }

    /**
     * ที่อยู่จริงที่ทีมพบ + ข้อเสนอเปลี่ยนเขต — ระบบตรวจเขตของที่อยู่ใหม่ให้ แต่ "ไม่เปลี่ยนเขตเอง"
     * ถ้าเขตต่างจากเดิมต้องให้พยาบาลยืนยันที่หน้าผลติดตาม (zone_decision) ก่อน นัดที่ค้างอยู่ถึงจะเปลี่ยนวิธีติดตามตามเขตใหม่
     *
     * @return array<string, mixed>
     */
    private function buildAddressUpdate(array $data, FollowUpPlan $plan, ?FollowUpRecord $existing): array
    {
        $referral = $plan->referral;
        $new = [
            'address' => trim((string) ($data['addr_address'] ?? '')),
            'sub_district' => trim((string) ($data['addr_sub_district'] ?? '')),
            'district' => trim((string) ($data['addr_district'] ?? '')),
            'province' => trim((string) ($data['addr_province'] ?? '')),
        ];

        $detected = app(ZoneResolver::class)->detect($new['sub_district'], $new['district'], $new['province'], $new['address'])['zone'];
        $zoneBefore = $referral->zone;
        $zoneChange = $detected !== null && $detected !== $zoneBefore;

        $au = $new + [
            'note' => trim((string) ($data['addr_note'] ?? '')),
            'zone_before' => $zoneBefore,
            'detected_zone' => $detected,
            'zone_change' => $zoneChange,
            'by_id' => Auth::id(),
            'by_name' => Auth::user()->name,
            'at' => now()->toDateTimeString(),
        ];

        // แก้ไขผลติดตามซ้ำโดยเขตที่เสนอไม่เปลี่ยน — คงการตัดสินใจของพยาบาลเดิมไว้
        $old = $existing?->address_update;
        if (is_array($old) && ! empty($old['zone_decision']) && ($old['detected_zone'] ?? null) === $detected) {
            foreach (['zone_decision', 'zone_decided_at', 'zone_decided_by_id', 'zone_decided_by_name'] as $k) {
                if (isset($old[$k])) {
                    $au[$k] = $old[$k];
                }
            }
        }

        return $au;
    }

    /** เก็บที่อยู่จริงล่าสุดไว้ที่ผู้ป่วย (แยกจากที่อยู่ที่ส่งมา) */
    private function syncActualAddress(FollowUpRecord $record): void
    {
        $au = $record->address_update;
        if (! is_array($au) || ! Patient::actualAddressSupported()) {
            return;
        }

        $record->plan->referral->patient->update([
            'actual_address' => $au['address'] ?: null,
            'actual_sub_district' => $au['sub_district'] ?: null,
            'actual_district' => $au['district'] ?: null,
            'actual_province' => $au['province'] ?: null,
            'actual_address_noted_at' => $au['at'] ?? now(),
            'actual_address_noted_by' => $au['by_id'] ?? Auth::id(),
            'actual_address_record_id' => $record->id,
        ]);
    }

    /**
     * พยาบาลยืนยัน/ปฏิเสธข้อเสนอเปลี่ยนเขตจากที่อยู่จริงที่ทีมพบ — เขตเป็นข้อมูลที่ขับวิธีติดตามของนัด จึงไม่เปลี่ยนเองเด็ดขาด
     * ยืนยัน = เปลี่ยนเขตของผู้ป่วย/ใบส่งต่อ และปรับวิธีติดตามของนัดที่ยังไม่ได้เยี่ยม (ในเขต=เยี่ยมบ้าน นอกเขต=โทร)
     */
    public function decideZoneChange(Request $request, FollowUpPlan $plan): RedirectResponse
    {
        abort_unless($plan->referral->isVisibleTo(Auth::user()), 403, 'ไม่มีสิทธิ์เข้าถึงใบส่งต่อของหน่วยงานอื่น');
        $record = $plan->record;
        abort_unless($record && $record->hasPendingZoneChange(), 404, 'ไม่มีข้อเสนอเปลี่ยนเขตที่รอยืนยัน');

        $decision = $request->validate(['zone_decision' => ['required', 'in:apply,keep']])['zone_decision'];
        $referral = $plan->referral;
        $au = $record->address_update;
        $message = 'คงเขตเดิมไว้ ('.($referral->zone === Patient::ZONE_IN_AREA ? 'ในเขต' : 'นอกเขต').') — บันทึกที่อยู่จริงไว้แล้ว ไม่เปลี่ยนนัด';

        DB::transaction(function () use ($decision, $referral, $au, $record, &$message) {
            if ($decision === 'apply') {
                $zone = $au['detected_zone'];
                $referral->update(['zone' => $zone]);
                $referral->patient->update(['zone' => $zone]);
                $method = $zone === Patient::ZONE_IN_AREA ? FollowUpPlan::METHOD_HOME_VISIT : FollowUpPlan::METHOD_PHONE_CALL;
                $updated = $referral->followUpPlans()
                    ->where('status', FollowUpPlan::STATUS_SCHEDULED)
                    ->whereDoesntHave('record')
                    ->where('method', '!=', $method)
                    ->update(['method' => $method]);
                $message = 'เปลี่ยนเขตเป็น'.($zone === Patient::ZONE_IN_AREA ? 'ในเขต' : 'นอกเขต').'แล้ว'
                    .($updated > 0 ? ' — เปลี่ยนวิธีติดตามของนัดที่ยังไม่ได้เยี่ยม '.$updated.' นัดเป็น'.($method === FollowUpPlan::METHOD_HOME_VISIT ? 'เยี่ยมบ้าน' : 'โทรติดตาม').'ให้แล้ว' : '');
            }

            $au['zone_decision'] = $decision;
            $au['zone_decided_at'] = now()->toDateTimeString();
            $au['zone_decided_by_id'] = Auth::id();
            $au['zone_decided_by_name'] = Auth::user()->name;
            $record->update(['address_update' => $au]);
        });

        return back()->with('status', $message);
    }

    /**
     * จัดรูปแบบแบบติดตามหลังคลอดที่กรอกมา — ตัดช่องว่าง/ค่าว่างทิ้ง แปลงตัวเลข และใส่ครั้งที่เยี่ยมตามแบบฟอร์ม (1–3)
     */
    private function postpartumAssessment(array $pp, FollowUpPlan $plan): ?array
    {
        $numeric = ['gravida', 'birth_weight_g', 'weight_kg', 'length_cm', 'head_cm'];

        $clean = function ($value, $key = null) use (&$clean, $numeric) {
            if (is_array($value)) {
                $out = [];
                foreach ($value as $k => $v) {
                    $v = $clean($v, $k);
                    if ($v !== null && $v !== []) {
                        $out[$k] = $v;
                    }
                }

                return array_is_list($value) ? array_values($out) : $out;
            }
            if (! is_string($value)) {
                return $value;
            }
            $value = trim($value);
            if ($value === '') {
                return null;
            }

            return in_array($key, $numeric, true) && is_numeric($value) ? $value + 0 : $value;
        };

        $assessment = $clean($pp);

        return $assessment ? ['visit_no' => PostpartumAssessment::visitNo($plan->plan_number)] + $assessment : null;
    }

    /**
     * ข้อมูลทั่วไปของมารดา/ทารกจากการเยี่ยมครั้งก่อนของเคสนี้ (ครั้งล่าสุดที่กรอกไว้) — ใช้เติมค่าเริ่มต้นในฟอร์มครั้งถัดไป
     *
     * @return array<string, mixed>
     */
    private function previousPostpartumCase(FollowUpPlan $plan): array
    {
        return $plan->referral->followUpPlans()
            ->with('record')
            ->where('plan_number', '<', $plan->plan_number)
            ->orderByDesc('plan_number')
            ->get()
            ->map(fn ($p) => $p->record)
            ->filter(fn ($r) => $r && ! empty($r->postpartum_assessment['case']))
            ->first()?->postpartum_assessment['case'] ?? [];
    }

    /**
     * จัดรูปแบบผลประเมิน Palliative ที่กรอกมา — ตัดช่องว่างทิ้ง, รอบเอว/DTX เก็บเฉพาะตอนลงเยี่ยมจริง (วัดทางโทรศัพท์ไม่ได้)
     */
    private function palliativeAssessment(array $pal, bool $isVisit): ?array
    {
        $filled = fn ($value) => $value !== null && $value !== '';

        $assessment = array_filter([
            'qol' => $filled($pal['qol'] ?? null) ? (int) $pal['qol'] : null,
            'esas' => collect($pal['esas'] ?? [])->filter($filled)->map(fn ($v) => (int) $v)->all(),
            'esas_other_text' => $filled($pal['esas_other_text'] ?? null) ? trim($pal['esas_other_text']) : null,
            'dep' => collect($pal['dep'] ?? [])->filter($filled)->map(fn ($v) => (int) $v)->all(),
            'inh' => collect($pal['inh'] ?? [])->filter($filled)->map(fn ($v) => (int) $v)->all(),
            'waist_cm' => $isVisit && $filled($pal['waist_cm'] ?? null) ? (float) $pal['waist_cm'] : null,
            'dtx' => $isVisit && $filled($pal['dtx'] ?? null) ? (int) $pal['dtx'] : null,
            'complications' => $filled($pal['complications'] ?? null) ? trim($pal['complications']) : null,
            'spiritual' => $filled($pal['spiritual'] ?? null) ? trim($pal['spiritual']) : null,
            'expectations' => $filled($pal['expectations'] ?? null) ? trim($pal['expectations']) : null,
        ], fn ($v) => $v !== null && $v !== []);

        return $assessment ?: null;
    }

    /**
     * หน้าแก้ไขผลติดตามที่บันทึกแล้ว — ใช้ฟอร์มเดียวกับตอนบันทึก โดยเติมค่าเดิมให้ (ผ่าน old input ของ session)
     */
    public function editRecord(Request $request, FollowUpPlan $plan): View
    {
        $record = $this->editableRecord($plan);
        $plan->load(['referral.patient', 'referral.caseType']);

        // ถ้ากลับมาจาก validation ไม่ผ่าน ให้ใช้ค่าที่ผู้ใช้เพิ่งแก้ ไม่ทับด้วยค่าเดิมในฐานข้อมูล
        if (! $request->session()->hasOldInput()) {
            $request->session()->flashInput($this->formInputFromRecord($record));
        }

        return view('follow-up.record', ['plan' => $plan, 'record' => $record]);
    }

    /**
     * บันทึกการแก้ไขผลติดตาม: เก็บเพียงว่าแก้ครั้งที่เท่าไร เมื่อไร โดยใคร (เนื้อหาที่แก้อยู่ในช่องที่แก้เลย)
     * - ยังไม่ยืนยันการตัดสินใจ: ล้างผลวิเคราะห์ AI เดิมแล้วให้ AI วิเคราะห์ใหม่จากข้อมูลที่แก้ (ร่างให้พยาบาลยืนยันเหมือนเดิม)
     * - ยืนยันไปแล้ว (แอดมิน): ไม่เปลี่ยนการตัดสินใจ/นัดที่สร้างไปแล้วโดยอัตโนมัติ — ถ้าต้องเปลี่ยนให้ใช้ "แก้ไขการตัดสินใจ"
     */
    public function updateRecord(UpdateFollowUpRecordRequest $request, FollowUpPlan $plan): RedirectResponse
    {
        $record = $this->editableRecord($plan);
        $data = $request->validated();
        $isVisit = $data['method'] === 'home_visit';
        $wasConfirmed = $record->isConfirmed();

        $attributes = $this->recordAttributes($data, $plan, $isVisit, $record) + [
            'method' => $data['method'],
            'visited_at' => $data['visited_at'] ?? $record->visited_at,
            'pps_score' => $data['pps_score'] ?? null,
            'raw_notes' => $data['raw_notes'],
        ];

        // ข้อมูล ADL แบบ 4 ข้อรุ่นเก่า ฟอร์มใหม่กรอกไม่ได้ — ไม่ลบทิ้งตอนแก้ไขเรื่องอื่น
        if ($attributes['adl_scores'] === null && $record->adlMax() !== null && $record->adlMax() !== BarthelAdl::MAX_TOTAL) {
            unset($attributes['adl_scores']);
        }

        $newPhotos = [];
        foreach ($request->file('visit_photos', []) as $photo) {
            $newPhotos[] = $photo->store('follow-up-photos', 'local');
        }
        if ($newPhotos) {
            $attributes['photo_paths'] = array_merge($record->photo_paths ?? [], $newPhotos);
        }

        if (! $this->hasChanges($record, $attributes)) {
            return redirect()->route('follow-up-plans.review', $plan)->with('status', 'ไม่มีข้อมูลที่เปลี่ยน — ไม่ได้บันทึกอะไรเพิ่ม');
        }

        $log = $record->edit_log ?? [];
        $log[] = [
            'by_id' => Auth::id(),
            'by_name' => Auth::user()->name,
            'at' => now()->toDateTimeString(),
            'reason' => $data['edit_reason'] ?? null,
            'after_confirm' => $wasConfirmed,
        ];

        DB::transaction(function () use ($record, $attributes, $log, $wasConfirmed) {
            $payload = $attributes + ['edit_log' => $log, 'edited_at' => now()];
            if (! $wasConfirmed) {
                $payload['ai_analysis'] = null;
                $payload['ai_analysis_generated_at'] = null;
            }
            $record->update($payload);
            if (isset($payload['address_update'])) {
                $this->syncActualAddress($record->fresh());
            }
        });

        if (! $wasConfirmed && config('ai.auto_analyze')) {
            $recordId = $record->id;
            dispatch(fn () => app(FollowUpAnalysisRunner::class)->run(FollowUpRecord::find($recordId)))->afterResponse();
        }

        $message = 'แก้ไขผลติดตามเรียบร้อยแล้ว (แก้ไขครั้งที่ '.count($log).')';
        $message .= $wasConfirmed
            ? ' · การตัดสินใจที่ยืนยันไปแล้วและนัดที่สร้างไว้ไม่เปลี่ยนโดยอัตโนมัติ หากต้องเปลี่ยนให้ใช้ "แก้ไขการตัดสินใจ"'
            : ' · ระบบกำลังให้ AI วิเคราะห์ความเสี่ยงใหม่จากข้อมูลที่แก้';

        return redirect()->route('follow-up-plans.review', $plan)->with('status', $message);
    }

    private function editableRecord(FollowUpPlan $plan): FollowUpRecord
    {
        abort_unless($plan->record, 404);
        abort_unless($plan->referral->isVisibleTo(Auth::user()), 403, 'ไม่มีสิทธิ์เข้าถึงใบส่งต่อของหน่วยงานอื่น');
        abort_unless($plan->record->canBeEditedBy(Auth::user()), 403, 'แก้ไขผลติดตามนี้ไม่ได้ — ถ้าพยาบาลยืนยันการตัดสินใจแล้วต้องให้แอดมินแก้');

        return $plan->record;
    }

    /**
     * แปลงข้อมูลที่เก็บไว้กลับเป็นชื่อช่องของฟอร์มบันทึกผล เพื่อเติมค่าเดิมในหน้าแก้ไข
     *
     * @return array<string, mixed>
     */
    private function formInputFromRecord(FollowUpRecord $record): array
    {
        $vitals = $record->vital_signs ?? [];
        $input = [
            'method' => $record->method,
            'visited_at' => $record->visited_at?->format('Y-m-d H:i:s'),
            'pps_score' => $record->pps_score,
            'raw_notes' => $record->raw_notes,
            'general_appearance' => $record->general_appearance,
            'vs_bp' => $vitals['bp'] ?? null,
            'vs_pr' => $vitals['pr'] ?? null,
            'vs_rr' => $vitals['rr'] ?? null,
            'vs_temp' => $vitals['temp'] ?? null,
            'vs_spo2' => $vitals['spo2'] ?? null,
            'weight_kg' => $record->weight_kg,
            'height_cm' => $record->height_cm,
            'pal' => $record->palliative_assessment ?? [],
            'pp' => $record->postpartum_assessment ?? [],
        ];

        if (filled($record->self_care_note ?? null)) {
            $input += ['self_care' => 1, 'self_care_note' => $record->self_care_note];
        }

        if (filled($record->complication_note ?? null)) {
            $input += ['complication' => 1, 'complication_note' => $record->complication_note];
        }

        if (is_array($record->address_update)) {
            $input += [
                'addr_changed' => 1,
                'addr_address' => $record->address_update['address'] ?? null,
                'addr_sub_district' => $record->address_update['sub_district'] ?? null,
                'addr_district' => $record->address_update['district'] ?? null,
                'addr_province' => $record->address_update['province'] ?? null,
                'addr_note' => $record->address_update['note'] ?? null,
            ];
        }

        foreach (($record->tka_assessment ?? []) as $key => $value) {
            $input['tka_'.$key] = $value;
        }

        if ($record->adlMax() === BarthelAdl::MAX_TOTAL) {
            foreach (array_values($record->adl_scores) as $i => $score) {
                $input['adl'][$i + 1] = $score;
            }
        }

        return $input;
    }

    /**
     * ข้อมูลที่จะบันทึกต่างจากที่เก็บไว้หรือไม่ (ใช้ตัดสินว่ามีการแก้ไขจริง — ถ้าไม่เปลี่ยนอะไรก็ไม่นับเป็นการแก้ไข)
     */
    private function hasChanges(FollowUpRecord $record, array $attributes): bool
    {
        $tracked = ['method', 'visited_at', 'pps_score', 'raw_notes', 'general_appearance', 'vital_signs', 'weight_kg', 'height_cm', 'tka_assessment', 'adl_scores', 'palliative_assessment', 'postpartum_assessment', 'address_update', 'complication_note', 'self_care_note', 'photo_paths'];

        $norm = function ($value, string $key): ?string {
            if ($key === 'photo_paths') {
                return is_array($value) && $value ? (string) count($value) : null;
            }
            if ($key === 'address_update') {
                // เทียบเฉพาะที่อยู่/หมายเหตุ (ไม่เอาเวลา/ผู้บันทึก/สถานะเขต ซึ่งเปลี่ยนทุกครั้งที่บันทึก)
                $value = is_array($value) ? array_intersect_key($value, array_flip(['address', 'sub_district', 'district', 'province', 'note'])) : [];
            }
            if ($value instanceof \DateTimeInterface) {
                return $value->format('Y-m-d H:i');
            }
            if ($key === 'visited_at' && is_string($value) && trim($value) !== '') {
                return \Illuminate\Support\Carbon::parse($value)->format('Y-m-d H:i');
            }
            if (is_array($value)) {
                // เทียบเป็นข้อความทุกค่า (80 กับ "80" ถือว่าเท่ากัน) และไม่สนลำดับคีย์
                $flat = function (array $items) use (&$flat) {
                    foreach ($items as $k => $v) {
                        $items[$k] = is_array($v) ? $flat($v) : (is_numeric($v) ? (string) (float) $v : (string) $v);
                    }
                    if ($items !== [] && array_keys($items) !== range(0, count($items) - 1)) {
                        ksort($items);
                    }

                    return $items;
                };

                return $value === [] ? null : json_encode($flat($value), JSON_UNESCAPED_UNICODE);
            }
            if ($value === null || $value === '') {
                return null;
            }

            return is_numeric($value) ? (string) (float) $value : trim((string) $value);
        };

        foreach ($tracked as $key) {
            if (array_key_exists($key, $attributes) && $norm($record->getAttribute($key), $key) !== $norm($attributes[$key], $key)) {
                return true;
            }
        }

        return false;
    }
    public function review(FollowUpPlan $plan, VisitPlanService $visitPlanService, HealthFacilityFinder $facilityFinder): View
    {
        abort_unless($plan->referral->isVisibleTo(Auth::user()), 403, 'ไม่มีสิทธิ์เข้าถึงใบส่งต่อของหน่วยงานอื่น');

        $plan->load(['referral.patient', 'referral.caseType', 'referral.followUpPlans.record.performer', 'record.confirmer', 'record.performer']);

        abort_unless($plan->record, 404);

        // เคส TKA/UKA ที่ยังไม่มีนัดถัดไปตามเกณฑ์: บอกพยาบาลตั้งแต่ก่อนกดยืนยันว่าทำไม (ไม่เงียบ) — ไม่แสดงถ้ามีนัดรออยู่แล้วหรือยืนยันไปแล้ว
        $kneeNote = null;
        if ($plan->referral->isTkaUkaCase() && ! $plan->record->isConfirmed()) {
            [$upcoming, $note] = $visitPlanService->describeNextAfterDecision($plan->record);
            $kneeNote = $upcoming ? null : ltrim($note, ' —');
        }

        // สถานพยาบาลใกล้บ้านที่เสนอให้เลือกตอนตัดสินใจ "ส่งต่อ" (จับคู่จากที่อยู่จริง/ตามทะเบียนของผู้ป่วย) — ใช้ตอนตัดสินใจ และตอนแอดมินแก้การตัดสินใจ
        $facilitySuggestions = FollowUpRecord::referFacilitySupported() && (! $plan->record->isConfirmed() || Auth::user()->role === \App\Models\User::ROLE_ADMIN)
            ? $facilityFinder->suggestionsFor($plan->referral->patient)
            : null;

        return view('follow-up.review', compact('plan', 'kneeNote', 'facilitySuggestions'));
    }

    /**
     * ให้ AI วิเคราะห์ผลเยี่ยม — หน้าตัดสินใจเรียกแบบ JSON (เริ่มเองเมื่อยังไม่มีผล / ปุ่มวิเคราะห์ใหม่) ส่วนแบบฟอร์มธรรมดายังใช้ได้
     * ทำทีละ 1 เคสทั่วระบบ (ดู FollowUpAnalysisRunner) เคสอื่นที่มาพร้อมกันจะอยู่ในคิว
     */
    public function analyzeRecord(Request $request, FollowUpPlan $plan, FollowUpAnalysisRunner $runner): RedirectResponse|JsonResponse
    {
        abort_unless($plan->record, 404);
        abort_unless($plan->referral->isVisibleTo(Auth::user()), 403, 'ไม่มีสิทธิ์เข้าถึงใบส่งต่อของหน่วยงานอื่น');
        abort_if($plan->record->isConfirmed(), 403, 'ยืนยันการตัดสินใจของนัดนี้ไปแล้ว');

        $runner->run($plan->record, force: $request->boolean('force'));
        $status = $runner->status($plan->record);

        if ($request->expectsJson()) {
            return response()->json($status);
        }

        $redirect = redirect()->route('follow-up-plans.review', $plan);

        return match ($status['state']) {
            'error' => $redirect->with('error', $status['error'] ?? 'เรียกใช้ AI ไม่สำเร็จ กรุณาลองใหม่ หรือตัดสินใจด้วยตนเอง'),
            'running', 'queued' => $redirect->with('status', 'AI กำลังวิเคราะห์เคสอื่นอยู่ — หน้านี้จะแสดงผลอัตโนมัติเมื่อถึงคิวและวิเคราะห์เสร็จ'),
            default => $redirect,
        };
    }

    public function analysisStatus(FollowUpPlan $plan, FollowUpAnalysisRunner $runner): JsonResponse
    {
        abort_unless($plan->record, 404);
        abort_unless($plan->referral->isVisibleTo(Auth::user()), 403, 'ไม่มีสิทธิ์เข้าถึงใบส่งต่อของหน่วยงานอื่น');

        return response()->json($runner->status($plan->record));
    }

    /**
     * เลื่อน/เปลี่ยนวันนัดของนัดที่ยังไม่ได้ติดตาม — ทีมเยี่ยมบ้านเลือกวันเองได้ ไม่ต้องรอตามที่ระบบคำนวณ
     */
    public function reschedule(Request $request, FollowUpPlan $plan): RedirectResponse
    {
        abort_unless($plan->referral->isVisibleTo(Auth::user()), 403, 'ไม่มีสิทธิ์เข้าถึงใบส่งต่อของหน่วยงานอื่น');
        abort_unless($plan->status === FollowUpPlan::STATUS_SCHEDULED, 403, 'เปลี่ยนวันนัดได้เฉพาะนัดที่ยังไม่ได้ติดตาม');

        $data = $request->validate(
            ['due_date' => ['required', 'date', 'after_or_equal:today']],
            ['due_date.required' => 'กรุณาเลือกวันนัดใหม่ให้ครบ วัน เดือน ปี', 'due_date.after_or_equal' => 'วันนัดใหม่ต้องไม่ย้อนหลังก่อนวันนี้'],
            ['due_date' => 'วันนัดใหม่']
        );

        $plan->update(['due_date' => $data['due_date']]);

        return redirect()
            ->route('referrals.show', $plan->referral)
            ->with('status', 'เปลี่ยนวันนัดครั้งที่ '.$plan->plan_number.' เรียบร้อยแล้ว');
    }

    /**
     * แอดมินแก้การตัดสินใจที่ยืนยันแล้ว (1 ครั้ง ต้องมีเหตุผล) และปรับสถานะเคส/นัดที่เกี่ยวข้องให้สอดคล้อง
     * - ติดตามซ้ำ/ส่งต่อ → ปิดเคส: ยกเลิกนัดที่เหลือและปิดเคส
     * - ปิดเคส → ติดตามซ้ำ/ส่งต่อ: เปิดเคสกลับ และกำหนดนัดถัดไปตามวันที่แอดมินเลือก (ใช้นัดที่ถูกยกเลิกไว้ก่อนถ้ามี)
     * - ติดตามซ้ำ ↔ ส่งต่อ: ไม่เปลี่ยนนัด (ถ้าเลือกวันก็ย้ายนัดถัดไปตามวันนั้น)
     */
    public function amendDecision(AmendFollowUpDecisionRequest $request, FollowUpPlan $plan, VisitPlanService $visitPlanService): RedirectResponse
    {
        abort_unless($plan->record, 404);
        $record = $plan->record;
        abort_unless($record->canAmendDecision(), 403, 'แก้ไขการตัดสินใจนี้ไม่ได้ (ถูกแก้ไปแล้ว หรือมีผลติดตามครั้งถัดไปบันทึกแล้ว)');

        $referral = $plan->referral;
        $old = $record->nurse_decision;
        $new = $request->validated('nurse_decision');
        $date = $request->validated('next_follow_up_date');
        // "ปิดเคส" และ "ส่งต่อสถานพยาบาล" ต่างก็ยุติการติดตามของทีมเรา (ปิดเคส + ยกเลิกนัดที่เหลือ)
        $wasEnded = $record->endsFollowUp();
        $isEnded = $new === FollowUpRecord::DECISION_CLOSE || ($new === FollowUpRecord::DECISION_REFER && FollowUpRecord::referFacilitySupported());
        $endReason = $new === FollowUpRecord::DECISION_REFER ? Referral::CLOSE_REASON_REFERRED : $request->validated('close_reason');

        DB::transaction(function () use ($request, $record, $plan, $referral, $old, $new, $date, $visitPlanService, $wasEnded, $isEnded, $endReason) {
            $record->update([
                'nurse_decision' => $new,
                'decision_notes' => $request->validated('decision_notes'),
                'risk_flag' => (bool) $request->boolean('risk_flag'),
                'decision_previous' => $old,
                'decision_edited_by' => Auth::id(),
                'decision_edited_at' => now(),
                'decision_edit_reason' => $request->validated('edit_reason'),
            ] + $request->referFacilityPayload());
            $request->rememberReferFacilityPhone();

            $wasClosed = $wasEnded;
            $isClosed = $isEnded;

            if (! $wasClosed && $isClosed) {
                $visitPlanService->cancelRemainingPlans($referral);
                $referral->update(['status' => Referral::STATUS_CLOSED, 'closed_at' => now()] + (Referral::closeReasonSupported() ? ['close_reason' => $endReason] : []));
                $record->update(['next_follow_up_plan_id' => null]);

                return;
            }

            if ($wasClosed && ! $isClosed) {
                $referral->update(['status' => Referral::STATUS_IN_PROGRESS, 'closed_at' => null] + (Referral::closeReasonSupported() ? ['close_reason' => null] : []));

                $cancelled = $referral->followUpPlans()
                    ->where('plan_number', '>', $plan->plan_number)
                    ->where('status', FollowUpPlan::STATUS_CANCELLED)
                    ->orderBy('plan_number')
                    ->first();

                if ($cancelled) {
                    $cancelled->update(['status' => FollowUpPlan::STATUS_SCHEDULED, 'due_date' => $date]);
                    $nextPlan = $cancelled;
                } else {
                    $nextPlan = $visitPlanService->generateNextPlan($record, $date);
                }

                if ($nextPlan) {
                    $record->update(['next_follow_up_plan_id' => $nextPlan->id]);
                }

                return;
            }

            if ($wasClosed && $isClosed && Referral::closeReasonSupported()) {
                $referral->update(['close_reason' => $endReason]);
            }

            if (! $isClosed && $date) {
                $nextPlan = $visitPlanService->generateNextPlan($record, $date);
                if ($nextPlan) {
                    $record->update(['next_follow_up_plan_id' => $nextPlan->id]);
                }
            }
        });

        return redirect()
            ->route('follow-up-plans.review', $plan)
            ->with('status', 'บันทึกการแก้ไขการตัดสินใจเรียบร้อยแล้ว');
    }

    /**
     * ลบ (ยกเลิก) บันทึกผลติดตามที่บันทึกผิด/ซ้ำ — soft delete เก็บประวัติไว้ แล้วคืนนัดนั้นกลับเป็น "รอถึงกำหนด" เพื่อบันทึกใหม่ได้
     * ทีมเยี่ยมบ้านลบได้เฉพาะที่ยังไม่ผ่านการยืนยันการตัดสินใจ แอดมินลบได้ทุกรายการ (ดู FollowUpRecord::canBeVoidedBy)
     */
    public function voidRecord(VoidFollowUpRecordRequest $request, FollowUpPlan $plan): RedirectResponse
    {
        abort_unless($plan->record, 404);
        abort_unless($plan->referral->isVisibleTo(Auth::user()), 403, 'ไม่มีสิทธิ์เข้าถึงใบส่งต่อของหน่วยงานอื่น');

        $record = $plan->record;
        abort_unless($record->canBeVoidedBy(Auth::user()), 403, 'ลบบันทึกผลนี้ไม่ได้ — ถ้าผ่านการยืนยันการตัดสินใจแล้วต้องให้แอดมินลบ และต้องลบจากครั้งหลังสุดย้อนกลับมาก่อน');

        $referral = $plan->referral;

        DB::transaction(function () use ($request, $record, $plan, $referral) {
            // นัดครั้งถัดๆ ไปที่ระบบสร้างขึ้นหลังจากบันทึกนี้ (ทั้งจากการตัดสินใจ และจากเกณฑ์ TKA/UKA ที่สร้างให้ตอนบันทึกผล)
            // และยังไม่มีผลเยี่ยม → ยกเลิก ไม่ให้เหลือนัดค้างจากบันทึกที่ลบไปแล้ว
            // (นัดที่สร้างไว้ล่วงหน้าก่อนบันทึก เช่น fixed_count จะไม่ถูกแตะ — เทียบจากเวลาที่สร้างนัด)
            $referral->followUpPlans()
                ->where('plan_number', '>', $plan->plan_number)
                ->where('status', FollowUpPlan::STATUS_SCHEDULED)
                ->where('created_at', '>=', $record->created_at)
                ->whereDoesntHave('record')
                ->update(['status' => FollowUpPlan::STATUS_CANCELLED]);

            // เคสที่ถูกปิดจากการตัดสินใจของบันทึกนี้ → คืนนัดที่ถูกยกเลิกไปตอนปิดเคส
            if ($record->endsFollowUp()) {
                $referral->followUpPlans()
                    ->where('plan_number', '>', $plan->plan_number)
                    ->where('status', FollowUpPlan::STATUS_CANCELLED)
                    ->update(['status' => FollowUpPlan::STATUS_SCHEDULED]);
            }

            $record->update([
                'deleted_by' => Auth::id(),
                'deletion_reason' => $request->validated('deletion_reason'),
            ]);
            $record->delete();

            $plan->update(['status' => FollowUpPlan::STATUS_SCHEDULED]);

            $hasRecords = FollowUpRecord::whereIn('follow_up_plan_id', $referral->followUpPlans()->pluck('id'))->exists();
            $referral->update([
                'status' => $hasRecords ? Referral::STATUS_IN_PROGRESS : Referral::STATUS_PLAN_CONFIRMED,
                'closed_at' => null,
            ] + (Referral::closeReasonSupported() ? ['close_reason' => null] : []));
        });

        return redirect()
            ->route('referrals.show', $referral)
            ->with('status', 'ลบบันทึกผลครั้งที่ '.$plan->plan_number.' แล้ว นัดครั้งนี้กลับเป็น "รอถึงกำหนด" — บันทึกผลใหม่ได้');
    }

    /**
     * ยกเลิกนัดที่ยังไม่ได้ติดตามและไม่ต้องการแล้ว (เช่น นัดซ้ำ/นัดที่เหลือค้าง) — เก็บแถวไว้ แสดงเป็น "ยกเลิกแล้ว"
     */
    public function cancelPlan(FollowUpPlan $plan): RedirectResponse
    {
        abort_unless($plan->referral->isVisibleTo(Auth::user()), 403, 'ไม่มีสิทธิ์เข้าถึงใบส่งต่อของหน่วยงานอื่น');
        abort_unless($plan->status === FollowUpPlan::STATUS_SCHEDULED && ! $plan->record()->exists(), 403, 'ยกเลิกได้เฉพาะนัดที่ยังไม่ได้ติดตาม');

        $plan->update(['status' => FollowUpPlan::STATUS_CANCELLED]);

        return redirect()
            ->route('referrals.show', $plan->referral)
            ->with('status', 'ยกเลิกนัดครั้งที่ '.$plan->plan_number.' เรียบร้อยแล้ว');
    }

    public function confirmDecision(ConfirmFollowUpDecisionRequest $request, FollowUpPlan $plan, VisitPlanService $visitPlanService): RedirectResponse
    {
        abort_unless($plan->record, 404);
        abort_if($plan->record->isConfirmed(), 403, 'ยืนยันการตัดสินใจของนัดนี้ไปแล้ว — หากต้องแก้ไขให้ติดต่อแอดมิน');
        abort_unless($plan->referral->isVisibleTo(Auth::user()), 403, 'ไม่มีสิทธิ์เข้าถึงใบส่งต่อของหน่วยงานอื่น');

        $record = $plan->record;
        $decision = $request->validated('nurse_decision');
        $nextNote = '';

        DB::transaction(function () use ($request, $record, $decision, $plan, $visitPlanService, &$nextNote) {
            $record->update([
                'nurse_decision' => $decision,
                'decision_notes' => $request->validated('decision_notes'),
                'risk_flag' => (bool) $request->boolean('risk_flag'),
                'confirmed_by' => Auth::id(),
                'confirmed_at' => now(),
            ] + $request->referFacilityPayload());
            $request->rememberReferFacilityPhone();

            $referral = $plan->referral;
            $referredToFacility = $decision === FollowUpRecord::DECISION_REFER && FollowUpRecord::referFacilitySupported();

            if ($decision === FollowUpRecord::DECISION_CLOSE || $referredToFacility) {
                // ปิดเคส หรือ ส่งต่อสถานพยาบาล (รพ.สต./รพ. ลงไปดูแลต่อ) → ทีมเราหยุดนัดและปิดเคส
                $visitPlanService->cancelRemainingPlans($referral);
                $referral->update([
                    'status' => Referral::STATUS_CLOSED,
                    'closed_at' => now(),
                ] + (Referral::closeReasonSupported() ? ['close_reason' => $referredToFacility ? Referral::CLOSE_REASON_REFERRED : $request->validated('close_reason')] : []));

                if ($referredToFacility) {
                    $nextNote = ' — ส่งต่อให้ '.$record->fresh()->referFacilityLabel().' แล้ว ปิดเคสและยกเลิกนัดที่เหลือของทีม';
                }
            } else {
                $visitPlanService->generateNextPlan($record, $request->validated('next_follow_up_date'));

                // นัดถัดไปที่รออยู่จริง (รวมนัดที่ระบบสร้างไว้แล้วตอนบันทึกผล เช่น TKA/UKA และ fixed_count) + ข้อความบอกพยาบาลว่านัดคืออะไร/ทำไมไม่มี
                [$upcoming, $nextNote] = $visitPlanService->describeNextAfterDecision($record->fresh());

                if ($upcoming) {
                    $record->update(['next_follow_up_plan_id' => $upcoming->id]);
                }

                if ($referral->status !== Referral::STATUS_IN_PROGRESS) {
                    $referral->update(['status' => Referral::STATUS_IN_PROGRESS]);
                }
            }
        });

        // "ยืนยันและไปเคสถัดไป" — ไปผลเยี่ยมที่รอยืนยันถัดไปเลย (เก่าสุดก่อน เหมือนลำดับในหน้ารายการ) ไม่ต้องย้อนไปเมนูทุกครั้ง
        if ($request->boolean('go_next')) {
            $next = FollowUpRecord::awaitingDecision()
                ->whereHas('plan.referral', fn ($q) => $q->visibleTo(Auth::user()))
                ->with('plan')
                ->orderBy('visited_at')
                ->first();

            if ($next) {
                $remaining = FollowUpRecord::awaitingDecision()->whereHas('plan.referral', fn ($q) => $q->visibleTo(Auth::user()))->count();

                return redirect()
                    ->route('follow-up-plans.review', $next->plan)
                    ->with('status', 'ยืนยันการตัดสินใจแล้ว'.$nextNote.' — เคสถัดไป (ยังรอยืนยันอีก '.$remaining.' เคส)');
            }

            return redirect()
                ->route('care-plan.pending', ['tab' => 'after'])
                ->with('status', 'ยืนยันการตัดสินใจแล้ว'.$nextNote.' — ไม่มีผลเยี่ยมที่รอยืนยันแล้ว');
        }

        return redirect()
            ->route('referrals.show', $plan->referral)
            ->with('status', 'ยืนยันการตัดสินใจเรียบร้อยแล้ว'.$nextNote);
    }
}
