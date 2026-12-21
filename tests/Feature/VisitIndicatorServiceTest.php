<?php

namespace Tests\Feature;

use App\Models\CaseType;
use App\Models\FollowUpPlan;
use App\Models\FollowUpRecord;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\User;
use App\Services\VisitIndicatorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ตัวชี้วัดของหน้า "สรุปข้อมูลสำคัญงานเยี่ยมบ้าน" — นิยามตามที่ตกลงกับทีม (prototypes/v7-visit-summary/MANIFEST.md)
 */
class VisitIndicatorServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $team;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-20 10:00:00');
        $this->team = User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);
    }

    private function referral(string $slug, array $attrs = [], array $patient = []): Referral
    {
        $caseType = CaseType::firstOrCreate(['slug' => $slug], ['name' => $slug]);
        $p = Patient::create($patient + ['hn' => 'V'.uniqid(), 'name' => 'ผู้ป่วยตัวชี้วัด', 'zone' => 'in_area']);

        $referral = Referral::create($attrs + [
            'patient_id' => $p->id, 'case_type_id' => $caseType->id, 'source_type' => 'ward', 'created_by' => $this->team->id,
            'raw_notes' => 'x', 'diagnosis' => 'x', 'patient_status' => 'civilian', 'zone' => 'in_area',
            'status' => Referral::STATUS_IN_PROGRESS, 'severity_group' => 'green', 'confirmed_by' => $this->team->id, 'confirmed_at' => now(),
        ]);
        $referral->created_at = $attrs['created_at'] ?? '2026-11-03 09:00:00';
        $referral->save();

        return $referral;
    }

    private function visit(Referral $referral, string $when, array $record = [], int $planNumber = 1): FollowUpRecord
    {
        $plan = FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => $planNumber, 'method' => 'home_visit', 'due_date' => substr($when, 0, 10), 'status' => 'done']);

        return FollowUpRecord::create($record + ['follow_up_plan_id' => $plan->id, 'method' => 'home_visit', 'performed_by' => $this->team->id, 'visited_at' => $when, 'raw_notes' => 'x']);
    }

    private function metrics(): array
    {
        return app(VisitIndicatorService::class)->monthMetrics(Carbon::parse('2026-11-01'));
    }

    public function test_working_days_skip_weekends(): void
    {
        // ศุกร์ 2026-11-06 → จันทร์ 2026-11-09 = 1 วันทำการ ; → ศุกร์ถัดไป 11-13 = 5 วันทำการ ; → จันทร์ 11-16 = 6
        $this->assertSame(1, VisitIndicatorService::workingDaysBetween(Carbon::parse('2026-11-06'), Carbon::parse('2026-11-09')));
        $this->assertSame(5, VisitIndicatorService::workingDaysBetween(Carbon::parse('2026-11-06'), Carbon::parse('2026-11-13')));
        $this->assertSame(6, VisitIndicatorService::workingDaysBetween(Carbon::parse('2026-11-06'), Carbon::parse('2026-11-16')));
        $this->assertSame(0, VisitIndicatorService::workingDaysBetween(Carbon::parse('2026-11-06'), Carbon::parse('2026-11-06')));
    }

    public function test_k042_counts_referrals_created_within_five_working_days_of_discharge(): void
    {
        $this->referral('med', ['discharge_date' => '2026-11-02']);   // จันทร์ → สร้าง 11-03 = 1 วันทำการ  ✔
        $this->referral('med', ['discharge_date' => '2026-10-20']);   // เกิน 5 วันทำการ ✘
        $this->referral('med');                                       // ไม่มีวันที่จำหน่าย → ไม่นับ

        $m = $this->metrics();
        $this->assertSame(50, $m['k042']);
        $this->assertSame(1, $m['k042_missing']);
    }

    public function test_k040_and_k041_use_postpartum_data_and_skip_incomplete_cases(): void
    {
        $young = $this->referral('postpartum', [], ['dob' => '2008-01-01']);   // อายุ 18 ตอนคลอด
        $this->visit($young, '2026-11-10 10:00:00', ['postpartum_assessment' => ['case' => ['delivery_date' => '2026-11-01', 'birth_weight_g' => 2400]]]);
        $adult = $this->referral('postpartum', [], ['dob' => '1995-01-01']);
        $this->visit($adult, '2026-11-10 10:00:00', ['postpartum_assessment' => ['case' => ['delivery_date' => '2026-11-01', 'birth_weight_g' => 3100]]]);
        $this->referral('postpartum', [], ['dob' => '1990-01-01']);              // ไม่มีวันคลอด/น้ำหนัก → ไม่นับ

        $m = $this->metrics();
        $this->assertSame(50, $m['k040']);
        $this->assertSame(1, $m['k040_missing']);
        $this->assertSame(50, $m['k041']);
        $this->assertSame(1, $m['k041_missing']);
    }

    public function test_complication_self_care_and_risk_counts(): void
    {
        $dm = $this->referral('med', ['underlying_disease' => 'DM, HT']);
        $this->visit($dm, '2026-11-10 10:00:00', ['complication_note' => 'แผลติดเชื้อ', 'self_care_note' => 'ฉีดอินซูลินผิดขนาด', 'risk_flag' => true, 'confirmed_at' => now(), 'nurse_decision' => 'repeat']);
        $copd = $this->referral('med', ['underlying_disease' => 'COPD']);
        $this->visit($copd, '2026-11-11 10:00:00', ['self_care_note' => 'พ่นยาไม่ถูกวิธี', 'risk_flag' => true]);   // ยังไม่ยืนยัน → ไม่นับความเสี่ยง

        $m = $this->metrics();
        $this->assertSame(1, $m['k043']);
        $this->assertSame(1, $m['k046']);
        $this->assertSame(1, $m['k047']);
        $this->assertSame(1, $m['k048']);
    }

    public function test_palliative_deaths_count_as_peaceful_and_months_without_deaths_are_empty(): void
    {
        $dead = $this->referral('palliative-care', ['severity_group' => 'palliative', 'status' => Referral::STATUS_CLOSED, 'closed_at' => '2026-11-15 10:00:00', 'close_reason' => 'deceased']);
        $this->referral('palliative-care', ['severity_group' => 'palliative', 'status' => Referral::STATUS_CLOSED, 'closed_at' => '2026-11-16 10:00:00', 'close_reason' => 'recovered']);
        $this->referral('med', ['status' => Referral::STATUS_CLOSED, 'closed_at' => '2026-11-17 10:00:00', 'close_reason' => 'deceased']);   // ไม่ใช่ Palliative → ไม่นับ

        $m = $this->metrics();
        $this->assertSame(1, $m['k058']);
        $this->assertSame(100, $m['k059']);

        $october = app(VisitIndicatorService::class)->monthMetrics(Carbon::parse('2026-10-01'));
        $this->assertSame(0, $october['k058']);
        $this->assertNull($october['k059']);
        $this->assertNotNull($dead->id);
    }

    public function test_k053_counts_visits_with_pps_esas_and_inhomesss(): void
    {
        $pal = $this->referral('palliative-care', ['severity_group' => 'palliative']);
        $this->visit($pal, '2026-11-10 10:00:00', ['pps_score' => 50, 'palliative_assessment' => ['esas' => ['pain' => 3], 'inh' => ['nutrition' => 2]]], 1);
        $this->visit($pal, '2026-11-17 10:00:00', ['pps_score' => 40], 2);   // ไม่ครบ

        $m = $this->metrics();
        $this->assertSame(50, $m['k053']);
        $this->assertSame(1, $m['k051']);
        $this->assertSame(1, $m['k056']);   // PPS ล่าสุด 40 → ช่วง 40-60
    }

    public function test_readmit_share_comes_from_the_nurse_answers(): void
    {
        $this->referral('med', ['discharge_date' => '2026-11-01', 'readmit_28d' => true]);
        $this->referral('med', ['discharge_date' => '2026-11-01', 'readmit_28d' => false]);
        $this->referral('med', ['discharge_date' => '2026-11-01']);
        $this->referral('med');   // ไม่มีวันที่จำหน่าย → ไม่นับ

        $m = $this->metrics();
        $this->assertSame(1, $m['readmit_count']);
        $this->assertSame(3, $m['discharged_count']);
        $this->assertSame(33, $m['readmit']);
    }

    public function test_first_visit_rates(): void
    {
        $a = $this->referral('med', ['severity_group' => 'red']);       // ด่วน เยี่ยมใน 2 วัน ✔
        $this->visit($a, '2026-11-05 10:00:00');
        $b = $this->referral('med');                                    // เขียว เยี่ยมใน 20 วัน (ทัน 30 แต่เกิน 14)
        $this->visit($b, '2026-11-23 10:00:00');                        // อนาคตไม่เกิดจริง แต่ใช้วันที่ทดสอบ
        $this->referral('med');                                         // ยังไม่เยี่ยม

        $m = $this->metrics();
        $this->assertSame(100, $m['k045']);                // ด่วนในเขต 1/1
        $this->assertSame(33, $m['within14']);             // 1/3
        $this->assertSame(67, $m['within30']);             // 2/3
    }

    public function test_the_summary_page_renders_with_the_fiscal_year_table(): void
    {
        $this->referral('med');

        $response = $this->actingAs($this->team)->get(route('reports.visit-summary'))->assertOk();
        $response->assertSee('สรุปข้อมูลสำคัญงานเยี่ยมบ้าน')->assertSee('ตารางสรุปตัวชี้วัด ปีงบประมาณ')->assertSee('K042', false) ;
    }
}
