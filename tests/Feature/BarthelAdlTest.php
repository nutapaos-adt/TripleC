<?php

namespace Tests\Feature;

use App\Models\CaseType;
use App\Models\FollowUpPlan;
use App\Models\FollowUpRecord;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\User;
use App\Support\BarthelAdl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * แบบประเมิน ADL บาร์เธล 10 ข้อ (เต็ม 20) สำหรับผู้ป่วยกลุ่ม 3 บ้านสีแดง ทั้งโทรและลงเยี่ยม แทนแบบย่อ 4 ข้อ
 */
class BarthelAdlTest extends TestCase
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

    private function referral(string $severity, string $hn = 'H-ADL'): Referral
    {
        $user = $this->team();
        $patient = Patient::create(['hn' => $hn, 'name' => 'ผู้ป่วยทดสอบ ADL', 'zone' => 'in_area']);

        return Referral::create([
            'patient_id' => $patient->id, 'case_type_id' => CaseType::firstOrCreate(['slug' => 'med'], ['name' => 'อายุรกรรม'])->id,
            'source_type' => 'ward', 'created_by' => $user->id, 'raw_notes' => 'x', 'diagnosis' => 'x', 'patient_status' => 'civilian',
            'zone' => 'in_area', 'status' => Referral::STATUS_IN_PROGRESS, 'severity_group' => $severity, 'confirmed_at' => now(), 'confirmed_by' => $user->id,
        ]);
    }

    private function plan(Referral $referral, int $number = 1, string $method = 'phone_call'): FollowUpPlan
    {
        return FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => $number, 'method' => $method, 'due_date' => '2026-11-25', 'status' => 'scheduled']);
    }

    private function fullAnswers(int $score = 1): array
    {
        $answers = [];
        foreach (BarthelAdl::ITEMS as $n => $item) {
            $answers[$n] = min($score, BarthelAdl::itemMax($n));
        }

        return $answers;
    }

    public function test_the_form_items_add_up_to_20_and_the_score_bands_match_the_paper_form(): void
    {
        $this->assertCount(10, BarthelAdl::ITEMS);
        $this->assertSame(20, collect(array_keys(BarthelAdl::ITEMS))->sum(fn ($n) => BarthelAdl::itemMax($n)));

        foreach ([[0, 'ภาวะพึ่งพาโดยสมบูรณ์'], [4, 'ภาวะพึ่งพาโดยสมบูรณ์'], [5, 'ภาวะพึ่งพารุนแรง'], [8, 'ภาวะพึ่งพารุนแรง'],
            [9, 'ภาวะพึ่งพาปานกลาง'], [11, 'ภาวะพึ่งพาปานกลาง'], [12, 'ไม่เป็นการพึ่งพา'], [20, 'ไม่เป็นการพึ่งพา']] as [$total, $label]) {
            $this->assertSame($label, BarthelAdl::interpret($total)['label'], "คะแนน $total");
        }

        $this->assertSame('เพิ่มขึ้น', BarthelAdl::compare(14, 11));
        $this->assertSame('ลดลง', BarthelAdl::compare(9, 11));
        $this->assertSame('เท่าเดิม', BarthelAdl::compare(11, 11));
    }

    public function test_red_cases_get_the_ten_item_form_enabled_and_other_groups_get_it_disabled_so_nothing_is_saved(): void
    {
        $red = $this->plan($this->referral('red'));
        $html = $this->actingAs($this->team())->get(route('follow-up-plans.record.create', $red))->assertOk()->getContent();
        $this->assertStringContainsString('Barthel ADL', $html);
        $this->assertStringContainsString('name="adl[10]"', $html);
        $this->assertStringNotContainsString('— / 8', $html);
        $this->assertDoesNotMatchRegularExpression('/name="adl\[1\]"[^>]*disabled/', $html);

        $green = $this->plan($this->referral('green', 'H-GREEN'));
        $htmlGreen = $this->actingAs($this->team())->get(route('follow-up-plans.record.create', $green))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="adl\[1\]"[^>]*disabled/', $htmlGreen);
    }

    public function test_a_complete_assessment_is_saved_as_ten_scores_for_both_phone_and_visit_and_shown_with_the_interpretation(): void
    {
        $plan = $this->plan($this->referral('red'));
        $answers = $this->fullAnswers(1); // ข้อละ 1 (ข้อ 2 และ 8 สูงสุด 1) = 10 คะแนน

        $this->actingAs($this->team())->post(route('follow-up-plans.record.store', $plan), [
            'method' => 'phone_call', 'visited_at' => '2026-11-23 09:00', 'raw_notes' => 'โทรสอบถามผู้ดูแล', 'adl' => $answers,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $record = $plan->fresh()->record;
        $this->assertCount(10, $record->adl_scores);
        $this->assertSame(10, $record->adlTotal());
        $this->assertSame(20, $record->adlMax());
        $this->assertSame('ภาวะพึ่งพาปานกลาง', $record->adlInterpretation()['label']);

        $this->actingAs($this->team())->get(route('follow-up-plans.review', $plan))->assertOk()
            ->assertSee('10 / 20 · ภาวะพึ่งพาปานกลาง');

        $visitPlan = $this->plan($this->referral('red', 'H-ADL2'), 1, 'home_visit');
        $this->actingAs($this->team())->post(route('follow-up-plans.record.store', $visitPlan), [
            'method' => 'home_visit', 'visited_at' => '2026-11-23 09:00', 'raw_notes' => 'เยี่ยมบ้าน', 'adl' => $this->fullAnswers(3),
        ])->assertSessionHasNoErrors();
        $this->assertSame(BarthelAdl::MAX_TOTAL - 0, $visitPlan->fresh()->record->adlMax());
    }

    public function test_a_partial_assessment_is_refused_but_leaving_it_blank_is_fine(): void
    {
        $plan = $this->plan($this->referral('red'));
        $partial = array_slice($this->fullAnswers(1), 0, 6, true);

        $this->actingAs($this->team())->post(route('follow-up-plans.record.store', $plan), [
            'method' => 'phone_call', 'raw_notes' => 'โทร', 'adl' => $partial,
        ])->assertSessionHasErrors('adl');
        $this->assertNull($plan->fresh()->record);

        $this->actingAs($this->team())->post(route('follow-up-plans.record.store', $plan), [
            'method' => 'phone_call', 'raw_notes' => 'โทร', 'adl' => array_fill(1, 10, ''),
        ])->assertSessionHasNoErrors();
        $this->assertNull($plan->fresh()->record->adl_scores);
    }

    public function test_an_out_of_range_answer_is_refused(): void
    {
        $plan = $this->plan($this->referral('red'));
        $answers = $this->fullAnswers(1);
        $answers[2] = 2; // ข้อ 2 มีแค่ 0–1

        $this->actingAs($this->team())->post(route('follow-up-plans.record.store', $plan), [
            'method' => 'phone_call', 'raw_notes' => 'โทร', 'adl' => $answers,
        ])->assertSessionHasErrors('adl.2');
    }

    public function test_the_decision_page_compares_with_the_previous_ten_item_assessment_and_keeps_old_four_item_scores_out_of_20(): void
    {
        $referral = $this->referral('red');
        $first = $this->plan($referral, 1);
        FollowUpRecord::create(['follow_up_plan_id' => $first->id, 'method' => 'phone_call', 'performed_by' => $this->team()->id, 'visited_at' => '2026-11-10 09:00', 'raw_notes' => 'ครั้งแรก', 'adl_scores' => [1, 0, 1, 1, 1, 1, 1, 1, 1, 1]]);
        $second = $this->plan($referral, 2);
        FollowUpRecord::create(['follow_up_plan_id' => $second->id, 'method' => 'phone_call', 'performed_by' => $this->team()->id, 'visited_at' => '2026-11-24 09:00', 'raw_notes' => 'ครั้งสอง', 'adl_scores' => [2, 1, 2, 2, 2, 2, 1, 1, 2, 2]]);

        $this->actingAs($this->team())->get(route('follow-up-plans.review', $second))->assertOk()
            ->assertSee('ADL เทียบครั้งก่อน')->assertSee('9 → 17 คะแนน')->assertSee('เพิ่มขึ้น')->assertSee('17 / 20 · ไม่เป็นการพึ่งพา');

        // ข้อมูลเก่าแบบย่อ 4 ข้อ ยังแสดง "/ 8" ไม่แปลผลแบบบาร์เธล
        $old = $this->plan($this->referral('red', 'H-OLD'), 1);
        FollowUpRecord::create(['follow_up_plan_id' => $old->id, 'method' => 'phone_call', 'performed_by' => $this->team()->id, 'visited_at' => '2026-11-10 09:00', 'raw_notes' => 'ข้อมูลเก่า', 'adl_scores' => [1, 1, 1, 1]]);
        $this->actingAs($this->team())->get(route('follow-up-plans.review', $old))->assertOk()->assertSee('4 / 8')->assertDontSee('ภาวะพึ่งพา');
    }
}
