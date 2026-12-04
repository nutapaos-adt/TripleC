<?php

namespace Tests\Feature;

use App\Models\CaseType;
use App\Models\FollowUpPlan;
use App\Models\FollowUpRecord;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\User;
use App\Models\Ward;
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

    public function test_the_visit_results_list_shows_the_latest_condition_and_one_button_to_the_visit_results(): void
    {
        $plan = $this->confirmedCase('postpartum', [
            'raw_notes' => 'ทารกตัวเหลืองที่หน้าและอก ดูดนมได้ดี',
            'vital_signs' => ['temp' => 38.5],
            'postpartum_assessment' => ['visit_no' => 1, 'baby' => ['jaundice' => 'yes']],
        ]);
        FollowUpPlan::create(['referral_id' => $plan->referral_id, 'plan_number' => 2, 'method' => 'phone_call', 'due_date' => '2026-12-20', 'status' => 'scheduled']);
        $viewer = User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);

        $html = $this->actingAs($viewer)->get(route('ward.visit-results'))->assertOk()->getContent();

        $this->assertStringContainsString(route('ward.visit-results.show', $plan->referral), $html);
        $this->assertStringContainsString('ทารกตัวเหลือง', $html);
        $this->assertStringContainsString('ดูดนมได้ดี', $html);
        $this->assertStringContainsString('20/12/2569', $html);
        $this->assertStringNotContainsString(route('follow-up-plans.review', $plan), $html);
    }

    public function test_ward_staff_can_read_their_wards_visit_results_but_not_another_wards(): void
    {
        $ward = Ward::factory()->create();
        $plan = $this->confirmedCase('med', ['ai_analysis' => ['risk_detected' => true, 'risk_summary' => 'ข้อความร่างจาก AI ห้ามโชว์', 'recommendation' => 'x']]);
        $plan->referral->update(['ward_id' => $ward->id]);
        $mine = User::factory()->create(['role' => User::ROLE_WARD_STAFF, 'ward_id' => $ward->id]);
        $other = User::factory()->create(['role' => User::ROLE_WARD_STAFF, 'ward_id' => Ward::factory()->create()->id]);

        $this->actingAs($mine)->get(route('ward.visit-results'))->assertOk()->assertSee('ผู้ป่วยทดสอบหน้าเคส');
        $this->actingAs($mine)->get(route('ward.visit-results.show', $plan->referral))->assertOk()
            ->assertSee('บันทึกข้อความ')->assertSee('การตัดสินใจของพยาบาล')->assertDontSee('ข้อความร่างจาก AI ห้ามโชว์');
        $this->actingAs($other)->get(route('ward.visit-results.show', $plan->referral))->assertForbidden();
    }

    public function test_the_detail_page_lists_every_visit_newest_first_and_404s_when_there_is_none(): void
    {
        $first = $this->confirmedCase('med', ['raw_notes' => 'ครั้งแรก ไข้ต่ำ']);
        $second = FollowUpPlan::create(['referral_id' => $first->referral_id, 'plan_number' => 2, 'method' => 'phone_call', 'due_date' => '2026-12-08', 'status' => 'done']);
        FollowUpRecord::create(['follow_up_plan_id' => $second->id, 'method' => 'phone_call', 'performed_by' => $first->record->performed_by, 'visited_at' => '2026-12-08 09:00', 'raw_notes' => 'ครั้งหลัง อาการดีขึ้น']);
        $viewer = User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);

        $html = $this->actingAs($viewer)->get(route('ward.visit-results.show', $first->referral))->assertOk()->getContent();
        $this->assertLessThan(strpos($html, 'ครั้งแรก ไข้ต่ำ'), strpos($html, 'ครั้งหลัง อาการดีขึ้น'));
        $this->assertStringContainsString('รอพยาบาลทีมเยี่ยมบ้านยืนยันการตัดสินใจ', $html);

        $patient = Patient::create(['hn' => 'H-none', 'name' => 'ยังไม่เคยเยี่ยม', 'zone' => 'in_area']);
        $empty = Referral::create(['patient_id' => $patient->id, 'case_type_id' => $first->referral->case_type_id, 'source_type' => 'ward', 'created_by' => $viewer->id, 'raw_notes' => 'x', 'diagnosis' => 'x', 'patient_status' => 'civilian', 'zone' => 'in_area', 'status' => Referral::STATUS_IN_PROGRESS, 'severity_group' => 'green']);
        $this->actingAs($viewer)->get(route('ward.visit-results.show', $empty))->assertNotFound();
    }

    public function test_the_visit_results_menu_stays_highlighted_on_the_detail_page(): void
    {
        $plan = $this->confirmedCase('med', []);
        $viewer = User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);

        $html = $this->actingAs($viewer)->get(route('ward.visit-results.show', $plan->referral))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/class="nav-item[^"]*active[^"]*"[^>]*title="ติดตามผลการเยี่ยม"/', $html);
    }
    public function test_patient_search_ignores_title_prefix_spaces_and_dots_on_both_pages(): void
    {
        $viewer = User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);
        foreach (['สมศักดิ์ ใจดี', 'นาง สมศักดิ์ ใจดี', 'น.ส.สมศักดิ์ ใจดี'] as $i => $name) {
            $plan = $this->confirmedCase('med', []);
            $plan->referral->patient->update(['name' => $name, 'hn' => 'S'.$i, 'phone' => '081-234-567'.$i]);
        }
        $other = $this->confirmedCase('med', []);
        $other->referral->patient->update(['name' => 'ผู้ป่วยอีกคน', 'hn' => 'ZZ9', 'phone' => '0999999999']);

        foreach (['นางสมศักดิ์', 'สมศักดิ์', 'นาง สมศักดิ์', 'นส.สมศักดิ์ ใจดี', 'นางสาวสมศักดิ์'] as $term) {
            $visitResults = $this->actingAs($viewer)->get(route('ward.visit-results', ['q' => $term]))->assertOk();
            $this->assertSame(3, $visitResults->viewData('rows')->total(), 'ค้น "'.$term.'" ในหน้าติดตามผลการเยี่ยม');

            $cases = $this->actingAs($viewer)->get(route('referrals.index', ['q' => $term]))->assertOk();
            $this->assertSame(3, $cases->viewData('referrals')->total(), 'ค้น "'.$term.'" ในหน้ารายการเคส');
        }

        // HN และเบอร์โทร (มี/ไม่มีขีด)
        $this->assertSame(1, $this->actingAs($viewer)->get(route('ward.visit-results', ['q' => 'ZZ9']))->viewData('rows')->total());
        $this->assertSame(1, $this->actingAs($viewer)->get(route('referrals.index', ['q' => '0812345670']))->viewData('referrals')->total());
        $this->assertSame(1, $this->actingAs($viewer)->get(route('referrals.index', ['q' => '081-234-5671']))->viewData('referrals')->total());
    }

    public function test_the_top_search_box_searches_the_visit_results_page_when_you_are_on_it_and_a_miss_explains_why(): void
    {
        $viewer = User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);
        $this->confirmedCase('med', []);

        $html = $this->actingAs($viewer)->get(route('ward.visit-results', ['q' => 'นางไม่มีชื่อนี้']))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<form method="GET" action="'.preg_quote(route('ward.visit-results'), '/').'" class="topbar-search"/', $html);
        $this->assertStringContainsString('ไม่พบผู้ป่วยที่ตรงกับ', $html);
        $this->assertStringContainsString('ยังไม่เคยได้รับการเยี่ยม', $html);
        $this->assertStringContainsString(e(route('referrals.index', ['q' => 'นางไม่มีชื่อนี้'])), $html);
    }
    public function test_a_ward_sees_visit_results_of_its_patient_even_when_the_visit_was_recorded_on_another_sources_referral(): void
    {
        $opdWard = Ward::factory()->create();
        $myWard = Ward::factory()->create();
        $otherWard = Ward::factory()->create();

        // ผู้ป่วยคนเดียวกัน: หอเราเคยส่ง (ยังไม่มีผลเยี่ยม) แต่ผลเยี่ยมบันทึกที่ใบของห้องตรวจ OPD
        $visitedPlan = $this->confirmedCase('med', ['raw_notes' => 'เยี่ยมแล้ว ผู้ป่วยอาการดี']);
        $visited = $visitedPlan->referral;
        $visited->update(['ward_id' => $opdWard->id]);
        Referral::create([
            'patient_id' => $visited->patient_id, 'case_type_id' => $visited->case_type_id, 'source_type' => 'ward', 'ward_id' => $myWard->id,
            'created_by' => $visited->created_by, 'raw_notes' => 'x', 'diagnosis' => 'x', 'patient_status' => 'civilian', 'zone' => 'in_area',
            'status' => Referral::STATUS_PLAN_CONFIRMED, 'severity_group' => 'green',
        ]);

        $mine = User::factory()->create(['role' => User::ROLE_WARD_STAFF, 'ward_id' => $myWard->id]);
        $other = User::factory()->create(['role' => User::ROLE_WARD_STAFF, 'ward_id' => $otherWard->id]);

        $list = $this->actingAs($mine)->get(route('ward.visit-results', ['q' => 'ผู้ป่วยทดสอบหน้าเคส']))->assertOk();
        $this->assertSame(1, $list->viewData('rows')->total());
        $this->actingAs($mine)->get(route('ward.visit-results.show', $visited))->assertOk()->assertSee('เยี่ยมแล้ว ผู้ป่วยอาการดี');
        // ข้อมูลเคสของใบแหล่งอื่นยังเปิดไม่ได้ และหอที่ไม่เคยส่งผู้ป่วยคนนี้เห็นอะไรไม่ได้
        $this->actingAs($mine)->get(route('referrals.show', $visited))->assertForbidden();
        $this->assertSame(0, $this->actingAs($other)->get(route('ward.visit-results'))->viewData('rows')->total());
        $this->actingAs($other)->get(route('ward.visit-results.show', $visited))->assertForbidden();
    }

    public function test_the_review_page_hides_the_ai_draft_once_the_nurse_has_confirmed_but_shows_it_while_waiting(): void
    {
        $ai = ['risk_detected' => false, 'recommendation' => 'คำแนะนำร่างจาก AI ข้อความทดสอบ'];
        $plan = $this->confirmedCase('med', ['ai_analysis' => $ai]);
        $nurse = User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);

        $this->actingAs($nurse)->get(route('follow-up-plans.review', $plan))->assertOk()
            ->assertSee('การตัดสินใจของพยาบาล')->assertDontSee('ร่างจาก AI — ยังไม่ยืนยัน')->assertDontSee('คำแนะนำร่างจาก AI ข้อความทดสอบ');

        $plan->record->update(['nurse_decision' => null, 'confirmed_at' => null, 'confirmed_by' => null]);
        $this->actingAs($nurse)->get(route('follow-up-plans.review', $plan))->assertOk()
            ->assertSee('ร่างจาก AI — ยังไม่ยืนยัน')->assertSee('คำแนะนำร่างจาก AI ข้อความทดสอบ');
    }
}
