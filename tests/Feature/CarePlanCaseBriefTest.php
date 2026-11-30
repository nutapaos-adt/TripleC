<?php

namespace Tests\Feature;

use App\Models\CaseType;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * หน้าวิเคราะห์แผนต้องแสดงข้อมูลผู้ป่วยจากใบส่งต่อครบพอให้ตัดสินใจ (ไม่ใช่แค่ข้อความบันทึก) และไม่ใช้คำว่า "ดิบ"
 */
class CarePlanCaseBriefTest extends TestCase
{
    use RefreshDatabase;

    public function test_care_plan_page_shows_patient_brief_and_no_raw_wording(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);
        $patient = Patient::create(['hn' => '5901234', 'name' => 'นางสมมติ ตรวจหน้างาน', 'zone' => 'in_area', 'phone' => '081-234-5678', 'address' => '9 หมู่ 1', 'sub_district' => 'นครสวรรค์ออก', 'dob' => '1950-01-01']);
        $caseType = CaseType::firstOrCreate(['slug' => 'med'], ['name' => 'อายุรกรรม']);
        $referral = Referral::create([
            'patient_id' => $patient->id, 'case_type_id' => $caseType->id, 'source_type' => 'ward', 'created_by' => $user->id,
            'raw_notes' => 'หอบเหนื่อยมากขึ้นช่วงกลางคืน', 'diagnosis' => 'Pneumonia', 'underlying_disease' => 'เบาหวาน ความดัน',
            'patient_status' => 'civilian', 'visit_consent' => 'home_visit', 'drug_allergy_status' => 'none', 'zone' => 'in_area',
            'status' => 'pending', 'caregiver_name' => 'นายผู้ดูแล สมมติ', 'caregiver_phone' => '089-111-2222', 'equipment' => ['ออกซิเจน'],
        ]);

        $this->actingAs($user)->get(route('referrals.care-plan', $referral))
            ->assertOk()
            ->assertSee('ข้อมูลผู้ป่วยจากใบส่งต่อ')
            ->assertSee('Pneumonia')->assertSee('เบาหวาน ความดัน')->assertSee('ออกซิเจน')
            ->assertSee('081-234-5678')->assertSee('นายผู้ดูแล สมมติ')->assertSee('089-111-2222')
            ->assertSee('บันทึกอาการและสถานการณ์ผู้ป่วย')
            ->assertSee('หอบเหนื่อยมากขึ้นช่วงกลางคืน')
            ->assertDontSee('ดิบ');

        $this->actingAs($user)->get(route('referrals.show', $referral))->assertOk()->assertDontSee('ดิบ');
    }
}
