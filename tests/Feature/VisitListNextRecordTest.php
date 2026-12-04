<?php

namespace Tests\Feature;

use App\Models\CaseType;
use App\Models\FollowUpPlan;
use App\Models\FollowUpRecord;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class VisitListNextRecordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-04 10:00:00');
    }

    private function team(): User
    {
        return User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);
    }

    private function openCase(string $name, string $hn, bool $confirmedVisit, bool $withNextPlan): array
    {
        $user = User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);
        $patient = Patient::create(['hn' => $hn, 'name' => $name, 'zone' => 'in_area']);
        $caseType = CaseType::firstOrCreate(['slug' => 'med'], ['name' => 'อายุรกรรม']);
        $referral = Referral::create([
            'patient_id' => $patient->id, 'case_type_id' => $caseType->id, 'source_type' => 'ward', 'created_by' => $user->id,
            'raw_notes' => 'x', 'diagnosis' => 'หัวใจล้มเหลวเรื้อรัง', 'patient_status' => 'civilian', 'zone' => 'in_area',
            'status' => Referral::STATUS_IN_PROGRESS, 'severity_group' => 'green', 'confirmed_at' => now(), 'confirmed_by' => $user->id,
            'confirmed_summary' => ['main_problem' => 'หอบเหนื่อย', 'risk_signals' => ['ติดตามออกซิเจนที่บ้าน']],
        ]);
        $first = FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => 1, 'method' => 'home_visit', 'due_date' => '2026-11-25', 'status' => 'done']);
        FollowUpRecord::create(array_merge([
            'follow_up_plan_id' => $first->id, 'method' => 'home_visit', 'performed_by' => $user->id,
            'visited_at' => '2026-11-25 09:00', 'raw_notes' => 'เยี่ยมครั้งแรกอาการคงที่',
        ], $confirmedVisit ? ['nurse_decision' => 'repeat', 'confirmed_by' => $user->id, 'confirmed_at' => now()] : []));
        $next = $withNextPlan
            ? FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => 2, 'method' => 'home_visit', 'due_date' => '2026-12-20', 'status' => 'scheduled'])
            : null;

        return [$referral, $first, $next];
    }

    public function test_a_visited_row_of_an_open_case_offers_recording_the_next_visit(): void
    {
        [, , $next] = $this->openCase('นายมีนัดต่อ ทดสอบ', 'HN-A1', true, true);

        $this->actingAs($this->team())->get(route('follow-up-plans.index', ['status' => 'done']))
            ->assertOk()
            ->assertSee('บันทึกครั้งที่ 2')
            ->assertSee(route('follow-up-plans.record.create', $next), false);
    }

    public function test_a_visited_row_without_a_next_plan_says_why(): void
    {
        $this->openCase('นายรอตัดสินใจ ทดสอบ', 'HN-B1', false, false);
        $this->openCase('นายไม่มีนัด ทดสอบ', 'HN-B2', true, false);

        $this->actingAs($this->team())->get(route('follow-up-plans.index', ['status' => 'done']))
            ->assertOk()
            ->assertSee('รอพยาบาลตัดสินใจ')
            ->assertSee('ยังไม่มีนัดถัดไป');
    }

    public function test_the_visit_list_can_be_searched_by_name_or_hn(): void
    {
        $this->openCase('นายสมชาย ค้นหา', 'HN-C1', true, true);
        $this->openCase('นางสมหญิง อีกคน', 'HN-C2', true, true);
        $team = $this->team();

        $this->actingAs($team)->get(route('follow-up-plans.index', ['q' => 'สมชาย']))
            ->assertOk()->assertSee('นายสมชาย ค้นหา')->assertDontSee('นางสมหญิง อีกคน');
        $this->actingAs($team)->get(route('follow-up-plans.index', ['q' => 'HN-C2']))
            ->assertOk()->assertSee('นางสมหญิง อีกคน')->assertDontSee('นายสมชาย ค้นหา');
    }

    public function test_the_record_form_shows_the_case_background_and_previous_visit(): void
    {
        [, , $next] = $this->openCase('นายดูข้อมูล ทดสอบ', 'HN-D1', true, true);

        $this->actingAs($this->team())->get(route('follow-up-plans.record.create', $next))
            ->assertOk()
            ->assertSee('ข้อมูลเคส')
            ->assertSee('หัวใจล้มเหลวเรื้อรัง')
            ->assertSee('ติดตามออกซิเจนที่บ้าน')
            ->assertSee('เยี่ยมครั้งแรกอาการคงที่');
    }
}
