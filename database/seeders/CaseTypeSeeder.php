<?php

namespace Database\Seeders;

use App\Models\CaseType;
use App\Models\VisitRule;
use Illuminate\Database\Seeder;

class CaseTypeSeeder extends Seeder
{
    /**
     * ประเภทเคส 8 แบบตามที่ตกลงไว้ใน prototype (prototypes/v1-full-coc-flow/admin-case-types-list.html —
     * แหล่งอ้างอิงหลักของรายการนี้ ตรงกับ dropdown ใน referral-create.html/care-plan-confirm.html)
     * อายุรกรรม/ศัลยกรรม/กุมารเวชกรรม/จิตเวช ไม่มีเกณฑ์เฉพาะ — ใช้กติกาสำรองตามกลุ่ม
     * ความรุนแรงใน VisitPlanService (กลุ่ม 3/แดง = เยี่ยมต่อเนื่องรายเดือน, อื่นๆ = 1 ครั้งแล้วจบ)
     * กระดูกและข้อ มีเกณฑ์ milestone_based เฉพาะเคสผ่าตัดเปลี่ยนข้อเข่า (TKA/UKA, ตรวจจับจาก
     * surgery_history — ดู Referral::isTkaUkaCase()) ส่วนเคสกระดูกและข้ออื่นๆ ยังใช้กติกาสำรองข้างต้น
     * แอดมินแก้ไข/เพิ่มเติมเองได้ภายหลังผ่านหน้าจัดการในระบบ
     */
    public function run(): void
    {
        CaseType::create([
            'name' => 'อายุรกรรม',
            'slug' => 'med',
            'description' => 'ผู้ป่วยจากหอผู้ป่วย/OPD อายุรกรรมที่ต้องติดตามอาการทั่วไปหลังจำหน่าย',
        ]);

        CaseType::create([
            'name' => 'ศัลยกรรม',
            'slug' => 'surg',
            'description' => 'ผู้ป่วยจากหอผู้ป่วย/OPD ศัลยกรรมที่ต้องติดตามแผล/ภาวะแทรกซ้อนหลังจำหน่าย',
        ]);

        $ortho = CaseType::create([
            'name' => 'กระดูกและข้อ',
            'slug' => 'ortho',
            'description' => 'ผู้ป่วยกระดูกและข้อที่ต้องติดตามการฟื้นตัว/กายภาพบำบัดที่บ้าน',
        ]);

        // เคสผ่าตัดเปลี่ยนข้อเข่า (TKA/UKA) ไม่ใช่ประเภทเคสแยก — ตรวจจับจาก surgery_history อิสระ
        // (ดู Referral::isTkaUkaCase()) referral กระดูกและข้ออื่นๆ ที่ไม่ใช่ TKA/UKA ยังใช้กติกาสำรอง
        // ตามกลุ่มความรุนแรงเหมือนเดิม (VisitPlanService จะข้ามเกณฑ์นี้ถ้าไม่ใช่เคส TKA/UKA จริง)
        VisitRule::create([
            'case_type_id' => $ortho->id,
            'rule_type' => VisitRule::TYPE_MILESTONE_BASED,
            'milestones' => [
                ['visit_number' => 2, 'offset_days' => 90, 'label' => 'ติดตาม 3 เดือนหลังผ่าตัด'],
                ['visit_number' => 3, 'offset_days' => 120, 'label' => 'ติดตาม 4 เดือนหลังผ่าตัด'],
                ['visit_number' => 4, 'offset_days' => 365, 'label' => 'ติดตาม 1 ปีหลังผ่าตัด (ครั้งสุดท้าย)'],
            ],
        ]);

        CaseType::create([
            'name' => 'กุมารเวชกรรม',
            'slug' => 'peds',
            'description' => 'ผู้ป่วยเด็กที่ต้องติดตามอาการหลังจำหน่ายจากหอผู้ป่วยกุมารเวชกรรม',
        ]);

        $palliative = CaseType::create([
            'name' => 'Palliative Care',
            'slug' => 'palliative-care',
            'description' => 'ผู้ป่วยระยะท้ายที่ต้องการดูแลแบบประคับประคองต่อเนื่องที่บ้าน ติดตามอาการปวด อาการทางกาย และคุณภาพชีวิตเป็นระยะตามคะแนน PPS',
        ]);

        VisitRule::create([
            'case_type_id' => $palliative->id,
            'rule_type' => VisitRule::TYPE_SCORE_BASED,
            'score_rules' => [
                // เกณฑ์ตามแบบประเมิน Palliative ของ CUP.เมือง: PPS 10–39 เยี่ยมทุก 1 สัปดาห์ (PPS 30 จำนวน 3 ครั้ง แล้วถ้าอาการคงที่
                // พยาบาลเลือกวันนัดเป็นรายเดือนเอง) / PPS 40–100 เยี่ยมทุก 1 เดือน
                ['min' => 0, 'max' => 39, 'interval_days' => 7, 'label' => 'ติดตามทุก 1 สัปดาห์'],
                ['min' => 40, 'max' => 100, 'interval_days' => 30, 'label' => 'ติดตามทุก 1 เดือน'],
            ],
        ]);

        $postpartum = CaseType::create([
            'name' => 'หลังคลอด',
            'slug' => 'postpartum',
            'description' => 'มารดาและทารกหลังคลอดที่ต้องติดตามภาวะแทรกซ้อน',
        ]);

        VisitRule::create([
            'case_type_id' => $postpartum->id,
            'rule_type' => VisitRule::TYPE_FIXED_COUNT,
            'fixed_visit_count' => 3,
            'fixed_interval_days' => 7,
        ]);

        CaseType::create([
            'name' => 'จิตเวช',
            'slug' => 'psychiatry',
            'description' => 'ผู้ป่วยจิตเวชที่จำหน่ายกลับบ้านและต้องติดตามอาการ การรับประทานยา และความปลอดภัยของผู้ป่วยและผู้ดูแล',
        ]);

        CaseType::create([
            'name' => 'อื่นๆ',
            'slug' => 'other',
            'description' => 'เคสที่ไม่เข้าเกณฑ์ประเภทข้างต้น กำหนดแผนติดตามเป็นรายกรณี',
        ]);
    }
}
