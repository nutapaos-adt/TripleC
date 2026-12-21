<?php

namespace App\Support;

/**
 * แบบประเมินผู้ป่วย Palliative Care ของ CUP.เมือง รพ.สวรรค์ประชารักษ์ (แบบประเมิน PPS/คุณภาพชีวิต/ESAS + แบบบันทึก INHOMESSS)
 *
 * เก็บใน follow_up_records.palliative_assessment (JSON) ต่อการเยี่ยม/โทรแต่ละครั้ง:
 * { qol, esas{key:0-10}, esas_other_text, dep{q1,q2: 0|1}, inh{key:score}, waist_cm, dtx, complications, spiritual, expectations }
 * ส่วน PPS เก็บในคอลัมน์ pps_score เดิม, ADL ใช้แบบบาร์เธล 10 ข้อเดิม (adl_scores), สัญญาณชีพ/น้ำหนัก/ส่วนสูงใช้ช่องเดิม
 */
class PalliativeAssessment
{
    public const QOL_MIN = 26;

    public const QOL_MAX = 130;

    /** ESAS — อาการ 10 ข้อ ให้คะแนน 0–10 (ข้อสุดท้ายคือปัญหาอื่นๆ ระบุข้อความได้) */
    public const ESAS = [
        'pain' => 'อาการปวด',
        'fatigue' => 'เหนื่อย/อ่อนเพลีย',
        'nausea' => 'อาการคลื่นไส้',
        'depression' => 'อาการซึมเศร้า',
        'anxiety' => 'วิตกกังวล',
        'drowsiness' => 'ง่วงซึม/สะลึมสะลือ',
        'appetite' => 'เบื่ออาหาร',
        'discomfort' => 'ไม่สบายทั้งกายและใจ',
        'dyspnea' => 'อาการเหนื่อยหอบ',
        'other' => 'ปัญหาอื่นๆ',
    ];

    /** INHOMESSS — หัวข้อ => [ตัวอักษรย่อ, ชื่อข้อ, คะแนนเต็ม] ตามแบบฟอร์ม (ข้อ 9 ซึมเศร้าของผู้ป่วยใช้ผล 2Q ด้านบน) */
    public const INHOMESSS = [
        'nutrition' => ['N', 'Nutrition เหมาะสม', 4],
        'alcohol' => ['', 'ดื่มสุรา', 4],
        'smoking' => ['', 'สูบบุหรี่', 4],
        'housing' => ['H', 'Housing ความเป็นระเบียบ', 4],
        'pets' => ['', 'สัตว์เลี้ยง', 1],
        'caregiver' => ['O', 'Other people สถานะผู้ดูแล', 4],
        'caregiver_stress' => ['', 'ภาวะเครียดของผู้ดูแล (2Q)', 1],
        'medication' => ['M', 'Medication ความถูกต้องในการใช้ยา', 4],
        'safety' => ['S', 'Safety', 1],
        'service' => ['S', 'Service', 3],
    ];

    public const DEPRESSION_QUESTIONS = [
        'q1' => 'รู้สึกหดหู่ เศร้า หรือท้อแท้สิ้นหวังหรือไม่',
        'q2' => 'รู้สึกเบื่อ ทำอะไรก็ไม่เพลิดเพลินหรือไม่',
    ];

    public static function inhomesssMax(string $key): int
    {
        return self::INHOMESSS[$key][2];
    }

    /** แปลผลคะแนนคุณภาพชีวิตรวม (26–130) */
    public static function qolLevel(int $total): string
    {
        return match (true) {
            $total <= 60 => 'คุณภาพชีวิตไม่ดี',
            $total <= 95 => 'คุณภาพชีวิตปานกลาง',
            default => 'คุณภาพชีวิตดี',
        };
    }

    /** เกณฑ์เยี่ยมตามระดับ PPS ตามแบบฟอร์ม (ใช้แสดงให้พยาบาลดู — วันนัดจริงคำนวณจากกฎของประเภทเคส) */
    public static function ppsFrequency(int $pps): string
    {
        return match (true) {
            $pps >= 40 => 'เยี่ยมทุก 1 เดือน',
            $pps >= 30 => 'เยี่ยมทุก 1 สัปดาห์ จำนวน 3 ครั้ง ถ้าอาการคงที่เยี่ยมทุกเดือน',
            default => 'เยี่ยมทุก 1 สัปดาห์',
        };
    }

    /** ตอบ "มี" ตั้งแต่ 1 ข้อ → ให้ประเมิน 9Q ต่อหรือส่งปรึกษา */
    public static function depressionPositive(?array $dep): bool
    {
        return collect($dep ?? [])->contains(fn ($v) => (string) $v === '1');
    }

    /** คะแนนรวม ESAS ที่กรอก (ข้ามข้อที่ไม่ได้ถาม) — null ถ้าไม่ได้กรอกเลย */
    public static function esasTotal(?array $esas): ?int
    {
        $values = collect($esas ?? [])->filter(fn ($v) => $v !== null && $v !== '');

        return $values->isEmpty() ? null : (int) $values->sum();
    }
}
