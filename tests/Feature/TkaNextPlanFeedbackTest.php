<?php

namespace Tests\Feature;

use App\Models\CaseType;
use App\Models\FollowUpPlan;
use App\Models\FollowUpRecord;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\User;
use App\Models\VisitRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * เคส TKA/UKA: หลังพยาบาลเลือก "ติดตามซ้ำ" ต้องเห็นว่านัดถัดไปคืออะไร (หรือทำไมไม่มี) และเคส TKA ที่ส่งมาใต้ประเภทเคสอื่น/พิมพ์ TKA ไว้ช่องการวินิจฉัยก็ได้นัดตามเกณฑ์
 */
class TkaNextPlanFeedbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-19 10:00:00');
    }

    private function team(): User
    {
        return User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);
    }

    private function milestoneRule(): CaseType
    {
        $ortho = CaseType::create(['name' => 'กระดูกและข้อ', 'slug' => 'ortho']);
        VisitRule::create([
            'case_type_id' => $ortho->id, 'rule_type' => VisitRule::TYPE_MILESTONE_BASED,
            'milestones' => [
                ['visit_number' => 2, 'offset_days' => 90, 'label' => 'ติดตาม 3 เดือนหลังผ่าตัด'],
                ['visit_number' => 3, 'offset_days' => 120, 'label' => 'ติดตาม 4 เดือนหลังผ่าตัด'],
            ],
        ]);

        return $ortho;
    }

    private function referral(CaseType $caseType, array $overrides = []): Referral
    {
        $patient = Patient::create(['hn' => 'HN-'.uniqid(), 'name' => 'ผู้ป่วยทดสอบ', 'zone' => 'in_area']);

        return Referral::create(array_merge([
            'patient_id' => $patient->id, 'case_type_id' => $caseType->id, 'source_type' => 'ward', 'created_by' => $this->team()->id,
            'raw_notes' => 'x', 'diagnosis' => 'x', 'patient_status' => 'civilian', 'zone' => 'in_area',
            'status' => Referral::STATUS_PLAN_CONFIRMED, 'severity_group' => 'green',
        ], $overrides));
    }

    private function recorded(Referral $referral, int $number, string $due, string $visitedAt): FollowUpPlan
    {
        $plan = FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => $number, 'method' => 'home_visit', 'due_date' => $due, 'status' => 'done']);
        FollowUpRecord::create(['follow_up_plan_id' => $plan->id, 'method' => 'home_visit', 'performed_by' => $this->team()->id, 'visited_at' => $visitedAt, 'raw_notes' => 'บันทึกผล']);

        return $plan;
    }

    private function decide(FollowUpPlan $plan, array $extra = [])
    {
        return $this->actingAs($this->team())->post(route('follow-up-plans.decision', $plan), array_merge(['nurse_decision' => 'repeat', 'ai_review_confirmed' => 1], $extra));
    }

    public function test_repeat_decision_reports_the_milestone_plan_that_was_already_scheduled_and_links_it(): void
    {
        $ortho = $this->milestoneRule();
        $referral = $this->referral($ortho, ['surgery_history' => 'TKA เข่าขวา']);
        $plan1 = $this->recorded($referral, 1, '2026-10-20', '2026-10-10 09:00');
        $plan2 = FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => 2, 'method' => 'home_visit', 'due_date' => '2027-01-08', 'status' => 'scheduled']);

        $this->decide($plan1)->assertSessionHas('status', fn ($m) => str_contains($m, 'นัดถัดไป: ครั้งที่ 2') && str_contains($m, 'ตามเกณฑ์ "ติดตาม 3 เดือนหลังผ่าตัด"'));

        $this->assertSame($plan2->id, $plan1->record->fresh()->next_follow_up_plan_id, 'นัดที่ระบบสร้างไว้แล้วต้องผูกกับผลเยี่ยมนี้ด้วย');
        $this->assertSame(2, FollowUpPlan::where('referral_id', $referral->id)->count());
    }

    public function test_repeat_decision_on_an_old_tka_case_creates_the_milestone_plan_and_says_so(): void
    {
        $ortho = $this->milestoneRule();
        $referral = $this->referral($ortho, ['surgery_history' => 'UKA']);
        $plan1 = $this->recorded($referral, 1, '2026-10-20', '2026-10-10 09:00');

        $this->decide($plan1)->assertSessionHas('status', fn ($m) => str_contains($m, 'นัดถัดไป: ครั้งที่ 2') && str_contains($m, 'ติดตาม 3 เดือนหลังผ่าตัด'));

        $plan2 = FollowUpPlan::where('referral_id', $referral->id)->where('plan_number', 2)->firstOrFail();
        $this->assertSame('2027-01-08', $plan2->due_date->toDateString());
    }

    public function test_after_the_last_milestone_the_message_explains_why_there_is_no_next_plan(): void
    {
        $ortho = $this->milestoneRule();
        $referral = $this->referral($ortho, ['surgery_history' => 'TKA']);
        $this->recorded($referral, 1, '2026-10-20', '2026-10-10 09:00');
        $this->recorded($referral, 2, '2027-01-08', '2027-01-08 09:00');
        $plan3 = $this->recorded($referral, 3, '2027-02-07', '2027-02-07 09:00');

        $this->decide($plan3)->assertSessionHas('status', fn ($m) => str_contains($m, 'เยี่ยมครบทุกครั้งตามเกณฑ์ TKA/UKA แล้ว'));
        $this->assertSame(0, FollowUpPlan::where('referral_id', $referral->id)->where('status', 'scheduled')->count());
    }

    public function test_a_tka_case_under_another_case_type_or_flagged_only_in_the_diagnosis_still_gets_the_milestone(): void
    {
        $this->milestoneRule();
        $surgery = CaseType::create(['name' => 'ศัลยกรรม', 'slug' => 'surg']);
        $referral = $this->referral($surgery, ['diagnosis' => 'OA knee s/p total knee replacement', 'surgery_history' => null]);
        $this->assertTrue($referral->isTkaUkaCase());
        $this->assertSame(1, Referral::kneeReplacement()->count());

        $plan1 = $this->recorded($referral, 1, '2026-10-20', '2026-10-10 09:00');
        $this->decide($plan1)->assertSessionHas('status', fn ($m) => str_contains($m, 'นัดถัดไป: ครั้งที่ 2'));

        $this->assertSame('2027-01-08', FollowUpPlan::where('referral_id', $referral->id)->where('plan_number', 2)->firstOrFail()->due_date->toDateString());
    }

    public function test_tka_with_no_active_milestone_rule_tells_the_nurse_where_to_look(): void
    {
        $surgery = CaseType::create(['name' => 'ศัลยกรรม', 'slug' => 'surg']);
        $referral = $this->referral($surgery, ['surgery_history' => 'TKA']);
        $plan1 = $this->recorded($referral, 1, '2026-10-20', '2026-10-10 09:00');

        // ไม่มีเกณฑ์ milestone ในระบบเลย → ใช้กติกาสำรอง 14 วัน แต่ข้อความยังบอกนัดที่ได้
        $this->decide($plan1)->assertSessionHas('status', fn ($m) => str_contains($m, 'นัดถัดไป: ครั้งที่ 2') && str_contains($m, '2569'));
    }

    public function test_a_plain_case_without_rules_still_gets_the_default_plan_message(): void
    {
        $med = CaseType::create(['name' => 'อายุรกรรม', 'slug' => 'med']);
        $referral = $this->referral($med);
        $plan1 = $this->recorded($referral, 1, '2026-10-20', '2026-10-10 09:00');

        $this->decide($plan1)->assertSessionHas('status', fn ($m) => str_contains($m, 'นัดถัดไป: ครั้งที่ 2'));
    }

    public function test_review_page_explains_a_tka_case_that_has_no_next_plan_yet(): void
    {
        $ortho = $this->milestoneRule();
        $referral = $this->referral($ortho, ['surgery_history' => '(Rt) TKA', 'diagnosis' => 'OA (Rt) Knee']);
        $plan1 = $this->recorded($referral, 1, '2026-10-20', '2026-10-10 09:00');
        $team = $this->team();

        // มีเกณฑ์แต่ยังไม่มีนัดครั้งที่ 2 → บอกว่าตามเกณฑ์ควรนัดหลังเยี่ยมครั้งแรกกี่วัน และจะสร้างให้เมื่อไร
        $this->actingAs($team)->get(route('follow-up-plans.review', $plan1))->assertOk()
            ->assertSee('เคส TKA/UKA:')->assertSee('ครั้งที่ 2 ควรนัดหลังเยี่ยมครั้งแรก 90 วัน');

        // มีนัดรออยู่แล้ว → ไม่ขึ้นกล่องเตือน
        FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => 2, 'method' => 'home_visit', 'due_date' => '2027-01-08', 'status' => 'scheduled']);
        $this->actingAs($team)->get(route('follow-up-plans.review', $plan1))->assertOk()->assertDontSee('เคส TKA/UKA:');
    }

    public function test_review_page_says_when_no_milestone_rule_is_active_for_a_tka_case(): void
    {
        $surgery = CaseType::create(['name' => 'ศัลยกรรม', 'slug' => 'surg']);
        $referral = $this->referral($surgery, ['surgery_history' => 'TKA']);
        $plan1 = $this->recorded($referral, 1, '2026-10-20', '2026-10-10 09:00');

        $this->actingAs($this->team())->get(route('follow-up-plans.review', $plan1))->assertOk()
            ->assertSee('เคส TKA/UKA:')->assertSee('ไม่พบเกณฑ์ติดตาม TKA/UKA ที่เปิดใช้งานอยู่');
    }

    public function test_milestones_count_from_the_surgery_date_when_the_referral_has_one(): void
    {
        $ortho = $this->milestoneRule();
        $referral = $this->referral($ortho, ['surgery_history' => '(Rt) TKA', 'surgery_date' => '2026-10-08']);
        $plan1 = FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => 1, 'method' => 'home_visit', 'due_date' => '2026-10-20', 'status' => 'scheduled']);

        // เยี่ยมครั้งแรก 23 พ.ย. แต่ผ่าตัด 8 ต.ค. → นัดครั้งที่ 2 = วันผ่าตัด + 90 วัน (ไม่ใช่วันเยี่ยมแรก + 90)
        $this->actingAs($this->team())->post(route('follow-up-plans.record.store', $plan1), ['method' => 'home_visit', 'raw_notes' => 'เยี่ยมครั้งแรก', 'visited_at' => '2026-11-23 10:00'])->assertRedirect();

        $plan2 = FollowUpPlan::where('referral_id', $referral->id)->where('plan_number', 2)->firstOrFail();
        $this->assertSame('2027-01-06', $plan2->due_date->toDateString());
    }

    public function test_without_a_surgery_date_milestones_fall_back_to_the_first_visit_date(): void
    {
        $ortho = $this->milestoneRule();
        $referral = $this->referral($ortho, ['surgery_history' => 'TKA', 'surgery_date' => null]);
        $plan1 = FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => 1, 'method' => 'home_visit', 'due_date' => '2026-10-20', 'status' => 'scheduled']);

        $this->actingAs($this->team())->post(route('follow-up-plans.record.store', $plan1), ['method' => 'home_visit', 'raw_notes' => 'เยี่ยมครั้งแรก', 'visited_at' => '2026-11-23 10:00'])->assertRedirect();

        $this->assertSame('2027-02-21', FollowUpPlan::where('referral_id', $referral->id)->where('plan_number', 2)->firstOrFail()->due_date->toDateString());
    }

    public function test_review_page_says_the_milestone_counts_from_the_surgery_date(): void
    {
        $ortho = $this->milestoneRule();
        $referral = $this->referral($ortho, ['surgery_history' => 'TKA', 'surgery_date' => '2026-10-08']);
        $plan1 = $this->recorded($referral, 1, '2026-10-20', '2026-11-23 10:00');

        $this->actingAs($this->team())->get(route('follow-up-plans.review', $plan1))->assertOk()
            ->assertSee('ครั้งที่ 2 ควรนัดหลังวันผ่าตัด 90 วัน');
    }
}
