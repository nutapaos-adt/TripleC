<?php

namespace Tests\Feature;

use App\Models\CaseType;
use App\Models\FollowUpPlan;
use App\Models\FollowUpRecord;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ช่อง "ผู้ป่วยดูแลตนเองไม่ถูกต้อง (ระบุ)" คู่กับช่องภาวะแทรกซ้อน — ใช้นับตัวชี้วัดอุบัติการณ์ DM/COPD ดูแลตนเองไม่ถูกต้อง
 */
class SelfCareIncorrectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.auto_analyze' => false]);
        Http::fake();
    }

    private function team(): User
    {
        return User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);
    }

    private function plan(): FollowUpPlan
    {
        $user = $this->team();
        $patient = Patient::create(['hn' => 'SC-'.uniqid(), 'name' => 'ผู้ป่วยทดสอบดูแลตนเอง', 'zone' => 'in_area']);
        $caseType = CaseType::firstOrCreate(['slug' => 'med'], ['name' => 'อายุรกรรม']);
        $referral = Referral::create([
            'patient_id' => $patient->id, 'case_type_id' => $caseType->id, 'source_type' => 'ward', 'created_by' => $user->id,
            'raw_notes' => 'x', 'diagnosis' => 'DM', 'patient_status' => 'civilian', 'zone' => 'in_area',
            'status' => Referral::STATUS_IN_PROGRESS, 'severity_group' => 'green', 'confirmed_at' => now(), 'confirmed_by' => $user->id,
        ]);

        return FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => 1, 'method' => 'home_visit', 'due_date' => today(), 'status' => 'scheduled']);
    }

    private function payload(array $extra = []): array
    {
        return array_merge(['method' => 'home_visit', 'visited_at' => now()->format('Y-m-d H:i:s'), 'raw_notes' => 'ไปเยี่ยมแล้ว'], $extra);
    }

    public function test_the_form_shows_both_boxes_side_by_side(): void
    {
        $this->actingAs($this->team())->get(route('follow-up-plans.record.create', $this->plan()))
            ->assertOk()->assertSee('เกิดภาวะแทรกซ้อนหลังจำหน่าย')->assertSee('ผู้ป่วยดูแลตนเองไม่ถูกต้อง')->assertSee('ระบุที่ไม่ถูกต้อง');
    }

    public function test_a_ticked_self_care_problem_is_saved_and_shown_independently_of_the_complication_box(): void
    {
        $plan = $this->plan();
        $nurse = $this->team();

        $this->actingAs($nurse)->post(route('follow-up-plans.record.store', $plan), $this->payload([
            'self_care' => 1, 'self_care_note' => 'ฉีดอินซูลินผิดขนาด',
        ]))->assertSessionHasNoErrors();

        $record = $plan->fresh()->record;
        $this->assertSame('ฉีดอินซูลินผิดขนาด', $record->self_care_note);
        $this->assertNull($record->complication_note);
        $this->actingAs($nurse)->get(route('follow-up-plans.review', $plan))->assertOk()
            ->assertSee('ผู้ป่วยดูแลตนเองไม่ถูกต้อง')->assertSee('ฉีดอินซูลินผิดขนาด');
        $this->actingAs($nurse)->get(route('referrals.show', $plan->referral))->assertOk()->assertSee('ฉีดอินซูลินผิดขนาด');
    }

    public function test_both_boxes_can_be_ticked_in_the_same_visit(): void
    {
        $plan = $this->plan();

        $this->actingAs($this->team())->post(route('follow-up-plans.record.store', $plan), $this->payload([
            'complication' => 1, 'complication_note' => 'ไข้สูง', 'self_care' => 1, 'self_care_note' => 'พ่นยาไม่ถูกวิธี',
        ]))->assertSessionHasNoErrors();

        $record = $plan->fresh()->record;
        $this->assertSame('ไข้สูง', $record->complication_note);
        $this->assertSame('พ่นยาไม่ถูกวิธี', $record->self_care_note);
    }

    public function test_ticking_without_saying_what_it_is_is_rejected_and_unticked_stores_nothing(): void
    {
        $plan = $this->plan();
        $nurse = $this->team();

        $this->actingAs($nurse)->post(route('follow-up-plans.record.store', $plan), $this->payload(['self_care' => 1]))
            ->assertSessionHasErrors('self_care_note');
        $this->assertNull($plan->fresh()->record);

        $this->actingAs($nurse)->post(route('follow-up-plans.record.store', $plan), $this->payload(['self_care_note' => 'ไม่ควรถูกเก็บ']))
            ->assertSessionHasNoErrors();
        $this->assertNull($plan->fresh()->record->self_care_note);
    }

    public function test_editing_prefills_and_can_clear_it(): void
    {
        $plan = $this->plan();
        $nurse = $this->team();
        $this->actingAs($nurse)->post(route('follow-up-plans.record.store', $plan), $this->payload(['self_care' => 1, 'self_care_note' => 'ใช้ยาผิดเวลา']));

        $html = $this->actingAs($nurse)->get(route('follow-up-plans.record.edit', $plan))->assertOk()->getContent();
        $this->assertStringContainsString('value="ใช้ยาผิดเวลา"', $html);
        $this->assertMatchesRegularExpression('/name="self_care"[^>]*checked/', $html);

        $this->actingAs($nurse)->put(route('follow-up-plans.record.update', $plan), $this->payload())->assertSessionHasNoErrors();
        $record = FollowUpRecord::where('follow_up_plan_id', $plan->id)->first();
        $this->assertNull($record->self_care_note);
        $this->assertCount(1, $record->edit_log);
    }
}
