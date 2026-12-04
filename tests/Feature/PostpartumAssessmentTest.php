<?php

namespace Tests\Feature;

use App\Models\CaseType;
use App\Models\FollowUpPlan;
use App\Models\FollowUpRecord;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\User;
use App\Support\PostpartumAssessment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * แบบติดตามเยี่ยมหญิงหลังคลอดและทารก (เชียงใหม่): ฟอร์มเฉพาะเคสหลังคลอด เก็บต่อครั้ง เติมข้อมูลทั่วไปจากครั้งก่อน
 * และตรวจสัญญาณอันตราย (ตัวเหลือง ไข้ ขาดนัด น้ำหนักทารกลด) ด้วยเกณฑ์ตายตัวโดยไม่พึ่ง AI
 */
class PostpartumAssessmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.auto_analyze' => false]);
        Http::fake();
    }

    private function team(): User
    {
        return User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);
    }

    private function referral(string $slug = 'postpartum'): Referral
    {
        $user = $this->team();
        $patient = Patient::create(['hn' => 'PP-'.uniqid(), 'name' => 'มารดาทดสอบ หลังคลอด', 'zone' => 'in_area']);
        $caseType = CaseType::firstOrCreate(['slug' => $slug], ['name' => $slug === 'postpartum' ? 'หลังคลอด (มารดา/ทารก)' : 'อายุรกรรม']);

        return Referral::create([
            'patient_id' => $patient->id, 'case_type_id' => $caseType->id, 'source_type' => 'ward', 'created_by' => $user->id,
            'raw_notes' => 'x', 'diagnosis' => 'หลังคลอด', 'patient_status' => 'civilian', 'zone' => 'in_area',
            'status' => Referral::STATUS_IN_PROGRESS, 'severity_group' => 'green', 'confirmed_at' => now(), 'confirmed_by' => $user->id,
        ]);
    }

    private function plan(Referral $referral, int $number = 1): FollowUpPlan
    {
        return FollowUpPlan::create(['referral_id' => $referral->id, 'plan_number' => $number, 'method' => 'home_visit', 'due_date' => '2026-12-05', 'status' => 'scheduled']);
    }

    private function payload(array $pp = [], array $extra = []): array
    {
        return $extra + ['method' => 'home_visit', 'visited_at' => '2026-12-05 10:00', 'raw_notes' => 'เยี่ยมแล้ว', 'pp' => $pp];
    }

    public function test_the_form_has_the_postpartum_section_only_for_postpartum_cases(): void
    {
        $plan = $this->plan($this->referral());
        $html = $this->actingAs($this->team())->get(route('follow-up-plans.record.create', $plan))->assertOk()->getContent();
        foreach (['แบบติดตามการเยี่ยมหญิงหลังคลอดและทารก', 'name="pp[baby][jaundice]"', 'name="pp[baby][weight_kg]"', 'name="pp[baby][length_cm]"', 'name="pp[baby][head_cm]"', 'name="pp[case][birth_weight_g]"', 'name="pp[mother][depression]"'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        // ครั้งที่ 1: ไม่มีอาหารเสริม/การตรวจหลังคลอด/การคุมกำเนิด
        $this->assertStringNotContainsString('name="pp[supplement]"', $html);
        $this->assertStringNotContainsString('name="pp[contraception][]"', $html);

        $third = $this->actingAs($this->team())->get(route('follow-up-plans.record.create', $this->plan($this->referral(), 3)))->assertOk()->getContent();
        $this->assertStringContainsString('name="pp[supplement]"', $third);
        $this->assertStringContainsString('name="pp[contraception][]"', $third);
        $this->assertStringContainsString('name="pp[pp_check]"', $third);

        $other = $this->plan($this->referral('med'));
        $this->actingAs($this->team())->get(route('follow-up-plans.record.create', $other))->assertOk()->assertDontSee('name="pp[baby][jaundice]"', false);
    }

    public function test_saving_stores_the_assessment_and_the_decision_page_flags_jaundice_and_a_missed_checkup(): void
    {
        $plan = $this->plan($this->referral(), 3);

        $this->actingAs($this->team())->post(route('follow-up-plans.record.store', $plan), $this->payload([
            'case' => ['birth_weight_g' => '3100', 'delivery_date' => '2026-11-20', 'baby_sex' => 'f', 'conditions' => ['dm'], 'gravida' => '2'],
            'met' => 'met', 'feeding' => 'exclusive',
            'mother' => ['fever' => 'no', 'milk' => 'low'],
            'baby' => ['jaundice' => 'yes', 'weight_kg' => '3.4', 'length_cm' => '51', 'head_cm' => '34.5', 'fever' => 'no'],
            'pp_check' => 'not_done', 'pp_check_reason' => 'ไม่มีรถไปโรงพยาบาล',
            'contraception' => ['injection'], 'education' => ['brushing'],
        ]))->assertSessionHasNoErrors();

        $saved = FollowUpRecord::firstOrFail()->postpartum_assessment;
        $this->assertSame(3, $saved['visit_no']);
        $this->assertSame(3.4, $saved['baby']['weight_kg']);
        $this->assertSame(3100, $saved['case']['birth_weight_g']);
        $this->assertSame(['dm'], $saved['case']['conditions']);
        $this->assertArrayNotHasKey('supplement', $saved);

        $html = $this->actingAs($this->team())->get(route('follow-up-plans.review', $plan))->assertOk()->getContent();
        foreach (['ทารกตัวเหลือง', 'น้ำนมมารดาน้อย/ไม่มี', 'ไม่ได้ไปตรวจหลังคลอด (ไม่มีรถไปโรงพยาบาล)', 'น้ำหนัก 3.4 กก.', 'ตัวยาว 51 ซม.', 'รอบหัว 34.5 ซม.', 'ยาคุมกำเนิดชนิดฉีด', '3,100 กรัม'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
    }

    public function test_general_case_info_is_prefilled_from_the_previous_visit(): void
    {
        $referral = $this->referral();
        $first = $this->plan($referral, 1);
        $this->actingAs($this->team())->post(route('follow-up-plans.record.store', $first), $this->payload([
            'case' => ['birth_weight_g' => '2950', 'delivery_date' => '2026-11-28', 'baby_sex' => 'm'],
        ]))->assertSessionHasNoErrors();

        $second = $this->plan($referral, 2);
        $html = $this->actingAs($this->team())->get(route('follow-up-plans.record.create', $second))->assertOk()->getContent();

        $this->assertStringContainsString('name="pp[case][birth_weight_g]" value="2950"', $html);
        $this->assertMatchesRegularExpression('/name="pp\[case\]\[delivery_date\]"[^>]*value="2026-11-28"/', $html);
        $this->assertMatchesRegularExpression('/name="pp\[case\]\[baby_sex\]" value="m" checked/', $html);
    }

    public function test_the_assessment_can_be_edited_and_the_old_values_fill_the_form(): void
    {
        $plan = $this->plan($this->referral());
        $editor = $this->team();
        $this->actingAs($editor)->post(route('follow-up-plans.record.store', $plan), $this->payload(['baby' => ['weight_kg' => '3.1']]))->assertSessionHasNoErrors();

        $this->actingAs($editor)->get(route('follow-up-plans.record.edit', $plan))->assertOk()->assertSee('name="pp[baby][weight_kg]" value="3.1"', false);

        $this->actingAs($editor)->put(route('follow-up-plans.record.update', $plan), $this->payload(['baby' => ['weight_kg' => '3.3', 'head_cm' => '34']]))->assertSessionHasNoErrors();

        $record = $plan->fresh()->record;
        $this->assertSame(3.3, $record->postpartum_assessment['baby']['weight_kg']);
        $this->assertSame(34, $record->postpartum_assessment['baby']['head_cm']);
        $this->assertCount(1, $record->edit_log);
    }

    public function test_flags_catch_the_newborn_and_mother_danger_signs_and_stay_quiet_when_all_is_normal(): void
    {
        $flags = collect(PostpartumAssessment::flags([
            'visit_no' => 2, 'met' => 'not_met', 'not_met_reason' => 'ไม่อยู่บ้าน',
            'case' => ['birth_weight_g' => 3000],
            'mother' => ['fever' => 'yes', 'wound' => 'abnormal', 'wound_note' => 'บวมแดง', 'depression' => 'yes'],
            'baby' => ['jaundice' => 'yes', 'fever' => 'yes', 'weight_kg' => 2.6],
        ]))->keyBy('key');

        foreach (['not_met', 'baby_jaundice', 'baby_fever', 'baby_weight', 'mother_fever', 'mother_wound', 'mother_depression'] as $key) {
            $this->assertArrayHasKey($key, $flags);
        }
        $this->assertSame('critical', $flags['baby_jaundice']['level']);
        $this->assertSame('critical', $flags['baby_weight']['level']);
        $this->assertStringContainsString('บวมแดง', $flags['mother_wound']['text']);

        // น้ำหนักต่ำกว่าแรกคลอดไม่เกิน 10% ตอนครั้งที่ 1 ยังเป็นเรื่องปกติ แต่ครั้งที่ 2 ขึ้นไปให้ดู
        $this->assertSame([], PostpartumAssessment::flags(['visit_no' => 1, 'case' => ['birth_weight_g' => 3000], 'baby' => ['weight_kg' => 2.8]]));
        $this->assertSame('warning', PostpartumAssessment::flags(['visit_no' => 2, 'case' => ['birth_weight_g' => 3000], 'baby' => ['weight_kg' => 2.8]])[0]['level']);

        $this->assertSame([], PostpartumAssessment::flags([
            'met' => 'met', 'mother' => ['fever' => 'no', 'milk' => 'normal', 'wound' => 'normal', 'depression' => 'no', 'vitamin' => 'daily'],
            'baby' => ['jaundice' => 'no', 'fever' => 'no', 'eyes' => 'normal', 'stool' => 'normal', 'weight_kg' => 3.5], 'case' => ['birth_weight_g' => 3100],
        ]));
    }

    public function test_a_non_postpartum_case_never_stores_the_assessment(): void
    {
        $plan = $this->plan($this->referral('med'));

        $this->actingAs($this->team())->post(route('follow-up-plans.record.store', $plan), $this->payload(['baby' => ['jaundice' => 'yes']]))->assertSessionHasNoErrors();

        $this->assertNull(FollowUpRecord::firstOrFail()->postpartum_assessment);
    }

    public function test_invalid_values_are_rejected(): void
    {
        $plan = $this->plan($this->referral());

        $this->actingAs($this->team())->post(route('follow-up-plans.record.store', $plan), $this->payload(['baby' => ['jaundice' => 'maybe', 'weight_kg' => '99']]))
            ->assertSessionHasErrors(['pp.baby.jaundice', 'pp.baby.weight_kg']);
    }
}
