<?php

namespace Tests\Feature;

use App\Models\CaseType;
use App\Models\FollowUpPlan;
use App\Models\FollowUpRecord;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\ReferralEditLog;
use App\Models\User;
use App\Models\Ward;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * แก้ข้อมูลใบส่งต่อหลังยืนยันแผนแล้ว (เดิมแก้ไม่ได้เลย): ทีมเยี่ยมบ้าน/แอดมินแก้ได้ทุกสถานะ มีประวัติการแก้ไข และเขตที่เปลี่ยนปรับวิธีติดตามของนัดที่ค้างให้
 */
class ReferralEditAfterConfirmationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-30 10:00:00');
        config(['catchment.in_area_sub_districts' => [], 'catchment.in_area_rules' => [], 'catchment.in_area_provinces' => [], 'catchment.in_area_districts' => []]);
    }

    private function team(): User
    {
        return User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM, 'name' => 'พยาบาลทดสอบ']);
    }

    private function confirmed(array $overrides = [], ?Ward $ward = null): Referral
    {
        $user = $this->team();
        $patient = Patient::create(['hn' => 'HN-'.uniqid(), 'name' => 'นายสมมติ แก้ไข', 'zone' => 'in_area', 'phone' => '081-000-0000', 'address' => '1 หมู่ 1']);
        $caseType = CaseType::firstOrCreate(['slug' => 'med'], ['name' => 'อายุรกรรม']);

        return Referral::create(array_merge([
            'patient_id' => $patient->id, 'case_type_id' => $caseType->id, 'source_type' => 'ward', 'ward_id' => $ward?->id, 'created_by' => $user->id,
            'raw_notes' => 'ผู้ป่วยหอบเหนื่อย', 'diagnosis' => 'COPD', 'patient_status' => 'civilian', 'visit_consent' => 'home_visit', 'drug_allergy_status' => 'none',
            'zone' => 'in_area', 'status' => Referral::STATUS_PLAN_CONFIRMED, 'severity_group' => 'yellow', 'confirmed_at' => now(), 'confirmed_by' => $user->id,
            'clinical_tracers' => [], 'confirmed_summary' => ['patient_type' => 'สูงอายุ', 'main_problem' => 'หอบเหนื่อย', 'risk_signals' => ['ติดตามออกซิเจน']],
        ], $overrides));
    }

    private function payload(Referral $referral, array $overrides = []): array
    {
        $patient = $referral->patient;

        return array_merge([
            'source_type' => 'ward', 'source_detail' => null, 'patient_hn' => $patient->hn, 'patient_name' => $patient->name,
            'patient_phone' => $patient->phone, 'patient_address' => $patient->address, 'zone' => $referral->zone,
            'case_type_id' => $referral->case_type_id, 'raw_notes' => $referral->raw_notes, 'diagnosis' => $referral->diagnosis,
            'patient_status' => 'civilian', 'visit_consent' => 'home_visit', 'drug_allergy_status' => 'none', 'severity_group' => $referral->severity_group,
            'zone_override' => 1,
        ], $overrides);
    }

    public function test_the_team_can_open_and_save_the_edit_form_of_a_confirmed_referral(): void
    {
        $referral = $this->confirmed();
        $team = $this->team();

        $this->actingAs($team)->get(route('referrals.show', $referral))->assertOk()->assertSee('แก้ไขข้อมูล');
        $this->actingAs($team)->get(route('referrals.edit', $referral))
            ->assertOk()->assertSee('เคสนี้ยืนยันแผนแล้ว')->assertSee('HN แก้ไม่ได้');

        $this->actingAs($team)->put(route('referrals.update', $referral), $this->payload($referral, ['patient_phone' => '089-999-8888', 'patient_address' => '9 หมู่ 2']))
            ->assertRedirect(route('referrals.show', $referral))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'บันทึกการแก้ไขเรียบร้อยแล้ว (2 รายการ)'));

        $this->assertSame('089-999-8888', $referral->patient->fresh()->phone);
        $this->assertSame('9 หมู่ 2', $referral->patient->fresh()->address);
        // ยืนยันแผนแล้วยังคงเดิม
        $this->assertNotNull($referral->fresh()->confirmed_at);
        $this->assertSame(Referral::STATUS_PLAN_CONFIRMED, $referral->fresh()->status);
    }

    public function test_ward_staff_can_still_edit_before_confirmation_but_not_after(): void
    {
        $ward = Ward::factory()->create();
        $staff = User::factory()->create(['role' => User::ROLE_WARD_STAFF, 'ward_id' => $ward->id]);
        $pending = $this->confirmed(['status' => Referral::STATUS_PENDING_REVIEW, 'confirmed_at' => null, 'confirmed_by' => null], $ward);
        $done = $this->confirmed([], $ward);

        $this->actingAs($staff)->get(route('referrals.edit', $pending))->assertOk();
        $this->actingAs($staff)->get(route('referrals.edit', $done))->assertForbidden();
        $this->actingAs($staff)->put(route('referrals.update', $done), $this->payload($done, ['patient_phone' => '000']))->assertForbidden();
        $this->actingAs($staff)->get(route('referrals.show', $done))->assertOk()->assertDontSee('href="'.route('referrals.edit', $done).'"', false);
        $this->assertSame('081-000-0000', $done->patient->fresh()->phone);

        // หอของหน่วยอื่น แก้ไม่ได้เลยไม่ว่าสถานะใด
        $other = User::factory()->create(['role' => User::ROLE_WARD_STAFF, 'ward_id' => Ward::factory()->create()->id]);
        $this->actingAs($other)->get(route('referrals.edit', $pending))->assertForbidden();
    }

    public function test_hn_cannot_be_changed_through_the_edit_form(): void
    {
        $referral = $this->confirmed();
        $hn = $referral->patient->hn;

        $this->actingAs($this->team())->put(route('referrals.update', $referral), $this->payload($referral, ['patient_hn' => 'HN-HACKED', 'patient_name' => 'ชื่อใหม่']))->assertRedirect();

        $this->assertSame($hn, $referral->patient->fresh()->hn);
        $this->assertSame('ชื่อใหม่', $referral->patient->fresh()->name);
    }

    public function test_changing_the_zone_switches_pending_plans_but_not_done_plans_and_says_so(): void
    {
        $referral = $this->confirmed(['zone' => 'in_area']);
        $done = FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => 1, 'method' => 'home_visit', 'due_date' => '2026-11-20', 'status' => 'done']);
        FollowUpRecord::create(['follow_up_plan_id' => $done->id, 'method' => 'home_visit', 'performed_by' => $this->team()->id, 'visited_at' => '2026-11-20 09:00', 'raw_notes' => 'x']);
        $pending = FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => 2, 'method' => 'home_visit', 'due_date' => '2026-12-10', 'status' => 'scheduled']);

        $this->actingAs($this->team())->put(route('referrals.update', $referral), $this->payload($referral, ['zone' => 'out_area']))
            ->assertRedirect()
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'เปลี่ยนเขตเป็นนอกเขต') && str_contains($m, 'เปลี่ยนวิธีติดตามของนัดที่ยังไม่ได้เยี่ยม 1 นัดเป็นโทรติดตาม'));

        $this->assertSame('out_area', $referral->fresh()->zone);
        $this->assertSame('out_area', $referral->patient->fresh()->zone);
        $this->assertSame('phone_call', $pending->fresh()->method);
        $this->assertSame('home_visit', $done->fresh()->method); // นัดที่เยี่ยมไปแล้วไม่ถูกแตะ
    }

    public function test_changing_case_type_or_severity_after_confirmation_warns_that_plans_were_not_rescheduled(): void
    {
        $referral = $this->confirmed();

        $this->actingAs($this->team())->put(route('referrals.update', $referral), $this->payload($referral, ['severity_group' => 'red']))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'ไม่ได้ปรับกำหนดนัดที่สร้างไว้แล้ว'));
        $this->assertSame('red', $referral->fresh()->severity_group);
    }

    public function test_an_unchanged_save_records_nothing_and_a_changed_one_records_who_what_from_to(): void
    {
        $referral = $this->confirmed();
        $team = $this->team();

        $this->actingAs($team)->put(route('referrals.update', $referral), $this->payload($referral))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'ไม่มีข้อมูลที่เปลี่ยน'));
        $this->assertSame(0, ReferralEditLog::count());

        $this->actingAs($team)->put(route('referrals.update', $referral), $this->payload($referral, ['patient_phone' => '082-111-2222', 'clinical_tracers' => ['Pneumonia']]));

        $log = ReferralEditLog::firstOrFail();
        $this->assertSame($team->id, $log->user_id);
        $this->assertEqualsCanonicalizing(
            [['label' => 'เบอร์โทรผู้ป่วย', 'from' => '081-000-0000', 'to' => '082-111-2222'], ['label' => 'Clinical tracer', 'from' => '—', 'to' => 'Pneumonia']],
            $log->changes,
        );

        $this->actingAs($team)->get(route('referrals.show', $referral))
            ->assertOk()->assertSee('ประวัติการแก้ไขข้อมูล')->assertSee('พยาบาลทดสอบ')->assertSee('เบอร์โทรผู้ป่วย:')->assertSee('082-111-2222');
    }

    public function test_editing_still_works_when_the_log_table_has_not_been_created_on_the_server_yet(): void
    {
        Schema::drop('referral_edit_logs');
        $referral = $this->confirmed();
        $team = $this->team();

        $this->actingAs($team)->put(route('referrals.update', $referral), $this->payload($referral, ['patient_phone' => '083-000-1111']))->assertRedirect();
        $this->assertSame('083-000-1111', $referral->patient->fresh()->phone);
        $this->actingAs($team)->get(route('referrals.show', $referral))->assertOk()->assertDontSee('ประวัติการแก้ไขข้อมูล');
    }

    public function test_edit_form_keeps_a_manually_set_zone_instead_of_silently_flipping_it(): void
    {
        config(['catchment.in_area_rules' => [['sub_district' => 'นครสวรรค์ออก', 'district' => ['เมือง'], 'province' => 'นครสวรรค์', 'moo' => [1, 2]]]]);
        $referral = $this->confirmed(['zone' => 'in_area']);
        $referral->patient->update(['sub_district' => 'นครสวรรค์ออก', 'district' => 'เมือง', 'province' => 'นครสวรรค์', 'address' => '5 หมู่ 7']); // ระบบตรวจว่า "นอกเขต" แต่เก็บไว้เป็นในเขต

        $html = $this->actingAs($this->team())->get(route('referrals.edit', $referral))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/name="zone_override"[^>]*checked/', $html);
    }

    public function test_the_care_plan_summary_can_be_corrected_after_confirmation_by_the_team_only_and_is_logged(): void
    {
        $referral = $this->confirmed();
        $team = $this->team();
        $confirmedAt = $referral->confirmed_at;

        $this->actingAs($team)->get(route('referrals.care-plan', $referral))->assertOk()->assertSee('แก้ไขสรุปแผนการดูแล');

        $this->actingAs($team)->put(route('referrals.care-plan.summary', $referral), [
            'patient_type' => 'สูงอายุ ติดเตียง', 'main_problem' => 'หอบเหนื่อยและแผลกดทับ', 'risk_signals' => "ติดตามออกซิเจน\n\nดูแผลกดทับก้นกบ",
        ])->assertRedirect(route('referrals.care-plan', $referral));

        $fresh = $referral->fresh();
        $this->assertSame(['ติดตามออกซิเจน', 'ดูแผลกดทับก้นกบ'], $fresh->confirmed_summary['risk_signals']);
        $this->assertSame('หอบเหนื่อยและแผลกดทับ', $fresh->confirmed_summary['main_problem']);
        $this->assertTrue($confirmedAt->equalTo($fresh->confirmed_at)); // ผู้ยืนยัน/เวลายืนยันเดิมไม่เปลี่ยน
        $this->assertContains('ประเด็นที่ต้องติดตาม (แผนดูแล)', array_column(ReferralEditLog::firstOrFail()->changes, 'label'));

        // ต้องกรอกสรุป และต้องเป็นทีม/แอดมินเท่านั้น และต้องยืนยันแผนแล้ว
        $this->actingAs($team)->put(route('referrals.care-plan.summary', $referral), ['patient_type' => '', 'main_problem' => ''])->assertSessionHasErrors(['patient_type', 'main_problem']);
        $ward = Ward::factory()->create();
        $staff = User::factory()->create(['role' => User::ROLE_WARD_STAFF, 'ward_id' => $ward->id]);
        $own = $this->confirmed([], $ward);
        $this->actingAs($staff)->put(route('referrals.care-plan.summary', $own), ['patient_type' => 'x', 'main_problem' => 'x'])->assertForbidden();
        $unconfirmed = $this->confirmed(['status' => Referral::STATUS_PENDING_REVIEW, 'confirmed_at' => null, 'confirmed_by' => null]);
        $this->actingAs($team)->put(route('referrals.care-plan.summary', $unconfirmed), ['patient_type' => 'x', 'main_problem' => 'x'])->assertForbidden();
    }

    public function test_closed_cases_can_also_be_corrected_by_the_team(): void
    {
        $referral = $this->confirmed(['status' => Referral::STATUS_CLOSED, 'closed_at' => now()]);

        $this->actingAs($this->team())->put(route('referrals.update', $referral), $this->payload($referral, ['patient_phone' => '084-000-2222']))->assertRedirect();

        $this->assertSame('084-000-2222', $referral->patient->fresh()->phone);
    }
}
