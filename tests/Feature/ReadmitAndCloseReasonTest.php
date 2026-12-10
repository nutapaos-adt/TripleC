<?php

namespace Tests\Feature;

use App\Models\CaseType;
use App\Models\FollowUpPlan;
use App\Models\FollowUpRecord;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * (1) Re-admit ภายใน 28 วัน: ผู้ป่วยเคยจำหน่ายไม่เกิน 28 วันก่อน Admit ใหม่ → พยาบาลต้องตอบ ใช่/ไม่ใช่ ตอนยืนยันแผน
 * (2) เหตุผลปิดเคส: เลือก "ปิดเคส" ต้องระบุเหตุผล (หายแล้ว/ย้ายที่รักษา/ปฏิเสธ/เสียชีวิต)
 */
class ReadmitAndCloseReasonTest extends TestCase
{
    use RefreshDatabase;

    private function nurse(): User
    {
        return User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);
    }

    private function referral(Patient $patient, array $attrs = []): Referral
    {
        $caseType = CaseType::firstOrCreate(['slug' => 'med'], ['name' => 'อายุรกรรม']);

        return Referral::create(array_merge([
            'patient_id' => $patient->id, 'case_type_id' => $caseType->id, 'source_type' => 'ward', 'created_by' => User::factory()->create()->id,
            'raw_notes' => 'x', 'diagnosis' => 'x', 'patient_status' => 'civilian', 'zone' => 'in_area',
            'status' => Referral::STATUS_PENDING_REVIEW, 'severity_group' => 'green',
        ], $attrs));
    }

    private function payload(array $extra = []): array
    {
        $caseType = CaseType::firstOrCreate(['slug' => 'med'], ['name' => 'อายุรกรรม']);

        return array_merge(['case_type_id' => $caseType->id, 'severity_group' => 'green', 'patient_type' => 'x', 'main_problem' => 'x'], $extra);
    }

    public function test_a_referral_within_28_days_after_discharge_must_answer_the_readmit_question(): void
    {
        $patient = Patient::create(['hn' => 'RA1', 'name' => 'ผู้ป่วย Re-admit', 'zone' => 'in_area']);
        $this->referral($patient, ['status' => Referral::STATUS_CLOSED, 'admit_date' => '2026-10-01', 'discharge_date' => '2026-10-05']);
        $new = $this->referral($patient, ['admit_date' => '2026-10-20']);   // ห่าง 15 วัน

        $this->actingAs($this->nurse())->get(route('referrals.care-plan', $new))->assertOk()->assertSee('Re-admit');
        $this->actingAs($this->nurse())->post(route('referrals.care-plan.confirm', $new), $this->payload())->assertSessionHasErrors('readmit');
        $this->assertNull($new->fresh()->confirmed_at);

        $this->actingAs($this->nurse())->post(route('referrals.care-plan.confirm', $new), $this->payload(['readmit' => 'yes']))->assertSessionHasNoErrors();
        $this->assertTrue($new->fresh()->readmit_28d);
    }

    public function test_the_nurse_can_answer_no(): void
    {
        $patient = Patient::create(['hn' => 'RA2', 'name' => 'ผู้ป่วย Re-admit', 'zone' => 'in_area']);
        $this->referral($patient, ['status' => Referral::STATUS_CLOSED, 'admit_date' => '2026-10-01', 'discharge_date' => '2026-10-05']);
        $new = $this->referral($patient, ['admit_date' => '2026-10-20']);

        $this->actingAs($this->nurse())->post(route('referrals.care-plan.confirm', $new), $this->payload(['readmit' => 'no']))->assertSessionHasNoErrors();
        $this->assertFalse($new->fresh()->readmit_28d);
    }

    public function test_no_question_when_the_previous_discharge_is_older_than_28_days_or_there_is_none(): void
    {
        $patient = Patient::create(['hn' => 'RA3', 'name' => 'ผู้ป่วยไม่เข้าเงื่อนไข', 'zone' => 'in_area']);
        $this->referral($patient, ['status' => Referral::STATUS_CLOSED, 'admit_date' => '2026-09-01', 'discharge_date' => '2026-09-05']);
        $new = $this->referral($patient, ['admit_date' => '2026-10-20']);   // 45 วันหลังจำหน่าย

        $this->actingAs($this->nurse())->get(route('referrals.care-plan', $new))->assertOk()->assertDontSee('Re-admit');
        $this->actingAs($this->nurse())->post(route('referrals.care-plan.confirm', $new), $this->payload())->assertSessionHasNoErrors();
        $this->assertNull($new->fresh()->readmit_28d);

        $lone = $this->referral(Patient::create(['hn' => 'RA4', 'name' => 'ผู้ป่วยใหม่', 'zone' => 'in_area']), ['admit_date' => '2026-10-20']);
        $this->assertNull($lone->readmitCandidate());
    }

    public function test_closing_a_case_requires_a_reason_and_stores_it(): void
    {
        $nurse = $this->nurse();
        $patient = Patient::create(['hn' => 'CR1', 'name' => 'ผู้ป่วยปิดเคส', 'zone' => 'in_area']);
        $referral = $this->referral($patient, ['status' => Referral::STATUS_IN_PROGRESS, 'confirmed_by' => $nurse->id, 'confirmed_at' => now()]);
        $plan = FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => 1, 'method' => 'phone_call', 'due_date' => today(), 'status' => 'done']);
        FollowUpRecord::create(['follow_up_plan_id' => $plan->id, 'method' => 'phone_call', 'performed_by' => $nurse->id, 'visited_at' => now(), 'raw_notes' => 'x']);

        $this->actingAs($nurse)->post(route('follow-up-plans.decision', $plan), ['nurse_decision' => 'close', 'ai_review_confirmed' => '1'])
            ->assertSessionHasErrors('close_reason');
        $this->assertNotSame(Referral::STATUS_CLOSED, $referral->fresh()->status);

        $this->actingAs($nurse)->post(route('follow-up-plans.decision', $plan), ['nurse_decision' => 'close', 'close_reason' => 'deceased', 'ai_review_confirmed' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame(Referral::STATUS_CLOSED, $referral->fresh()->status);
        $this->assertSame('deceased', $referral->fresh()->close_reason);
    }

    public function test_repeat_and_refer_do_not_need_a_reason(): void
    {
        $nurse = $this->nurse();
        $patient = Patient::create(['hn' => 'CR2', 'name' => 'ผู้ป่วยติดตามซ้ำ', 'zone' => 'in_area']);
        $referral = $this->referral($patient, ['status' => Referral::STATUS_IN_PROGRESS, 'confirmed_by' => $nurse->id, 'confirmed_at' => now()]);
        $plan = FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => 1, 'method' => 'phone_call', 'due_date' => today(), 'status' => 'done']);
        FollowUpRecord::create(['follow_up_plan_id' => $plan->id, 'method' => 'phone_call', 'performed_by' => $nurse->id, 'visited_at' => now(), 'raw_notes' => 'x']);

        $this->actingAs($nurse)->post(route('follow-up-plans.decision', $plan), ['nurse_decision' => 'repeat', 'ai_review_confirmed' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertNull($referral->fresh()->close_reason);
    }
}
