<?php

namespace App\Services;

use App\Models\FollowUpPlan;
use App\Models\FollowUpRecord;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\VisitRule;
use Illuminate\Support\Carbon;

class VisitPlanService
{
    /**
     * สร้างแผนติดตาม (follow_up_plans) ชุดแรกให้ referral ตามเกณฑ์ (visit_rules) ของประเภทเคสที่ยืนยันแล้ว
     *
     * - fixed_count (เช่น หลังคลอด 3 ครั้ง): สร้างครบทุกครั้งล่วงหน้า ห่างกันตาม fixed_interval_days
     * - score_based (เช่น Palliative ตาม PPS Score): สร้างให้เฉพาะครั้งที่ 1 เท่านั้น เพราะความถี่ครั้งถัดไป
     *   ขึ้นกับผล PPS Score ที่จะประเมินใหม่ทุกครั้งที่ไปเยี่ยม (ดู Task การบันทึกผลติดตาม)
     * - milestone_based (เช่น กระดูกและข้อ TKA/UKA): สร้างให้เฉพาะครั้งที่ 1 เท่านั้นเช่นกัน เพราะครั้งถัดไป
     *   อิงจาก milestone คงที่ที่นับจากวันเยี่ยมครั้งที่ 1 จริง (ดู generateNextPlan) — เกณฑ์นี้ผูกกับ
     *   ประเภทเคสทั้งหมด แต่ใช้จริงเฉพาะ referral ที่เป็นเคส TKA/UKA จริง (Referral::isTkaUkaCase())
     *   ถ้าไม่ใช่ ให้ตกไปใช้กติกาสำรอง (ไม่มีเกณฑ์) เหมือนกระดูกและข้อเคสอื่นๆ
     *
     * ไม่ทำอะไรถ้า referral ยังไม่มีประเภทเคส หรือประเภทเคสยังไม่มีเกณฑ์ที่ใช้งานอยู่ หรือมีแผนอยู่แล้ว
     *
     * @return array<int, FollowUpPlan>
     */
    public function generateInitialPlans(Referral $referral, ?int $initialPpsScore = null): array
    {
        if ($referral->followUpPlans()->exists()) {
            return [];
        }

        $rule = $this->resolveEffectiveRule($referral);

        $method = $referral->zone === Patient::ZONE_IN_AREA
            ? FollowUpPlan::METHOD_HOME_VISIT
            : FollowUpPlan::METHOD_PHONE_CALL;

        if (! $rule) {
            // ไม่มีเกณฑ์ (visit_rules) กำหนดไว้สำหรับประเภทเคสนี้ — สร้างเยี่ยมครั้งแรกเสมอ (เพดานตามความรุนแรง
            // ด้านล่าง) ส่วนจะมีครั้งถัดไปหรือไม่ขึ้นกับกลุ่มความรุนแรง (ดู generateNextPlan)
            return [$this->createPlan($referral, 1, $method, $this->firstVisitDueDate($referral, 30))];
        }

        if ($rule->rule_type === VisitRule::TYPE_FIXED_COUNT) {
            return $this->generateFixedCountPlans($referral, $rule, $method);
        }

        if ($rule->rule_type === VisitRule::TYPE_MILESTONE_BASED) {
            // ตรงกับข้อความในหน้าบันทึกผลเยี่ยม (record.blade.php): "ติดตามอาการภายใน 14 วันหลังจำหน่าย"
            return [$this->createPlan($referral, 1, $method, $this->firstVisitDueDate($referral, 14))];
        }

        return [$this->generateScoreBasedFirstPlan($referral, $rule, $method, $initialPpsScore)];
    }

