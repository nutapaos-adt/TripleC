<?php

namespace Tests\Feature;

use App\Services\AiService;
use ReflectionMethod;
use Tests\TestCase;

/**
 * AI ต้องไม่ยกปัญหาเดิม/ประเด็นจากหอมาเป็นสัญญาณเสี่ยงทั้งที่ผลติดตามครั้งนี้ไม่พบ — สัญญาณที่ไม่มีข้อความรองรับในบันทึกครั้งนี้ถูกตัดออกและนับไว้
 */
class AiRiskEvidenceGuardTest extends TestCase
{
    private const NOTES = "โทรเยี่ยมผู้ป่วยนอกเขต\n1. แผลผ่าตัดแห้งดี ปิดการทำแผลแล้ว\n2. ผู้ป่วยเดินเอง ไม่ได้ใช้ walker มีอาการปวดบางครั้ง PS3/10 มียารับประทานบรรเทาปวด\n3. หลังจำหน่ายไม่มี พลัดตกหกล้ม";

    private function normalize(array $result, ?string $notes = self::NOTES): array
    {
        $service = app(AiService::class);
        $method = new ReflectionMethod($service, 'normalizeAnalysis');
        $method->setAccessible(true);

        return $method->invoke($service, array_merge(['parse_error' => false, 'recommendation' => 'x', 'suggested_decision' => 'repeat'], $result), $notes);
    }

    public function test_signals_copied_from_the_original_problem_without_support_in_this_visit_are_dropped(): void
    {
        $out = $this->normalize([
            'risk_detected' => true,
            'risk_summary' => [
                ['signal' => 'เสี่ยงต่อการหกล้ม ต้องใช้ walker', 'evidence' => 'ต้องใช้ walker ช่วยเดิน'],
                ['signal' => 'เสี่ยงติดเชื้อแผลผ่าตัด', 'evidence' => 'จำเป็นต้องได้รับการทำแผลและเฝ้าระวังอาการผิดปกติ'],
                ['signal' => 'ปวดเป็นบางครั้ง PS 3/10', 'evidence' => 'มีอาการปวดบางครั้ง PS3/10'],
            ],
        ]);

        $this->assertSame('1) ปวดเป็นบางครั้ง PS 3/10', $out['risk_summary']);
        $this->assertSame(2, $out['risk_dropped']);
        $this->assertTrue($out['risk_detected']);
    }

    public function test_when_nothing_has_support_no_risk_is_reported_and_the_drop_count_is_kept(): void
    {
        $out = $this->normalize([
            'risk_detected' => true,
            'risk_summary' => [['signal' => 'เสี่ยงต่อการหกล้ม', 'evidence' => 'ต้องใช้ walker ช่วยเดิน'], ['signal' => 'ติดเชื้อ', 'evidence' => '']],
        ]);

        $this->assertNull($out['risk_summary']);
        $this->assertFalse($out['risk_detected']);
        $this->assertSame(2, $out['risk_dropped']);
    }

    public function test_exact_and_slightly_reformatted_quotes_from_the_notes_are_kept(): void
    {
        $out = $this->normalize([
            'risk_detected' => true,
            'risk_summary' => [
                ['signal' => 'ปวด', 'evidence' => 'ปวดบางครั้ง ps3/10'],
                ['signal' => 'ยาแก้ปวด', 'evidence' => 'มียารับประทานบรรเทาปวด'],
            ],
        ]);

        $this->assertSame('1) ปวด 2) ยาแก้ปวด', $out['risk_summary']);
        $this->assertArrayNotHasKey('risk_dropped', $out);
    }

    public function test_plain_string_items_from_older_answers_pass_through_unchecked(): void
    {
        $out = $this->normalize(['risk_detected' => true, 'risk_summary' => ['ซึมลง', 'ไข้สูง']]);

        $this->assertSame('1) ซึมลง 2) ไข้สูง', $out['risk_summary']);
        $this->assertArrayNotHasKey('risk_dropped', $out);
    }

    public function test_the_analysis_prompt_treats_the_original_problem_as_context_only(): void
    {
        $service = app(AiService::class);
        $source = file_get_contents((new \ReflectionClass($service))->getFileName());

        $this->assertStringContainsString('เป็นบริบทเท่านั้น ไม่ใช่หลักฐานว่าพบความเสี่ยงในครั้งนี้', $source);
        $this->assertStringContainsString('ถ้าหา evidence ในผลครั้งนี้ไม่ได้ ห้ามใส่สัญญาณนั้น', $source);
        $this->assertStringContainsString('"risk_summary": [{"signal": string, "evidence": string}]', $source);
    }
}
