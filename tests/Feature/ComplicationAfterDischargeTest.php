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
 * ช่อง "เกิดภาวะแทรกซ้อนหลังจำหน่าย (ระบุ)" ในแบบบันทึกผลติดตาม — ใช้นับตัวชี้วัดอุบัติการณ์ภาวะแทรกซ้อนที่บ้าน
 * มีค่า = เกิดภาวะแทรกซ้อน · ไม่ติ๊ก = ไม่พบ (ว่าง)
 */
class ComplicationAfterDischargeTest extends TestCase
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
        $patient = Patient::create(['hn' => 'CP-'.uniqid(), 'name' => 'ผู้ป่วยทดสอบภาวะแทรกซ้อน', 'zone' => 'in_area']);
        $caseType = CaseType::firstOrCreate(['slug' => 'med'], ['name' => 'อายุรกรรม']);
        $referral = Referral::create([
            'patient_id' => $patient->id, 'case_type_id' => $caseType->id, 'source_type' => 'ward', 'created_by' => $user->id,
            'raw_notes' => 'x', 'diagnosis' => 'x', 'patient_status' => 'civilian', 'zone' => 'in_area',
            'status' => Referral::STATUS_IN_PROGRESS, 'severity_group' => 'green', 'confirmed_at' => now(), 'confirmed_by' => $user->id,
        ]);

        return FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => 1, 'method' => 'home_visit', 'due_date' => today(), 'status' => 'scheduled']);
    }

    private function payload(array $extra = []): array
    {
        return array_merge(['method' => 'home_visit', 'visited_at' => now()->format('Y-m-d H:i:s'), 'raw_notes' => 'ไปเยี่ยมแล้ว'], $extra);
    }

    public function test_the_visit_form_offers_the_complication_box(): void
    {
        $this->actingAs($this->team())->get(route('follow-up-plans.record.create', $this->plan()))
            ->assertOk()->assertSee('เกิดภาวะแทรกซ้อนหลังจำหน่าย')->assertSee('ระบุภาวะแทรกซ้อน');
    }

    public function test_a_ticked_complication_is_saved_with_its_note_and_shown_on_the_review_page(): void
    {
        $plan = $this->plan();
        $nurse = $this->team();

        $this->actingAs($nurse)->post(route('follow-up-plans.record.store', $plan), $this->payload([
            'complication' => 1, 'complication_note' => 'แผลผ่าตัดติดเชื้อ',
        ]))->assertSessionHasNoErrors();

        $this->assertSame('แผลผ่าตัดติดเชื้อ', $plan->fresh()->record->complication_note);
        $this->actingAs($nurse)->get(route('follow-up-plans.review', $plan))->assertOk()
            ->assertSee('เกิดภาวะแทรกซ้อนหลังจำหน่าย')->assertSee('แผลผ่าตัดติดเชื้อ');
        $this->actingAs($nurse)->get(route('referrals.show', $plan->referral))->assertOk()->assertSee('แผลผ่าตัดติดเชื้อ');
    }

    public function test_ticking_without_saying_what_it_is_is_rejected(): void
    {
        $plan = $this->plan();

        $this->actingAs($this->team())->post(route('follow-up-plans.record.store', $plan), $this->payload(['complication' => 1]))
            ->assertSessionHasErrors('complication_note');

        $this->assertNull($plan->fresh()->record);
    }

    public function test_not_ticking_stores_nothing(): void
    {
        $plan = $this->plan();

        $this->actingAs($this->team())->post(route('follow-up-plans.record.store', $plan), $this->payload(['complication_note' => 'ไม่ควรถูกเก็บ']))
            ->assertSessionHasNoErrors();

        $this->assertNull($plan->fresh()->record->complication_note);
    }

    public function test_editing_a_record_prefills_and_can_clear_the_complication(): void
    {
        $plan = $this->plan();
        $nurse = $this->team();
        $this->actingAs($nurse)->post(route('follow-up-plans.record.store', $plan), $this->payload(['complication' => 1, 'complication_note' => 'ไข้สูง']));

        $html = $this->actingAs($nurse)->get(route('follow-up-plans.record.edit', $plan))->assertOk()->getContent();
        $this->assertStringContainsString('value="ไข้สูง"', $html);
        $this->assertMatchesRegularExpression('/name="complication"[^>]*checked/', $html);

        // เอาติ๊กออกแล้วบันทึก = ล้างค่า และนับเป็นการแก้ไข
        $this->actingAs($nurse)->put(route('follow-up-plans.record.update', $plan), $this->payload())->assertSessionHasNoErrors();
        $record = FollowUpRecord::where('follow_up_plan_id', $plan->id)->first();
        $this->assertNull($record->complication_note);
        $this->assertCount(1, $record->edit_log);
    }
}