    /**
     * หาเกณฑ์ (visit_rules) ที่ "ใช้จริง" กับ referral นี้ — milestone_based ผูกกับประเภทเคสทั้งหมด แต่ใช้
     * จริงเฉพาะเคสที่เป็น TKA/UKA จริงเท่านั้น (ตรวจจากข้อความอิสระ surgery_history) ถ้าไม่ใช่ ถือว่า
     * "ไม่มีเกณฑ์" เหมือน referral ที่ประเภทเคสไม่มี VisitRule เลย เพื่อไม่ให้เคสกระดูกและข้ออื่นๆ ที่ไม่ใช่
     * TKA/UKA ได้ตารางเยี่ยม 4 ครั้งไปโดยไม่ตั้งใจ (และไม่ให้เสียกติกาสำรองกลุ่มสีแดงรายเดือนไปด้วย)
     */
    protected function resolveEffectiveRule(Referral $referral): ?VisitRule
    {
        $rule = $referral->caseType?->activeVisitRule();
        $isKnee = $referral->isTkaUkaCase();

        if ($rule && $rule->rule_type === VisitRule::TYPE_MILESTONE_BASED && ! $isKnee) {
            return null;
        }

        // เคส TKA/UKA ที่ส่งมาภายใต้ประเภทเคสอื่น (เช่น ศัลยกรรม) ที่ไม่มีเกณฑ์ milestone ของตัวเอง — ใช้เกณฑ์ TKA/UKA ที่เปิดใช้งานอยู่
        // ของประเภทเคสใดก็ได้ (TKA ไม่ใช่ประเภทเคสแยก ตรวจจับจากข้อความการผ่าตัด/การวินิจฉัย)
        if ($isKnee && (! $rule || $rule->rule_type !== VisitRule::TYPE_MILESTONE_BASED)) {
            return $this->kneeMilestoneRule() ?? $rule;
        }

        return $rule;
    }

    /** เกณฑ์ milestone (TKA/UKA) ที่เปิดใช้งานอยู่ ของประเภทเคสใดก็ได้ — ใช้เมื่อเคสเข่าอยู่ภายใต้ประเภทเคสที่ไม่มีเกณฑ์นี้ */
    public function kneeMilestoneRule(): ?VisitRule
    {
        return VisitRule::where('is_active', true)->where('rule_type', VisitRule::TYPE_MILESTONE_BASED)->latest()->first();
    }

    /**
     * อธิบายผลหลังพยาบาลเลือก "ติดตามซ้ำ/ส่งต่อ": นัดถัดไปคืออะไร หรือทำไมถึงไม่มี — ให้พยาบาลเห็นทันทีแทนที่จะเงียบ
     * คืน [นัดถัดไปที่รออยู่ (หรือ null), ข้อความภาษาไทย]
     *
     * @return array{0: ?FollowUpPlan, 1: string}
     */
    public function describeNextAfterDecision(FollowUpRecord $record): array
    {
        $plan = $record->plan;
        $referral = $plan->referral;

        $next = $referral->followUpPlans()
            ->where('plan_number', '>', $plan->plan_number)
            ->where('status', FollowUpPlan::STATUS_SCHEDULED)
            ->orderBy('plan_number')
            ->first();

        if ($next) {
            $label = $next->method === FollowUpPlan::METHOD_HOME_VISIT ? 'เยี่ยมบ้าน' : 'โทรติดตาม';
            $rule = $this->resolveEffectiveRule($referral);
            $milestone = ($rule && $rule->rule_type === VisitRule::TYPE_MILESTONE_BASED)
                ? collect($rule->milestones ?? [])->firstWhere('visit_number', $next->plan_number)
                : null;

            return [$next, ' — นัดถัดไป: ครั้งที่ '.$next->plan_number.' ('.$label.') วันที่ '.\App\Support\ThaiDate::date($next->due_date)
                .($milestone && ! empty($milestone['label']) ? ' ตามเกณฑ์ "'.$milestone['label'].'"' : '')];
        }

        if ($referral->isTkaUkaCase()) {
            $rule = $this->resolveEffectiveRule($referral);

            if (! $rule || $rule->rule_type !== VisitRule::TYPE_MILESTONE_BASED) {
                return [null, ' — ยังไม่มีนัดถัดไป: ระบบไม่พบเกณฑ์ติดตาม TKA/UKA ที่เปิดใช้งานอยู่ (ตรวจที่เมนู "ประเภทเคส" > กระดูกและข้อ ว่ามีเกณฑ์ milestone) หรือกำหนดวันนัดเองที่หน้าใบส่งต่อ'];
            }

            $offset = $rule->dueDateOffsetForVisit($plan->plan_number + 1);
            if ($offset !== null) {
                return [null, ' — ยังไม่มีนัดถัดไป: ตามเกณฑ์ TKA/UKA ครั้งที่ '.($plan->plan_number + 1).' ควรนัดหลัง'.($referral->surgery_date ? 'วันผ่าตัด' : 'เยี่ยมครั้งแรก').' '.$offset.' วัน แต่ระบบยังไม่ได้สร้างนัดนี้ (ระบบจะสร้างให้เมื่อยืนยันการตัดสินใจ หรือกดปุ่ม "สร้างนัดตามเกณฑ์ TKA/UKA" ที่หน้าใบส่งต่อ)'];
            }

            return [null, ' — ไม่มีนัดถัดไปอัตโนมัติ: เคสนี้เยี่ยมครบทุกครั้งตามเกณฑ์ TKA/UKA แล้ว (ครั้งสุดท้ายตามเกณฑ์) ถ้ายังต้องติดตามต่อ ให้กำหนดวันนัดเองที่หน้าใบส่งต่อ หรือปิดเคส'];
        }

        return [null, ' — ยังไม่มีนัดถัดไป: ประเภทเคสนี้ไม่มีเกณฑ์ติดตามต่อ กำหนดวันนัดเองที่หน้าใบส่งต่อได้'];
    }

