<?php

namespace Tests\Feature;

use App\Models\CaseType;
use App\Models\FollowUpPlan;
use App\Models\FollowUpRecord;
use App\Models\HealthFacility;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\User;
use App\Services\HealthFacilityFinder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "ส่งต่อ" = ส่งให้ รพ.สต./โรงพยาบาลใกล้บ้านลงไปดูแลต่อ → ทีมเราหยุดนัดและปิดเคสเป็น "ส่งต่อสถานพยาบาล"
 * รายชื่อสถานพยาบาลเสนอจากทะเบียนตามที่อยู่ผู้ป่วย (ไม่ใช้ AI)
 */
class ReferToFacilityTest extends TestCase
{
    use RefreshDatabase;

    private function nurse(): User
    {
        return User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);
    }

    /** @return array{0: Referral, 1: FollowUpPlan, 2: FollowUpPlan, 3: User} */
    private function caseWithRecord(array $patient = []): array
    {
        $nurse = $this->nurse();
        $caseType = CaseType::firstOrCreate(['slug' => 'med'], ['name' => 'อายุรกรรม']);
        $patient = Patient::create($patient + ['hn' => 'RF1', 'name' => 'ผู้ป่วยส่งต่อ', 'zone' => 'in_area']);
        $referral = Referral::create([
            'patient_id' => $patient->id, 'case_type_id' => $caseType->id, 'source_type' => 'ward', 'created_by' => $nurse->id,
            'raw_notes' => 'x', 'diagnosis' => 'x', 'patient_status' => 'civilian', 'zone' => 'in_area',
            'status' => Referral::STATUS_IN_PROGRESS, 'severity_group' => 'green', 'confirmed_by' => $nurse->id, 'confirmed_at' => now(),
        ]);
        $plan1 = FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => 1, 'method' => 'phone_call', 'due_date' => today(), 'status' => 'done']);
        $plan2 = FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => 2, 'method' => 'phone_call', 'due_date' => today()->addDays(14), 'status' => 'scheduled']);
        FollowUpRecord::create(['follow_up_plan_id' => $plan1->id, 'method' => 'phone_call', 'performed_by' => $nurse->id, 'visited_at' => now(), 'raw_notes' => 'x']);

        return [$referral, $plan1, $plan2, $nurse];
    }

    private function facility(array $attrs = []): HealthFacility
    {
        return HealthFacility::create($attrs + [
            'code' => '000000001', 'name' => 'โรงพยาบาลส่งเสริมสุขภาพตำบลทดสอบ', 'kind' => 'primary',
            'province' => 'นครสวรรค์', 'district' => 'เมืองนครสวรรค์', 'sub_district' => 'ปากน้ำโพ',
        ]);
    }

    public function test_refer_requires_a_facility(): void
    {
        [, $plan1, , $nurse] = $this->caseWithRecord();

        $this->actingAs($nurse)->post(route('follow-up-plans.decision', $plan1), ['nurse_decision' => 'refer', 'ai_review_confirmed' => '1'])
            ->assertSessionHasErrors('refer_facility_name');
        $this->assertNull($plan1->record->fresh()->confirmed_at);
    }

    public function test_refer_to_a_registered_facility_closes_the_case_and_cancels_remaining_plans(): void
    {
        [$referral, $plan1, $plan2, $nurse] = $this->caseWithRecord();
        $facility = $this->facility();

        $this->actingAs($nurse)->post(route('follow-up-plans.decision', $plan1), [
            'nurse_decision' => 'refer', 'refer_facility_code' => $facility->code, 'refer_facility_name' => 'ชื่อที่ไม่ควรเชื่อ', 'ai_review_confirmed' => '1',
        ])->assertSessionHasNoErrors();

        $record = $plan1->record->fresh();
        $this->assertSame('refer', $record->nurse_decision);
        $this->assertSame($facility->code, $record->refer_facility_code);
        $this->assertSame($facility->name, $record->refer_facility_name);   // ชื่อมาจากทะเบียน ไม่ใช่ที่ client ส่งมา
        $this->assertSame(Referral::STATUS_CLOSED, $referral->fresh()->status);
        $this->assertSame(Referral::CLOSE_REASON_REFERRED, $referral->fresh()->close_reason);
        $this->assertSame(FollowUpPlan::STATUS_CANCELLED, $plan2->fresh()->status);
    }

    public function test_refer_to_a_typed_facility_name_is_accepted(): void
    {
        [$referral, $plan1, , $nurse] = $this->caseWithRecord();

        $this->actingAs($nurse)->post(route('follow-up-plans.decision', $plan1), [
            'nurse_decision' => 'refer', 'refer_facility_name' => 'รพ.สต.นอกทะเบียน', 'ai_review_confirmed' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame('รพ.สต.นอกทะเบียน', $plan1->record->fresh()->refer_facility_name);
        $this->assertNull($plan1->record->fresh()->refer_facility_code);
        $this->assertSame(Referral::STATUS_CLOSED, $referral->fresh()->status);
    }

    public function test_repeat_clears_any_facility_and_keeps_the_case_open(): void
    {
        [$referral, $plan1, $plan2, $nurse] = $this->caseWithRecord();

        $this->actingAs($nurse)->post(route('follow-up-plans.decision', $plan1), [
            'nurse_decision' => 'repeat', 'refer_facility_name' => 'ไม่ควรถูกบันทึก', 'ai_review_confirmed' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertNull($plan1->record->fresh()->refer_facility_name);
        $this->assertSame(Referral::STATUS_IN_PROGRESS, $referral->fresh()->status);
        $this->assertSame(FollowUpPlan::STATUS_SCHEDULED, $plan2->fresh()->status);
    }

    public function test_close_reason_list_does_not_offer_referred(): void
    {
        $this->assertArrayNotHasKey(Referral::CLOSE_REASON_REFERRED, Referral::closeReasonChoices());
        $this->assertArrayHasKey(Referral::CLOSE_REASON_REFERRED, Referral::CLOSE_REASON_LABELS);

        [, $plan1, , $nurse] = $this->caseWithRecord();
        $this->actingAs($nurse)->post(route('follow-up-plans.decision', $plan1), [
            'nurse_decision' => 'close', 'close_reason' => 'referred', 'ai_review_confirmed' => '1',
        ])->assertSessionHasErrors('close_reason');
    }

    public function test_admin_amending_a_referral_back_to_repeat_reopens_the_case_and_needs_a_date(): void
    {
        [$referral, $plan1, $plan2, $nurse] = $this->caseWithRecord();
        $this->actingAs($nurse)->post(route('follow-up-plans.decision', $plan1), [
            'nurse_decision' => 'refer', 'refer_facility_name' => 'รพ.สต.ทดสอบ', 'ai_review_confirmed' => '1',
        ]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $payload = ['nurse_decision' => 'repeat', 'ai_review_confirmed' => '1', 'edit_reason' => 'ส่งผิด'];

        $this->actingAs($admin)->post(route('follow-up-plans.decision.amend', $plan1), $payload)->assertSessionHasErrors('next_follow_up_date');

        $this->actingAs($admin)->post(route('follow-up-plans.decision.amend', $plan1), $payload + ['next_follow_up_date' => today()->addDays(10)->toDateString()])
            ->assertRedirect();

        $this->assertSame(Referral::STATUS_IN_PROGRESS, $referral->fresh()->status);
        $this->assertNull($referral->fresh()->close_reason);
        $this->assertSame(FollowUpPlan::STATUS_SCHEDULED, $plan2->fresh()->status);
        $this->assertNull($plan1->record->fresh()->refer_facility_name);
    }

    public function test_finder_suggests_facilities_in_the_patients_tambon_and_hospitals_in_the_district(): void
    {
        $local = $this->facility();
        $hospital = $this->facility(['code' => '000000002', 'name' => 'โรงพยาบาลทดสอบ', 'kind' => 'hospital', 'type' => 'โรงพยาบาลทั่วไป', 'sub_district' => 'ในเมือง']);
        $other = $this->facility(['code' => '000000003', 'name' => 'รพ.สต.จังหวัดอื่น', 'province' => 'พิจิตร']);
        $patient = new Patient(['sub_district' => 'ต.ปากน้ำโพ', 'district' => 'เมือง', 'province' => 'จ.นครสวรรค์']);   // "เมือง" = เมืองนครสวรรค์

        $s = app(HealthFacilityFinder::class)->suggestionsFor($patient);

        $this->assertSame([$local->id], $s['local']->pluck('id')->all());
        $this->assertSame([$hospital->id], $s['district']->pluck('id')->all());
        $this->assertFalse($s['local']->merge($s['district'])->contains('id', $other->id));
    }

    public function test_search_understands_the_rph_sot_abbreviation_and_is_limited_to_nurses(): void
    {
        $this->facility(['name' => 'โรงพยาบาลส่งเสริมสุขภาพตำบลบ้านแก่ง']);

        $this->actingAs($this->nurse())->getJson(route('health-facilities.search', ['q' => 'รพ.สต.บ้านแก่ง']))
            ->assertOk()->assertJsonPath('results.0.name', 'โรงพยาบาลส่งเสริมสุขภาพตำบลบ้านแก่ง');

        $this->actingAs(User::factory()->create(['role' => User::ROLE_WARD_STAFF]))
            ->getJson(route('health-facilities.search', ['q' => 'บ้านแก่ง']))->assertForbidden();
    }

    public function test_phone_is_saved_with_the_referral_and_remembered_on_the_facility(): void
    {
        [, $plan1, , $nurse] = $this->caseWithRecord();
        $facility = $this->facility();

        $this->actingAs($nurse)->post(route('follow-up-plans.decision', $plan1), [
            'nurse_decision' => 'refer', 'refer_facility_code' => $facility->code, 'refer_facility_phone' => '056-123456 ต่อ 12', 'ai_review_confirmed' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame('056-123456 ต่อ 12', $plan1->record->fresh()->refer_facility_phone);
        $this->assertSame('056-123456 ต่อ 12', $facility->fresh()->phone);   // จำไว้เติมให้ครั้งต่อไป
        $this->actingAs($nurse)->getJson(route('health-facilities.search', ['q' => 'ทดสอบ']))->assertJsonPath('results.0.phone', '056-123456 ต่อ 12');
    }

    public function test_phone_may_be_left_blank_but_must_look_like_a_phone_number(): void
    {
        [, $plan1, , $nurse] = $this->caseWithRecord();

        $this->actingAs($nurse)->post(route('follow-up-plans.decision', $plan1), [
            'nurse_decision' => 'refer', 'refer_facility_name' => 'รพ.สต.ทดสอบ', 'refer_facility_phone' => '<script>x</script>', 'ai_review_confirmed' => '1',
        ])->assertSessionHasErrors('refer_facility_phone');

        $this->actingAs($nurse)->post(route('follow-up-plans.decision', $plan1), [
            'nurse_decision' => 'refer', 'refer_facility_name' => 'รพ.สต.ทดสอบ', 'ai_review_confirmed' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertNull($plan1->record->fresh()->refer_facility_phone);
    }

    public function test_csv_import_fills_phone_only_where_the_facility_has_none(): void
    {
        $this->facility(['code' => '000000009', 'phone' => '111']);
        $path = tempnam(sys_get_temp_dir(), 'hf');
        file_put_contents($path, "code,name,kind,type,level,affiliation,province,district,sub_district,address,postcode,phone\n000000009,ทดสอบ,primary,,,,นครสวรรค์,,,,,222\n000000010,ใหม่,primary,,,,นครสวรรค์,,,,,333\n");

        app(HealthFacilityFinder::class)->importFromCsv($path);

        $this->assertSame('111', HealthFacility::where('code', '000000009')->value('phone'));   // ไม่ทับเบอร์ที่ทีมกรอกไว้
        $this->assertSame('333', HealthFacility::where('code', '000000010')->value('phone'));
        @unlink($path);
    }

    public function test_decision_page_offers_nearby_facilities_with_remembered_phone_and_the_phone_field(): void
    {
        [, $plan1, , $nurse] = $this->caseWithRecord(['sub_district' => 'ปากน้ำโพ', 'district' => 'เมือง', 'province' => 'นครสวรรค์', 'hn' => 'RF2']);
        $this->facility(['phone' => '056-111222']);

        $this->actingAs($nurse)->get(route('follow-up-plans.review', $plan1))->assertOk()
            ->assertSee('โรงพยาบาลส่งเสริมสุขภาพตำบลทดสอบ')
            ->assertSee('โทร 056-111222')
            ->assertSee('เบอร์โทรสถานพยาบาล')
            ->assertSee('ส่งต่อสถานพยาบาล');
    }
}
