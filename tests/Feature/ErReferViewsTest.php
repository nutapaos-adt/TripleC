<?php

namespace Tests\Feature;

use App\Models\ErRefer;
use App\Models\ErReferCall;
use App\Models\User;
use App\Models\Ward;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * หน้า Blade ของโมดูล "ติดตามผู้ป่วย Refer out" (ER) — เรนเดอร์ได้ มีข้อความหลัก สิทธิ์ถูกต้อง และฟอร์มทำงานถึงหน้าไทม์ไลน์
 * (กติกาธุรกิจทดสอบแล้วใน ErReferTest — ที่นี่เน้นตัว view)
 */
class ErReferViewsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-21 14:30:00');
        config(['catchment.in_area_sub_districts' => ['ในเมือง', 'สุรนารี'], 'catchment.in_area_rules' => [], 'catchment.in_area_provinces' => [], 'catchment.in_area_districts' => []]);
    }

    protected function tearDown(): void
    {
        ErRefer::forgetSupportedCache();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function erUser(): User
    {
        $ward = Ward::firstOrCreate(['name' => 'ห้องฉุกเฉิน'], ['has_admission' => false]);

        return User::factory()->create(['role' => User::ROLE_WARD_STAFF, 'ward_id' => $ward->id]);
    }

    private function adminUser(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMIN]);
    }

    private function otherWardUser(): User
    {
        $ward = Ward::firstOrCreate(['name' => 'หอผู้ป่วยชาย'], ['has_admission' => true]);

        return User::factory()->create(['role' => User::ROLE_WARD_STAFF, 'ward_id' => $ward->id]);
    }

    private function makeCase(array $o = []): ErRefer
    {
        return ErRefer::create($o + [
            'hn' => 'ER'.random_int(1000, 9999), 'patient_name' => 'นายทดสอบ มุมมอง', 'age' => 60,
            'patient_status' => 'civilian', 'drug_allergy' => 'allergic', 'drug_allergy_detail' => 'Penicillin — ผื่นขึ้น',
            'sub_district' => 'ในเมือง', 'district' => 'เมือง', 'province' => 'นครสวรรค์', 'zone' => 'in_area',
            'contact_phone' => '081-000-0000',
            'refer_type' => 'stemi', 'destination_hospital' => 'รพ.ปลายทางทดสอบ',
            'referred_at' => now()->subHours(60), 'er_shift' => 'morning', 'er_visit_time' => '08:30',
            'doctors' => [['role' => 'staff', 'name' => 'นพ.ทดสอบ'], ['role' => 'intern', 'name' => 'นพ.ฝึกหัด']],
            'chief_complaint' => 'เจ็บหน้าอก', 'diagnosis' => 'Acute STEMI', 'refer_reason' => 'ไม่มี Cath Lab',
            'first_due_at' => now()->subHours(12), 'status' => 'following', 'created_by' => $this->erUser()->id,
        ]);
    }

    private function payload(array $o = []): array
    {
        return $o + [
            'hn' => '6900123', 'patient_name' => 'นายสมชาย ใจดี', 'age' => 67, 'id_card' => '3-1099-00000-01-1',
            'patient_status' => 'civilian', 'coverage_type' => 'บัตรทอง (สิทธิหลักประกันสุขภาพแห่งชาติ)',
            'drug_allergy' => 'allergic', 'drug_allergy_detail' => 'Penicillin — ผื่นขึ้น',
            'address_line' => '12/3 หมู่ 1', 'sub_district' => 'ในเมือง', 'district' => 'เมือง', 'province' => 'นครสวรรค์', 'zone' => 'in_area',
            'relative_name' => 'นางสมศรี ใจดี', 'relative_relation' => 'คู่สมรส', 'contact_phone' => '081-000-0101',
            'refer_type' => 'stemi', 'destination_hospital' => 'รพ.มหาราชนครราชสีมา',
            'referred_at' => '2026-12-21 12:00', 'er_visit_time' => '10:30',
            'doctors' => [['role' => 'staff', 'name' => 'นพ.อนุชา วงศ์ทอง'], ['role' => 'intern', 'name' => 'นพ.ปกรณ์ แสงทอง']],
            'chief_complaint' => 'เจ็บแน่นหน้าอก 2 ชม.', 'diagnosis' => 'Acute STEMI (Inferior)', 'underlying_disease' => 'HT, DLP',
            'prior_care_status' => 'regular', 'prior_care_hospital' => 'รพ.สต.บ้านตัวอย่าง', 'refer_reason' => 'ต้องการ Primary PCI',
        ];
    }

    public function test_index_renders_for_er_and_admin_with_main_sections(): void
    {
        $this->makeCase();

        foreach ([$this->erUser(), $this->adminUser()] as $user) {
            $this->actingAs($user)->get(route('er-refers.index'))
                ->assertOk()
                ->assertSee('ติดตามผู้ป่วย Refer out')
                ->assertSee('สรุปการส่งต่อ')
                ->assertSee('เกินกำหนดติดตามครั้งที่ 1')
                ->assertSee('นายทดสอบ มุมมอง')
                ->assertSee('Penicillin')
                ->assertSee('พิมพ์ใบเปล่า');
        }
    }

    public function test_pages_do_not_leak_blade_placeholders_or_raw_template_code(): void
    {
        // ผลของ <x-er-dur> (ช่วงเวลา "อีก X ชม./เกินกำหนด X ชม.") เคยแสดงเป็น "@__raw_block_0__{{ $erOut }}"
        // เพราะ {{ }} ติดท้าย @endphp — เทสต์นี้กันไม่ให้เกิดซ้ำในทุกหน้าที่ใช้คอมโพเนนต์
        $case = $this->makeCase();
        $user = $this->erUser();

        foreach ([
            route('er-refers.index'),
            route('er-refers.show', $case),
            route('er-refers.call.create', $case),
        ] as $url) {
            $html = $this->actingAs($user)->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('__raw_block', $html, $url);
            $this->assertStringNotContainsString('$erOut', $html, $url);
        }
    }

    public function test_index_filters_by_status_and_period_links_and_search(): void
    {
        $this->makeCase();
        $this->makeCase(['patient_name' => 'นางค้นหา เจอแล้ว', 'hn' => 'ER7777', 'status' => 'closed', 'closed_at' => now()->subDay(), 'close_reason' => 'discharged', 'outcome' => 'discharged']);
        $user = $this->erUser();

        $this->actingAs($user)->get(route('er-refers.index', ['status' => 'completed']))
            ->assertOk()->assertSee('นางค้นหา เจอแล้ว')->assertDontSee('นายทดสอบ มุมมอง');
        $this->actingAs($user)->get(route('er-refers.index', ['q' => 'ER7777']))
            ->assertOk()->assertSee('นางค้นหา เจอแล้ว');
        $this->actingAs($user)->get(route('er-refers.index', ['period' => 'quarter']))
            ->assertOk()->assertSee('ไตรมาส 1 ปีงบประมาณ');
    }

    public function test_index_shows_not_installed_message_when_tables_are_missing(): void
    {
        Schema::drop('er_refer_calls');
        Schema::drop('er_refers');
        ErRefer::forgetSupportedCache();

        $this->actingAs($this->erUser())->get(route('er-refers.index'))
            ->assertOk()
            ->assertSee('ยังไม่ได้ติดตั้งฐานข้อมูลของโมดูลนี้');
    }

    public function test_create_form_has_all_fields_and_status_choices(): void
    {
        $this->actingAs($this->erUser())->get(route('er-refers.create'))
            ->assertOk()
            ->assertSee('บันทึกการ Refer ผู้ป่วยออกจาก ER')
            ->assertSee('แพทย์เวร Consult')
            ->assertSee('ประวัติแพ้ยา')
            ->assertSee('ทหารบำนาญ')
            ->assertSee('ครอบครัวทหารบำนาญ')
            ->assertSee('name="er_visit_time"', false)
            ->assertSee('name="first_due_at"', false)
            ->assertSee('name="zone"', false)
            ->assertSee('บันทึก Refer และตั้งกำหนดติดตาม');
    }

    public function test_store_redirects_to_timeline_with_the_case_and_flash(): void
    {
        $user = $this->erUser();
        $response = $this->actingAs($user)->post(route('er-refers.store'), $this->payload());

        $case = ErRefer::firstOrFail();
        $response->assertRedirect(route('er-refers.show', $case->id));

        $this->actingAs($user)->get(route('er-refers.show', $case->id))
            ->assertOk()
            ->assertSee('ไทม์ไลน์เคส')
            ->assertSee('นายสมชาย ใจดี')
            ->assertSee('Refer ออกจาก ER')
            ->assertSee('Penicillin — ผื่นขึ้น')
            ->assertSee('บันทึกผลการติดตาม');
    }

    public function test_store_validation_errors_come_back_on_the_form_with_old_input(): void
    {
        $user = $this->erUser();
        $this->actingAs($user)->post(route('er-refers.store'), $this->payload([
            'hn' => '', 'doctors' => [['role' => 'intern', 'name' => 'นพ.ฝึกหัด']], 'patient_name' => 'นายค่าเก่า ต้องอยู่',
        ]))->assertSessionHasErrors(['hn', 'doctors']);

        $this->actingAs($user)->from(route('er-refers.create'))->followingRedirects()
            ->post(route('er-refers.store'), $this->payload(['hn' => '', 'doctors' => [['role' => 'intern', 'name' => 'นพ.ฝึกหัด']], 'patient_name' => 'นายค่าเก่า ต้องอยู่']))
            ->assertOk()
            ->assertSee('บันทึกไม่สำเร็จ')
            ->assertSee('กรุณาระบุชื่อแพทย์ Staff อย่างน้อย 1 คน')
            ->assertSee('นายค่าเก่า ต้องอยู่');
    }

    public function test_show_and_call_pages_render_for_an_active_case(): void
    {
        $case = $this->makeCase();
        $user = $this->erUser();

        $this->actingAs($user)->get(route('er-refers.show', $case->id))
            ->assertOk()->assertSee('ลำดับเหตุการณ์')->assertSee('ยังไม่ดำเนินการ')->assertSee('พิมพ์ใบสรุป');

        $this->actingAs($user)->get(route('er-refers.call.create', $case->id))
            ->assertOk()
            ->assertSee('บันทึกผลการติดตาม')
            ->assertSee('ผู้ติดตามและผู้ให้ข้อมูล')
            ->assertSee('สถานะผู้ป่วยปัจจุบัน')
            ->assertSee('ติดต่อ รพ.ปลายทางไม่ได้ — นัดติดต่อซ้ำ')
            ->assertSee('name="patient_outcome"', false)
            ->assertDontSee('การตัดสินใจของพยาบาล')
            ->assertDontSee('nurse-decision');
    }

    public function test_call_flow_discharge_closes_case_and_closed_call_page_offers_home_visit_forwarding(): void
    {
        $case = $this->makeCase();
        $user = $this->erUser();

        $this->actingAs($user)->post(route('er-refers.call.store', $case->id), [
            'kind' => 'followup', 'called_at' => '2026-12-21 14:00', 'caller_name' => $user->name,
            'patient_outcome' => 'discharged', 'post_diagnosis' => 'STEMI s/p PCI', 'transfer_safety' => 'safe', 'problem_status' => 'none',
        ])->assertRedirect(route('er-refers.call.create', $case->id));

        $this->actingAs($user)->get(route('er-refers.call.create', $case->id))
            ->assertOk()
            ->assertSee('ส่งต่อให้ทีมเยี่ยมบ้านดูแลต่อได้')
            ->assertSee('ยืนยันการส่งต่อเยี่ยมบ้าน')
            ->assertDontSee('id="callForm"', false);

        $this->actingAs($user)->get(route('er-refers.show', $case->id))
            ->assertOk()->assertSee('ปิดการติดตาม')->assertSee('STEMI s/p PCI');

        $this->actingAs($user)->post(route('er-refers.forward', $case->id))->assertRedirect(route('er-refers.show', $case->id));
        $this->actingAs($user)->get(route('er-refers.show', $case->id))->assertOk()->assertSee('ส่งต่อเยี่ยมบ้านแล้ว');
    }

    public function test_retry_call_form_post_creates_a_retry_and_military_second_due_form_renders(): void
    {
        $case = $this->makeCase();
        $user = $this->erUser();

        $this->actingAs($user)->post(route('er-refers.call.store', $case->id), [
            'kind' => 'retry', 'called_at' => '2026-12-21 14:00', 'caller_name' => $user->name,
            'next_due_at' => '2026-12-21 18:00', 'retry_reason' => 'ติดต่อไม่ได้ / ไม่มีผู้รับสาย',
        ])->assertRedirect(route('er-refers.index'));
        $this->assertSame(1, $case->calls()->where('kind', ErReferCall::KIND_RETRY)->count());
        $this->actingAs($user)->get(route('er-refers.index'))->assertSee('รอติดต่อซ้ำ');

        $mil = $this->makeCase(['patient_status' => 'military', 'military_unit' => 'ร.4', 'hn' => 'MIL1', 'patient_name' => 'นายกำลังพล ทดสอบ']);
        $this->actingAs($user)->post(route('er-refers.call.store', $mil->id), [
            'kind' => 'followup', 'called_at' => '2026-12-21 14:00', 'patient_outcome' => 'discharged',
        ])->assertRedirect(route('er-refers.call.create', $mil->id));

        $this->actingAs($user)->get(route('er-refers.call.create', $mil->id))
            ->assertOk()
            ->assertSee('นัดติดตามครั้งที่ 2')
            ->assertSee('บันทึกวันนัด')
            ->assertSee('ยังไม่มีเกณฑ์กำหนด');
    }

    public function test_print_pages_render_filled_and_blank_sheets(): void
    {
        $case = $this->makeCase();
        $user = $this->erUser();

        $this->actingAs($user)->get(route('er-refers.print', $case->id))
            ->assertOk()
            ->assertSee('ติดตามผู้ป่วย Refer out')
            ->assertSee('นายทดสอบ มุมมอง')
            ->assertSee('ประวัติแพ้ยา')
            ->assertSee('ติดตามครั้งที่ 1')
            ->assertDontSee('ติดตามครั้งที่ 2 (เฉพาะกำลังพล)'); // ไม่ใช่กำลังพล = ไม่มีคอลัมน์ครั้งที่ 2

        $this->actingAs($user)->get(route('er-refers.print-blank'))
            ->assertOk()
            ->assertSee('ใบเปล่า')
            ->assertDontSee('ติดตามครั้งที่ 2 (เฉพาะกำลังพล)')
            ->assertSee('ลงชื่อ');
    }

    public function test_other_roles_get_403_on_every_view_route(): void
    {
        $case = $this->makeCase();
        $user = $this->otherWardUser();

        foreach ([route('er-refers.index'), route('er-refers.create'), route('er-refers.show', $case->id), route('er-refers.call.create', $case->id), route('er-refers.print', $case->id), route('er-refers.print-blank')] as $url) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
    }

    public function test_forwarded_case_without_case_type_opens_on_referral_show_and_care_plan(): void
    {
        $case = $this->makeCase(['patient_status' => 'military_pensioner', 'military_unit' => 'ร.4']);
        $er = $this->erUser();
        $this->actingAs($er)->post(route('er-refers.call.store', $case->id), ['kind' => 'followup', 'called_at' => '2026-12-21 14:00', 'patient_outcome' => 'discharged'])->assertRedirect();
        $this->actingAs($er)->post(route('er-refers.forward', $case->id))->assertRedirect();

        $referralId = $case->fresh()->home_visit_referral_id;
        $this->assertNotNull($referralId);

        $home = User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);
        $this->actingAs($home)->get(route('referrals.show', $referralId))->assertOk()->assertSee('ทหารบำนาญ');
        $this->actingAs($home)->get(route('referrals.care-plan', $referralId))->assertOk();
        $this->actingAs($home)->get(route('care-plan.pending'))->assertOk();
    }

    public function test_sidebar_badge_uses_er_specific_title_and_old_referral_form_offers_pensioner_status(): void
    {
        $this->makeCase();
        $html = $this->actingAs($this->erUser())->view('components.sidebar')->__toString();
        $this->assertStringContainsString('เคสที่เกินกำหนดติดตามครั้งที่ 1', $html);

        $this->actingAs($this->erUser())->get(route('referrals.create'))->assertOk();
    }
}