    /**
     * @return array<int, FollowUpPlan>
     */
    protected function generateFixedCountPlans(Referral $referral, VisitRule $rule, string $method): array
    {
        $count = $rule->fixed_visit_count ?? 1;
        $intervalDays = $rule->fixed_interval_days ?? 7;
        $plans = [];

        for ($i = 1; $i <= $count; $i++) {
            $dueDate = $i === 1
                ? $this->firstVisitDueDate($referral, $intervalDays)
                : Carbon::now()->addDays($intervalDays * $i)->toDateString();

            $plans[] = $this->createPlan($referral, $i, $method, $dueDate);
        }

        return $plans;
    }

    protected function generateScoreBasedFirstPlan(Referral $referral, VisitRule $rule, string $method, ?int $initialPpsScore): FollowUpPlan
    {
        $intervalDays = $initialPpsScore !== null
            ? ($rule->intervalDaysForScore($initialPpsScore) ?? 14)
            : 14;

        return $this->createPlan($referral, 1, $method, $this->firstVisitDueDate($referral, $intervalDays));
    }

    protected function createPlan(Referral $referral, int $planNumber, string $method, string $dueDate): FollowUpPlan
    {
        return FollowUpPlan::create([
            'referral_id' => $referral->id,
            'plan_number' => $planNumber,
            'method' => $method,
            'due_date' => $dueDate,
            'status' => FollowUpPlan::STATUS_SCHEDULED,
        ]);
    }

    /**
     * นัดเยี่ยมครั้งแรก (plan_number 1) ต้องไม่เกินกำหนดตามกลุ่มความรุนแรง (DESIGN — กลุ่ม 1 ≤30วัน/
     * กลุ่ม 2 ≤14วัน/กลุ่ม 3 ≤5วัน) ใช้ตัดกับ interval ที่คำนวณไว้เดิม (เอาค่าที่น้อยกว่า) — Palliative
     * (severity_group = palliative หรือไม่ระบุ) ไม่มีเพดานนี้ เพราะใช้ PPS Score กำหนดความถี่อยู่แล้ว
     */
    protected function firstVisitDueDate(Referral $referral, int $intervalDays): string
    {
        $fromNow = Carbon::now()->addDays($intervalDays);
        $deadline = Referral::SEVERITY_FIRST_VISIT_DEADLINE_DAYS[$referral->severity_group] ?? null;

        if ($deadline === null) {
            return $fromNow->toDateString();
        }

        // เพดานตามความรุนแรงนับจาก "วันที่ส่งต่อ" (referrals.created_at) ให้ตรงกับตัวชี้วัดในรายงานประจำเดือน —
        // ไม่ใช่วันที่ยืนยันแผน (ถ้ายืนยันช้า นัดแรกอาจครบกำหนดแล้วหรือใกล้ครบทันที ซึ่งสะท้อนความเป็นจริง)
        $fromReferral = $referral->created_at->copy()->addDays($deadline);

        return ($fromNow->lt($fromReferral) ? $fromNow : $fromReferral)->toDateString();
    }

