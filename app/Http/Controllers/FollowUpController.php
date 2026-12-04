<?php

namespace App\Http\Controllers;

use App\Http\Requests\AmendFollowUpDecisionRequest;
use App\Http\Requests\ConfirmFollowUpDecisionRequest;
use App\Http\Requests\StoreFollowUpRecordRequest;
use App\Http\Requests\UpdateFollowUpRecordRequest;
use App\Http\Requests\VoidFollowUpRecordRequest;
use App\Models\FollowUpPlan;
use App\Models\FollowUpRecord;
use App\Models\Referral;
use App\Services\FollowUpAnalysisRunner;
use App\Services\VisitPlanService;
use App\Support\BarthelAdl;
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

        $user = Auth::user();
        $notCancelled = fn ($query) => $query
            ->where('status', '!=', FollowUpPlan::STATUS_CANCELLED)
            ->whereHas('referral', fn ($referral) => $referral->visibleTo($user));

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

        $query = FollowUpPlan::with(['referral.patient', 'referral.caseType'])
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

        return view('follow-up.index', compact('plans', 'counts', 'status', 'year', 'month', 'availableYears'));
    }

    public function createRecord(FollowUpPlan $plan): View
    {
        abort_if($plan->record()->exists(), 403, 'บันทึกผลติดตามครั้งนี้ไปแล้ว');
        abort_unless($plan->referral->isVisibleTo(Auth::user()), 403, 'ไม่มีสิทธิ์เข้าถึงใบส่งต่อของหน่วยงานอื่น');

        $plan->load(['referral.patient', 'referral.caseType']);

        return view('follow-up.record', compact('plan'));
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

            // เคส TKA/UKA: กำหนดนัดครั้งถัดไปตามเกณฑ์ให้ทันที (วันนัดนับจากวันผ่าตัด — ถ้าไม่มีวันผ่าตัดนับจากวันเยี่ยมครั้งที่ 1)
            $milestonePlan = $visitPlanService->scheduleMilestoneFollowUp($record);
        });

        // ให้ AI วิเคราะห์เบื้องหลังต่อทันทีหลังส่งหน้าตอบกลับ — พยาบาลไม่ต้องกดและไม่ต้องรอ ผลเป็นเพียงร่างให้พยาบาลยืนยัน
        // (ถ้าเซิร์ฟเวอร์ไม่รองรับการทำงานหลังตอบ หน้าตัดสินใจจะเริ่มให้เองเมื่อเปิด — ดู review.blade.php)
        if ($recordId && config('ai.auto_analyze')) {
            dispatch(fn () => app(FollowUpAnalysisRunner::class)->run(FollowUpRecord::find($recordId)))->afterResponse();
        }

        $message = 'บันทึกผลติดตามเรียบร้อยแล้ว — ระบบกำลังให้ AI วิเคราะห์ความเสี่ยงให้อัตโนมัติ ตรวจสอบและยืนยันการตัดสินใจได้ในหน้านี้';
        if ($milestonePlan) {
            $message .= ' — ระบบกำหนดนัดครั้งที่ '.$milestonePlan->plan_number.' วันที่ '.\App\Support\ThaiDate::date($milestonePlan->due_date).' ตามเกณฑ์ให้แล้ว';
        }

        return redirect()
            ->route('follow-up-plans.review', $plan)
            ->with('status', $message);
    }

    /**
     * แปลงข้อมูลจากฟอร์มบันทึกผล (ใช้ร่วมกันทั้งบันทึกใหม่และแก้ไข) เป็นค่าที่เก็บในตาราง follow_up_records
     * — ส่วนตรวจร่างกาย (สัญญาณชีพ น้ำหนัก ส่วนสูง ลักษณะทั่วไป) เก็บเฉพาะเมื่อลงพื้นที่เยี่ยมจริง
     *
     * @return array<string, mixed>
     */
    private function recordAttributes(array $data, FollowUpPlan $plan, bool $isVisit): array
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

        return $attributes;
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
     * บันทึกการแก้ไขผลติดตาม: เก็บประวัติ (ใคร/เมื่อไร/แก้อะไรจากอะไรเป็นอะไร/เหตุผล)
     * - ยังไม่ยืนยันการตัดสินใจ: ล้างผลวิเคราะห์ AI เดิมแล้วให้ AI วิเคราะห์ใหม่จากข้อมูลที่แก้ (ร่างให้พยาบาลยืนยันเหมือนเดิม)
     * - ยืนยันไปแล้ว (แอดมิน): ไม่เปลี่ยนการตัดสินใจ/นัดที่สร้างไปแล้วโดยอัตโนมัติ — ถ้าต้องเปลี่ยนให้ใช้ "แก้ไขการตัดสินใจ"
     */
    public function updateRecord(UpdateFollowUpRecordRequest $request, FollowUpPlan $plan): RedirectResponse
    {
        $record = $this->editableRecord($plan);
        $data = $request->validated();
        $isVisit = $data['method'] === 'home_visit';
        $wasConfirmed = $record->isConfirmed();

        $attributes = $this->recordAttributes($data, $plan, $isVisit) + [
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

        $changes = $this->describeChanges($record, $attributes);

        if ($changes === []) {
            return redirect()->route('follow-up-plans.review', $plan)->with('status', 'ไม่มีข้อมูลที่เปลี่ยน — ไม่ได้บันทึกอะไรเพิ่ม');
        }

        $log = $record->edit_log ?? [];
        $log[] = [
            'by_id' => Auth::id(),
            'by_name' => Auth::user()->name,
            'at' => now()->toDateTimeString(),
            'reason' => $data['edit_reason'] ?? null,
            'after_confirm' => $wasConfirmed,
            'changes' => $changes,
        ];

        DB::transaction(function () use ($record, $attributes, $log, $wasConfirmed) {
            $payload = $attributes + ['edit_log' => $log, 'edited_at' => now()];
            if (! $wasConfirmed) {
                $payload['ai_analysis'] = null;
                $payload['ai_analysis_generated_at'] = null;
            }
            $record->update($payload);
        });

        if (! $wasConfirmed && config('ai.auto_analyze')) {
            $recordId = $record->id;
            dispatch(fn () => app(FollowUpAnalysisRunner::class)->run(FollowUpRecord::find($recordId)))->afterResponse();
        }

        $message = 'แก้ไขผลติดตามเรียบร้อยแล้ว ('.count($changes).' รายการ) — บันทึกประวัติการแก้ไขไว้ในหน้านี้';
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
        ];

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
     * แยกค่าที่เป็นกลุ่ม (สัญญาณชีพ/ผลประเมินเข่า/ADL/Palliative) เป็นส่วนย่อยที่อ่านง่าย [ชื่อส่วน => ข้อความ]
     * ใช้เทียบทีละส่วนในประวัติการแก้ไข เพื่อแสดงเฉพาะส่วนที่เปลี่ยนจริง ไม่แสดง JSON ดิบ
     *
     * @return array<string, string>
     */
    private function readableParts(mixed $value, string $key): array
    {
        if (! is_array($value) || $value === []) {
            return [];
        }

        $parts = [];

        if ($key === 'vital_signs') {
            foreach (['bp' => 'BP', 'pr' => 'PR', 'rr' => 'RR', 'temp' => 'Temp', 'spo2' => 'SpO2'] as $k => $label) {
                if (isset($value[$k]) && $value[$k] !== '') {
                    $parts[$label] = (string) $value[$k];
                }
            }
        } elseif ($key === 'tka_assessment') {
            foreach ((new FollowUpRecord(['tka_assessment' => $value]))->tkaSummary() as [$label, $text]) {
                $parts[$label] = $text;
            }
        } elseif ($key === 'adl_scores') {
            $max = count($value) === BarthelAdl::ITEM_COUNT ? BarthelAdl::MAX_TOTAL : count($value) * 2;
            $parts['คะแนนรวม'] = array_sum($value).' / '.$max;
        } elseif ($key === 'palliative_assessment') {
            if (isset($value['qol'])) {
                $parts['คุณภาพชีวิต'] = (string) $value['qol'];
            }
            foreach (\App\Support\PalliativeAssessment::ESAS as $k => $label) {
                if (isset($value['esas'][$k])) {
                    $parts['ESAS '.$label] = (string) $value['esas'][$k];
                }
            }
            foreach (\App\Support\PalliativeAssessment::DEPRESSION_QUESTIONS as $k => $text) {
                if (isset($value['dep'][$k])) {
                    $parts['ซึมเศร้า 2Q ข้อ '.substr($k, 1)] = $value['dep'][$k] ? 'มี' : 'ไม่มี';
                }
            }
            foreach (\App\Support\PalliativeAssessment::INHOMESSS as $k => [$letter, $title, $max]) {
                if (isset($value['inh'][$k])) {
                    $parts['INHOMESSS '.$title] = $value['inh'][$k].'/'.$max;
                }
            }
            foreach (['waist_cm' => 'รอบเอว', 'dtx' => 'DTX', 'complications' => 'โรคแทรกซ้อน', 'spiritual' => 'Spiritual', 'expectations' => 'ความคาดหวังผู้ป่วย/ญาติ'] as $k => $label) {
                if (isset($value[$k]) && $value[$k] !== '') {
                    $parts[$label] = (string) $value[$k];
                }
            }
        }

        return $parts;
    }
    /**
     * เทียบค่าเดิมกับค่าที่จะบันทึก เก็บเฉพาะช่องที่เปลี่ยนจริง
     *
     * @return array<int, array{label: string, from: ?string, to: ?string}>
     */
    private function describeChanges(FollowUpRecord $record, array $attributes): array
    {
        $labels = [
            'method' => 'วิธีติดตาม', 'visited_at' => 'วันเวลาที่เยี่ยม/โทร', 'pps_score' => 'PPS Score', 'raw_notes' => 'อาการ/ปัญหาที่พบ',
            'general_appearance' => 'ลักษณะทั่วไป', 'vital_signs' => 'สัญญาณชีพ', 'weight_kg' => 'น้ำหนัก (กก.)', 'height_cm' => 'ส่วนสูง (ซม.)',
            'tka_assessment' => 'ประเมินหลังผ่าตัดเข่า', 'adl_scores' => 'ADL', 'palliative_assessment' => 'ประเมิน Palliative Care',
            'photo_paths' => 'ภาพประกอบ',
        ];

        $norm = function ($value, string $key): ?string {
            if ($key === 'photo_paths') {
                return is_array($value) && $value ? count($value).' ภาพ' : null;
            }
            if ($value instanceof \DateTimeInterface) {
                return $value->format('Y-m-d H:i');
            }
            if ($key === 'visited_at' && is_string($value) && trim($value) !== '') {
                return \Illuminate\Support\Carbon::parse($value)->format('Y-m-d H:i');
            }
            if ($key === 'method') {
                return $value === 'home_visit' ? 'เยี่ยมบ้าน' : ($value === 'phone_call' ? 'โทรติดตาม' : null);
            }
            if (is_array($value)) {
                // เทียบเป็นข้อความทุกค่า (80 กับ "80" ถือว่าเท่ากัน) และไม่สนลำดับคีย์
                $flat = function (array $items) use (&$flat) {
                    foreach ($items as $k => $v) {
                        $items[$k] = is_array($v) ? $flat($v) : (is_numeric($v) ? (string) (float) $v : (string) $v);
                    }
                    if (array_keys($items) !== range(0, count($items) - 1)) {
                        ksort($items);
                    }

                    return $items;
                };

                return $value === [] ? null : mb_strimwidth(json_encode($flat($value), JSON_UNESCAPED_UNICODE), 0, 300, '…');
            }
            if ($value === null || $value === '') {
                return null;
            }
            if (is_numeric($value)) {
                return (string) (float) $value;
            }

            return trim((string) $value);
        };

        $changes = [];
        foreach ($labels as $key => $label) {
            if (! array_key_exists($key, $attributes)) {
                continue;
            }
            $from = $norm($record->getAttribute($key), $key);
            $to = $norm($attributes[$key], $key);
            if ($from === $to) {
                continue;
            }

            // ค่าที่เป็นกลุ่ม: เทียบทีละส่วน แสดงเฉพาะส่วนที่เปลี่ยน (เช่น "ประเมินหลังผ่าตัดเข่า › Pain score: 3 / 10 → 5 / 10")
            $oldParts = $this->readableParts($record->getAttribute($key), $key);
            $newParts = $this->readableParts($attributes[$key], $key);
            if ($oldParts !== [] || $newParts !== []) {
                $added = false;
                foreach (array_unique(array_merge(array_keys($oldParts), array_keys($newParts))) as $part) {
                    if (($oldParts[$part] ?? null) !== ($newParts[$part] ?? null)) {
                        $changes[] = ['label' => $label.' › '.$part, 'from' => $oldParts[$part] ?? null, 'to' => $newParts[$part] ?? null];
                        $added = true;
                    }
                }
                if ($added) {
                    continue;
                }
            }

            $changes[] = ['label' => $label, 'from' => $from, 'to' => $to];
        }

        return $changes;
    }
    public function review(FollowUpPlan $plan, VisitPlanService $visitPlanService): View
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

        return view('follow-up.review', compact('plan', 'kneeNote'));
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

        DB::transaction(function () use ($request, $record, $plan, $referral, $old, $new, $date, $visitPlanService) {
            $record->update([
                'nurse_decision' => $new,
                'decision_notes' => $request->validated('decision_notes'),
                'risk_flag' => (bool) $request->boolean('risk_flag'),
                'decision_previous' => $old,
                'decision_edited_by' => Auth::id(),
                'decision_edited_at' => now(),
                'decision_edit_reason' => $request->validated('edit_reason'),
            ]);

            $wasClosed = $old === FollowUpRecord::DECISION_CLOSE;
            $isClosed = $new === FollowUpRecord::DECISION_CLOSE;

            if (! $wasClosed && $isClosed) {
                $visitPlanService->cancelRemainingPlans($referral);
                $referral->update(['status' => Referral::STATUS_CLOSED, 'closed_at' => now()]);
                $record->update(['next_follow_up_plan_id' => null]);

                return;
            }

            if ($wasClosed && ! $isClosed) {
                $referral->update(['status' => Referral::STATUS_IN_PROGRESS, 'closed_at' => null]);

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
            if ($record->nurse_decision === FollowUpRecord::DECISION_CLOSE) {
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
            ]);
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
            ]);

            $referral = $plan->referral;

            if ($decision === FollowUpRecord::DECISION_CLOSE) {
                $visitPlanService->cancelRemainingPlans($referral);
                $referral->update([
                    'status' => Referral::STATUS_CLOSED,
                    'closed_at' => now(),
                ]);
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
