<?php

namespace Tests\Feature;

use App\Models\CaseType;
use App\Models\FollowUpPlan;
use App\Models\FollowUpRecord;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * แก้ไขผลติดตามที่บันทึกแล้ว (ผู้บันทึกส่งข้อมูลมาไม่ครบ) — เติมค่าเดิม เก็บประวัติ ล้าง AI เดิมถ้ายังไม่ยืนยัน
 */
class EditFollowUpRecordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.auto_analyze' => false]);
        Http::fake();
    }

    private function user(string $role = User::ROLE_HOME_VISIT_TEAM): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function record(array $overrides = [], string $slug = 'med'): FollowUpRecord
    {
        $user = $this->user();
        $patient = Patient::create(['hn' => 'H-'.uniqid(), 'name' => 'ผู้ป่วยทดสอบแก้ไข', 'zone' => 'in_area']);
        $caseType = CaseType::firstOrCreate(['slug' => $slug], ['name' => $slug === 'palliative-care' ? 'Palliative Care' : 'อายุรกรรม']);
        $referral = Referral::create([
            'patient_id' => $patient->id, 'case_type_id' => $caseType->id, 'source_type' => 'ward', 'created_by' => $user->id,
            'raw_notes' => 'x', 'diagnosis' => 'x', 'patient_status' => 'civilian', 'zone' => 'in_area', 'status' => Referral::STATUS_IN_PROGRESS,
            'severity_group' => $slug === 'palliative-care' ? 'palliative' : 'green', 'confirmed_at' => now(), 'confirmed_by' => $user->id,
        ]);
        $plan = FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => 1, 'method' => 'home_visit', 'due_date' => '2026-11-25', 'status' => 'done']);

        return FollowUpRecord::create($overrides + [
            'follow_up_plan_id' => $plan->id, 'method' => 'home_visit', 'performed_by' => $user->id, 'visited_at' => '2026-11-25 10:00',
            'raw_notes' => 'บันทึกเดิม ตัวเหลือง', 'weight_kg' => 3.1, 'vital_signs' => ['bp' => '110/70', 'pr' => 80],
            'ai_analysis' => ['risk_detected' => false, 'risk_summary' => null, 'recommendation' => 'x', 'suggested_decision' => 'repeat'],
            'ai_analysis_generated_at' => now(),
        ]);
    }

    private function payload(array $extra = []): array
    {
        return $extra + ['method' => 'home_visit', 'visited_at' => '2026-11-25 10:00', 'raw_notes' => 'บันทึกเดิม ตัวเหลือง', 'weight_kg' => '3.1', 'vs_bp' => '110/70', 'vs_pr' => '80'];
    }

    public function test_the_edit_page_is_filled_with_the_saved_values(): void
    {
        $record = $this->record(['tka_assessment' => ['wound' => ['swollen'], 'pain_score' => 6]]);
        $html = $this->actingAs($this->user())->get(route('follow-up-plans.record.edit', $record->plan))->assertOk()->getContent();

        $this->assertStringContainsString('แก้ไขผลติดตาม', $html);
        $this->assertStringContainsString('บันทึกเดิม ตัวเหลือง', $html);
        $this->assertStringContainsString('value="110/70"', $html);
        $this->assertStringContainsString('name="_method" value="PUT"', $html);
    }

    public function test_editing_before_confirmation_logs_the_changes_and_clears_the_old_ai_analysis(): void
    {
        $record = $this->record();
        $editor = $this->user();

        $this->actingAs($editor)->put(route('follow-up-plans.record.update', $record->plan), $this->payload([
            'raw_notes' => 'บันทึกเดิม ตัวเหลือง ไม่ได้ไปตามนัด', 'weight_kg' => '3.4', 'edit_reason' => 'ผู้บันทึกส่งน้ำหนักมาทีหลัง',
        ]))->assertSessionHasNoErrors()->assertRedirect(route('follow-up-plans.review', $record->plan));

        $record->refresh();
        $this->assertSame('บันทึกเดิม ตัวเหลือง ไม่ได้ไปตามนัด', $record->raw_notes);
        $this->assertEquals(3.4, $record->weight_kg);
        $this->assertNull($record->ai_analysis);
        $this->assertNotNull($record->edited_at);
        $this->assertCount(1, $record->edit_log);
        $entry = $record->edit_log[0];
        $this->assertSame($editor->name, $entry['by_name']);
        $this->assertSame('ผู้บันทึกส่งน้ำหนักมาทีหลัง', $entry['reason']);
        $this->assertFalse($entry['after_confirm']);
        $this->assertEqualsCanonicalizing(['อาการ/ปัญหาที่พบ', 'น้ำหนัก (กก.)'], collect($entry['changes'])->pluck('label')->all());

        $this->actingAs($editor)->get(route('follow-up-plans.review', $record->plan))->assertOk()
            ->assertSee('ประวัติการแก้ไขผลติดตาม (1 ครั้ง)')->assertSee('3.1 → 3.4')->assertSee('ผู้บันทึกส่งน้ำหนักมาทีหลัง')->assertSee('แก้ไขผลติดตาม');
    }

    public function test_saving_without_any_change_writes_no_history(): void
    {
        $record = $this->record();

        $this->actingAs($this->user())->put(route('follow-up-plans.record.update', $record->plan), $this->payload())->assertSessionHasNoErrors();

        $record->refresh();
        $this->assertNull($record->edit_log);
        $this->assertNull($record->edited_at);
        $this->assertNotNull($record->ai_analysis);
    }

    public function test_the_form_date_format_and_numeric_strings_are_not_counted_as_changes(): void
    {
        $record = $this->record();

        $this->actingAs($this->user())->put(route('follow-up-plans.record.update', $record->plan), $this->payload(['visited_at' => '2026-11-25T10:00', 'weight_kg' => '3.10']))->assertSessionHasNoErrors();

        $this->assertNull($record->fresh()->edit_log);
    }

    public function test_after_confirmation_only_an_admin_can_edit_and_must_give_a_reason_and_the_decision_stays(): void
    {
        $record = $this->record(['nurse_decision' => 'repeat', 'confirmed_at' => now(), 'confirmed_by' => $this->user()->id]);
        $team = $this->user();
        $admin = $this->user(User::ROLE_ADMIN);

        $this->actingAs($team)->get(route('follow-up-plans.record.edit', $record->plan))->assertForbidden();
        $this->actingAs($team)->put(route('follow-up-plans.record.update', $record->plan), $this->payload(['raw_notes' => 'แก้โดยทีม']))->assertForbidden();

        $this->actingAs($admin)->get(route('follow-up-plans.record.edit', $record->plan))->assertOk()->assertSee('เหตุผลที่แก้ไข');
        $this->actingAs($admin)->put(route('follow-up-plans.record.update', $record->plan), $this->payload(['raw_notes' => 'แก้โดยแอดมิน']))->assertSessionHasErrors('edit_reason');

        $this->actingAs($admin)->put(route('follow-up-plans.record.update', $record->plan), $this->payload(['raw_notes' => 'แก้โดยแอดมิน', 'edit_reason' => 'เติมข้อมูลที่ตกหล่น']))->assertSessionHasNoErrors();

        $record->refresh();
        $this->assertSame('แก้โดยแอดมิน', $record->raw_notes);
        $this->assertSame('repeat', $record->nurse_decision);
        $this->assertNotNull($record->ai_analysis);
        $this->assertTrue($record->edit_log[0]['after_confirm']);
    }

    public function test_editing_keeps_the_old_four_item_adl_and_a_palliative_assessment_can_be_changed(): void
    {
        $record = $this->record(['adl_scores' => [1, 1, 1, 1]]);
        $this->actingAs($this->user())->put(route('follow-up-plans.record.update', $record->plan), $this->payload(['raw_notes' => 'แก้ข้อความ']))->assertSessionHasNoErrors();
        $this->assertSame([1, 1, 1, 1], $record->fresh()->adl_scores);

        $pal = $this->record(['palliative_assessment' => ['qol' => 62, 'esas' => ['pain' => 6]]], 'palliative-care');
        $this->actingAs($this->user())->get(route('follow-up-plans.record.edit', $pal->plan))->assertOk()->assertSee('value="62"', false);
        $this->actingAs($this->user())->put(route('follow-up-plans.record.update', $pal->plan), $this->payload([
            'pal' => ['qol' => '75', 'esas' => ['pain' => '3', 'fatigue' => '5']],
        ]))->assertSessionHasNoErrors();

        $saved = $pal->fresh()->palliative_assessment;
        $this->assertSame(75, $saved['qol']);
        $this->assertSame(['pain' => 3, 'fatigue' => 5], $saved['esas']);
        $changes = collect($pal->fresh()->edit_log[0]['changes']);
        // แสดงเฉพาะส่วนที่เปลี่ยน ไม่ใช่ทั้งกลุ่ม
        $this->assertEqualsCanonicalizing(
            ['ประเมิน Palliative Care › คุณภาพชีวิต', 'ประเมิน Palliative Care › ESAS อาการปวด', 'ประเมิน Palliative Care › ESAS เหนื่อย/อ่อนเพลีย'],
            $changes->pluck('label')->all()
        );
        $this->assertSame(['62', '75'], [$changes->firstWhere('label', 'ประเมิน Palliative Care › คุณภาพชีวิต')['from'], $changes->firstWhere('label', 'ประเมิน Palliative Care › คุณภาพชีวิต')['to']]);
    }

    public function test_a_validation_error_on_edit_keeps_what_the_user_typed(): void
    {
        $record = $this->record();

        $this->actingAs($this->user())->from(route('follow-up-plans.record.edit', $record->plan))
            ->put(route('follow-up-plans.record.update', $record->plan), $this->payload(['raw_notes' => 'ข้อความใหม่ที่พิมพ์', 'weight_kg' => '9999']))
            ->assertSessionHasErrors('weight_kg');

        $this->actingAs($this->user())->get(route('follow-up-plans.record.edit', $record->plan))->assertOk()->assertSee('ข้อความใหม่ที่พิมพ์');
    }
}