    /**
     * สร้างแผนติดตามครั้งถัดไป หลังพยาบาลตัดสินใจ "ติดตามซ้ำ" หรือ "ส่งต่อ" (ยังต้องติดตามต่อ)
     *
     * ไม่สร้างซ้ำถ้ามีแผนที่ยังไม่เสร็จรออยู่แล้ว (กรณี fixed_count ที่สร้างครบทุกครั้งไว้ล่วงหน้าตั้งแต่ต้น)
     * ใช้กับกรณี score_based (เช่น Palliative) ที่ต้องคำนวณความถี่ครั้งถัดไปจาก PPS Score ที่เพิ่งประเมิน
     * และกรณี milestone_based (เช่น TKA/UKA) ที่ต้องอิง milestone คงที่
     *
     * ลำดับความสำคัญของความถี่ (ตาม admin-case-types-list.html): 1) เกณฑ์ของประเภทเคส (Palliative → PPS,
     * หลังคลอด → fixed_count, TKA/UKA → milestone_based) 2) ไม่มีเกณฑ์ + กลุ่ม 3 บ้านสีแดง →
     * เดือนละครั้งต่อเนื่องจนพยาบาลปิดเคส 3) ไม่มีเกณฑ์ + กลุ่มอื่น → ตามกฎคือเยี่ยม 1 ครั้ง แต่ถ้าพยาบาล
     * ยังเลือกติดตามซ้ำ ใช้ 14 วัน
     *
     * วันครบกำหนดของครั้งถัดไปนับจากวันที่ไปเยี่ยม/โทรจริง ($record->visited_at) ไม่ใช่วันที่พยาบาลเพิ่งมา
     * ยืนยันการตัดสินใจ (Carbon::now()) — สองวันนี้มักไม่ตรงกันเพราะพยาบาลอาจตรวจสอบ/ยืนยันย้อนหลัง
     */
    public function generateNextPlan(FollowUpRecord $record, ?string $dueDateOverride = null): ?FollowUpPlan
    {
        $plan = $record->plan;
        $referral = $plan->referral;

        $upcomingPlan = $referral->followUpPlans()
            ->where('plan_number', '>', $plan->plan_number)
            ->where('status', FollowUpPlan::STATUS_SCHEDULED)
            ->orderBy('plan_number')
            ->first();

        if ($upcomingPlan) {
            // นัดถัดไปมีอยู่แล้ว (เช่น fixed_count ที่สร้างไว้ล่วงหน้า) — ถ้าพยาบาลเลือกวันเอง ให้ย้ายนัดนั้น
            // ไม่เช่นนั้นไม่ทำอะไร
            if ($dueDateOverride) {
                $upcomingPlan->update(['due_date' => $dueDateOverride]);

                return $upcomingPlan;
            }

            return null;
        }

        $nextPlan = $this->createRuleBasedNextPlan($record, $plan, $referral);

        if ($dueDateOverride) {
            // พยาบาลเลือกวันนัดเอง — ใช้แทนวันที่คำนวณจากกติกา (และสร้างนัดให้แม้กติกาจะไม่มีครั้งถัดไปแล้ว)
            if ($nextPlan) {
                $nextPlan->update(['due_date' => $dueDateOverride]);
            } else {
                $nextPlan = FollowUpPlan::create([
                    'referral_id' => $referral->id,
                    'plan_number' => $plan->plan_number + 1,
                    'method' => $plan->method,
                    'due_date' => $dueDateOverride,
                    'status' => FollowUpPlan::STATUS_SCHEDULED,
                ]);
            }
        }

        return $nextPlan;
    }

    /**
     * เคส milestone_based (TKA/UKA): สร้างนัดครั้งถัดไปตามเกณฑ์ให้ทันทีที่ "บันทึกผลเยี่ยม" ไม่ต้องรอพยาบาลยืนยันการตัดสินใจ
     * — วันนัดเป็น milestone คงที่นับจากวันเยี่ยมครั้งที่ 1 จริง ไม่ขึ้นกับการวิเคราะห์ใดๆ ถ้าพยาบาลตัดสินใจ "ปิดเคส"
     * ภายหลัง นัดนี้จะถูกยกเลิกพร้อมนัดอื่นที่เหลือ (cancelRemainingPlans) เคสประเภทอื่นไม่ทำอะไร
     */
    public function scheduleMilestoneFollowUp(FollowUpRecord $record): ?FollowUpPlan
    {
        $rule = $this->resolveEffectiveRule($record->plan->referral);

        if (! $rule || $rule->rule_type !== VisitRule::TYPE_MILESTONE_BASED) {
            return null;
        }

        return $this->generateNextPlan($record);
    }

    /**
     * สร้างนัดตามเกณฑ์ให้เคส TKA/UKA ที่ยังไม่มีนัดครั้งถัดไป (เช่น เคสที่บันทึกผลไว้ก่อนระบบสร้างนัดอัตโนมัติ)
     * ใช้ผลเยี่ยมล่าสุดเป็นฐาน คืน null ถ้าไม่เข้าเงื่อนไข (ไม่ใช่ milestone, มีนัดรออยู่แล้ว, ยังไม่เคยเยี่ยม, หรือครบทุก milestone แล้ว)
     */
    public function createMissingMilestonePlan(Referral $referral): ?FollowUpPlan
    {
        $rule = $this->resolveEffectiveRule($referral);

        if (! $rule || $rule->rule_type !== VisitRule::TYPE_MILESTONE_BASED) {
            return null;
        }

        if ($referral->followUpPlans()->where('status', FollowUpPlan::STATUS_SCHEDULED)->exists()) {
            return null;
        }

        $lastVisited = $referral->followUpPlans()->whereHas('record')->orderByDesc('plan_number')->first();

        if (! $lastVisited) {
            return null;
        }

        return $this->generateMilestoneBasedNextPlan($referral, $lastVisited, $rule);
    }

