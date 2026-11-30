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
 * รายงานประจำเดือน: ทะเบียนตอบกลับเดิมนับตามเดือนที่ส่งต่อ ทำให้เคสที่ส่งต่อเดือนก่อนแต่เยี่ยมเดือนนี้ไม่ขึ้น — ส่วน 6.2 แสดงเคสเหล่านี้
 */
class MonthlyReportContinuingVisitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-30 10:00:00');
    }

    private function referral(string $name, string $createdAt): Referral
    {
        $user = User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);
        $patient = Patient::create(['hn' => 'HN-'.uniqid(), 'name' => $name, 'zone' => 'out_area']);
        $caseType = CaseType::firstOrCreate(['slug' => 'ortho'], ['name' => 'กระดูกและข้อ']);
        $referral = Referral::create([
            'patient_id' => $patient->id, 'case_type_id' => $caseType->id, 'source_type' => 'ward', 'created_by' => $user->id,
            'raw_notes' => 'หอฝากติดตามแผล', 'diagnosis' => 'TKA', 'patient_status' => 'civilian', 'zone' => 'out_area',
            'status' => Referral::STATUS_IN_PROGRESS, 'severity_group' => 'yellow',
        ]);
        $referral->forceFill(['created_at' => $createdAt])->save();

        return $referral;
    }

    private function visit(Referral $referral, int $number, string $visitedAt, string $notes, string $method = 'phone_call'): FollowUpRecord
    {
        $plan = FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => $number, 'method' => $method, 'due_date' => substr($visitedAt, 0, 10), 'status' => 'done']);

        return FollowUpRecord::create(['follow_up_plan_id' => $plan->id, 'method' => $method, 'performed_by' => $this->team()->id, 'visited_at' => $visitedAt, 'raw_notes' => $notes]);
    }

    private function team(): User
    {
        return User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);
    }

    public function test_cases_referred_earlier_but_visited_this_month_are_listed_in_the_continuing_register(): void
    {
        $old = $this->referral('นางเฉลียว ส่งต่อตุลา', '2026-10-21 09:00');
        $this->visit($old, 1, '2026-11-05 10:00', 'โทรครั้งแรก แผลแห้งดี');
        $this->visit($old, 2, '2026-11-20 10:00', 'โทรครั้งที่สอง เดินได้เองแล้ว');

        $newOne = $this->referral('นายส่งต่อพฤศจิกา', '2026-11-03 09:00');
        $this->visit($newOne, 1, '2026-11-10 10:00', 'เยี่ยมครั้งแรก', 'home_visit');

        $notThisMonth = $this->referral('นายเยี่ยมตุลาเท่านั้น', '2026-10-02 09:00');
        $this->visit($notThisMonth, 1, '2026-10-12 10:00', 'เยี่ยมเดือนก่อน');

        $report = app(VisitReportService::class)->monthlyReport(Carbon::parse('2026-11-01'));

        // 6.1 เดิม: เฉพาะเคสที่ส่งต่อในเดือนนี้
        $this->assertSame(['นายส่งต่อพฤศจิกา'], array_column($report['case_log'], 'patient_name'));
        // 6.2 ใหม่: เคสที่ส่งต่อก่อนเดือนนี้และมีการเยี่ยม/โทรในเดือนนี้ — ไม่รวมเคสที่เยี่ยมเฉพาะเดือนอื่น
        $this->assertSame(['นางเฉลียว ส่งต่อตุลา'], array_column($report['continuing_log'], 'patient_name'));
        $row = $report['continuing_log'][0];
        $this->assertSame(2, $row['visit_count']);
        $this->assertStringContainsString('ครั้งที่ 1', $row['visit_result']);
        $this->assertStringContainsString('แผลแห้งดี', $row['visit_result']);
        $this->assertStringContainsString('เดินได้เองแล้ว', $row['visit_result']);
        $this->assertSame('2026-11-20', $row['visited_at']->toDateString());
    }

    public function test_report_page_shows_the_continuing_register_and_a_deleted_record_is_left_out(): void
    {
        $old = $this->referral('นางเฉลียว ส่งต่อตุลา', '2026-10-21 09:00');
        $this->visit($old, 1, '2026-11-05 10:00', 'โทรครั้งแรก แผลแห้งดี');
        $voided = $this->visit($old, 2, '2026-11-20 10:00', 'บันทึกผิดที่ถูกลบ');
        $voided->delete();

        $response = $this->actingAs($this->team())->get(route('reports.monthly', ['month' => '2026-11']))->assertOk();

        $response->assertSee('6.2 เยี่ยม/โทรติดตามต่อเนื่อง')->assertSee('นางเฉลียว ส่งต่อตุลา')->assertSee('แผลแห้งดี')
            ->assertSee('เยี่ยมต่อเนื่อง')->assertDontSee('บันทึกผิดที่ถูกลบ');
        $this->assertCount(1, $response->viewData('report')['continuing_log']);
        // ไม่มีใบส่งต่อที่สร้างในเดือน แต่มีเคสเยี่ยมต่อเนื่อง → ยังแสดงรายงาน (ไม่ใช่ "ไม่มีข้อมูล")
        $response->assertDontSee('ไม่มีข้อมูลสำหรับเดือนนี้');
    }

    public function test_table_one_splits_sent_and_actual_visits_into_first_time_and_continuing(): void
    {
        // A: ส่งต่อ ต.ค. นอกเขต โทร 2 ครั้งใน พ.ย. → ต่อเนื่อง (ส่งเยี่ยม+เยี่ยมจริง)
        $a = $this->referral('นางเฉลียว ส่งต่อตุลา', '2026-10-21 09:00');
        $this->visit($a, 1, '2026-11-05 10:00', 'โทร 1');
        $this->visit($a, 2, '2026-11-20 10:00', 'โทร 2');
        // B: ส่งต่อ พ.ย. ในเขต เยี่ยมแล้ว → ครั้งแรก (ส่งเยี่ยม+เยี่ยมจริง) ; ผลที่ถูกลบไม่มีผลกับตัวเลข
        $b = $this->referral('นายใหม่ในเขต', '2026-11-03 09:00');
        $b->update(['zone' => 'in_area']);
        $this->visit($b, 1, '2026-11-10 10:00', 'เยี่ยมบ้าน', 'home_visit');
        $this->visit($b, 2, '2026-11-25 10:00', 'ลบแล้ว')->delete();
        // C: เยี่ยมเฉพาะเดือน ต.ค. และไม่มีนัดใน พ.ย. → ไม่นับ
        $c = $this->referral('นายเดือนอื่น', '2026-10-02 09:00');
        $this->visit($c, 1, '2026-10-12 10:00', 'เดือนก่อน');
        // D: ส่งต่อ ต.ค. ในเขต มีนัดครั้งที่ 2 ครบกำหนด พ.ย. แต่ยังไม่ได้เยี่ยม → ต่อเนื่อง (ส่งเยี่ยม) แต่ไม่ใช่เยี่ยมจริง
        $d = $this->referral('นางรอนัดต่อเนื่อง', '2026-10-05 09:00');
        $d->update(['zone' => 'in_area']);
        $this->visit($d, 1, '2026-10-10 10:00', 'เยี่ยมเดือนก่อน');
        FollowUpPlan::create(['referral_id' => $d->id, 'plan_number' => 2, 'method' => 'home_visit', 'due_date' => '2026-11-20', 'status' => 'scheduled']);
        // E: ส่งต่อ พ.ย. นอกเขต ยังไม่ได้เยี่ยม → ครั้งแรก (ส่งเยี่ยม) แต่ไม่ใช่เยี่ยมจริง
        $this->referral('นายรอเยี่ยมใหม่', '2026-11-20 09:00');

        $t = app(VisitReportService::class)->monthlyReport(Carbon::parse('2026-11-01'))['visit_timeliness_table'];

        $pick = fn (array $row) => [$row['sent_first'], $row['sent_continuing'], $row['sent_total'], $row['done_first'], $row['done_continuing'], $row['done_total']];
        $this->assertSame([1, 1, 2, 1, 0, 1], $pick($t['in_area']));
        $this->assertSame([1, 1, 2, 0, 1, 1], $pick($t['out_area']));
        $this->assertSame([2, 2, 4, 1, 1, 2], $pick($t['combined']));
        // ค่าเดิมของตาราง (นับตามเดือนที่ส่งต่อ) ไม่เปลี่ยน
        $this->assertSame(2, $t['combined']['total_referred']);
        $this->assertSame(1, $t['combined']['visited_actual']);
        $this->assertSame(1, $t['combined']['waiting']);

        $response = $this->actingAs($this->team())->get(route('reports.monthly', ['month' => '2026-11']))->assertOk();
        $response->assertSee('stk-sub', false)->assertSee('ต่อเนื่อง')->assertDontSee('1.1 ผลงานเยี่ยมจริงในเดือน');
    }

    public function test_a_month_with_no_activity_at_all_still_shows_the_empty_state(): void
    {
        $this->actingAs($this->team())->get(route('reports.monthly', ['month' => '2026-11']))->assertOk()->assertSee('ไม่มีข้อมูลสำหรับเดือนนี้');
    }
}
