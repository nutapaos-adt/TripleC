<?php

namespace App\Services;

use App\Models\CaseType;
use App\Models\FollowUpRecord;
use App\Models\Referral;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiService
{
    /**
     * ให้ AI อ่านข้อความที่เจ้าหน้าที่พิมพ์สรุปไว้ในใบส่งต่อ แล้วร่างข้อเสนอสรุปข้อมูลผู้ป่วย
     * ผลลัพธ์เป็นเพียง "ร่าง" — พยาบาลต้องตรวจสอบและยืนยันก่อนใช้จริงเสมอ (ดู confirmCarePlan)
     *
     * @return array{
     *     patient_type: ?string,
     *     main_problem: ?string,
     *     risk_signals: array<int, string>,
     *     suggested_case_type_slug: ?string,
     *     parse_error: bool,
     *     raw_response?: string,
     * }
     */
    public function summarizeReferral(Referral $referral): array
    {
        $prompt = $this->buildSummaryPrompt($referral);

        $result = $this->parseJsonResponse($this->callOllama($prompt), [
            'patient_type' => null,
            'main_problem' => null,
            'risk_signals' => [],
            'suggested_case_type_slug' => null,
        ]);

        // patient_type ต้องเป็นสรุปสั้น (ฟอร์มยืนยันจำกัดความยาว) — ถ้าโมเดลเขียนยาวเกิน ตัดไว้ให้พยาบาลแก้ต่อได้
        if (is_string($result['patient_type'] ?? null) && mb_strlen($result['patient_type']) > 400) {
            $result['patient_type'] = mb_substr($result['patient_type'], 0, 399).'…';
        }

        // problems เป็นแค่ขั้นช่วยให้โมเดลไล่อ่านทุกหัวข้อก่อนสรุป ไม่ใช่ส่วนหนึ่งของผลลัพธ์ที่สัญญาไว้
        unset($result['problems']);

        return $result;
    }

    /**
     * ให้ AI อ่านผลการเยี่ยม/โทรติดตามที่บันทึกไว้ แล้วเสนอว่าพบสัญญาณเสี่ยงหรือไม่ และควรทำอย่างไรต่อ
     * ผลลัพธ์เป็นเพียง "ข้อเสนอแนะ" — พยาบาลต้องตรวจสอบและยืนยันการตัดสินใจจริงเสมอ (ดู confirmDecision)
     *
     * @return array{
     *     risk_detected: bool,
     *     risk_summary: ?string,
     *     recommendation: ?string,
     *     suggested_decision: ?string,
     *     parse_error: bool,
     *     raw_response?: string,
     * }
     */
    public function analyzeFollowUpRecord(FollowUpRecord $record): array
    {
        $prompt = $this->buildAnalysisPrompt($record);

        // temperature 0: ผลวิเคราะห์ของบันทึกเดียวกันต้องคงที่ (เดิมสุ่มได้ทั้ง refer/repeat) และ num_predict กันคำตอบยาวเกินจำเป็น
        // — เครื่อง Ollama ของแผนกเขียนได้ราว 3-4 โทเคน/วินาที เวลารอจึงแปรตามความยาวคำตอบโดยตรง
        return $this->normalizeAnalysis($this->parseJsonResponse($this->callOllama($prompt, ['num_predict' => 700, 'temperature' => 0]), [
            'risk_detected' => false,
            'risk_summary' => null,
            'recommendation' => null,
            'suggested_decision' => null,
        ]), (string) $record->raw_notes);
    }

    /**
     * ให้ AI อ่านโรคประจำตัวและผลการเยี่ยม/โทรติดตามของเคสที่มีโรคประจำตัวเป็น DM หรือ COPD ในเดือนหนึ่งๆ
     * แล้วสรุปว่าพบภาวะแทรกซ้อนหรือไม่ พร้อมสรุปสั้นๆ — ใช้ประกอบรายงานประจำเดือนเท่านั้น (informational-only)
     * ไม่ใช่การตัดสินใจที่กระทบสถานะเคส/กำหนดการ จึงไม่ต้องผ่านขั้นตอนพยาบาลยืนยันตาม DESIGN.md §4.1
     *
     * @param  \Illuminate\Support\Collection<int, FollowUpRecord>  $records
     * @return array{
     *     has_complication: bool,
     *     summary: ?string,
     *     evidence: ?string,
     *     parse_error: bool,
     *     raw_response?: string,
     * }
     */
    public function summarizeDmCopdComplication(Referral $referral, \Illuminate\Support\Collection $records): array
    {
        $prompt = $this->buildDmCopdPrompt($referral, $records);
        // หลักฐานต้องปรากฏในบันทึกผลเยี่ยม/โทรติดตามที่ส่งให้โมเดลอ่านจริงเท่านั้น
        $notesText = $records->map(fn (FollowUpRecord $r) => (string) $r->raw_notes)->implode("\n");

        // จำกัดความยาวคำตอบ (JSON สั้นๆ) และใช้ temperature 0 ให้ตอบเร็วและคงที่ — ตัวสแกนนี้ไม่ต้องการความหลากหลายของคำตอบ
        $result = $this->parseJsonResponse($this->callOllama($prompt, ['num_predict' => 500, 'temperature' => 0]), [
            'has_complication' => false,
            'summary' => null,
            'evidence' => null,
        ]);

        if ($result['parse_error'] ?? false) {
            return $result;
        }

        // findings เป็นแค่ขั้นช่วยให้โมเดลไล่ดูบันทึกทีละบรรทัดก่อนตัดสิน ไม่ใช่ส่วนหนึ่งของผลลัพธ์
        unset($result['findings']);

        // กันโมเดลมั่วภาวะแทรกซ้อน: ถ้าตอบว่าพบ ต้องมีข้อความหลักฐานที่ "มีอยู่จริงในบันทึก" มายืนยัน — ไม่มีหลักฐาน
        // หรือหลักฐานไม่ปรากฏในบันทึก (เช่น คัดลอกจากตัวอย่างในพรอมต์ หรือแต่งขึ้นเอง) ถือว่ายืนยันไม่ได้ ไม่รายงานว่าพบ
        if (($result['has_complication'] ?? false) && ! $this->evidenceFoundInNotes((string) ($result['evidence'] ?? ''), $notesText)) {
            Log::warning('DM/COPD scan: complication claimed without verifiable evidence in the notes', ['evidence' => $result['evidence'] ?? null]);
            $result['has_complication'] = false;
            $result['summary'] = null;
            $result['evidence'] = null;
        }

        return $result;
    }

    /**
     * หลักฐานที่โมเดลคัดลอกมา (อาจคั่นหลายท่อนด้วย , ; ช่องว่าง หรือขึ้นบรรทัดใหม่) ต้องมีอย่างน้อย 1 ท่อนที่ยาวพอ (>= 6 ตัวอักษร; ถ้าแยกตามช่องว่างต้อง >= 8)
     * และปรากฏอยู่ในบันทึกจริง (เทียบโดยตัดช่องว่าง/เครื่องหมายวรรคตอน และไม่สนตัวพิมพ์เล็กใหญ่)
     */
    protected function evidenceFoundInNotes(string $evidence, string $notesText): bool
    {
        $normalize = fn (string $text) => mb_strtolower((string) preg_replace('/[\s\p{P}\p{S}]+/u', '', $text));
        $notes = $normalize($notesText);

        foreach (preg_split('/[,;\n\/]+/u', $evidence) ?: [] as $piece) {
            $piece = $normalize($piece);

            if (mb_strlen($piece) >= 6 && str_contains($notes, $piece)) {
                return true;
            }
        }

        // โมเดลมักต่อหลายวลีเข้าด้วยกันโดยตัดคำเชื่อมออก (เช่น "ซึม น้ำตาลปลายนิ้ว 48" จากบันทึก "ซึมลง น้ำตาลปลายนิ้ว 48")
        // จึงลองแยกตามช่องว่างอีกชั้น แต่ต้องยาวกว่า (>= 8 ตัวอักษร) กันคำสั้นๆ ทั่วไปอย่าง "น้ำตาล" ไปตรงกับบันทึกโดยบังเอิญ
        foreach (preg_split('/[\s,;\/]+/u', $evidence) ?: [] as $word) {
            $word = $normalize($word);

            if (mb_strlen($word) >= 8 && str_contains($notes, $word)) {
                return true;
            }
        }

        return false;
    }

    /**
     * ภาวะแทรกซ้อน/เหตุการณ์ที่ถือว่า "เกี่ยวข้องกับโรค" ใช้ในพรอมต์ของรายงานประจำเดือน
     */
    public const DM_COMPLICATION_EXAMPLES = 'น้ำตาลในเลือดต่ำหรือสูงผิดปกติ/ซึมจากน้ำตาล, ภาวะ DKA/HHS, แผลเบาหวานที่เท้า หรือแผลหายช้า/ติดเชื้อที่แผลในผู้ป่วยเบาหวาน, ชาปลายมือปลายเท้า, ตามัวหรือโรคจอตาจากเบาหวาน, โรคไตจากเบาหวาน, ต้องเข้าห้องฉุกเฉินหรือนอนโรงพยาบาลเพราะน้ำตาล/แผลเบาหวาน';

    public const COPD_COMPLICATION_EXAMPLES = 'หอบกำเริบเฉียบพลัน (acute exacerbation), เหนื่อยมากขึ้นกว่าปกติหรือต้องเพิ่มออกซิเจน, ออกซิเจนในเลือดต่ำผิดปกติ, ไอเสมหะมากขึ้น/เปลี่ยนสี, ปอดอักเสบหรือติดเชื้อทางเดินหายใจ, ภาวะหายใจล้มเหลว, ต้องเข้าห้องฉุกเฉินหรือนอนโรงพยาบาลเพราะปัญหาการหายใจ';

    protected function buildDmCopdPrompt(Referral $referral, \Illuminate\Support\Collection $records): string
    {
        $underlyingDisease = $referral->underlying_disease ?: '-';

        $notesText = $records
            ->map(fn (FollowUpRecord $r) => '- '.($r->raw_notes ?: '-'))
            ->implode("\n");

        $glossaryText = $this->glossary()->promptSection($underlyingDisease, $notesText);

        $diseaseLower = mb_strtolower($underlyingDisease);
        $hasDm = str_contains($diseaseLower, 'dm');
        $hasCopd = str_contains($diseaseLower, 'copd');

        // โรคเป้าหมายของเคสนี้เท่านั้น — กันโมเดลไปสรุปโรคอื่นที่ผู้ป่วยมี (เช่น HT) หรือเหตุการณ์ทั่วไปมาเป็นภาวะแทรกซ้อน
        $targetLines = [];
        if ($hasDm) {
            $targetLines[] = '- เบาหวาน (DM) ภาวะที่นับว่าเกี่ยวข้อง เช่น: '.self::DM_COMPLICATION_EXAMPLES;
        }
        if ($hasCopd) {
            $targetLines[] = '- ถุงลมโป่งพอง (COPD) ภาวะที่นับว่าเกี่ยวข้อง เช่น: '.self::COPD_COMPLICATION_EXAMPLES;
        }
        $targetText = implode("\n            ", $targetLines);
        $targetNames = implode(' และ ', array_filter([$hasDm ? 'เบาหวาน (DM)' : null, $hasCopd ? 'COPD' : null]));

        return <<<PROMPT
            คุณเป็นผู้ช่วยพยาบาลในหน่วยเยี่ยมบ้าน ทำหน้าที่ช่วยอ่านผลการเยี่ยม/โทรติดตามของผู้ป่วย แล้วสรุปว่าพบ
            "ภาวะแทรกซ้อนหรืออาการกำเริบที่เกิดจากโรค {$targetNames} โดยตรง" หรือไม่ (ใช้ประกอบรายงานประจำเดือนเท่านั้น ไม่ใช่การตัดสินใจทางคลินิก)

            โรคประจำตัวของผู้ป่วย: {$underlyingDisease}

            โรคเป้าหมายที่ต้องดูเท่านั้น และตัวอย่างภาวะที่นับว่าเกี่ยวข้อง:
            {$targetText}

            ผลการติดตามที่ไปเยี่ยมบ้าน/โทรติดตามแล้วในเดือนนี้:
            """
            {$notesText}
            """

            {$glossaryText}

            กฎที่ต้องทำตามอย่างเคร่งครัด:
            1. ช่อง findings ให้ทำก่อนช่องอื่น: ไล่อ่านบันทึกทีละบรรทัด แล้วจดอาการ/เหตุการณ์ที่บันทึกไว้ ข้อละไม่เกิน 5 คำ รวมไม่เกิน 6 ข้อ
            2. นับเป็นภาวะแทรกซ้อนเฉพาะที่เกี่ยวกับโรคเป้าหมายข้างต้นโดยตรงเท่านั้น
            3. ห้ามนับเหตุการณ์หรือโรคอื่นที่ไม่ใช่ภาวะแทรกซ้อนของโรคเป้าหมาย เช่น พลัดตกหกล้ม แผลกดทับ ปัญหาผู้ดูแล การย้ายที่อยู่หรือส่งไปสถานดูแล/บ้านพักคนชรา ความดันโลหิตสูง (HT) โรคหัวใจ ไขมันในเลือด
               แม้บันทึกจะพูดถึงเหตุการณ์เหล่านั้น และแม้ผู้ป่วยจะมีโรคเหล่านั้นเป็นโรคประจำตัวด้วย ก็ไม่ใช่ภาวะแทรกซ้อนของ {$targetNames}
            4. ถ้าบันทึกไม่มีหลักฐานชัดเจนของภาวะแทรกซ้อนที่เกี่ยวข้อง ให้ตอบ has_complication เป็น false และ summary เป็น null ห้ามเดาหรือตีความเกินกว่าที่เขียนไว้
            5. ใช้เฉพาะข้อความในผลการติดตามที่ไปเยี่ยมบ้านด้านบนเท่านั้น (การวินิจฉัยโรคประจำตัวอย่างเดียว เช่น "DM" ไม่ถือเป็นภาวะแทรกซ้อน)
            6. ถ้าตอบ true ช่อง summary ต้องระบุชื่อภาวะที่พบอย่างเจาะจง และบอกว่าเกี่ยวข้องกับโรคใด (เช่น "น้ำตาลในเลือดต่ำและซึม (DM)") ห้ามเขียนกว้างๆ เช่น "พบภาวะแทรกซ้อน"
               และช่อง evidence ต้องคัดลอกข้อความสั้นๆ จากบันทึกที่ยืนยันภาวะนั้นมาตรงตามตัวอักษร (ห้ามเรียบเรียงใหม่)

            ตัวอย่างรูปแบบคำตอบ (เป็นแค่ตัวอย่างรูปแบบ ห้ามนำเนื้อหานี้ไปใช้ตอบ — ต้องใช้บันทึกจริงด้านบนเท่านั้น):
            {"findings": ["พลัดตกเตียง", "แผลกดทับก้นกบ", "ส่งไปสถานดูแล"], "has_complication": false, "summary": null, "evidence": null}
            {"findings": ["ซึม", "น้ำตาลปลายนิ้ว 48"], "has_complication": true, "summary": "น้ำตาลในเลือดต่ำและซึม (DM)", "evidence": "ซึม น้ำตาลปลายนิ้ว 48"}
            {"findings": ["ไอเสมหะมากขึ้น", "มีไข้", "ส่งห้องฉุกเฉิน"], "has_complication": true, "summary": "ติดเชื้อทางเดินหายใจ ไอเสมหะมากขึ้นและมีไข้ ต้องส่งห้องฉุกเฉิน (COPD)", "evidence": "ไอเสมหะมากขึ้น, มีไข้, ส่งห้องฉุกเฉิน"}

            ตอบกลับเป็น JSON เท่านั้น ห้ามมีข้อความอื่นใดนอกเหนือจาก JSON ตามโครงสร้างนี้เป๊ะๆ:
            {"findings": string[], "has_complication": true/false, "summary": string หรือ null, "evidence": string หรือ null}
            PROMPT;
    }

    protected function buildAnalysisPrompt(FollowUpRecord $record): string
    {
        $plan = $record->plan;
        $referral = $plan->referral;
        $summary = $referral->confirmed_summary ?? $referral->ai_summary ?? [];

        $caseTypeName = $referral->caseType?->name ?? '-';
        $mainProblem = $summary['main_problem'] ?? '-';
        $ppsScoreText = $record->pps_score !== null ? (string) $record->pps_score : 'ไม่ได้ประเมิน';
        $planNumber = $plan->plan_number;

        // ค่าที่พยาบาลกรอกเป็นช่อง (เดิมไม่ถูกส่งให้ AI เลย) + ประเด็นที่หอ/ทีมฝากติดตาม — ให้ AI เห็นตัวเลขจริงพร้อมผลตรวจเกณฑ์ตายตัว
        $vitalsText = VitalSignFlags::promptText($record->vital_signs);
        $concerns = collect($summary['risk_signals'] ?? [])->filter()->map(fn ($s) => '- '.$s)->implode("\n");
        $concernsText = $concerns !== '' ? $concerns : '- ไม่ระบุ';

        $previousRecords = $referral->followUpPlans()
            ->with('record')
            ->where('plan_number', '<', $plan->plan_number)
            ->get()
            ->pluck('record')
            ->filter()
            ->map(fn ($r) => "- ครั้งที่ {$r->plan->plan_number} (PPS {$r->pps_score}): {$r->raw_notes}")
            ->implode("\n");

        // ข้อมูลพื้นฐานของผู้ป่วย (บริบทเท่านั้น) — เดิม AI ไม่รู้การวินิจฉัย/การผ่าตัด/อุปกรณ์/แพ้ยา จึงตีความผลติดตามโดยไม่รู้ที่มาของเคส
        // ไม่ส่งชื่อ/HN/เบอร์โทร เหมือนเดิม
        $surgeryDays = ($referral->surgery_date && $record->visited_at) ? (int) $referral->surgery_date->diffInDays($record->visited_at) : null;
        $backgroundLines = array_filter([
            $referral->diagnosis ? '- การวินิจฉัย: '.$referral->diagnosis : null,
            $referral->underlying_disease ? '- โรคประจำตัว: '.$referral->underlying_disease : null,
            ($referral->surgery_history || $referral->surgery_date)
                ? '- การผ่าตัด: '.($referral->surgery_history ?: 'ไม่ระบุ').($surgeryDays !== null ? " (ผ่านมา {$surgeryDays} วัน ณ วันที่ติดตาม)" : '')
                : null,
            ! empty($referral->equipment) ? '- อุปกรณ์ที่ใช้: '.implode(', ', $referral->equipment) : null,
            $referral->drugAllergyText() ? '- ประวัติแพ้ยา: '.$referral->drugAllergyText() : null,
        ]);
        $backgroundText = $backgroundLines !== [] ? implode("\n", $backgroundLines) : '- ไม่ระบุ';

        $glossaryText = $this->glossary()->promptSection($mainProblem, (string) $record->raw_notes, $previousRecords, implode(' ', $backgroundLines));
        $previousRecordsText = $previousRecords !== '' ? $previousRecords : '- ไม่มี (เป็นการติดตามครั้งแรก)';

        return <<<PROMPT
            คุณเป็นผู้ช่วยพยาบาลในหน่วยเยี่ยมบ้าน ทำหน้าที่ช่วยอ่านผลการเยี่ยมบ้าน/โทรติดตามที่เพิ่งบันทึก
            แล้วเสนอว่าพบสัญญาณเสี่ยงหรือไม่ และควรทำอย่างไรต่อ (พยาบาลจะเป็นผู้ตัดสินใจจริงและยืนยันเสมอ)

            ประเภทเคส: {$caseTypeName}
            ข้อมูลพื้นฐานของผู้ป่วย (เป็นบริบทเท่านั้น ใช้เข้าใจที่มาของเคส ไม่ใช่หลักฐานว่าพบความเสี่ยงในครั้งนี้):
            {$backgroundText}
            ปัญหาสำคัญเดิม (เป็นบริบทเท่านั้น ไม่ใช่หลักฐานว่าพบความเสี่ยงในครั้งนี้): {$mainProblem}
            ครั้งที่ติดตาม: {$planNumber}
            PPS Score ครั้งนี้: {$ppsScoreText}
            สัญญาณชีพครั้งนี้ที่วัดได้: {$vitalsText}
            ประเด็นที่ต้องการให้ติดตามจากหอ/ทีม (เป็นบริบทเท่านั้น บอกว่าควรดูอะไร ไม่ใช่สัญญาณเสี่ยง):
            {$concernsText}

            ผลการติดตามครั้งนี้ที่เจ้าหน้าที่บันทึก:
            """
            {$record->raw_notes}
            """

            ประวัติการติดตามครั้งก่อนหน้า:
            {$previousRecordsText}

            {$glossaryText}

            กฎที่ต้องทำตามอย่างเคร่งครัด:
            1. ห้ามระบุอาการ ตำแหน่งอวัยวะ ค่าที่วัดได้ หรือรายละเอียดใดๆ ที่ไม่ได้เขียนไว้ชัดเจนในบันทึก ห้ามเดา/ตีความคำย่อทางการแพทย์ที่ไม่แน่ใจความหมาย
               — คำย่อที่อยู่ในอภิธานศัพท์ด้านบนใช้ความหมายนั้นได้ ยกเว้นคำที่มีหลายความหมาย ให้ตีความจากบริบท ถ้าบริบทไม่ชัดให้คงคำย่อเดิมไว้และระบุว่า "ไม่แน่ใจ" แทนการเดา
               (ตัวอย่างสิ่งที่ห้ามทำ: บันทึกเขียนว่า "OD" แล้วไปตีความว่าหมายถึงดวงตา ทั้งที่ไม่ได้เขียนไว้)
            2. ความถูกต้องสำคัญกว่าความสละสลวย — ถ้าไม่มั่นใจ ให้เขียนสั้นและตรงตามบันทึกเดิมไว้ก่อน ดีกว่าเขียนให้ดูดีแต่ผิดข้อเท็จจริง
            3. ช่อง findings ให้ทำก่อนช่องอื่น: ไล่อ่านผลการติดตามครั้งนี้ทีละบรรทัดจนครบ แล้วจดอาการ ค่าที่วัดได้ และปัญหาที่บันทึกไว้
               เป็นรายการสั้นๆ หนึ่งรายการต่อหนึ่งเรื่อง ห้ามข้ามบรรทัดใด แต่ละรายการไม่เกิน 6 คำ (ห้ามคัดลอกประโยคยาว) รวมไม่เกิน 10 รายการ (ช่องนี้ใช้ช่วยอ่านให้ครบเท่านั้น)
            4. ช่อง risk_summary ต้องครอบคลุม "ทุก" สัญญาณเสี่ยงใน findings ไม่ใช่แค่เรื่องเดียวที่เด่นที่สุด
               — พิจารณา findings ทีละรายการ เช่น อาการหรือค่าสัญญาณชีพที่ผิดปกติ ปัญหาการใช้ยา/อุปกรณ์/การให้อาหาร การขาดนัด ความปลอดภัย และภาวะของผู้ดูแล
               — อาการหรือค่าสัญญาณชีพที่ผิดปกติแม้เพียงเล็กน้อยต้องใส่ไว้ด้วย ถ้าไม่แน่ใจว่าเรื่องใดเป็นสัญญาณเสี่ยงหรือไม่ ให้ใส่ไว้ก่อน
                 เพราะการตกหล่นสัญญาณเสี่ยงอันตรายกว่าการใส่เกิน (พยาบาลจะเป็นผู้คัดออกเอง) — แต่ต้องเป็นเรื่องที่ปรากฏในผลการติดตามครั้งนี้เท่านั้น และห้ามใส่เรื่องที่บันทึกไว้ว่าปกติ/ไม่พบ/ทำได้แล้ว
               — risk_summary เป็นรายการ (array) หนึ่งรายการต่อหนึ่งสัญญาณเสี่ยง แต่ละรายการเป็นออบเจ็กต์ {"signal": ..., "evidence": ...} ห้ามรวมหลายเรื่องที่ไม่เกี่ยวกันไว้ในรายการเดียว
               — ถ้าอาการหลายอย่างเกิดร่วมกันในเรื่องเดียวกัน จะรวมไว้ในรายการเดียวได้ แต่ต้องระบุอาการและค่าที่วัดได้เหล่านั้นให้ครบตามที่บันทึก
            5. ช่อง risk_detected เป็น true เมื่อพบสัญญาณเสี่ยงอย่างน้อยหนึ่งรายการ ถ้าไม่พบเลยให้ risk_detected เป็น false และ risk_summary เป็นรายการว่าง []
            6. ช่อง recommendation ต้องเป็นคำแนะนำเบื้องต้นที่ตอบสนองต่อสัญญาณเสี่ยงทุกรายการใน risk_summary ไม่ใช่แค่รายการเดียว
            7. สัญญาณชีพ: ใช้ตัวเลขตามที่ให้มาตรงๆ และถือว่าผิดปกติเฉพาะค่าที่ระบุว่า "ผิดปกติตามเกณฑ์" เท่านั้น ห้ามเรียกค่าที่อยู่ในเกณฑ์ปกติว่าต่ำ/สูง/ผิดปกติ
               ถ้าบันทึกกล่าวถึงประเด็นที่ต้องการให้ติดตามด้านบนข้อใด ให้ดูว่าผลการติดตามครั้งนี้ตอบประเด็นนั้นแล้วหรือยัง (ไม่ต้องสรุปประเด็นที่ตอบแล้วว่าปกติเป็นความเสี่ยง)
            8. ช่อง suggested_decision ต้องเป็นคำภาษาอังกฤษตัวพิมพ์เล็กเพียงคำเดียวจากสามคำนี้เท่านั้น ห้ามตอบคำอื่นหรือหลายคำรวมกัน:
               repeat = ติดตามซ้ำ (ยังต้องเฝ้าดูอาการต่อเนื่องแต่ยังไม่ถึงระดับที่ต้องส่งต่อ)
               refer = ส่งต่อให้สถานพยาบาลใกล้บ้าน (รพ.สต./โรงพยาบาล) ลงไปเยี่ยมและดูแลต่อ ใช้เมื่อผู้ป่วยไม่จำเป็นต้องให้ทีมเยี่ยมบ้านของโรงพยาบาลติดตามต่อ หรือควรให้สถานพยาบาลใกล้บ้านรับช่วงดูแล
               close = ยุติการติดตาม (พ้นภาวะที่ต้องติดตาม เสียชีวิต หรือย้ายออกนอกพื้นที่)
               — นี่เป็นเพียงข้อเสนอ พยาบาลจะเป็นผู้ตัดสินใจจริงเสมอ
            9. ห้ามนำ "ข้อมูลพื้นฐานของผู้ป่วย" "ปัญหาสำคัญเดิม" หรือ "ประเด็นที่ต้องการให้ติดตามจากหอ/ทีม" มาเป็นสัญญาณเสี่ยงเอง สัญญาณเสี่ยงต้องมีข้อความรองรับอยู่ในผลการติดตามครั้งนี้
               ถ้าผลครั้งนี้ระบุว่าปกติ/ไม่พบ/ไม่มี/ทำได้แล้ว (เช่น "ไม่ได้ใช้ walker", "ไม่มีพลัดตกหกล้ม", "แผลแห้งดี ปิดการทำแผลแล้ว") ให้ถือว่าไม่ใช่สัญญาณเสี่ยง แม้ปัญหาเดิมจะระบุไว้ก็ตาม
               ช่อง signal = ชื่อสัญญาณเสี่ยงสั้นๆ ช่อง evidence = คัดลอกข้อความสั้นๆ จากผลการติดตามครั้งนี้ที่ยืนยันสัญญาณนั้นมาตรงตามตัวอักษร (ห้ามคัดลอกจากปัญหาเดิมหรือประเด็นจากหอ) ถ้าหา evidence ในผลครั้งนี้ไม่ได้ ห้ามใส่สัญญาณนั้น

            ตอบกลับเป็น JSON เท่านั้น ห้ามมีข้อความอื่นใดนอกเหนือจาก JSON ตามโครงสร้างนี้:
            {"findings": string[], "risk_detected": boolean, "risk_summary": [{"signal": string, "evidence": string}], "recommendation": string, "suggested_decision": string}
            PROMPT;
    }

    /**
     * ข้อความ evidence ที่ AI อ้างมี "อยู่จริง" ในบันทึกหรือไม่ — เทียบแบบไม่สนช่องว่าง/เครื่องหมาย/ตัวพิมพ์ ตรงตัว หรือใกล้เคียงมาก (ตัวอักษรต่อเนื่อง 3 ตัว ตรงกับบันทึกอย่างน้อย 75%)
     * ใช้กรองสัญญาณเสี่ยงที่ AI แต่งขึ้นจากปัญหาเดิมโดยไม่มีในผลติดตามครั้งนี้ — evidence ว่างถือว่าไม่มีหลักฐาน
     */
    protected function evidenceSupported(string $evidence, string $notes): bool
    {
        $norm = fn (string $text) => preg_replace('/[^\p{L}\p{N}\p{M}]+/u', '', mb_strtolower($text));
        $e = $norm($evidence);
        $n = $norm($notes);

        if (mb_strlen($e) < 3) {
            return false;
        }

        if (str_contains($n, $e)) {
            return true;
        }

        $total = mb_strlen($e) - 2;
        $hit = 0;
        for ($i = 0; $i < $total; $i++) {
            if (str_contains($n, mb_substr($e, $i, 3))) {
                $hit++;
            }
        }

        return $hit / $total >= 0.75;
    }

    /**
     * กันผลลัพธ์รูปแบบผิดที่โมเดลขนาดเล็กตอบมาบ่อย ไม่ให้หลุดไปถึงหน้าจอ — ไม่แตะผลกรณี parse_error
     *
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    protected function normalizeAnalysis(array $result, ?string $notes = null): array
    {
        if ($result['parse_error'] ?? false) {
            return $result;
        }

        // findings เป็นแค่ขั้นช่วยให้โมเดลอ่านบันทึกครบทุกบรรทัดก่อนตัดสิน ไม่ใช่ส่วนหนึ่งของผลลัพธ์ที่สัญญาไว้
        unset($result['findings']);

        // สัญญาณเสี่ยงรูปแบบ {signal, evidence}: ตรวจว่าข้อความ evidence มีอยู่จริงในบันทึกของครั้งนี้ — กัน AI ยกปัญหาเดิม/ประเด็นจากหอมาเป็นความเสี่ยง
        // ทั้งที่ผลติดตามไม่พบ รายการที่ไม่มีหลักฐานถูกตัดออกและนับไว้ให้พยาบาลเห็น (รายการแบบข้อความเปล่าจากโมเดลเก่าไม่ถูกตรวจ)
        $dropped = 0;
        if (is_array($result['risk_summary'] ?? null)) {
            $kept = [];
            foreach ($result['risk_summary'] as $item) {
                if (! is_array($item)) {
                    $kept[] = $item;

                    continue;
                }

                $signal = is_scalar($item['signal'] ?? null) ? trim((string) $item['signal']) : '';
                $evidence = is_scalar($item['evidence'] ?? null) ? trim((string) $item['evidence']) : '';

                if ($signal === '') {
                    continue;
                }

                if ($notes !== null && ! $this->evidenceSupported($evidence, $notes)) {
                    $dropped++;

                    continue;
                }

                $kept[] = $signal;
            }
            $result['risk_summary'] = $kept;

            if ($kept === []) {
                $result['risk_detected'] = false;
            }
        }
        if ($dropped > 0) {
            $result['risk_dropped'] = $dropped;
        }

        // prompt ขอ risk_summary เป็น array (ทำให้โมเดลแจกแจงครบทุกสัญญาณ) แต่หน้า review และผู้เรียกใช้
        // คาดหวังข้อความ — จึงรวมเป็นข้อความเดียวแบบ "1) ... 2) ..." ที่นี่ ผลที่คืนไปยังคงเป็น ?string เหมือนเดิม
        if (is_array($result['risk_summary'])) {
            $items = array_values(array_filter(array_map(
                fn ($item) => is_scalar($item) ? trim((string) $item) : '',
                $result['risk_summary'],
            ), fn ($item) => $item !== ''));

            $result['risk_summary'] = $items === [] ? null : implode(' ', array_map(
                fn ($item, $i) => preg_match('/^\d+\)/', $item) === 1 ? $item : ($i + 1).') '.$item,
                $items,
                array_keys($items),
            ));
        } elseif (is_string($result['risk_summary']) && in_array(mb_strtolower(trim($result['risk_summary'])), ['', 'null', 'none', 'ไม่พบ'], true)) {
            $result['risk_summary'] = null;
        }

        if (is_array($result['recommendation'])) {
            $result['recommendation'] = implode(' ', array_filter($result['recommendation'], 'is_scalar'));
        }

        // ข้อความ "false" เป็น truthy ใน PHP — ต้องแปลงให้เป็น boolean จริงก่อนไปติ๊ก checkbox ไว้ล่วงหน้า
        if (! is_bool($result['risk_detected'])) {
            $result['risk_detected'] = filter_var($result['risk_detected'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                ?? ($result['risk_summary'] !== null);
        }

        // suggested_decision ใช้เลือก radio ไว้ล่วงหน้า — ค่าที่ไม่ใช่ตัวเลือกจริงให้เป็น null (ไม่เลือกอะไรไว้)
        $decision = is_string($result['suggested_decision']) ? mb_strtolower(trim($result['suggested_decision'])) : null;
        $result['suggested_decision'] = in_array($decision, ['repeat', 'refer', 'close'], true) ? $decision : null;

        return $result;
    }

    protected function buildSummaryPrompt(Referral $referral): string
    {
        $patient = $referral->patient;
        $age = $patient->dob ? $patient->dob->age : null;

        $caseTypeOptions = CaseType::where('is_active', true)->pluck('name', 'slug');
        $optionsText = $caseTypeOptions
            ->map(fn ($name, $slug) => "- {$slug}: {$name}")
            ->implode("\n");

        $zoneText = $referral->zone === 'in_area' ? 'ในเขตรับผิดชอบ' : 'นอกเขตรับผิดชอบ';

        $glossaryText = $this->glossary()->promptSection((string) $referral->raw_notes);

        return <<<PROMPT
            คุณเป็นผู้ช่วยพยาบาลในหน่วยเยี่ยมบ้าน ทำหน้าที่ช่วยอ่านและสรุปข้อมูลผู้ป่วยจากข้อความที่เจ้าหน้าที่พิมพ์ไว้
            เพื่อเสนอร่างแผนติดตามให้พยาบาลตรวจสอบ (พยาบาลจะเป็นผู้ยืนยันหรือแก้ไขก่อนใช้จริงเสมอ)

            ข้อมูลผู้ป่วย:
            - อายุโดยประมาณ: {$age} ปี
            - เขตพื้นที่: {$zoneText}

            ข้อความจากเจ้าหน้าที่:
            """
            {$referral->raw_notes}
            """

            {$glossaryText}

            ประเภทเคสที่เลือกได้ (เลือกที่ตรงที่สุดจาก slug ด้านล่าง):
            {$optionsText}

            กฎที่ต้องทำตามอย่างเคร่งครัด:
            1. เขียนเนื้อหาแต่ละช่องด้วยคำพูดของคุณเองจากการอ่านข้อความข้างต้นเท่านั้น ห้ามคัดลอกข้อความมาวางตรงๆ โดยไม่สรุป
            2. ห้ามระบุตำแหน่งอวัยวะ อาการ หรือรายละเอียดใดๆ ที่ไม่ได้เขียนไว้ชัดเจนในข้อความ ห้ามเดา/ตีความคำย่อทางการแพทย์ที่ไม่แน่ใจความหมาย
               — ถ้าคำย่อหรือข้อความส่วนใดไม่ชัดเจน ให้คงคำเดิมไว้หรือบอกว่า "ไม่ระบุชัดเจน" แทนการเดาเติมรายละเอียดขึ้นมาเอง
               (ตัวอย่างสิ่งที่ห้ามทำ: ข้อความเขียนว่า "OD" แล้วไปตีความว่าหมายถึงดวงตา ทั้งที่ไม่ได้เขียนไว้)
               — คำย่อที่อยู่ในอภิธานศัพท์ด้านบนใช้ความหมายนั้นได้ ยกเว้นคำที่มีหลายความหมาย ให้ตีความจากบริบท ถ้าไม่ชัดให้ระบุว่า "ไม่แน่ใจ"
            3. ความถูกต้องสำคัญกว่าความสละสลวย — ถ้าไม่มั่นใจ ให้เขียนสั้นและตรงตามข้อความเดิมไว้ก่อน ดีกว่าเขียนให้ดูดีแต่ผิดข้อเท็จจริง
            4. ช่อง patient_type ต้องเป็นคำอธิบายเกี่ยวกับตัวผู้ป่วยเอง (เช่น เพศ วัย โรคประจำตัวเด่น) เท่านั้น และต้องสั้น ไม่เกิน 1-2 ประโยค (ไม่เกิน 150 ตัวอักษร)
               ห้ามใส่รายละเอียดของแต่ละปัญหาลงในช่องนี้ — รายละเอียดให้ไปอยู่ในช่อง main_problem และ risk_signals
               ห้ามใส่ slug หรือชื่อประเภทเคสในช่องนี้เด็ดขาด — slug ประเภทเคสให้ใส่เฉพาะในช่อง suggested_case_type_slug เท่านั้น
               ทั้งสองช่องนี้เป็นคนละเรื่องกัน ห้ามสลับหรือใส่ค่าเดียวกัน
            5. ช่อง risk_signals คือ "ประเด็นที่ต้องติดตาม" ต้องครอบคลุม "ทุก" ประเด็นที่ข้อความต้นฉบับสั่งให้ติดตาม/ระวังไว้ ไม่ใช่แค่ประเด็นเดียวที่เด่นที่สุด รวมถึงวันนัดหรือแล็บที่ข้อความระบุไว้
               — ถ้าข้อความมีทั้งคำสั่งดูแลแผล/สังเกตอาการติดเชื้อ และคำเตือนเรื่องความปลอดภัย (เช่น ระวังพลัดตกหกล้ม) ต้องใส่ทั้งสองเรื่องแยกกัน ห้ามเลือกใส่แค่เรื่องเดียว
               — risk_signals ให้แยกเป็นรายการย่อยตามแต่ละสัญญาณ/คำเตือนที่พบ ไม่ใช่สรุปรวมเป็นประโยคเดียว
            6. ห้ามระบุชื่อโรค ชนิดของโรค หรือผลการวินิจฉัยที่ข้อความไม่ได้เขียนไว้ตรงๆ (เช่น ข้อความบอกแค่ "หัวใจล้มเหลว" ห้ามเติมว่าเป็นชนิดใด หรือค่า EF เท่าไร) ใช้เฉพาะคำที่มีในข้อความหรือในอภิธานศัพท์
            7. ช่อง problems ให้ทำก่อนช่องอื่น: ไล่อ่านข้อความทีละบรรทัดจนครบ แล้วจดทุกปัญหา/หัวข้อที่ข้อความพูดถึง (เช่น แต่ละข้อที่มีเลขกำกับ) ข้อละ 1 รายการสั้นๆ ห้ามข้ามข้อใด
               — main_problem ต้องกล่าวถึงทุกรายการใน problems และ risk_signals ต้องมีสิ่งที่ต้องติดตามของทุกรายการ ไม่ใช่แค่ปัญหาแรกหรือปัญหาที่เด่นที่สุด

            ตัวอย่างรูปแบบคำตอบที่ครอบคลุมทุกประเด็น (เป็นแค่ตัวอย่างรูปแบบ ห้ามนำเนื้อหานี้ไปใช้ตอบเด็ดขาด — ต้องใช้ข้อมูลผู้ป่วยจริงด้านบนเท่านั้น
            สมมติว่าข้อความต้นฉบับคือ "ผป. COPD on home O2 2 LPM ญาติดูแลเหนื่อยล้า สอน pursed-lip breathing ระวัง sat drop"):
            {"patient_type": "ผู้สูงอายุ มีโรคปอดอุดกั้นเรื้อรังเป็นโรคประจำตัว ใช้ออกซิเจนที่บ้าน", "main_problem": "ต้องพึ่งออกซิเจนต่อเนื่องและผู้ดูแลเริ่มเหนื่อยล้าจากการดูแล", "risk_signals": ["ติดตามการใช้ออกซิเจนที่บ้านให้ถูกวิธี และระดับออกซิเจนในเลือดที่อาจลดลง (sat drop)", "ทบทวนเทคนิคการหายใจแบบ pursed-lip ที่สอนไว้", "ประเมินภาวะเหนื่อยล้าของผู้ดูแล"], "suggested_case_type_slug": "med"}
            (สังเกตว่าตัวอย่างนี้ดึงทุกประเด็นที่ต้นฉบับพูดถึงมาครบ — ทั้งออกซิเจน เทคนิคหายใจ และภาวะผู้ดูแล — ไม่ได้เลือกใส่แค่ประเด็นเดียว)

            ตอบกลับเป็น JSON เท่านั้น ห้ามมีข้อความอื่นใดนอกเหนือจาก JSON ตามโครงสร้างนี้:
            {"problems": string[], "patient_type": string, "main_problem": string, "risk_signals": string[], "suggested_case_type_slug": string}
            PROMPT;
    }

    protected function glossary(): MedicalGlossary
    {
        return MedicalGlossary::fromConfig();
    }

    /**
     * @param  array<string, mixed>  $options  ตัวเลือกของโมเดล (เช่น num_predict จำกัดความยาวคำตอบ) — ไม่ส่งมา = ใช้ค่าเริ่มต้นของ Ollama
     */
    protected function callOllama(string $prompt, array $options = []): string
    {
        $config = config('ai.ollama');

        // PHP's own max_execution_time (default 30s) is separate from OLLAMA_TIMEOUT and would
        // otherwise kill the request while a cold-loading model is still generating a response.
        set_time_limit($config['timeout'] + 15);

        try {
            $response = Http::timeout($config['timeout'])
                ->post(rtrim($config['url'], '/').'/api/generate', [
                    'model' => $config['model'],
                    'prompt' => $prompt,
                    'format' => 'json',
                    // stream=true: Ollama starts sending the response as soon as the first token is ready. A single
                    // non-streamed reply would sit silent for the whole generation, and Cloudflare (in front of the
                    // department PC) drops any origin that sends nothing for ~100s (HTTP 524) — which happened for
                    // long notes on a cold model. We still read the whole body before returning.
                    'stream' => true,
                    'keep_alive' => $config['keep_alive'],
                ] + ($options ? ['options' => $options] : []));
        } catch (\Throwable $e) {
            Log::error('Ollama connection failed', ['message' => $e->getMessage()]);

            throw new \RuntimeException('ไม่สามารถเชื่อมต่อกับเซิร์ฟเวอร์ AI ได้ กรุณาลองใหม่ หรือกรอกข้อมูลด้วยตนเอง');
        }

        if ($response->failed()) {
            Log::error('Ollama request failed', ['status' => $response->status(), 'body' => $response->body()]);

            throw new \RuntimeException('เรียกใช้ AI ไม่สำเร็จ กรุณาลองใหม่ หรือกรอกข้อมูลด้วยตนเอง');
        }

        return $this->assembleStreamedResponse($response->body());
    }

    /**
     * Ollama streams one JSON object per line ({"response":"<piece>", ...}); join the pieces into the full text.
     * A single non-streamed JSON object (one line) is handled the same way.
     */
    protected function assembleStreamedResponse(string $body): string
    {
        $text = '';

        foreach (preg_split('/\R/', trim($body)) as $line) {
            if (trim($line) === '') {
                continue;
            }

            $chunk = json_decode($line, true);

            if (! is_array($chunk)) {
                continue;
            }

            if (isset($chunk['error'])) {
                Log::error('Ollama returned an error while generating', ['error' => $chunk['error']]);

                throw new \RuntimeException('เรียกใช้ AI ไม่สำเร็จ กรุณาลองใหม่ หรือกรอกข้อมูลด้วยตนเอง');
            }

            $text .= (string) ($chunk['response'] ?? '');
        }

        return $text;
    }

    /**
     * @param  array<string, mixed>  $defaults  ค่าเริ่มต้นของแต่ละ key ที่คาดหวัง (ใช้เติมกรณี AI ตอบมาไม่ครบ)
     * @return array<string, mixed>
     */
    protected function parseJsonResponse(string $raw, array $defaults): array
    {
        $decoded = json_decode($raw, true);

        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
            Log::warning('Ollama returned non-JSON response', ['raw' => $raw]);

            return array_merge($defaults, [
                'parse_error' => true,
                'raw_response' => $raw,
            ]);
        }

        return array_merge($defaults, $decoded, ['parse_error' => false]);
    }
}
