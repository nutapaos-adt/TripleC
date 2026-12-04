<?php

namespace Tests\Feature;

use App\Models\CaseType;
use App\Models\FollowUpPlan;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ที่อยู่จริงที่ทีมพบตอนเยี่ยม/โทร ไม่ตรงกับที่หอส่งมา — เก็บแยกจากที่อยู่เดิม ไม่ทับ
 * ถ้าเขตเปลี่ยน ระบบแค่เสนอ พยาบาลต้องยืนยันก่อนเขต/วิธีติดตามของนัดจึงเปลี่ยน
 */
class ActualAddressTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.auto_analyze' => false]);
        Http::fake();
        config([
            'catchment.in_area_sub_districts' => [], 'catchment.in_area_provinces' => [], 'catchment.in_area_districts' => [],
            'catchment.in_area_rules' => [['sub_district' => 'ตำบลในเขต', 'district' => ['เมือง'], 'province' => 'นครสวรรค์', 'moo' => [1, 2]]],
        ]);
    }

    private function team(): User
    {
        return User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);
    }

    /** @return array{0: FollowUpPlan, 1: FollowUpPlan} นัดที่จะบันทึกผล และนัดถัดไปที่ยังไม่เยี่ยม (เยี่ยมบ้าน) */
    private function inAreaCase(): array
    {
        $user = $this->team();
        $patient = Patient::create(['hn' => 'AD-'.uniqid(), 'name' => 'ผู้ป่วยทดสอบที่อยู่', 'zone' => 'in_area', 'address' => '12 หมู่ 1', 'sub_district' => 'ตำบลในเขต', 'district' => 'เมือง', 'province' => 'นครสวรรค์']);
        $caseType = CaseType::firstOrCreate(['slug' => 'med'], ['name' => 'อายุรกรรม']);
        $referral = Referral::create([
            'patient_id' => $patient->id, 'case_type_id' => $caseType->id, 'source_type' => 'ward', 'created_by' => $user->id,
            'raw_notes' => 'x', 'diagnosis' => 'x', 'patient_status' => 'civilian', 'zone' => 'in_area',
            'status' => Referral::STATUS_IN_PROGRESS, 'severity_group' => 'green', 'confirmed_at' => now(), 'confirmed_by' => $user->id,
        ]);
        $now = FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => 1, 'method' => 'home_visit', 'due_date' => today(), 'status' => 'scheduled']);
        $next = FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => 2, 'method' => 'home_visit', 'due_date' => today()->addDays(14), 'status' => 'scheduled']);

        return [$now, $next];
    }

    private function payload(array $extra = []): array
    {
        return array_merge(['method' => 'home_visit', 'visited_at' => now()->format('Y-m-d H:i:s'), 'raw_notes' => 'ไปที่บ้านแล้ว'], $extra);
    }

    public function test_the_visit_form_offers_the_actual_address_box_with_the_sent_address(): void
    {
        [$plan] = $this->inAreaCase();

        $this->actingAs($this->team())->get(route('follow-up-plans.record.create', $plan))
            ->assertOk()->assertSee('ที่อยู่จริงไม่ตรงกับที่ส่งมา')->assertSee('12 หมู่ 1');
    }

    public function test_recording_an_actual_address_keeps_the_sent_address_and_stores_the_actual_one_separately(): void
    {
        [$plan] = $this->inAreaCase();

        $this->actingAs($this->team())->post(route('follow-up-plans.record.store', $plan), $this->payload([
            'addr_changed' => 1, 'addr_address' => '99 หมู่ 2', 'addr_sub_district' => 'ตำบลในเขต', 'addr_district' => 'เมือง', 'addr_province' => 'นครสวรรค์',
            'addr_note' => 'ญาติแจ้งทางโทรศัพท์',
        ]))->assertSessionHasNoErrors();

        $patient = $plan->referral->patient->fresh();
        $this->assertSame('12 หมู่ 1', $patient->address);
        $this->assertSame('99 หมู่ 2', $patient->actual_address);
        $this->assertTrue($patient->hasActualAddress());

        $au = $plan->fresh()->record->address_update;
        $this->assertSame('ญาติแจ้งทางโทรศัพท์', $au['note']);
        $this->assertFalse($au['zone_change']);   // ยังอยู่ในเขตเหมือนเดิม — ไม่มีอะไรต้องยืนยัน
        $this->assertSame('in_area', $plan->referral->fresh()->zone);
    }

    public function test_an_actual_address_in_another_zone_only_proposes_a_change_and_nothing_moves_until_the_nurse_confirms(): void
    {
        [$plan, $next] = $this->inAreaCase();
        $nurse = $this->team();

        $this->actingAs($nurse)->post(route('follow-up-plans.record.store', $plan), $this->payload([
            'addr_changed' => 1, 'addr_address' => '5 หมู่ 9', 'addr_sub_district' => 'ตำบลที่อื่น', 'addr_district' => 'เมือง', 'addr_province' => 'นครสวรรค์',
            'addr_note' => 'ย้ายไปอยู่กับลูกสาว',
        ]))->assertSessionHasNoErrors();

        $record = $plan->fresh()->record;
        $this->assertTrue($record->hasPendingZoneChange());
        $this->assertSame('in_area', $plan->referral->fresh()->zone);           // ยังไม่เปลี่ยนเอง
        $this->assertSame('home_visit', $next->fresh()->method);

        $this->actingAs($nurse)->get(route('follow-up-plans.review', $plan))
            ->assertOk()->assertSee('ข้อเสนอเปลี่ยนเขต')->assertSee('ยืนยันเปลี่ยนเป็นนอกเขต');

        $this->actingAs($nurse)->post(route('follow-up-plans.zone-decision', $plan), ['zone_decision' => 'apply'])->assertSessionHasNoErrors();

        $this->assertSame('out_area', $plan->referral->fresh()->zone);
        $this->assertSame('out_area', $plan->referral->patient->fresh()->zone);
        $this->assertSame('phone_call', $next->fresh()->method);                 // นัดที่ยังไม่เยี่ยมเปลี่ยนเป็นโทร
        $this->assertFalse($record->fresh()->hasPendingZoneChange());
        $this->assertSame('apply', $record->fresh()->address_update['zone_decision']);
    }

    public function test_the_nurse_can_keep_the_old_zone_and_ward_staff_cannot_decide(): void
    {
        [$plan, $next] = $this->inAreaCase();
        $this->actingAs($this->team())->post(route('follow-up-plans.record.store', $plan), $this->payload([
            'addr_changed' => 1, 'addr_sub_district' => 'ตำบลที่อื่น', 'addr_district' => 'เมือง', 'addr_province' => 'นครสวรรค์', 'addr_note' => 'ญาติแจ้ง',
        ]))->assertSessionHasNoErrors();

        $ward = User::factory()->create(['role' => User::ROLE_WARD_STAFF]);
        $this->actingAs($ward)->post(route('follow-up-plans.zone-decision', $plan), ['zone_decision' => 'apply'])->assertForbidden();

        $this->actingAs($this->team())->post(route('follow-up-plans.zone-decision', $plan), ['zone_decision' => 'keep'])->assertSessionHasNoErrors();
        $this->assertSame('in_area', $plan->referral->fresh()->zone);
        $this->assertSame('home_visit', $next->fresh()->method);
        $this->assertSame('keep', $plan->fresh()->record->address_update['zone_decision']);
    }

    public function test_a_note_and_at_least_one_address_field_are_required_when_the_box_is_ticked(): void
    {
        [$plan] = $this->inAreaCase();
        $nurse = $this->team();

        $this->actingAs($nurse)->post(route('follow-up-plans.record.store', $plan), $this->payload(['addr_changed' => 1, 'addr_address' => '1 หมู่ 1']))
            ->assertSessionHasErrors('addr_note');
        $this->actingAs($nurse)->post(route('follow-up-plans.record.store', $plan), $this->payload(['addr_changed' => 1, 'addr_note' => 'x']))
            ->assertSessionHasErrors('addr_address');
        $this->assertNull($plan->fresh()->record);
    }

    public function test_the_case_and_ward_pages_show_sent_and_actual_addresses(): void
    {
        [$plan] = $this->inAreaCase();
        $nurse = $this->team();
        $this->actingAs($nurse)->post(route('follow-up-plans.record.store', $plan), $this->payload([
            'addr_changed' => 1, 'addr_address' => '99 หมู่ 2', 'addr_sub_district' => 'ตำบลในเขต', 'addr_district' => 'เมือง', 'addr_province' => 'นครสวรรค์', 'addr_note' => 'ไปถึงบ้านแล้วไม่พบ',
        ]));

        $this->actingAs($nurse)->get(route('ward.visit-results.show', $plan->referral))
            ->assertOk()->assertSee('ที่อยู่จริงไม่ตรงกับที่ส่งมา')->assertSee('99 หมู่ 2')->assertSee('12 หมู่ 1');
        $this->actingAs($nurse)->get(route('referrals.show', $plan->referral))
            ->assertOk()->assertSee('ที่อยู่ที่ส่งมา')->assertSee('ที่อยู่จริง')->assertSee('99 หมู่ 2');
        $this->actingAs($nurse)->get(route('ward.visit-results'))->assertOk()->assertSee('ที่อยู่จริงต่างจากที่ส่งมา');
    }
}
