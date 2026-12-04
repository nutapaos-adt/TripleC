<?php

namespace Tests\Feature;

use App\Models\CaseType;
use App\Models\FollowUpPlan;
use App\Models\FollowUpRecord;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\User;
use App\Services\VisitReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ผู้ป่วยถูกส่งต่ออีกครั้ง (Admit ใหม่) ทั้งที่ใบเดิมยังไม่ได้เยี่ยมครั้งแรก:
 * หอเห็นคำเตือน → พยาบาลเลือกเองว่า "ปิดใบเดิม ใช้ใบนี้แทน" หรือ "แยกเป็นคนละเคส" → ใบที่ถูกแทนที่ไม่นับซ้ำในรายงาน
 */
class DuplicateReferralMergeTest extends TestCase
{
    use RefreshDatabase;

    private function nurse(): User
    {
        return User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);
    }

    private function patient(): Patient
    {
        return Patient::create(['hn' => '5909999', 'name' => 'นางทดสอบ รวมเคส', 'zone' => 'in_area']);
    }

    private function referral(Patient $patient, array $attrs = []): Referral
    {
        $caseType = CaseType::firstOrCreate(['slug' => 'med'], ['name' => 'อายุรกรรม']);

        return Referral::create(array_merge([
            'patient_id' => $patient->id, 'case_type_id' => $caseType->id, 'source_type' => 'ward', 'created_by' => User::factory()->create()->id,
            'raw_notes' => 'ติดตามอาการ', 'diagnosis' => 'Pneumonia', 'patient_status' => 'civilian', 'zone' => 'in_area',
            'status' => Referral::STATUS_PENDING_REVIEW, 'severity_group' => 'green',
        ], $attrs));
    }

    private function confirmPayload(array $extra = []): array
    {
        $caseType = CaseType::firstOrCreate(['slug' => 'med'], ['name' => 'อายุรกรรม']);

        return array_merge([
            'case_type_id' => $caseType->id, 'severity_group' => 'green',
            'patient_type' => 'ผู้ป่วยสูงอายุ', 'main_problem' => 'ติดตามอาการหลังจำหน่าย',
        ], $extra);
    }

    public function test_duplicate_check_lists_open_referrals_of_the_same_hn_without_names(): void
    {
        $patient = $this->patient();
        $this->referral($patient);
        $closed = $this->referral($patient, ['status' => Referral::STATUS_CLOSED]);

        $json = $this->actingAs(User::factory()->create(['role' => User::ROLE_WARD_STAFF]))
            ->getJson(route('referrals.duplicate-check', ['hn' => '5909999']))
            ->assertOk()->json();

        $this->assertCount(1, $json['items']);
        $this->assertFalse($json['items'][0]['visited']);
        $this->assertStringNotContainsString('นางทดสอบ', json_encode($json, JSON_UNESCAPED_UNICODE));
        $this->assertNotNull($closed);

        $this->actingAs(User::factory()->create())->getJson(route('referrals.duplicate-check', ['hn' => '0000000']))
            ->assertOk()->assertJson(['items' => []]);
    }

    public function test_care_plan_shows_the_old_open_referral_and_asks_the_nurse_to_choose(): void
    {
        $patient = $this->patient();
        $old = $this->referral($patient, ['diagnosis' => 'เรื่องเก่า']);
        $new = $this->referral($patient, ['diagnosis' => 'เรื่องใหม่']);

        $this->actingAs($this->nurse())->get(route('referrals.care-plan', $new))
            ->assertOk()
            ->assertSee('ผู้ป่วยรายนี้มีใบส่งต่อเดิมที่ยังไม่ปิด')
            ->assertSee('ปิดใบเดิม ใช้ใบนี้แทน')->assertSee('แยกเป็นคนละเคส')
            ->assertSee('เรื่องเก่า')->assertSee('เรื่องใหม่');

        $this->actingAs($this->nurse())->get(route('referrals.care-plan', $this->referral($this->patientOther())))
            ->assertOk()->assertDontSee('ผู้ป่วยรายนี้มีใบส่งต่อเดิมที่ยังไม่ปิด');
        $this->assertNotNull($old);
    }

    private function patientOther(): Patient
    {
        return Patient::create(['hn' => '5900001', 'name' => 'คนอื่น', 'zone' => 'in_area']);
    }

    public function test_care_plan_page_wires_the_palliative_case_type_to_suggest_house_group_4(): void
    {
        $palliative = CaseType::firstOrCreate(['slug' => 'palliative-care'], ['name' => 'Palliative Care']);
        $referral = $this->referral($this->patient(), ['case_type_id' => $palliative->id, 'severity_group' => 'red']);

        $this->actingAs($this->nurse())->get(route('referrals.care-plan', $referral))
            ->assertOk()
            ->assertSee('id="care_plan_severity"', false)
            ->assertSee('care_plan_severity_hint', false)
            ->assertSee('data-slug="palliative-care"', false);
    }

    public function test_confirming_a_palliative_case_with_group_4_works_with_the_seeded_rules_even_without_a_pps_score(): void
    {
        $this->seed(\Database\Seeders\CaseTypeSeeder::class);
        $palliative = CaseType::where('slug', 'palliative-care')->firstOrFail();
        $referral = $this->referral($this->patient(), ['case_type_id' => $palliative->id, 'severity_group' => 'red']);

        $this->actingAs($this->nurse())->post(route('referrals.care-plan.confirm', $referral), $this->confirmPayload([
            'case_type_id' => $palliative->id, 'severity_group' => 'palliative', 'initial_pps_score' => '',
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('palliative', $referral->fresh()->severity_group);
        $this->assertSame(1, $referral->fresh()->followUpPlans()->count());
    }

    public function test_confirming_without_choosing_is_refused_so_the_nurse_always_decides(): void
    {
        $patient = $this->patient();
        $this->referral($patient);
        $new = $this->referral($patient);

        $this->actingAs($this->nurse())->post(route('referrals.care-plan.confirm', $new), $this->confirmPayload())
            ->assertSessionHasErrors('merge');

        $this->assertNull($new->fresh()->confirmed_at);
    }

    public function test_merge_closes_the_old_referral_cancels_its_plans_and_links_it_to_the_new_one(): void
    {
        $patient = $this->patient();
        $old = $this->referral($patient, ['status' => Referral::STATUS_PLAN_CONFIRMED, 'confirmed_at' => now(), 'confirmed_by' => User::factory()->create()->id]);
        $oldPlan = FollowUpPlan::create(['referral_id' => $old->id, 'plan_number' => 1, 'method' => 'phone_call', 'due_date' => now()->addDays(3), 'status' => 'scheduled']);
        $new = $this->referral($patient);

        $this->actingAs($this->nurse())->post(route('referrals.care-plan.confirm', $new), $this->confirmPayload(['merge' => [$old->id => 'merge']]))
            ->assertSessionHasNoErrors();

        $old->refresh();
        $this->assertSame(Referral::STATUS_CLOSED, $old->status);
        $this->assertSame($new->id, $old->superseded_by_id);
        $this->assertSame('cancelled', $oldPlan->fresh()->status);
        $this->assertNotNull($new->fresh()->confirmed_at);

        $this->actingAs($this->nurse())->get(route('referrals.show', $old))->assertOk()->assertSee('ถูกปิดและแทนที่ด้วยใบที่ส่งเมื่อ');
        $this->actingAs($this->nurse())->get(route('referrals.show', $new))->assertOk()->assertSee('ใบนี้เข้ามาแทนใบที่ส่งเมื่อ');
    }

    public function test_keep_separate_leaves_both_referrals_open(): void
    {
        $patient = $this->patient();
        $old = $this->referral($patient);
        $new = $this->referral($patient);

        $this->actingAs($this->nurse())->post(route('referrals.care-plan.confirm', $new), $this->confirmPayload(['merge' => [$old->id => 'keep']]))
            ->assertSessionHasNoErrors();

        $this->assertNull($old->fresh()->superseded_by_id);
        $this->assertSame(Referral::STATUS_PENDING_REVIEW, $old->fresh()->status);
    }

    public function test_an_old_referral_that_was_already_visited_is_not_offered_for_merge_and_not_required(): void
    {
        $patient = $this->patient();
        $old = $this->referral($patient, ['status' => Referral::STATUS_IN_PROGRESS, 'confirmed_at' => now()]);
        $plan = FollowUpPlan::create(['referral_id' => $old->id, 'plan_number' => 1, 'method' => 'phone_call', 'due_date' => now(), 'status' => 'done']);
        FollowUpRecord::create(['follow_up_plan_id' => $plan->id, 'method' => 'phone_call', 'performed_by' => $this->nurse()->id, 'visited_at' => now(), 'raw_notes' => 'โทรแล้ว']);
        $new = $this->referral($patient);

        $this->actingAs($this->nurse())->get(route('referrals.care-plan', $new))
            ->assertOk()->assertSee('ใบเดิมเคยเยี่ยมไปแล้ว จึงไม่รวมให้')->assertDontSee('ปิดใบเดิม ใช้ใบนี้แทน');

        $this->actingAs($this->nurse())->post(route('referrals.care-plan.confirm', $new), $this->confirmPayload())->assertSessionHasNoErrors();
        $this->assertSame(Referral::STATUS_IN_PROGRESS, $old->fresh()->status);
    }

    private function visitedOldReferralWithPendingPlan(Patient $patient): Referral
    {
        $old = $this->referral($patient, ['status' => Referral::STATUS_IN_PROGRESS, 'confirmed_at' => now()->subDays(10), 'confirmed_by' => $this->nurse()->id]);
        $old->forceFill(['created_at' => now()->subDays(10)])->save();
        $done = FollowUpPlan::create(['referral_id' => $old->id, 'plan_number' => 1, 'method' => 'home_visit', 'due_date' => now()->subDays(5), 'status' => 'done']);
        FollowUpRecord::create(['follow_up_plan_id' => $done->id, 'method' => 'home_visit', 'performed_by' => $this->nurse()->id, 'visited_at' => now()->subDays(5), 'raw_notes' => 'เยี่ยมแล้ว']);
        FollowUpPlan::create(['referral_id' => $old->id, 'plan_number' => 2, 'method' => 'phone_call', 'due_date' => '2026-12-20', 'status' => 'scheduled']);

        return $old;
    }

    public function test_duplicate_check_reports_the_next_pending_appointment_of_the_old_referral(): void
    {
        $patient = $this->patient();
        $this->visitedOldReferralWithPendingPlan($patient);

        $items = $this->actingAs(User::factory()->create(['role' => User::ROLE_WARD_STAFF]))
            ->getJson(route('referrals.duplicate-check', ['hn' => '5909999']))->assertOk()->json('items');

        $this->assertSame('20/12/2569', $items[0]['next_due']);
    }

    public function test_the_care_plan_and_referral_pages_warn_that_a_pending_appointment_exists_and_to_use_the_old_one(): void
    {
        $patient = $this->patient();
        $old = $this->visitedOldReferralWithPendingPlan($patient);
        $new = $this->referral($patient);

        $this->actingAs($this->nurse())->get(route('referrals.care-plan', $new))
            ->assertOk()->assertSee('มีนัดติดตามค้างอยู่ ใช้การติดตามจากนัดเดิม')->assertSee('20/12/2569');
        $this->actingAs($this->nurse())->get(route('referrals.show', $new))
            ->assertOk()->assertSee('มีนัดติดตามค้างอยู่ ใช้การติดตามจากนัดเดิม')->assertSee('20/12/2569');

        // ใบเดิมเอง (ส่งก่อน) ไม่ขึ้นคำเตือนนี้ และผู้ป่วยที่ไม่มีใบซ้ำก็ไม่ขึ้น
        $this->actingAs($this->nurse())->get(route('referrals.show', $old))->assertOk()->assertDontSee('ใช้การติดตามจากนัดเดิม');
        $other = $this->referral($this->patientOther());
        $this->actingAs($this->nurse())->get(route('referrals.show', $other))->assertOk()->assertDontSee('ใช้การติดตามจากนัดเดิม');
    }

    public function test_a_superseded_referral_is_not_counted_twice_in_the_monthly_report(): void
    {
        $patient = $this->patient();
        $old = $this->referral($patient);
        $new = $this->referral($patient);
        $old->forceFill(['status' => Referral::STATUS_CLOSED, 'superseded_by_id' => $new->id])->save();

        $report = app(VisitReportService::class)->monthlyReport(Carbon::now());

        $this->assertSame(1, $report['total_referrals']);
    }
}
