<?php

namespace Tests\Feature;

use App\Models\MonthlyReportPhoto;
use App\Models\Patient;
use App\Models\Referral;
use App\Models\CaseType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ท้ายรายงาน "ตรวจถูกต้อง" ชิดขวา (ยศ / (ชื่อ) / ตำแหน่ง) และส่วน 6 ขึ้นหน้าใหม่เมื่อมีภาพในส่วน 5
 */
class MonthlyReportPrintLayoutTest extends TestCase
{
    use RefreshDatabase;

    private User $team;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-30 10:00:00');
        $this->team = User::factory()->create(['role' => User::ROLE_HOME_VISIT_TEAM]);
        $patient = Patient::create(['hn' => 'H1', 'name' => 'ผู้ป่วยทดสอบ', 'zone' => 'in_area']);
        $referral = Referral::create([
            'patient_id' => $patient->id, 'case_type_id' => CaseType::firstOrCreate(['slug' => 'med'], ['name' => 'อายุรกรรม'])->id, 'source_type' => 'ward', 'created_by' => $this->team->id,
            'raw_notes' => 'x', 'diagnosis' => 'x', 'patient_status' => 'civilian', 'zone' => 'in_area', 'status' => 'in_progress',
        ]);
        $referral->forceFill(['created_at' => '2026-11-05 09:00'])->save();
    }

    private function reportPage()
    {
        return $this->actingAs($this->team)->get(route('reports.monthly', ['month' => '2026-11']))->assertOk();
    }

    public function test_approval_block_shows_rank_with_a_dotted_line_name_in_brackets_position_and_date_and_no_memo_number(): void
    {
        $this->reportPage()->assertSee('ตรวจถูกต้อง')->assertSee('ร.อ.หญิง')->assertSee('( กัลยาณี  หนูตะเภา )', false)->assertSee('พยาบาล ผสวป.')
            ->assertSee('วันที่ :')->assertSee('sign-block-right', false)->assertDontSee('ที่ .....');

        // ปรับผ่าน config/.env: ตำแหน่งเว้นว่าง = ไม่แสดงบรรทัด, ปิดบรรทัดวันที่ได้
        config(['report.approver.position' => '', 'report.approver.show_date' => false]);
        $this->reportPage()->assertDontSee('ap-pos', false)->assertDontSee('วันที่ :');
    }

    public function test_photos_belong_to_their_own_month_and_a_new_month_starts_empty(): void
    {
        // ส่วน 1-6 แสดงเมื่อเดือนนั้นมีใบส่งต่ออย่างน้อย 1 ใบ — ให้เดือน ต.ค. มีด้วย (เดือน พ.ย. มีจาก setUp)
        $octReferral = Referral::first()->replicate();
        $octReferral->forceFill(['created_at' => '2026-10-05 09:00'])->save();
        MonthlyReportPhoto::create(['report_month' => '2026-10-01', 'caption' => 'ภาพเดือนตุลาคม', 'file_path' => 'monthly-report-photos/oct.png', 'uploaded_by' => $this->team->id]);

        $this->actingAs($this->team)->get(route('reports.monthly', ['month' => '2026-10']))->assertOk()->assertSee('ภาพเดือนตุลาคม');
        $this->actingAs($this->team)->get(route('reports.monthly', ['month' => '2026-11']))->assertOk()
            ->assertDontSee('ภาพเดือนตุลาคม')->assertSee('ยังไม่มีภาพการปฏิบัติงานสำหรับเดือนนี้');
    }

    public function test_section_six_starts_a_new_printed_page_only_when_there_are_photos(): void
    {
        $this->reportPage()->assertDontSee('report-long after-photos', false);

        MonthlyReportPhoto::create(['report_month' => '2026-11-01', 'caption' => 'ภาพ', 'file_path' => 'monthly-report-photos/x.png', 'uploaded_by' => $this->team->id]);
        $this->reportPage()->assertSee('report-long after-photos', false);
    }
}
