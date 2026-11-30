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

    public function test_activity_table_counts_every_recorded_visit_in_the_month_regardless_of_referral_month(): void
    {
        // เคสต่อเนื่อง (ส่งต่อ ต.ค.) นอกเขต: โทร 2 ครั้งใน พ.ย. + TKA
        $old = $this->referral('นางเฉลียว ส่งต่อตุลา', '2026-10-21 09:00');
        $this->visit($old, 1, '2026-11-05 10:00', 'โทร 1');
        $this->visit($old, 2, '2026-11-20 10:00', 'โทร 2');
        // เคสใหม่ในเขต (ส่งต่อ พ.ย.): เยี่ยมบ้าน 1 ครั้ง
        $new = $this->referral('นายใหม่ในเขต', '2026-11-03 09:00');
        $new->update(['zone' => 'in_area', 'diagnosis' => 'หัวใจล้มเหลว']);
        $this->visit($new, 1, '2026-11-10 10:00', 'เยี่ยมบ้าน', 'home_visit');
        // เยี่ยมเดือนอื่น ไม่นับ
        $other = $this->referral('นายเดือนอื่น', '2026-10-02 09:00');
        $this->visit($other, 1, '2026-10-12 10:00', 'เดือนก่อน');
        // บันทึกที่ถูกลบ ไม่นับ
        $this->visit($new, 2, '2026-11-25 10:00', 'ลบแล้ว')->delete();

        $act = app(VisitReportService::class)->monthlyReport(Carbon::parse('2026-11-01'))['activity_table'];

        $this->assertSame(['patients' => 1, 'visits' => 2, 'home_visits' => 0, 'phone_calls' => 2, 'new_patients' => 0, 'continuing_patients' => 1, 'tka_patients' => 1], $act['out_area']);
        $this->assertSame(['patients' => 1, 'visits' => 1, 'home_visits' => 1, 'phone_calls' => 0, 'new_patients' => 1, 'continuing_patients' => 0, 'tka_patients' => 0], $act['in_area']);
        $this->assertSame(['patients' => 2, 'visits' => 3, 'home_visits' => 1, 'phone_calls' => 2, 'new_patients' => 1, 'continuing_patients' => 1, 'tka_patients' => 1], $act['combined']);

        $this->actingAs($this->team())->get(route('reports.monthly', ['month' => '2026-11']))->assertOk()
            ->assertSee('1.1 ผลงานเยี่ยมจริงในเดือน')->assertSee('เยี่ยมต่อเนื่อง (ส่งต่อก่อนเดือนนี้)');
    }

    public function test_a_month_with_no_activity_at_all_still_shows_the_empty_state(): void
    {
        $this->actingAs($this->team())->get(route('reports.monthly', ['month' => '2026-11']))->assertOk()->assertSee('ไม่มีข้อมูลสำหรับเดือนนี้');
    }
}
