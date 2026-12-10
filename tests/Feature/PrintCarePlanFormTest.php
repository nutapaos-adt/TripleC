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
 * หน้าพิมพ์แผนการดูแล + แบบบันทึกการเยี่ยม — ต้องมีข้อมูลที่ใช้ตอนไปเยี่ยม (อายุ เบอร์โทร) และฟอร์มกระดาษต้องตามฟอร์มในระบบตามประเภทเคส
 */
class PrintCarePlanFormTest extends TestCase
{
    use RefreshDatabase;

    private function referral(string $slug, string $caseName, string $severity = 'green', array $patient = []): Referral
    {
        $user = User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);
        $p = Patient::create($patient + ['hn' => 'PR-'.uniqid(), 'name' => 'ผู้ป่วยทดสอบพิมพ์', 'zone' => 'in_area', 'dob' => now()->subYears(30)->toDateString(), 'phone' => '081-234-5678']);
        $caseType = CaseType::firstOrCreate(['slug' => $slug], ['name' => $caseName]);

        return Referral::create([
            'patient_id' => $p->id, 'case_type_id' => $caseType->id, 'source_type' => 'ward', 'created_by' => $user->id,
            'raw_notes' => 'x', 'diagnosis' => 'x', 'patient_status' => 'civilian', 'zone' => 'in_area',
            'status' => Referral::STATUS_IN_PROGRESS, 'severity_group' => $severity, 'confirmed_at' => now(), 'confirmed_by' => $user->id,
        ]);
    }

    private function print(Referral $referral): string
    {
        return $this->actingAs(User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]))
            ->get(route('referrals.care-plan.print', $referral))->assertOk()->getContent();
    }

    public function test_page_one_shows_the_patient_age_and_phone_for_the_visit(): void
    {
        $html = $this->print($this->referral('med', 'อายุรกรรม'));

        $this->assertStringContainsString('เบอร์โทรผู้ป่วย', $html);
        $this->assertStringContainsString('081-234-5678', $html);
        $this->assertStringContainsString('30 ปี', $html);
    }

    public function test_every_form_has_the_new_problem_boxes_and_a_running_patient_header_on_each_page(): void
    {
        $html = $this->print($this->referral('med', 'อายุรกรรม'));

        $this->assertStringContainsString('เกิดภาวะแทรกซ้อนหลังจำหน่าย', $html);
        $this->assertStringContainsString('ผู้ป่วยดูแลตนเองไม่ถูกต้อง (DM, COPD)', $html);
        $this->assertStringContainsString('class="runhead"', $html);
        $this->assertStringNotContainsString('แบบติดตามการเยี่ยมหญิงหลังคลอด', $html);   // เคสทั่วไปไม่มีส่วนหลังคลอด
        $this->assertStringNotContainsString('ESAS', $html);
    }

    public function test_a_postpartum_case_gets_the_whole_postpartum_form_prefilled_from_earlier_visits(): void
    {
        $referral = $this->referral('postpartum', 'หลังคลอดและทารก');
        $plan = FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => 1, 'method' => 'home_visit', 'due_date' => today(), 'status' => 'done']);
        FollowUpRecord::create([
            'follow_up_plan_id' => $plan->id, 'method' => 'home_visit', 'performed_by' => $referral->created_by, 'visited_at' => now(), 'raw_notes' => 'x',
            'postpartum_assessment' => ['visit_no' => 1, 'case' => ['delivery' => 'normal', 'baby_sex' => 'f', 'birth_weight_g' => 3150, 'gravida' => 2, 'delivery_date' => '2026-11-23']],
        ]);

        $html = $this->print($referral);

        foreach (['แบบติดตามการเยี่ยมหญิงหลังคลอดและทารก', 'การเลี้ยงลูกด้วยนมแม่', 'น้ำคาวปลา', 'ตัวเหลือง', 'ขนาดตัวทารก', 'การคุมกำเนิดด้วยวิธี', 'ทันตสุขภาพ', 'หลังคลอด 1–7 วัน', 'HBIG'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertStringContainsString('<u>3150</u>', $html);          // น้ำหนักแรกคลอดที่เคยบันทึกไว้ พิมพ์ให้แล้ว
        $this->assertStringContainsString('☑ ปกติ', $html);               // คลอดปกติที่เคยบันทึกไว้
    }

    public function test_a_palliative_case_gets_the_palliative_assessment_and_the_full_adl_items(): void
    {
        $html = $this->print($this->referral('palliative-care', 'Palliative Care', 'palliative'));

        foreach (['แบบประเมิน Palliative Care', 'ESAS', 'อาการปวด', 'ประเมินภาวะซึมเศร้า 2 คำถาม', 'INHOMESSS', 'Spiritual', 'ความคาดหวังของผู้ป่วย/ญาติ', 'Barthel ADL', 'คะแนน ADL รวม'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
    }

    public function test_a_red_house_case_gets_the_full_adl_items_but_not_the_palliative_assessment(): void
    {
        $html = $this->print($this->referral('med', 'อายุรกรรม', 'red'));

        $this->assertStringContainsString('Barthel ADL', $html);
        $this->assertStringContainsString('(10)', $html);
        $this->assertStringNotContainsString('ESAS', $html);
    }
}
