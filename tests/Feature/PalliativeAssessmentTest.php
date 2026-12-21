<?php

namespace Tests\Feature;

use App\Models\CaseType;
use App\Models\FollowUpPlan;
use App\Models\FollowUpRecord;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\User;
use App\Support\BarthelAdl;
use App\Support\PalliativeAssessment;
use Database\Seeders\CaseTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * แบบประเมิน Palliative Care ของ CUP.เมือง: PPS / คุณภาพชีวิต / ESAS / ซึมเศร้า 2Q / INHOMESSS (+ ADL บาร์เธลใช้ร่วมกัน)
 */
class PalliativeAssessmentTest extends TestCase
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

    private function referral(bool $palliative = true, string $hn = 'H-PAL'): Referral
    {
        $user = $this->team();
        $patient = Patient::create(['hn' => $hn, 'name' => 'ผู้ป่วยทดสอบ', 'zone' => 'in_area']);
        $caseType = $palliative
            ? CaseType::firstOrCreate(['slug' => 'palliative-care'], ['name' => 'Palliative Care'])
            : CaseType::firstOrCreate(['slug' => 'med'], ['name' => 'อายุรกรรม']);

        return Referral::create([
            'patient_id' => $patient->id, 'case_type_id' => $caseType->id,
            'source_type' => 'ward', 'created_by' => $user->id, 'raw_notes' => 'x', 'diagnosis' => 'x', 'patient_status' => 'civilian',
            'zone' => 'in_area', 'status' => Referral::STATUS_IN_PROGRESS, 'severity_group' => $palliative ? 'palliative' : 'green',
            'confirmed_at' => now(), 'confirmed_by' => $user->id,
        ]);
    }

    private function plan(Referral $referral, int $number = 1, string $method = 'home_visit'): FollowUpPlan
    {
        return FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => $number, 'method' => $method, 'due_date' => '2026-11-25', 'status' => 'scheduled']);
    }

    private function fullPal(): array
    {
        return [
            'qol' => 70,
            'esas' => ['pain' => 3, 'fatigue' => 5, 'nausea' => 0, 'dyspnea' => 2, 'other' => 4],
            'esas_other_text' => 'คัน',
            'dep' => ['q1' => 1, 'q2' => 0],
            'inh' => ['nutrition' => 3, 'alcohol' => 4, 'pets' => 1, 'service' => 2],
            'waist_cm' => 82.5,
            'dtx' => 110,
            'complications' => 'เบาหวาน',
            'spiritual' => 'ต้องการเสียชีวิตที่บ้าน',
            'expectations' => 'ไม่ทรมาน',
        ];
    }

    public function test_the_table_helpers_follow_the_paper_form(): void
    {
        $this->assertSame(10, count(PalliativeAssessment::ESAS));
        $this->assertSame(10, count(PalliativeAssessment::INHOMESSS));
        $this->assertSame(30, collect(PalliativeAssessment::INHOMESSS)->sum(fn ($i) => $i[2]));

        foreach ([[26, 'คุณภาพชีวิตไม่ดี'], [60, 'คุณภาพชีวิตไม่ดี'], [61, 'คุณภาพชีวิตปานกลาง'], [95, 'คุณภาพชีวิตปานกลาง'], [96, 'คุณภาพชีวิตดี'], [130, 'คุณภาพชีวิตดี']] as [$total, $label]) {
            $this->assertSame($label, PalliativeAssessment::qolLevel($total));
        }

        $this->assertSame('เยี่ยมทุก 1 เดือน', PalliativeAssessment::ppsFrequency(70));
        $this->assertSame('เยี่ยมทุก 1 เดือน', PalliativeAssessment::ppsFrequency(40));
        $this->assertStringContainsString('3 ครั้ง', PalliativeAssessment::ppsFrequency(30));
        $this->assertSame('เยี่ยมทุก 1 สัปดาห์', PalliativeAssessment::ppsFrequency(20));
        $this->assertTrue(PalliativeAssessment::depressionPositive(['q1' => 0, 'q2' => 1]));
        $this->assertFalse(PalliativeAssessment::depressionPositive(['q1' => 0, 'q2' => 0]));
    }

    public function test_seeded_palliative_rule_matches_the_pps_criteria_on_the_form(): void
    {
        $this->seed(CaseTypeSeeder::class);
        $rule = CaseType::where('slug', 'palliative-care')->first()->activeVisitRule();

        foreach ([10 => 7, 20 => 7, 30 => 7, 40 => 30, 60 => 30, 70 => 30, 100 => 30] as $pps => $days) {
            $this->assertSame($days, $rule->intervalDaysForScore($pps), "PPS $pps");
        }
    }

    public function test_palliative_form_shows_the_new_sections_and_the_adl_form_but_other_cases_do_not(): void
    {
        $plan = $this->plan($this->referral());
        $html = $this->actingAs($this->team())->get(route('follow-up-plans.record.create', $plan))->assertOk()->getContent();
        $this->assertStringContainsString('name="pal[qol]"', $html);
        $this->assertStringContainsString('name="pal[esas][pain]"', $html);
        $this->assertStringContainsString('name="pal[inh][service]"', $html);
        $this->assertStringContainsString('name="pal[waist_cm]"', $html);
        $this->assertStringContainsString('name="adl[10]"', $html);
        $this->assertDoesNotMatchRegularExpression('/name="adl\[1\]"[^>]*disabled/', $html);

        $other = $this->plan($this->referral(false, 'H-OTHER'));
        $htmlOther = $this->actingAs($this->team())->get(route('follow-up-plans.record.create', $other))->assertOk()->getContent();
        $this->assertStringNotContainsString('name="pal[qol]"', $htmlOther);
    }

    public function test_a_visit_saves_the_whole_assessment_and_a_call_drops_waist_and_dtx(): void
    {
        $plan = $this->plan($this->referral());
        $adl = collect(range(1, 10))->mapWithKeys(fn ($n) => [$n => min(1, BarthelAdl::itemMax($n))])->all();

        $this->actingAs($this->team())->post(route('follow-up-plans.record.store', $plan), [
            'method' => 'home_visit', 'visited_at' => '2026-11-23 09:00', 'raw_notes' => 'เยี่ยมบ้าน', 'pps_score' => 50,
            'pal' => $this->fullPal(), 'adl' => $adl,
        ])->assertSessionHasNoErrors();

        $record = $plan->fresh()->record;
        $this->assertSame(70, $record->palliative_assessment['qol']);
        $this->assertSame(5, $record->palliative_assessment['esas']['fatigue']);
        $this->assertSame(0, $record->palliative_assessment['esas']['nausea']);
        $this->assertArrayNotHasKey('anxiety', $record->palliative_assessment['esas']);
        $this->assertSame('คัน', $record->palliative_assessment['esas_other_text']);
        $this->assertSame(1, $record->palliative_assessment['dep']['q1']);
        $this->assertSame(4, $record->palliative_assessment['inh']['alcohol']);
        $this->assertEquals(82.5, $record->palliative_assessment['waist_cm']);
        $this->assertSame(110, $record->palliative_assessment['dtx']);
        $this->assertSame('ต้องการเสียชีวิตที่บ้าน', $record->palliative_assessment['spiritual']);
        $this->assertSame(10, $record->adlTotal());

        $callPlan = $this->plan($this->referral(true, 'H-PAL2'), 1, 'phone_call');
        $this->actingAs($this->team())->post(route('follow-up-plans.record.store', $callPlan), [
            'method' => 'phone_call', 'raw_notes' => 'โทร', 'pal' => $this->fullPal(),
        ])->assertSessionHasNoErrors();
        $call = $callPlan->fresh()->record->palliative_assessment;
        $this->assertSame(70, $call['qol']);
        $this->assertArrayNotHasKey('waist_cm', $call);
        $this->assertArrayNotHasKey('dtx', $call);
    }

    public function test_an_empty_assessment_is_not_stored_and_other_case_types_ignore_it(): void
    {
        $plan = $this->plan($this->referral());
        $this->actingAs($this->team())->post(route('follow-up-plans.record.store', $plan), [
            'method' => 'phone_call', 'raw_notes' => 'โทร', 'pal' => ['qol' => '', 'esas' => ['pain' => ''], 'dep' => ['q1' => '']],
        ])->assertSessionHasNoErrors();
        $this->assertNull($plan->fresh()->record->palliative_assessment);

        $other = $this->plan($this->referral(false, 'H-OTHER'));
        $this->actingAs($this->team())->post(route('follow-up-plans.record.store', $other), [
            'method' => 'phone_call', 'raw_notes' => 'โทร', 'pal' => $this->fullPal(),
        ])->assertSessionHasNoErrors();
        $this->assertNull($other->fresh()->record->palliative_assessment);
    }

    public function test_out_of_range_values_are_refused(): void
    {
        $team = $this->team();
        foreach ([['qol' => 20], ['qol' => 131], ['esas' => ['pain' => 11]], ['inh' => ['pets' => 2]], ['inh' => ['service' => 4]], ['dep' => ['q1' => 2]]] as $pal) {
            $plan = $this->plan($this->referral(true, 'H-X'.mt_rand()));
            $this->actingAs($team)->post(route('follow-up-plans.record.store', $plan), [
                'method' => 'phone_call', 'raw_notes' => 'โทร', 'pal' => $pal,
            ])->assertSessionHasErrors();
            $this->assertNull($plan->fresh()->record);
        }
    }

    public function test_the_decision_page_shows_the_assessment_with_the_previous_comparison_and_the_9q_hint(): void
    {
        $referral = $this->referral();
        $first = $this->plan($referral, 1);
        FollowUpRecord::create(['follow_up_plan_id' => $first->id, 'method' => 'phone_call', 'performed_by' => $this->team()->id, 'visited_at' => '2026-11-10 09:00', 'raw_notes' => 'ครั้งแรก', 'pps_score' => 60,
            'palliative_assessment' => ['qol' => 62, 'esas' => ['pain' => 6, 'fatigue' => 5]]]);
        $second = $this->plan($referral, 2);
        FollowUpRecord::create(['follow_up_plan_id' => $second->id, 'method' => 'phone_call', 'performed_by' => $this->team()->id, 'visited_at' => '2026-11-24 09:00', 'raw_notes' => 'ครั้งสอง', 'pps_score' => 50,
            'palliative_assessment' => ['qol' => 70, 'esas' => ['pain' => 3, 'fatigue' => 5], 'dep' => ['q1' => 1, 'q2' => 0], 'inh' => ['service' => 2], 'spiritual' => 'อยากอยู่บ้าน']]);

        $this->actingAs($this->team())->get(route('follow-up-plans.review', $second))->assertOk()
            ->assertSee('ผลประเมิน Palliative Care')
            ->assertSee('70 / 130 · คุณภาพชีวิตปานกลาง', false)
            ->assertSee('ครั้งก่อน 62 ↑', false)
            ->assertSee('ก่อน 6 ↓', false)
            ->assertSee('ก่อน 5 =', false)
            ->assertSee('ประเมิน 9Q ต่อ')
            ->assertSee('อยากอยู่บ้าน')
            ->assertSee('PPS Score');
    }
}
