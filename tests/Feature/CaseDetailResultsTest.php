<?php

namespace Tests\Feature;

use App\Models\CaseType;
use App\Models\FollowUpPlan;
use App\Models\FollowUpRecord;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * หน้ารายละเอียดเคสต้องแสดงผลประเมินที่บันทึกแบบมีโครงสร้าง (ผ่าตัดเข่า/หลังคลอด) ไม่ใช่แค่ข้อความ
 * และปุ่ม "ดูรายละเอียด" ในหน้าติดตามผลการเยี่ยมต้องพาไปผลติดตามล่าสุดของเคสนั้นทุกแถว
 */
class CaseDetailResultsTest extends TestCase
{
    use RefreshDatabase;

    private function confirmedCase(string $slug, array $recordOverrides): FollowUpPlan
    {
        $user = User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);
        $patient = Patient::create(['hn' => 'H-'.uniqid(), 'name' => 'ผู้ป่วยทดสอบหน้าเคส', 'zone' => 'in_area']);
        $caseType = CaseType::firstOrCreate(['slug' => $slug], ['name' => $slug]);
        $referral = Referral::create([
            'patient_id' => $patient->id, 'case_type_id' => $caseType->id, 'source_type' => 'ward', 'created_by' => $user->id,
            'raw_notes' => 'x', 'diagnosis' => 'x', 'patient_status' => 'civilian', 'zone' => 'in_area', 'status' => Referral::STATUS_IN_PROGRESS,
            'severity_group' => 'green', 'confirmed_at' => now(), 'confirmed_by' => $user->id,
        ]);
        $plan = FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => 1, 'method' => 'home_visit', 'due_date' => '2026-12-01', 'status' => 'done']);
        FollowUpRecord::create($recordOverrides + [
            'follow_up_plan_id' => $plan->id, 'method' => 'home_visit', 'performed_by' => $user->id, 'visited_at' => '2026-12-01 10:00',
            'raw_notes' => 'บันทึกข้อความ', 'nurse_decision' => 'repeat', 'confirmed_at' => now(), 'confirmed_by' => $user->id,
        ]);

        return $plan;
    }

    public function test_the_case_page_shows_the_structured_knee_and_postpartum_results(): void
    {
        $viewer = User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);

        $knee = $this->confirmedCase('orthopedics-tka', ['tka_assessment' => ['wound' => ['dry'], 'wound_care' => 'clinic', 'wound_care_place' => 'รพ.สต.ทดสอบ', 'pain_score' => 5, 'flexion' => 'gt90']]);
        $this->actingAs($viewer)->get(route('referrals.show', $knee->referral))->assertOk()
            ->assertSee('ผลประเมินหลังผ่าตัดเปลี่ยนข้อเข่า (TKR/UKA)')->assertSee('ทำแผลที่สถานพยาบาล (รพ.สต.ทดสอบ)')->assertSee('5 / 10')->assertSee('มากกว่า 90 องศา');

        $mother = $this->confirmedCase('postpartum', ['postpartum_assessment' => ['visit_no' => 1, 'baby' => ['jaundice' => 'yes', 'weight_kg' => 3.2]]]);
        $this->actingAs($viewer)->get(route('referrals.show', $mother->referral))->assertOk()
            ->assertSee('ทารกตัวเหลือง')->assertSee('น้ำหนัก 3.2 กก.')->assertSee('เปิดหน้าผลติดตามฉบับเต็ม');
    }

    public function test_the_visit_results_page_details_button_opens_the_latest_follow_up_result_even_when_no_risk(): void
    {
        $plan = $this->confirmedCase('med', ['risk_flag' => false]);
        $viewer = User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);

        $html = $this->actingAs($viewer)->get(route('ward.visit-results'))->assertOk()->getContent();

        $this->assertStringContainsString(e(route('follow-up-plans.review', [$plan, 'from' => 'visit-results'])), $html);
        $this->assertStringContainsString(route('referrals.show', $plan->referral), $html);
    }

    public function test_opening_a_result_from_the_visit_results_menu_keeps_that_menu_highlighted(): void
    {
        $plan = $this->confirmedCase('med', []);
        $viewer = User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);
        $active = fn (string $html) => preg_match('/class="[^"]*active[^"]*"[^>]*href="[^"]*"[^>]*>.*?<\/a>/s', $html, $m) ? $m[0] : '';

        $fromMenu = $this->actingAs($viewer)->get(route('follow-up-plans.review', [$plan, 'from' => 'visit-results']))->assertOk()->getContent();
        $this->assertStringContainsString('ติดตามผลการเยี่ยม', $active($fromMenu));

        $normal = $this->actingAs($viewer)->get(route('follow-up-plans.review', $plan))->assertOk()->getContent();
        $this->assertStringContainsString('บันทึกการเยี่ยมบ้าน', $active($normal));
    }
}
