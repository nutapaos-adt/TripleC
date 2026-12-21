<?php

namespace Tests\Feature;

use App\Models\CaseType;
use App\Models\ErRefer;
use App\Models\ErReferCall;
use App\Models\FollowUpPlan;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\User;
use App\Models\Ward;
use App\Services\ErReferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * โมดูล "ติดตามผู้ป่วย Refer out" ของห้องฉุกเฉิน — สิทธิ์, สถานะ, กติกาปิดเคส/ลำดับติดตาม, ส่งต่อเยี่ยมบ้าน, สรุป
 * (กติกาตาม prototypes/v8-er-refer-out + คำสั่งผู้ใช้ 2026-12-21; ไม่เกี่ยวกับ AI)
 */
class ErReferTest extends TestCase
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

    // ------------------------------------------------------------ helpers

    private function erWard(): Ward
    {
        return Ward::firstOrCreate(['name' => 'ห้องฉุกเฉิน'], ['has_admission' => false]);
    }

    private function erUser(): User
    {
        return User::factory()->create(['role' => User::ROLE_WARD_STAFF, 'ward_id' => $this->erWard()->id]);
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

    private function homeVisitUser(): User
    {
        return User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);
    }

    private function makeCase(array $o = [], ?User $by = null): ErRefer
    {
        $by ??= $this->erUser();

        return ErRefer::create($o + [
            'hn' => 'ER'.random_int(1000, 9999), 'patient_name' => 'นายทดสอบ เออาร์', 'age' => 60,
            'patient_status' => 'civilian', 'drug_allergy' => 'none',
            'sub_district' => 'ในเมือง', 'district' => 'เมือง', 'province' => 'นครสวรรค์', 'zone' => 'in_area',
            'contact_phone' => '081-000-0000',
            'refer_type' => 'stemi', 'destination_hospital' => 'รพ.ปลายทางทดสอบ',
            'referred_at' => now()->subHours(10), 'er_shift' => 'morning', 'er_visit_time' => '08:30',
            'doctors' => [['role' => 'staff', 'name' => 'นพ.ทดสอบ']],
            'chief_complaint' => 'เจ็บหน้าอก', 'diagnosis' => 'Acute STEMI', 'refer_reason' => 'ไม่มี Cath Lab',
            'first_due_at' => now()->subHours(10)->addHours(48), 'status' => 'following', 'created_by' => $by->id,
        ]);
    }

    private function service(): ErReferService
    {
        return app(ErReferService::class);
    }

    private function followup(ErRefer $er, string $outcome, array $extra = []): ErReferCall
    {
        return $this->service()->recordCall($er, $extra + [
            'kind' => 'followup', 'called_at' => now()->toDateTimeString(), 'patient_outcome' => $outcome,
            'next_due_at' => in_array($outcome, ['admit', 'unknown'], true) ? now()->addDay()->toDateTimeString() : null,
        ], $this->erUser());
    }

    private function retry(ErRefer $er, ?string $next = '2026-12-22 09:00:00'): ErReferCall
    {
        return $this->service()->recordCall($er, ['kind' => 'retry', 'called_at' => now()->toDateTimeString(), 'next_due_at' => $next], $this->erUser());
    }

    private function fresh(ErRefer $er): ErRefer
    {
        return ErRefer::with('calls')->findOrFail($er->id);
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

    // ------------------------------------------------------------ สิทธิ์ + เมนู

    public function test_admin_and_er_staff_can_open_every_page_but_other_roles_get_403(): void
    {
        $case = $this->makeCase();
        $routes = [
            ['get', route('er-refers.index')], ['get', route('er-refers.create')], ['get', route('er-refers.show', $case->id)],
            ['get', route('er-refers.call.create', $case->id)], ['get', route('er-refers.print', $case->id)], ['get', route('er-refers.print-blank')],
            ['get', route('er-refers.zone-lookup', ['sub_district' => 'ในเมือง'])],
        ];

        foreach ([$this->adminUser(), $this->erUser()] as $user) {
            foreach ($routes as [$method, $url]) {
                $this->actingAs($user)->{$method}($url)->assertOk();
            }
        }

        foreach ([$this->otherWardUser(), $this->homeVisitUser()] as $user) {
            foreach ($routes as [$method, $url]) {
                $this->actingAs($user)->{$method}($url)->assertForbidden();
            }
            $this->actingAs($user)->post(route('er-refers.store'), $this->payload())->assertForbidden();
            $this->actingAs($user)->post(route('er-refers.call.store', $case->id), [])->assertForbidden();
            $this->actingAs($user)->post(route('er-refers.forward', $case->id))->assertForbidden();
        }
    }

    public function test_guests_are_sent_to_login_and_an_unassigned_ward_staff_has_no_access(): void
    {
        $this->get(route('er-refers.index'))->assertRedirect(route('login'));

        $noWard = User::factory()->create(['role' => User::ROLE_WARD_STAFF, 'ward_id' => null]);
        $this->assertFalse($noWard->canUseErRefer());
        $this->actingAs($noWard)->get(route('er-refers.index'))->assertForbidden();
    }

    public function test_user_helpers_only_treat_the_er_ward_staff_as_emergency_room(): void
    {
        $this->assertTrue($this->erUser()->isEmergencyRoom());
        $this->assertFalse($this->otherWardUser()->isEmergencyRoom());
        $this->assertFalse($this->adminUser()->isEmergencyRoom());
        $this->assertTrue($this->adminUser()->canUseErRefer());
        $this->assertFalse($this->homeVisitUser()->canUseErRefer());
    }

    public function test_sidebar_shows_the_er_menu_only_to_admin_and_er_and_hides_home_visit_log_from_er(): void
    {
        $render = fn (User $u) => $this->actingAs($u)->view('components.sidebar')->__toString();

        $er = $render($this->erUser());
        $this->assertStringContainsString('ติดตาม Refer out', $er);
        $this->assertStringNotContainsString('บันทึกการเยี่ยมบ้าน', $er);
        $this->assertStringContainsString('ติดตามผลการเยี่ยม', $er);

        $admin = $render($this->adminUser());
        $this->assertStringContainsString('ติดตาม Refer out', $admin);
        $this->assertStringContainsString('บันทึกการเยี่ยมบ้าน', $admin);

        $ward = $render($this->otherWardUser());
        $this->assertStringNotContainsString('ติดตาม Refer out', $ward);
        $this->assertStringContainsString('บันทึกการเยี่ยมบ้าน', $ward);

        $hv = $render($this->homeVisitUser());
        $this->assertStringNotContainsString('ติดตาม Refer out', $hv);
        $this->assertStringContainsString('บันทึกการเยี่ยมบ้าน', $hv);
    }

    public function test_er_staff_can_still_reach_the_home_visit_log_route_even_though_the_menu_is_hidden(): void
    {
        $this->actingAs($this->erUser())->get(route('follow-up-plans.index'))->assertOk();
    }

    public function test_sidebar_badge_counts_only_cases_past_the_first_due_date_without_a_followup(): void
    {
        $this->makeCase(['first_due_at' => now()->subHour()]);                                  // เกินกำหนด
        $this->makeCase(['first_due_at' => now()->subHours(3)]);                                // เกินกำหนด
        $this->makeCase(['first_due_at' => now()->addHours(3)]);                                // ยังไม่ถึง
        $retry = $this->makeCase(['first_due_at' => now()->subHours(5)]);                       // เกินแต่อยู่ระหว่างติดต่อซ้ำ
        $this->retry($retry);
        $admit = $this->makeCase(['first_due_at' => now()->subHours(5)]);                       // ติดตามแล้ว (Admit)
        $this->followup($admit, 'admit');
        $this->makeCase(['first_due_at' => now()->subHours(9), 'status' => 'closed', 'closed_at' => now(), 'close_reason' => 'discharged']);

        $this->assertSame(2, ErReferService::overdueCount());
        $html = $this->actingAs($this->erUser())->view('components.sidebar')->__toString();
        $this->assertMatchesRegularExpression('/nav-badge[^>]*>\s*2\s*</', $html);
    }

    // ------------------------------------------------------------ บันทึก Refer ใหม่

    public function test_store_defaults_first_follow_up_to_48_hours_after_referral_and_derives_zone_from_sub_district(): void
    {
        $user = $this->erUser();

        // ส่ง zone ผิด (out_area) มา — ตำบล "ในเมือง" อยู่ในเขต ระบบต้องใช้ค่าที่ตรวจเจอ
        $this->actingAs($user)->post(route('er-refers.store'), $this->payload(['zone' => 'out_area']))->assertSessionHasNoErrors();

        $er = ErRefer::firstOrFail();
        $this->assertSame('in_area', $er->zone);
        $this->assertEquals(Carbon::parse('2026-12-23 12:00'), $er->first_due_at);
        $this->assertSame(ErRefer::STATUS_FOLLOWING, $er->status);
        $this->assertSame('6900123', $er->hn);
        $this->assertSame('3109900000011', $er->id_card);
        $this->assertSame('morning', $er->er_shift); // 10:30 → เวรเช้า
        $this->assertSame($user->id, $er->created_by);
        $this->assertFalse($er->firstDueExceedsStandard());
        $this->assertSame('Penicillin — ผื่นขึ้น', $er->drug_allergy_detail);
        $this->assertSame([['role' => 'staff', 'name' => 'นพ.อนุชา วงศ์ทอง'], ['role' => 'intern', 'name' => 'นพ.ปกรณ์ แสงทอง']], $er->doctors);
    }

    public function test_store_accepts_a_custom_first_due_but_flags_when_it_exceeds_48_hours(): void
    {
        $this->actingAs($this->erUser())->post(route('er-refers.store'), $this->payload(['first_due_at' => '2026-12-25 12:00']))
            ->assertSessionHasNoErrors()->assertSessionHas('first_due_exceeds_standard', true);

        $er = ErRefer::firstOrFail();
        $this->assertEquals(Carbon::parse('2026-12-25 12:00'), $er->first_due_at);
        $this->assertTrue($er->firstDueExceedsStandard());
    }

    public function test_out_of_area_sub_district_resolves_out_and_unknown_sub_district_uses_the_manual_zone(): void
    {
        $user = $this->erUser();

        $this->actingAs($user)->post(route('er-refers.store'), $this->payload(['hn' => 'A1', 'sub_district' => 'จอหอ', 'zone' => 'in_area']))->assertSessionHasNoErrors();
        $this->assertSame('out_area', ErRefer::where('hn', 'A1')->value('zone'));

        // ไม่ได้ตั้งค่าเขตเลย = ตรวจไม่ได้ → ใช้ค่าที่เจ้าหน้าที่เลือกเอง
        config(['catchment.in_area_sub_districts' => []]);
        $this->actingAs($user)->post(route('er-refers.store'), $this->payload(['hn' => 'A2', 'sub_district' => 'ตำบลที่ไม่มีในรายการ', 'zone' => 'in_area']))->assertSessionHasNoErrors();
        $this->assertSame('in_area', ErRefer::where('hn', 'A2')->value('zone'));

        $this->actingAs($user)->post(route('er-refers.store'), $this->payload(['hn' => 'A3', 'zone' => null]))->assertSessionHasErrors('zone');
    }

    public function test_zone_lookup_returns_the_detected_zone(): void
    {
        $user = $this->erUser();

        $this->actingAs($user)->getJson(route('er-refers.zone-lookup', ['sub_district' => 'ในเมือง']))->assertOk()->assertJsonPath('zone', 'in_area');
        $this->actingAs($user)->getJson(route('er-refers.zone-lookup', ['sub_district' => 'ที่อื่น']))->assertOk()->assertJsonPath('zone', 'out_area');
        $this->actingAs($user)->getJson(route('er-refers.zone-lookup', []))->assertOk()->assertJsonPath('zone', null);
    }

    public function test_doctors_need_one_named_staff_and_at_most_one_intern(): void
    {
        $user = $this->erUser();

        $this->actingAs($user)->post(route('er-refers.store'), $this->payload(['doctors' => [['role' => 'intern', 'name' => 'นพ.ก']]]))->assertSessionHasErrors('doctors');
        $this->actingAs($user)->post(route('er-refers.store'), $this->payload(['doctors' => [['role' => 'staff', 'name' => '  '], ['role' => 'intern', 'name' => 'นพ.ก']]]))->assertSessionHasErrors('doctors');
        $this->actingAs($user)->post(route('er-refers.store'), $this->payload(['doctors' => [['role' => 'staff', 'name' => 'นพ.ข'], ['role' => 'intern', 'name' => 'นพ.ก'], ['role' => 'intern', 'name' => 'นพ.ค']]]))->assertSessionHasErrors('doctors');
        $this->assertSame(0, ErRefer::count());

        // Staff หลายคน + Intern 1 คน + แถวว่างถูกตัดทิ้ง
        $this->actingAs($user)->post(route('er-refers.store'), $this->payload(['doctors' => [
            ['role' => 'staff', 'name' => 'นพ.ข'], ['role' => 'staff', 'name' => 'พญ.ค'], ['role' => 'intern', 'name' => 'นพ.ก'], ['role' => 'staff', 'name' => '']]]))
            ->assertSessionHasNoErrors();
        $er = ErRefer::firstOrFail();
        $this->assertCount(3, $er->doctors);
        $this->assertSame('Staff: นพ.ข, พญ.ค · Intern: นพ.ก', $er->doctorsLine());
    }

    public function test_store_validation_requires_unit_for_military_related_statuses_and_allergy_detail(): void
    {
        $user = $this->erUser();

        foreach (['military', 'military_family', 'military_pensioner', 'military_pensioner_family'] as $status) {
            $this->actingAs($user)->post(route('er-refers.store'), $this->payload(['patient_status' => $status]))->assertSessionHasErrors('military_unit');
        }
        $this->actingAs($user)->post(route('er-refers.store'), $this->payload(['patient_status' => 'military_pensioner', 'military_unit' => 'ร.4 พัน.2']))->assertSessionHasNoErrors();
        $this->assertSame('military_pensioner', ErRefer::firstOrFail()->patient_status);

        $this->actingAs($user)->post(route('er-refers.store'), $this->payload(['hn' => 'X9', 'drug_allergy' => 'allergic', 'drug_allergy_detail' => null]))->assertSessionHasErrors('drug_allergy_detail');
        $this->actingAs($user)->post(route('er-refers.store'), $this->payload(['hn' => 'X8', 'drug_allergy' => 'none', 'drug_allergy_detail' => 'ควรถูกล้าง']))->assertSessionHasNoErrors();
        $this->assertNull(ErRefer::where('hn', 'X8')->value('drug_allergy_detail'));
    }

    // ------------------------------------------------------------ สถานะที่แสดง

    public function test_display_status_covers_every_state(): void
    {
        // รอครั้งที่ 1 / ครบกำหนดวันนี้ / เกินกำหนด
        $this->assertSame('awaiting_first', $this->makeCase(['first_due_at' => '2026-12-22 08:00'])->displayStatus());
        $this->assertSame('due_today', $this->makeCase(['first_due_at' => '2026-12-21 20:00'])->displayStatus());
        $this->assertSame('overdue', $this->makeCase(['first_due_at' => '2026-12-21 14:00'])->displayStatus());

        // ติดต่อซ้ำ (override ทุกอย่างที่ยังไม่ปิด แม้เกินกำหนดอยู่)
        $retry = $this->makeCase(['first_due_at' => '2026-12-20 08:00']);
        $this->retry($retry);
        $this->assertSame('retry', $this->fresh($retry)->displayStatus());

        // Admit รอติดตามซ้ำ
        $admit = $this->makeCase();
        $this->followup($admit, 'admit', ['ward_name' => 'CCU']);
        $admit = $this->fresh($admit);
        $this->assertSame('admit_waiting', $admit->displayStatus());
        $this->assertSame('admit', $admit->outcome);
        $this->assertEquals(now()->addDay(), $admit->nextDueAt());

        // กำลังพลครั้งที่ 1 จำหน่ายแล้ว → รอครั้งที่ 2 (ไม่เกินกำหนดเอง แม้นัดผ่านไปแล้ว)
        $mil = $this->makeCase(['patient_status' => 'military', 'military_unit' => 'ร.4']);
        $this->followup($mil, 'discharged', ['second_due_at' => '2026-12-01 09:00']);
        $mil = $this->fresh($mil);
        $this->assertSame('awaiting_second', $mil->displayStatus());
        $this->assertFalse($mil->isNextDueOverdue());

        // ปิดแล้ว
        $done = $this->makeCase();
        $this->followup($done, 'discharged');
        $this->assertSame('completed', $this->fresh($done)->displayStatus());

        $this->assertSame(array_keys(ErRefer::DISPLAY_STATUSES), ['overdue', 'due_today', 'awaiting_first', 'retry', 'awaiting_second', 'admit_waiting', 'completed']);
    }

    public function test_index_lists_cases_sorted_by_status_priority_and_filters_by_status(): void
    {
        $user = $this->erUser();
        $first = $this->makeCase(['patient_name' => 'รอครั้งที่ 1', 'first_due_at' => '2026-12-23 08:00']);
        $overdue = $this->makeCase(['patient_name' => 'เกินกำหนด', 'first_due_at' => '2026-12-21 08:00']);
        $today = $this->makeCase(['patient_name' => 'วันนี้', 'first_due_at' => '2026-12-21 22:00']);

        $response = $this->actingAs($user)->get(route('er-refers.index'))->assertOk()->assertViewIs('er-refers.index')
            ->assertViewHas('supported', true)->assertViewHas('statusFilter', 'all');
        $this->assertSame([$overdue->id, $today->id, $first->id], $response->viewData('cases')->pluck('id')->all());
        $this->assertSame(1, $response->viewData('counts')['overdue']);
        $this->assertSame(3, $response->viewData('counts')['all']);

        $filtered = $this->actingAs($user)->get(route('er-refers.index', ['status' => 'due_today']))->viewData('cases');
        $this->assertSame([$today->id], $filtered->pluck('id')->all());
    }

    // ------------------------------------------------------------ ปิดเคส / ลำดับติดตาม

    public function test_non_military_discharge_closes_the_case_after_the_first_followup(): void
    {
        $er = $this->makeCase();
        $this->followup($er, 'discharged');
        $er = $this->fresh($er);

        $this->assertSame('closed', $er->status);
        $this->assertSame('discharged', $er->close_reason);
        $this->assertSame('discharged', $er->outcome);
        $this->assertNotNull($er->closed_at);
        $this->assertNull($er->nextSequence());
        $this->assertSame(1, $er->calls->first()->sequence);
    }

    public function test_death_closes_every_patient_type_immediately_including_military(): void
    {
        foreach (['civilian', 'military'] as $status) {
            $er = $this->makeCase(['patient_status' => $status, 'military_unit' => $status === 'military' ? 'ร.4' : null]);
            $this->followup($er, 'died');
            $er = $this->fresh($er);
            $this->assertSame('closed', $er->status, $status);
            $this->assertSame('died', $er->close_reason, $status);
        }
    }

    public function test_admit_and_unknown_keep_the_case_open_and_require_a_next_due_date(): void
    {
        foreach (['admit', 'unknown'] as $outcome) {
            $er = $this->makeCase();
            try {
                $this->service()->recordCall($er, ['kind' => 'followup', 'called_at' => now()->toDateTimeString(), 'patient_outcome' => $outcome], $this->erUser());
                $this->fail('ต้อง error เมื่อไม่มีวันนัดซ้ำ');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('next_due_at', $e->errors());
            }
            $this->assertSame(0, $er->calls()->count());

            $this->followup($er, $outcome);
            $er = $this->fresh($er);
            $this->assertSame('following', $er->status);
            $this->assertSame($outcome, $er->outcome);
            $this->assertSame(1, $er->nextSequence()); // Admit ยังเป็นครั้งที่ 1 จนกว่าจะจำหน่าย
        }

        // Admit แล้วติดตามซ้ำจนจำหน่าย → ปิด
        $er = $this->makeCase();
        $this->followup($er, 'admit');
        $this->followup($this->fresh($er), 'discharged');
        $er = $this->fresh($er);
        $this->assertSame('closed', $er->status);
        $this->assertSame([1, 1], $er->followupCalls()->pluck('sequence')->all());
    }

    public function test_military_needs_a_second_followup_before_the_case_closes(): void
    {
        $er = $this->makeCase(['patient_status' => 'military', 'military_unit' => 'ร.4']);

        $this->followup($er, 'discharged');
        $er = $this->fresh($er);
        $this->assertSame('following', $er->status);
        $this->assertSame(2, $er->nextSequence());
        $this->assertNull($er->second_due_at); // ไม่มีเกณฑ์อัตโนมัติ — พยาบาลเลือกวันเอง

        $this->followup($er, 'discharged');
        $er = $this->fresh($er);
        $this->assertSame('closed', $er->status);
        $this->assertSame('completed', $er->close_reason);
        $this->assertSame([1, 2], $er->followupCalls()->pluck('sequence')->all());
    }

    public function test_military_death_at_the_second_followup_closes_as_died(): void
    {
        $er = $this->makeCase(['patient_status' => 'military', 'military_unit' => 'ร.4']);
        $this->followup($er, 'discharged');
        $this->followup($this->fresh($er), 'died');

        $er = $this->fresh($er);
        $this->assertSame('closed', $er->status);
        $this->assertSame('died', $er->close_reason);
    }

    public function test_a_retry_needs_a_date_does_not_count_and_does_not_advance_the_sequence(): void
    {
        $er = $this->makeCase();

        try {
            $this->retry($er, null);
            $this->fail('ต้อง error เมื่อไม่เลือกวันติดต่อซ้ำ');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('next_due_at', $e->errors());
        }

        $call = $this->retry($er);
        $this->assertSame('retry', $call->kind);
        $this->assertNull($call->sequence);

        $er = $this->fresh($er);
        $this->assertEquals(Carbon::parse('2026-12-22 09:00'), $er->retry_due_at);
        $this->assertSame(1, $er->nextSequence());
        $this->assertFalse($er->hasFollowup());
        $this->assertSame('retry', $er->displayStatus());

        // ติดต่อซ้ำหลายรอบก็ยังเป็นครั้งที่ 1; พอได้ข้อมูลจริง = ครั้งที่ 1 และล้างนัดติดต่อซ้ำ
        $this->retry($er, '2026-12-22 12:00:00');
        $this->followup($this->fresh($er), 'discharged');
        $er = $this->fresh($er);
        $this->assertSame([1], $er->followupCalls()->pluck('sequence')->all());
        $this->assertSame(2, $er->retryCalls()->count());
        $this->assertNull($er->retry_due_at);
        $this->assertSame('closed', $er->status);
    }

    public function test_retry_for_a_military_patient_waiting_for_the_second_followup_does_not_count_as_it(): void
    {
        $er = $this->makeCase(['patient_status' => 'military', 'military_unit' => 'ร.4']);
        $this->followup($er, 'discharged');
        $this->retry($this->fresh($er));

        $er = $this->fresh($er);
        $this->assertSame('retry', $er->displayStatus());
        $this->assertSame(2, $er->nextSequence());
        $this->assertSame('following', $er->status);
    }

    public function test_second_followup_is_refused_for_non_military_and_out_of_order_sequences_are_rejected(): void
    {
        $civilian = $this->makeCase();
        try {
            $this->followup($civilian, 'discharged', ['sequence' => 2]);
            $this->fail('ครั้งที่ 2 ต้องใช้ไม่ได้กับผู้ป่วยที่ไม่ใช่กำลังพล');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('sequence', $e->errors());
        }
        $this->assertSame(0, $civilian->calls()->count());

        $mil = $this->makeCase(['patient_status' => 'military', 'military_unit' => 'ร.4']);
        try {
            $this->followup($mil, 'discharged', ['sequence' => 2]); // ยังไม่ได้ครั้งที่ 1
            $this->fail('ข้ามลำดับไม่ได้');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('sequence', $e->errors());
        }

        // เคสที่ปิดแล้วบันทึกเพิ่มไม่ได้ (กันบันทึกซ้ำเกินลำดับ)
        $this->followup($civilian, 'discharged');
        try {
            $this->followup($this->fresh($civilian), 'discharged');
            $this->fail('เคสปิดแล้วต้องบันทึกเพิ่มไม่ได้');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('kind', $e->errors());
        }
        $this->assertSame(1, $civilian->calls()->count());
    }

    public function test_call_store_endpoint_validates_incident_and_problem_notes_and_records_the_caller(): void
    {
        $user = $this->erUser();
        $er = $this->makeCase();
        $base = ['kind' => 'followup', 'called_at' => '2026-12-21 14:00', 'patient_outcome' => 'discharged', 'caller_name' => 'พว.อีกคน', 'informant_name' => 'พว.ปลายทาง', 'destination_phone' => '044-000-001'];

        $this->actingAs($user)->post(route('er-refers.call.store', $er->id), $base + ['transfer_safety' => 'incident'])->assertSessionHasErrors('transfer_safety_note');
        $this->actingAs($user)->post(route('er-refers.call.store', $er->id), $base + ['problem_status' => 'has_problem'])->assertSessionHasErrors('problem_note');
        $this->actingAs($user)->post(route('er-refers.call.store', $er->id), ['kind' => 'followup', 'called_at' => '2026-12-21 14:00'])->assertSessionHasErrors('patient_outcome');
        $this->assertSame(0, ErReferCall::count());

        $this->actingAs($user)->post(route('er-refers.call.store', $er->id), $base + ['transfer_safety' => 'safe', 'problem_status' => 'none', 'post_diagnosis' => 'STEMI s/p PCI'])
            ->assertSessionHasNoErrors();
        $call = ErReferCall::firstOrFail();
        $this->assertSame('พว.อีกคน', $call->caller_name);
        $this->assertSame($user->id, $call->caller_user_id);
        $this->assertSame('closed', $this->fresh($er)->status);

        // ไม่ใช่ข้อมูลที่ผ่านการตรวจ (ปิดแล้ว) → ข้อความ error บนฟิลด์ kind
        $this->actingAs($user)->post(route('er-refers.call.store', $er->id), $base)->assertSessionHasErrors('kind');
    }

    public function test_second_due_can_only_be_scheduled_for_a_military_patient_after_the_first_followup(): void
    {
        $user = $this->erUser();
        $civilian = $this->makeCase();
        $this->actingAs($user)->post(route('er-refers.second-due', $civilian->id), ['second_due_at' => '2026-12-30 09:00'])->assertSessionHasErrors('second_due_at');

        $mil = $this->makeCase(['patient_status' => 'military', 'military_unit' => 'ร.4']);
        $this->actingAs($user)->post(route('er-refers.second-due', $mil->id), ['second_due_at' => '2026-12-30 09:00'])->assertSessionHasErrors('second_due_at'); // ยังไม่ได้ครั้งที่ 1

        $this->followup($mil, 'discharged');
        $this->actingAs($user)->post(route('er-refers.second-due', $mil->id), ['second_due_at' => '2026-12-30 09:00'])->assertSessionHasNoErrors();
        $this->assertEquals(Carbon::parse('2026-12-30 09:00'), $this->fresh($mil)->second_due_at);
    }

    // ------------------------------------------------------------ ส่งต่อเยี่ยมบ้าน

    public function test_can_forward_to_home_visit_only_for_a_closed_in_area_discharged_unforwarded_case(): void
    {
        // ปิดแล้ว + จำหน่าย + ในเขต = ส่งได้
        $ok = $this->makeCase();
        $this->followup($ok, 'discharged');
        $ok = $this->fresh($ok);
        $this->assertTrue($ok->canForwardToHomeVisit());
        $this->assertSame('ready', $ok->homeVisitState());

        // นอกเขต
        $out = $this->makeCase(['zone' => 'out_area']);
        $this->followup($out, 'discharged');
        $this->assertFalse($this->fresh($out)->canForwardToHomeVisit());
        $this->assertSame('out', $this->fresh($out)->homeVisitState());

        // เสียชีวิต
        $dead = $this->makeCase();
        $this->followup($dead, 'died');
        $this->assertFalse($this->fresh($dead)->canForwardToHomeVisit());
        $this->assertSame('dead', $this->fresh($dead)->homeVisitState());

        // ยังไม่ปิด (Admit) / ยังไม่ได้ติดตาม
        $admit = $this->makeCase();
        $this->followup($admit, 'admit');
        $this->assertFalse($this->fresh($admit)->canForwardToHomeVisit());
        $this->assertFalse($this->makeCase()->canForwardToHomeVisit());

        // กำลังพล: ต้องครบ 2 ครั้ง
        $mil = $this->makeCase(['patient_status' => 'military', 'military_unit' => 'ร.4']);
        $this->followup($mil, 'discharged');
        $this->assertFalse($this->fresh($mil)->canForwardToHomeVisit());
        $this->assertSame('ร.4', $mil->military_unit);
        $this->followup($this->fresh($mil), 'discharged');
        $this->assertTrue($this->fresh($mil)->canForwardToHomeVisit());

        // ส่งต่อแล้วส่งซ้ำไม่ได้
        $this->service()->forwardToHomeVisit($ok, $this->erUser());
        $this->assertFalse($this->fresh($ok)->canForwardToHomeVisit());
        $this->assertSame('fwd', $this->fresh($ok)->homeVisitState());
    }

    public function test_forwarding_creates_a_pending_review_referral_from_er_without_any_plan(): void
    {
        $user = $this->erUser();
        $er = $this->makeCase([
            'hn' => 'HN-FWD', 'patient_name' => 'นายส่งต่อ ใจดี', 'id_card' => '3109900000011', 'patient_status' => 'military_pensioner', 'military_unit' => 'ร.4 พัน.2',
            'coverage_type' => 'ข้าราชการ/รัฐวิสาหกิจ', 'drug_allergy' => 'allergic', 'drug_allergy_detail' => 'Sulfa — ผื่นแดง',
            'address_line' => '12/3 หมู่ 1', 'relative_name' => 'นางสมศรี ใจดี', 'relative_relation' => 'คู่สมรส', 'contact_phone' => '081-000-0101',
            'underlying_disease' => 'HT, DLP', 'chief_complaint' => 'เจ็บแน่นหน้าอก', 'diagnosis' => 'Acute STEMI', 'refer_reason' => 'ต้องการ Primary PCI',
        ]);
        $this->followup($er, 'discharged', ['post_diagnosis' => 'STEMI s/p PCI', 'treatment_received' => 'Primary PCI 1 stent', 'caller_name' => 'พว.ศิริพร']);

        $this->actingAs($user)->post(route('er-refers.forward', $er->id))->assertRedirect(route('er-refers.show', $er->id))->assertSessionHasNoErrors();

        $er = $this->fresh($er);
        $referral = Referral::findOrFail($er->home_visit_referral_id);
        $this->assertSame(Referral::STATUS_PENDING_REVIEW, $referral->status);
        $this->assertSame('ward', $referral->source_type);
        $this->assertSame('ห้องฉุกเฉิน', $referral->source_detail);
        $this->assertSame($this->erWard()->id, $referral->ward_id);
        $this->assertSame($user->id, $referral->created_by);
        $this->assertSame('in_area', $referral->zone);
        $this->assertSame('military_pensioner', $referral->patient_status);
        $this->assertSame('ร.4 พัน.2', $referral->military_unit);
        $this->assertSame('ข้าราชการ/รัฐวิสาหกิจ', $referral->coverage_type);
        $this->assertSame('yes', $referral->drug_allergy_status);
        $this->assertSame('Sulfa — ผื่นแดง', $referral->drug_allergy_detail);
        $this->assertSame('นางสมศรี ใจดี', $referral->caregiver_name);
        $this->assertSame('คู่สมรส', $referral->caregiver_relationship);
        $this->assertSame('Acute STEMI', $referral->diagnosis);
        $this->assertSame('HT, DLP', $referral->underlying_disease);
        $this->assertStringContainsString('STEMI s/p PCI', $referral->raw_notes);
        $this->assertStringContainsString('Primary PCI 1 stent', $referral->raw_notes);
        $this->assertStringContainsString('เจ็บแน่นหน้าอก', $referral->raw_notes);
        $this->assertStringContainsString('ต้องการ Primary PCI', $referral->raw_notes);

        // ฟิลด์ที่ ER ไม่เก็บเว้นว่าง — ห้ามข้ามขั้น: ไม่ยืนยันแผน ไม่มีแผน/กำหนดเยี่ยม ไม่มีผลจาก AI
        $this->assertNull($referral->case_type_id);
        $this->assertNull($referral->severity_group);
        $this->assertNull($referral->visit_consent);
        $this->assertNull($referral->confirmed_at);
        $this->assertNull($referral->ai_summary);
        $this->assertSame(0, FollowUpPlan::count());

        $patient = Patient::where('hn', 'HN-FWD')->firstOrFail();
        $this->assertSame($patient->id, $referral->patient_id);
        $this->assertSame('นายส่งต่อ ใจดี', $patient->name);
        $this->assertSame('in_area', $patient->zone);

        $this->assertNotNull($er->home_visit_referred_at);
        $this->assertSame($user->id, $er->home_visit_referred_by);
        $this->assertFalse($er->canForwardToHomeVisit());

        // ส่งซ้ำไม่ได้ และไม่สร้างใบซ้ำ
        $this->actingAs($user)->post(route('er-refers.forward', $er->id))->assertSessionHasErrors('forward');
        $this->assertSame(1, Referral::count());
    }

    public function test_forward_refuses_cases_that_do_not_meet_the_conditions_and_reuses_an_existing_patient_by_hn(): void
    {
        $user = $this->erUser();
        $out = $this->makeCase(['zone' => 'out_area']);
        $this->followup($out, 'discharged');
        $this->actingAs($user)->post(route('er-refers.forward', $out->id))->assertSessionHasErrors('forward');
        $this->assertSame(0, Referral::count());

        $existing = Patient::create(['hn' => 'HN-OLD', 'name' => 'ชื่อเดิม', 'dob' => '1960-01-01', 'zone' => 'in_area']);
        $er = $this->makeCase(['hn' => 'HN-OLD', 'patient_name' => 'ชื่อใหม่']);
        $this->followup($er, 'discharged');
        $this->actingAs($user)->post(route('er-refers.forward', $er->id))->assertSessionHasNoErrors();

        $this->assertSame(1, Patient::count());
        $this->assertSame('ชื่อใหม่', $existing->fresh()->name);
        $this->assertNotNull($existing->fresh()->dob); // ไม่ล้างค่าที่ ER ไม่รู้
        $this->assertSame($existing->id, Referral::firstOrFail()->patient_id);
    }

    // ------------------------------------------------------------ สรุป

    public function test_summary_groups_by_type_and_hospital_for_month_quarter_and_fiscal_year(): void
    {
        $mk = fn (string $at, string $hospital, string $type) => $this->makeCase(['referred_at' => $at, 'destination_hospital' => $hospital, 'refer_type' => $type, 'first_due_at' => $at]);
        $mk('2026-12-02 10:00', 'รพ.ก', 'stemi');
        $mk('2026-12-03 10:00', 'รพ.ก', 'stroke_fast_track');
        $mk('2026-12-04 10:00', 'รพ.ก', 'stemi');
        $mk('2026-12-05 10:00', 'รพ.ข', 'trauma');
        $mk('2026-12-31 23:00', 'รพ.ข', 'other');
        $mk('2026-10-15 10:00', 'รพ.ค', 'stemi');      // ไตรมาส 1 เดียวกัน (ต.ค.)
        $mk('2026-09-30 23:00', 'รพ.ค', 'stemi');      // ปีงบประมาณก่อนหน้า (2569)
        $mk('2026-01-10 10:00', 'รพ.ก', 'trauma');     // ปีงบประมาณก่อนหน้า (ม.ค. 2569)

        $svc = $this->service();

        $month = $svc->summary('month');
        $this->assertSame(5, $month['total']);
        $this->assertSame(2, $month['hospital_count']);
        $this->assertSame(['stroke_fast_track' => 1, 'stemi' => 2, 'trauma' => 1, 'other' => 1], array_map(fn ($t) => $t['count'], $month['by_type']));
        $this->assertSame(['รพ.ก', 'รพ.ข'], array_column($month['by_hospital'], 'hospital')); // มากไปน้อย
        $this->assertSame([3, 2], array_column($month['by_hospital'], 'total'));
        $this->assertSame(['stroke_fast_track' => 1, 'stemi' => 2, 'trauma' => 0, 'other' => 0], $month['matrix']['รพ.ก']);
        $this->assertSame(40, $month['by_type']['stemi']['percent']);

        $quarter = $svc->summary('quarter');
        $this->assertSame(6, $quarter['total']);
        $this->assertSame(1, $quarter['quarter']);
        $this->assertSame(2570, $quarter['fiscal_year']);
        $this->assertSame(['รพ.ก', 'รพ.ข', 'รพ.ค'], array_column($quarter['by_hospital'], 'hospital'));

        $fy = $svc->summary('fy');
        $this->assertSame(6, $fy['total']);
        $this->assertSame('2026-10-01', $fy['from']->toDateString());
        $this->assertSame('2027-09-30', $fy['to']->toDateString());

        // ปีงบประมาณก่อนหน้า ณ วันที่กำหนด
        $prev = $svc->summary('fy', Carbon::parse('2026-06-15'));
        $this->assertSame(2569, $prev['fiscal_year']);
        $this->assertSame(2, $prev['total']);
        $this->assertSame(1, $svc->summary('quarter', Carbon::parse('2026-02-10'))['total']); // ไตรมาส 2/2569 มี ม.ค.
    }

    public function test_fiscal_year_boundaries_use_thai_buddhist_years_starting_in_october(): void
    {
        $this->assertSame(2569, ErReferService::fiscalYearBe(Carbon::parse('2026-09-30')));
        $this->assertSame(2570, ErReferService::fiscalYearBe(Carbon::parse('2026-10-01')));
        $this->assertSame(2570, ErReferService::fiscalYearBe(Carbon::parse('2027-09-30')));
        $this->assertSame(2571, ErReferService::fiscalYearBe(Carbon::parse('2027-10-01')));
        $this->assertSame(4, $this->service()->periodRange('quarter', Carbon::parse('2027-08-01'))['quarter']);
    }

    public function test_index_passes_the_summary_for_the_requested_period(): void
    {
        $this->makeCase(['referred_at' => '2026-12-02 10:00', 'first_due_at' => '2026-12-04 10:00']);

        $this->actingAs($this->erUser())->get(route('er-refers.index', ['period' => 'fy']))->assertOk()
            ->assertViewHas('summaryPeriod', 'fy')
            ->assertViewHas('summary', fn ($s) => $s['total'] === 1 && $s['period'] === 'fy');
    }

    // ------------------------------------------------------------ show / print / call pages

    public function test_show_call_and_print_pass_the_documented_view_data(): void
    {
        $user = $this->erUser();
        $er = $this->makeCase(['patient_status' => 'military', 'military_unit' => 'ร.4']);
        $this->retry($er);
        $this->followup($this->fresh($er), 'discharged');

        $show = $this->actingAs($user)->get(route('er-refers.show', $er->id))->assertOk()->assertViewIs('er-refers.show')
            ->assertViewHas('displayStatus', 'awaiting_second')->assertViewHas('nextSequence', 2);
        $types = array_column($show->viewData('timeline'), 'type');
        $this->assertSame(['refer', 'call_fail', 'call_ok'], $types);

        $this->actingAs($user)->get(route('er-refers.call.create', $er->id))->assertOk()->assertViewIs('er-refers.call')
            ->assertViewHas('nextSequence', 2)->assertViewHas('homeVisitState', 'wait');

        $this->actingAs($user)->get(route('er-refers.print', $er->id))->assertOk()->assertViewIs('er-refers.print')
            ->assertViewHas('blank', false)->assertViewHas('showSecondColumn', false)
            ->assertViewHas('followup1', fn ($c) => $c?->sequence === 1)->assertViewHas('followup2', null);

        $this->actingAs($user)->get(route('er-refers.print-blank'))->assertOk()->assertViewIs('er-refers.print')
            ->assertViewHas('blank', true)->assertViewHas('erRefer', null);

        $this->actingAs($user)->get(route('er-refers.show', 99999))->assertNotFound();
    }

    // ------------------------------------------------------------ supported()

    public function test_pages_do_not_crash_when_the_er_tables_are_not_installed_yet(): void
    {
        Schema::drop('er_refer_calls');
        Schema::drop('er_refers');
        ErRefer::forgetSupportedCache();
        $this->assertFalse(ErRefer::supported());

        $user = $this->erUser();
        $this->actingAs($user)->get(route('er-refers.index'))->assertOk()->assertViewIs('er-refers.index')->assertViewHas('supported', false);
        $this->actingAs($user)->get(route('er-refers.create'))->assertRedirect(route('er-refers.index'));
        $this->actingAs($user)->get(route('er-refers.show', 1))->assertRedirect(route('er-refers.index'));
        $this->actingAs($user)->get(route('er-refers.print-blank'))->assertRedirect(route('er-refers.index'));
        $this->actingAs($user)->post(route('er-refers.store'), $this->payload())->assertRedirect(route('er-refers.index'));

        // เมนู: ยังแสดง แต่ไม่ query ตาราง (ไม่ error, ไม่มี badge)
        $this->assertSame(0, ErReferService::overdueCount());
        $html = $this->actingAs($user)->view('components.sidebar')->__toString();
        $this->assertStringContainsString('ติดตาม Refer out', $html);
        $this->assertStringNotContainsString('nav-badge', $html);
    }

    // ------------------------------------------------------------ สถานะผู้ป่วยใหม่ใน Referral

    public function test_referral_accepts_the_new_military_pensioner_statuses_and_requires_a_unit(): void
    {
        $caseType = CaseType::firstOrCreate(['slug' => 'med'], ['name' => 'อายุรกรรม']);
        $team = $this->homeVisitUser();
        $payload = fn (array $o = []) => $o + [
            'source_type' => 'ward', 'source_detail' => 'หอผู้ป่วยทดสอบ', 'patient_hn' => 'HN-'.uniqid(), 'patient_name' => 'นายบำนาญ ทดสอบ',
            'zone' => 'in_area', 'case_type_id' => $caseType->id, 'raw_notes' => 'x', 'diagnosis' => 'x',
            'visit_consent' => 'home_visit', 'drug_allergy_status' => 'none', 'severity_group' => 'green',
        ];

        foreach (['military_pensioner', 'military_pensioner_family'] as $status) {
            $this->actingAs($team)->post(route('referrals.store'), $payload(['patient_status' => $status]))->assertSessionHasErrors('military_unit');
            $this->actingAs($team)->post(route('referrals.store'), $payload(['patient_status' => $status, 'military_unit' => 'ร.4']))->assertSessionHasNoErrors();
        }
        $this->actingAs($team)->post(route('referrals.store'), $payload(['patient_status' => 'civilian']))->assertSessionHasNoErrors();
        $this->actingAs($team)->post(route('referrals.store'), $payload(['patient_status' => 'bogus']))->assertSessionHasErrors('patient_status');

        $this->assertEqualsCanonicalizing(['civilian', 'military_pensioner', 'military_pensioner_family'], Referral::pluck('patient_status')->unique()->values()->all());
        $this->assertSame('ทหารบำนาญ', Referral::where('patient_status', 'military_pensioner')->first()->patientStatusLabel());
        $this->assertSame('ครอบครัวทหารบำนาญ', Referral::PATIENT_STATUS_LABELS['military_pensioner_family']);
        $this->assertSame(array_keys(Referral::PATIENT_STATUS_LABELS), array_keys(Referral::patientStatusChoices()));
    }
}
