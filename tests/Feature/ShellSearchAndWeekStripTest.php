<?php

namespace Tests\Feature;

use App\Models\CaseType;
use App\Models\FollowUpPlan;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ช่องค้นหาที่แถบบน (ชื่อ/HN/เบอร์), กระดิ่งเคสใหม่, แถบ "สัปดาห์นี้" และตัวกรองรายวันบนแดชบอร์ด
 */
class ShellSearchAndWeekStripTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-30 10:00:00');
    }

    private function team(): User
    {
        return User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM, 'name' => 'พว.ทดสอบ ค้นหา']);
    }

    private function referral(string $name, string $hn, ?string $phone = null, array $extra = []): Referral
    {
        $user = User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);
        $patient = Patient::create(['hn' => $hn, 'name' => $name, 'zone' => 'in_area', 'phone' => $phone]);
        $caseType = CaseType::firstOrCreate(['slug' => 'med'], ['name' => 'อายุรกรรม']);

        return Referral::create(array_merge([
            'patient_id' => $patient->id, 'case_type_id' => $caseType->id, 'source_type' => 'ward', 'created_by' => $user->id,
            'raw_notes' => 'x', 'diagnosis' => 'x', 'patient_status' => 'civilian', 'zone' => 'in_area',
            'status' => Referral::STATUS_PLAN_CONFIRMED, 'severity_group' => 'yellow', 'confirmed_at' => now(), 'confirmed_by' => $user->id,
        ], $extra));
    }

    private function plan(Referral $referral, string $due, string $method = 'home_visit'): FollowUpPlan
    {
        return FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => 1, 'method' => $method, 'due_date' => $due, 'status' => 'scheduled']);
    }

    public function test_referral_search_finds_by_name_hn_or_phone_and_keeps_the_status_filter(): void
    {
        $this->referral('นายสมชาย ค้นเจอ', 'HN-1001', '081-111-2222');
        $this->referral('นางสาวสมหญิง อีกคน', 'HN-2002', '089-999-8888');
        $team = $this->team();

        $this->actingAs($team)->get(route('referrals.index', ['q' => 'สมชาย']))
            ->assertOk()->assertSee('นายสมชาย ค้นเจอ')->assertDontSee('นางสาวสมหญิง อีกคน', false);
        $this->actingAs($team)->get(route('referrals.index', ['q' => 'HN-2002']))
            ->assertOk()->assertSee('นางสาวสมหญิง อีกคน')->assertDontSee('นายสมชาย ค้นเจอ');
        $this->actingAs($team)->get(route('referrals.index', ['q' => '081-111']))
            ->assertOk()->assertSee('นายสมชาย ค้นเจอ')->assertDontSee('นางสาวสมหญิง อีกคน');
        $this->actingAs($team)->get(route('referrals.index', ['q' => 'ไม่มีใครชื่อนี้']))
            ->assertOk()->assertSee('ไม่พบผู้ป่วยที่ตรงกับ "ไม่มีใครชื่อนี้"');
        // ตัวอักษรพิเศษของ SQL LIKE ไม่ทำให้ค้นเจอทุกคน
        $this->actingAs($team)->get(route('referrals.index', ['q' => '%']))
            ->assertOk()->assertDontSee('นายสมชาย ค้นเจอ');
    }

    public function test_ward_staff_only_search_within_their_own_unit(): void
    {
        $ward = \App\Models\Ward::create(['name' => 'หอทดสอบ']);
        $other = \App\Models\Ward::create(['name' => 'หออื่น']);
        $this->referral('คนของหอเรา', 'HN-3001', null, ['ward_id' => $ward->id]);
        $this->referral('คนของหออื่น', 'HN-3002', null, ['ward_id' => $other->id]);
        $staff = User::factory()->create(['role' => User::ROLE_WARD_STAFF, 'ward_id' => $ward->id]);

        $this->actingAs($staff)->get(route('referrals.index', ['q' => 'คนของ']))
            ->assertOk()->assertSee('คนของหอเรา')->assertDontSee('คนของหออื่น');
    }

    public function test_every_page_shows_a_search_box_and_the_bell_lists_new_cases_for_the_team_only(): void
    {
        $this->referral('เคสใหม่ในกระดิ่ง', 'HN-4001', null, ['status' => Referral::STATUS_PENDING_REVIEW, 'confirmed_at' => null, 'confirmed_by' => null]);

        $this->actingAs($this->team())->get(route('dashboard'))->assertOk()
            ->assertSee('ค้นหาชื่อผู้ป่วยหรือ HN')
            ->assertSee('เคสใหม่รอตรวจสอบแผน')->assertSee('เคสใหม่ในกระดิ่ง')->assertSee('class="bell-badge">1<', false);

        $staff = User::factory()->create(['role' => User::ROLE_WARD_STAFF]);
        $this->actingAs($staff)->get(route('dashboard'))->assertOk()
            ->assertSee('ค้นหาชื่อผู้ป่วยหรือ HN')->assertDontSee('bell-btn', false);
    }

    public function test_week_strip_counts_each_day_and_a_day_click_filters_the_lists(): void
    {
        // วันนี้ (จ. 30 พ.ย.) เยี่ยมบ้าน 1, พุธ 2 ธ.ค. โทร 1, เกินกำหนดเยี่ยมบ้าน 1
        $a = $this->referral('วันนี้เยี่ยม', 'HN-5001');
        $this->plan($a, '2026-11-30');
        $b = $this->referral('พุธโทร', 'HN-5002', '081-555-0002', ['zone' => 'out_area']);
        $this->plan($b, '2026-12-02', 'phone_call');
        $c = $this->referral('เกินกำหนดแล้ว', 'HN-5003');
        $this->plan($c, '2026-11-27');

        $team = $this->team();
        $response = $this->actingAs($team)->get(route('dashboard'))->assertOk();
        $strip = $response->viewData('weekStrip');

        $this->assertSame(1, $strip['overdue']['visit']);
        $this->assertSame(0, $strip['overdue']['call']);
        $this->assertCount(7, $strip['days']);
        $this->assertTrue($strip['days'][0]['isToday']);
        $this->assertSame(1, $strip['days'][0]['visit']);
        $this->assertSame(1, $strip['days'][2]['call']);
        $response->assertSee('สัปดาห์นี้')->assertSee('class="wday is-today', false);

        // กดวันพุธ → เหลือเฉพาะนัดของวันนั้น และมีชิปบอกว่ากำลังกรองตามวัน
        $filtered = $this->actingAs($team)->get(route('dashboard', ['day' => '2026-12-02']))->assertOk();
        $filtered->assertSee('พุธโทร')->assertSee('กรองตามวัน:')
            ->assertDontSee('<span class="patient-name">วันนี้เยี่ยม</span>', false)
            ->assertDontSee('<span class="patient-name">เกินกำหนดแล้ว</span>', false);

        // ค่าวันที่ผิดรูปแบบถูกเมินและกลับไปใช้ตัวกรองปกติ
        $this->actingAs($team)->get(route('dashboard', ['day' => "'; DROP TABLE x;--"]))->assertOk()
            ->assertSee('วันนี้เยี่ยม')->assertDontSee('กรองตามวัน:');
    }
}