    /**
     * สร้างนัดครั้งถัดไปตามกติกา (ไม่รวมกรณีมีนัดรออยู่แล้ว และไม่รวมวันที่พยาบาลเลือกเอง)
     */
    protected function createRuleBasedNextPlan(FollowUpRecord $record, FollowUpPlan $plan, Referral $referral): ?FollowUpPlan
    {
        $rule = $this->resolveEffectiveRule($referral);

        if ($rule && $rule->rule_type === VisitRule::TYPE_MILESTONE_BASED) {
            return $this->generateMilestoneBasedNextPlan($referral, $plan, $rule);
        }

        $intervalDays = match (true) {
            $rule && $rule->rule_type === VisitRule::TYPE_SCORE_BASED && $record->pps_score !== null
                => $rule->intervalDaysForScore($record->pps_score) ?? 14,
            $rule && $rule->rule_type === VisitRule::TYPE_FIXED_COUNT
                => $rule->fixed_interval_days ?? 7,
            ! $rule && $referral->severity_group === Referral::SEVERITY_RED
                => Referral::SEVERITY_RED_FOLLOW_UP_INTERVAL_DAYS,
            default => 14,
        };

        return FollowUpPlan::create([
            'referral_id' => $referral->id,
            'plan_number' => $plan->plan_number + 1,
            'method' => $plan->method,
            'due_date' => $record->visited_at->copy()->addDays($intervalDays)->toDateString(),
            'status' => FollowUpPlan::STATUS_SCHEDULED,
        ]);
    }

    /**
     * วันตั้งต้นที่ใช้นับ milestone: วันผ่าตัดของใบส่งต่อ ถ้าไม่มีใช้วันเยี่ยมครั้งที่ 1 จริง ถ้าไม่มีทั้งสองอย่างคืน null
     */
    protected function milestoneAnchor(Referral $referral): ?Carbon
    {
        if ($referral->surgery_date) {
            return $referral->surgery_date->copy();
        }

        return $referral->followUpPlans()->where('plan_number', 1)->first()?->record?->visited_at;
    }

    /**
     * milestone_based (เช่น TKA/UKA): วันครบกำหนดของครั้งถัดไปอิงจาก milestone คงที่ นับจาก "วันผ่าตัด" (surgery_date ในใบส่งต่อ)
     * ตามที่แผนกกำหนด (2026-12) — ถ้าใบส่งต่อไม่มีวันผ่าตัด ใช้วันที่ไปเยี่ยมครั้งที่ 1 จริงแทน (plan_number = 1 เท่านั้น เสมอ — ไม่ใช่ visited_at
     * ของครั้งที่เพิ่งบันทึก) คืนค่า null ถ้าไม่มี milestone ถัดไปแล้ว (เลยครั้งสุดท้ายไปแล้ว) หรือไม่มีวันอ้างอิงเลย
     */
    protected function generateMilestoneBasedNextPlan(Referral $referral, FollowUpPlan $plan, VisitRule $rule): ?FollowUpPlan
    {
        $anchor = $this->milestoneAnchor($referral);

        if (! $anchor) {
            return null;
        }

        $offsetDays = $rule->dueDateOffsetForVisit($plan->plan_number + 1);

        if ($offsetDays === null) {
            return null;
        }

        return FollowUpPlan::create([
            'referral_id' => $referral->id,
            'plan_number' => $plan->plan_number + 1,
            'method' => $plan->method,
            'due_date' => $anchor->copy()->startOfDay()->addDays($offsetDays)->toDateString(),
            'status' => FollowUpPlan::STATUS_SCHEDULED,
        ]);
    }

    /**
     * ยกเลิกแผนติดตามที่ยังไม่ถึงกำหนด/ยังไม่เสร็จทั้งหมดของ referral (ใช้เมื่อพยาบาลตัดสินใจ "ปิดเคส")
     */
    public function cancelRemainingPlans(Referral $referral): void
    {
        $referral->followUpPlans()
            ->where('status', FollowUpPlan::STATUS_SCHEDULED)
            ->update(['status' => FollowUpPlan::STATUS_CANCELLED]);
    }
}
