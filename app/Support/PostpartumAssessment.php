<?php

namespace App\Support;

/**
 * แบบติดตามการเยี่ยมหญิงหลังคลอดและทารก (จังหวัดเชียงใหม่ — งานอนามัยแม่และเด็ก สสจ.เชียงใหม่)
 * เยี่ยมได้ 3 ครั้ง: ครั้งที่ 1 หลังคลอด 1–7 วัน, ครั้งที่ 2 หลังคลอด 8–14 วัน, ครั้งที่ 3 หลังคลอด 15–42 วัน
 *
 * ข้อมูลเก็บเป็น JSON เดียวใน follow_up_records.postpartum_assessment:
 *   visit_no, case{...ข้อมูลทั่วไปของมารดา/ทารก กรอกครั้งแรกแล้วเติมให้ครั้งถัดไป}, met, not_met_reason,
 *   feeding, formula_reason, supplement, mother{...}, education[], baby{...},
 *   pp_check, pp_check_date, pp_check_place, pp_check_reason, contraception[], contraception_other
 *
 * flags() ตรวจสัญญาณอันตรายจากช่องที่กรอกด้วยเกณฑ์ตายตัว (ไม่ใช่ AI) เพื่อให้พยาบาลเห็นทันทีบนหน้าตัดสินใจ
 * เช่น ทารกตัวเหลือง ไข้ ขาดนัด — เป็นเพียงข้อสังเกต ไม่ตัดสินใจหรือเปลี่ยนสถานะเคสใดๆ
 */
class PostpartumAssessment
{
    public const VISITS = [
        1 => 'หลังคลอด 1–7 วัน',
        2 => 'หลังคลอด 8–14 วัน',
        3 => 'หลังคลอด 15–42 วัน',
    ];

    public const REPORTERS = ['phn' => 'เจ้าหน้าที่สาธารณสุข', 'vhv' => 'อสม.'];

    public const CONDITIONS = [
        'dm' => 'เบาหวาน',
        'ht' => 'ความดันโลหิตสูง',
        'heart' => 'โรคหัวใจ',
        'thyroid' => 'ไทรอยด์',
        'anemia' => 'โรคโลหิตจาง',
        'other' => 'อื่นๆ',
    ];

    public const FEEDING = [
        'exclusive' => 'นมแม่อย่างเดียว',
        'water' => 'นมแม่ + น้ำ',
        'mixed' => 'นมแม่ + นมผสม',
        'formula' => 'นมผสม',
    ];

    public const EDUCATION = [
        'brushing' => 'เน้นย้ำการแปรงฟันที่ถูกวิธี',
        'baby_oral' => 'สอนการดูแลสุขภาพช่องปากเด็กแรกเกิด',
        'nutrition' => 'ให้ความรู้โภชนาการในแม่หลังคลอด',
    ];

    public const CONTRACEPTION = [
        'sterilized' => 'ทำหมัน',
        'injection' => 'ยาคุมกำเนิดชนิดฉีด',
        'pill' => 'ยาคุมกำเนิดชนิดรับประทาน',
        'other' => 'วิธีอื่นๆ',
    ];

    public const VITAMIN = ['daily' => 'ทุกวัน', 'some' => 'บางวัน', 'none' => 'ไม่ได้รับประทาน'];

    /** ครั้งที่เยี่ยมตามแบบฟอร์ม (1–3) จากลำดับของการติดตาม — ครั้งที่ 4 เป็นต้นไปใช้แบบเดียวกับครั้งที่ 3 */
    public static function visitNo(int $planNumber): int
    {
        return max(1, min(3, $planNumber));
    }

    /**
     * สัญญาณที่ควรดูจากข้อมูลที่กรอก
     *
     * @param  array<string, mixed>|null  $a  ข้อมูล postpartum_assessment ของการเยี่ยมครั้งนี้
     * @return array<int, array{key: string, text: string, level: string}>  level = critical | warning
     */
    public static function flags(?array $a): array
    {
        if (! $a) {
            return [];
        }

        $flags = [];
        $add = function (string $key, string $text, string $level) use (&$flags) {
            $flags[] = ['key' => $key, 'text' => $text, 'level' => $level];
        };
        $with = fn (string $base, ?string $note) => $note !== null && trim($note) !== '' ? $base.' ('.trim($note).')' : $base;

        $mother = (array) ($a['mother'] ?? []);
        $baby = (array) ($a['baby'] ?? []);
        $case = (array) ($a['case'] ?? []);

        if (($a['met'] ?? null) === 'not_met') {
            $add('not_met', $with('ไม่พบมารดา/ทารกในการเยี่ยมครั้งนี้ (ขาดนัด/ติดต่อไม่ได้)', $a['not_met_reason'] ?? null), 'warning');
        }

        // ทารก
        if (($baby['jaundice'] ?? null) === 'yes') {
            $add('baby_jaundice', 'ทารกตัวเหลือง', 'critical');
        }
        if (($baby['fever'] ?? null) === 'yes') {
            $add('baby_fever', 'ทารกมีไข้', 'critical');
        }
        if (($baby['eyes'] ?? null) === 'abnormal') {
            $add('baby_eyes', $with('ตา/สะดือทารกผิดปกติ', $baby['eyes_note'] ?? null), 'warning');
        }
        if (($baby['stool'] ?? null) === 'abnormal') {
            $add('baby_stool', $with('การขับถ่ายของทารกผิดปกติ', $baby['stool_note'] ?? null), 'warning');
        }

        // น้ำหนักทารกเทียบแรกคลอด (น้ำหนักแรกคลอดเป็นกรัม น้ำหนักที่เยี่ยมเป็นกิโลกรัม)
        $birthG = self::number($case['birth_weight_g'] ?? null);
        $nowKg = self::number($baby['weight_kg'] ?? null);
        if ($birthG && $nowKg) {
            $nowG = $nowKg * 1000;
            if ($nowG < $birthG * 0.9) {
                $add('baby_weight', 'น้ำหนักทารกลดลงมากกว่า 10% จากแรกคลอด ('.self::fmt($birthG).' → '.self::fmt($nowG).' กรัม)', 'critical');
            } elseif ((int) ($a['visit_no'] ?? 1) >= 2 && $nowG < $birthG) {
                $add('baby_weight', 'น้ำหนักทารกยังต่ำกว่าแรกคลอด ('.self::fmt($birthG).' → '.self::fmt($nowG).' กรัม)', 'warning');
            }
        }

        // มารดา
        if (($mother['fever'] ?? null) === 'yes') {
            $add('mother_fever', 'มารดามีไข้', 'critical');
        }
        if (($mother['breast'] ?? null) === 'abnormal') {
            $add('mother_breast', $with('หัวนมมารดาผิดปกติ', $mother['breast_note'] ?? null), 'warning');
        }
        if (($mother['milk'] ?? null) === 'low') {
            $add('mother_milk', 'น้ำนมมารดาน้อย/ไม่มี', 'warning');
        }
        if (($mother['wound'] ?? null) === 'abnormal') {
            $add('mother_wound', $with('แผลฝีเย็บ/แผลหน้าท้องผิดปกติ', $mother['wound_note'] ?? null), 'warning');
        }
        if (($mother['lochia'] ?? null) === 'abnormal') {
            $add('mother_lochia', $with('น้ำคาวปลาผิดปกติ', $mother['lochia_note'] ?? null), 'warning');
        }
        if (($mother['depression'] ?? null) === 'yes') {
            $add('mother_depression', 'มารดามีอาการซึมเศร้า — ควรประเมินต่อ/ส่งปรึกษา', 'warning');
        }
        if (($mother['vitamin'] ?? null) === 'none') {
            $add('mother_vitamin', $with('มารดาไม่ได้รับประทานวิตามินเสริมธาตุเหล็กและไอโอดีน', $mother['vitamin_reason'] ?? null), 'warning');
        }

        // ไม่ไปตรวจหลังคลอดตามนัด (ครั้งที่ 3)
        if (($a['pp_check'] ?? null) === 'not_done') {
            $add('pp_check', $with('ไม่ได้ไปตรวจหลังคลอด', $a['pp_check_reason'] ?? null), 'warning');
        }

        return $flags;
    }

    /**
     * สรุปข้อมูลที่กรอกเป็นกลุ่มสำหรับแสดงในหน้าผลติดตาม: [ชื่อกลุ่ม => [[หัวข้อ, ข้อความ, ควรดูหรือไม่], ...]] — ข้ามหัวข้อที่ไม่ได้กรอก
     *
     * @param  array<string, mixed>|null  $a
     * @return array<string, array<int, array{0: string, 1: string, 2: bool}>>
     */
    public static function summary(?array $a): array
    {
        if (! $a) {
            return [];
        }

        $mother = (array) ($a['mother'] ?? []);
        $baby = (array) ($a['baby'] ?? []);
        $case = (array) ($a['case'] ?? []);
        $filled = fn ($v) => $v !== null && $v !== '' && $v !== [];
        $note = fn ($base, $n) => $filled($n) ? $base.' ('.$n.')' : $base;
        $yesNo = fn ($v) => $v === 'yes' ? 'มี' : 'ไม่มี';
        $normal = fn ($v, $n) => $v === 'abnormal' ? $note('ผิดปกติ', $n) : 'ปกติ';
        $date = function ($v) {
            try {
                return ThaiDate::date(\Illuminate\Support\Carbon::parse($v));
            } catch (\Throwable) {
                return (string) $v;
            }
        };
        $names = fn (array $keys, array $map) => collect($keys)->map(fn ($k) => $map[$k] ?? $k)->implode(', ');

        $groups = [];
        $put = function (string $group, string $label, ?string $text, bool $watch = false) use (&$groups) {
            if ($text !== null && $text !== '') {
                $groups[$group][] = [$label, $text, $watch];
            }
        };

        // การเยี่ยมครั้งนี้
        $g = 'การเยี่ยมครั้งนี้';
        if (($a['met'] ?? null) === 'met') {
            $put($g, 'การพบมารดา/ทารก', 'พบ');
        } elseif (($a['met'] ?? null) === 'not_met') {
            $put($g, 'การพบมารดา/ทารก', $note('ไม่พบ', $a['not_met_reason'] ?? null), true);
        }
        if ($filled($a['feeding'] ?? null)) {
            $put($g, 'การเลี้ยงลูก', (self::FEEDING[$a['feeding']] ?? $a['feeding']).($a['feeding'] === 'formula' && $filled($a['formula_reason'] ?? null) ? ' (เพราะ '.$a['formula_reason'].')' : ''));
        }
        $put($g, 'อาหารเสริม', $a['supplement'] ?? null);

        // มารดา
        $g = 'มารดา';
        if ($filled($mother['fever'] ?? null)) {
            $put($g, 'ไข้', $yesNo($mother['fever']), $mother['fever'] === 'yes');
        }
        if ($filled($mother['breast'] ?? null)) {
            $put($g, 'หัวนม', $normal($mother['breast'], $mother['breast_note'] ?? null), $mother['breast'] === 'abnormal');
        }
        if ($filled($mother['milk'] ?? null)) {
            $put($g, 'น้ำนมแม่', $mother['milk'] === 'low' ? 'น้อย/ไม่มี' : 'ปกติ', $mother['milk'] === 'low');
        }
        if ($filled($mother['wound'] ?? null)) {
            $put($g, 'แผลฝีเย็บ/แผลหน้าท้อง', $normal($mother['wound'], $mother['wound_note'] ?? null), $mother['wound'] === 'abnormal');
        }
        if ($filled($mother['lochia'] ?? null)) {
            $put($g, 'น้ำคาวปลา', $normal($mother['lochia'], $mother['lochia_note'] ?? null), $mother['lochia'] === 'abnormal');
        }
        if ($filled($mother['depression'] ?? null)) {
            $put($g, 'ซึมเศร้า', $yesNo($mother['depression']), $mother['depression'] === 'yes');
        }
        if ($filled($mother['vitamin'] ?? null)) {
            $vit = self::VITAMIN[$mother['vitamin']] ?? $mother['vitamin'];
            $put($g, 'วิตามินเสริมธาตุเหล็ก/ไอโอดีน', $filled($mother['vitamin_reason'] ?? null) && $mother['vitamin'] !== 'daily' ? $vit.' (เพราะ '.$mother['vitamin_reason'].')' : $vit, $mother['vitamin'] === 'none');
        }
        if ($filled($a['education'] ?? null)) {
            $put($g, 'ทันตสุขภาพ/ความรู้ที่ให้', $names((array) $a['education'], self::EDUCATION));
        }

        // ทารก
        $g = 'ทารก';
        if ($filled($baby['fever'] ?? null)) {
            $put($g, 'ไข้', $yesNo($baby['fever']), $baby['fever'] === 'yes');
        }
        if ($filled($baby['eyes'] ?? null)) {
            $put($g, 'ตา/สะดือ', $normal($baby['eyes'], $baby['eyes_note'] ?? null), $baby['eyes'] === 'abnormal');
        }
        if ($filled($baby['stool'] ?? null)) {
            $put($g, 'การขับถ่าย', $normal($baby['stool'], $baby['stool_note'] ?? null), $baby['stool'] === 'abnormal');
        }
        if ($filled($baby['jaundice'] ?? null)) {
            $put($g, 'ตัวเหลือง', $yesNo($baby['jaundice']), $baby['jaundice'] === 'yes');
        }
        $size = array_filter([
            $filled($baby['weight_kg'] ?? null) ? 'น้ำหนัก '.$baby['weight_kg'].' กก.' : null,
            $filled($baby['length_cm'] ?? null) ? 'ตัวยาว '.$baby['length_cm'].' ซม.' : null,
            $filled($baby['head_cm'] ?? null) ? 'รอบหัว '.$baby['head_cm'].' ซม.' : null,
        ]);
        $weightWatch = collect(self::flags($a))->contains(fn ($f) => $f['key'] === 'baby_weight');
        $put($g, 'ขนาดตัว', $size ? implode(' · ', $size) : null, $weightWatch);

        // การตรวจหลังคลอด/การคุมกำเนิด (ครั้งที่ 3)
        $g = 'การตรวจหลังคลอดและการคุมกำเนิด';
        if (($a['pp_check'] ?? null) === 'done') {
            $put($g, 'การตรวจหลังคลอด', 'ตรวจ'.($filled($a['pp_check_date'] ?? null) ? ' วันที่ '.$date($a['pp_check_date']) : '').($filled($a['pp_check_place'] ?? null) ? ' ที่ '.$a['pp_check_place'] : ''));
        } elseif (($a['pp_check'] ?? null) === 'not_done') {
            $put($g, 'การตรวจหลังคลอด', $note('ไม่ตรวจ', $a['pp_check_reason'] ?? null), true);
        }
        if ($filled($a['contraception'] ?? null)) {
            $put($g, 'การคุมกำเนิด', $names((array) $a['contraception'], self::CONTRACEPTION).($filled($a['contraception_other'] ?? null) ? ' ('.$a['contraception_other'].')' : ''));
        }

        // ข้อมูลทั่วไปของมารดา/ทารก
        $g = 'ข้อมูลทั่วไปของมารดาและทารก';
        $put($g, 'ผู้ติดตาม', self::REPORTERS[$case['reporter'] ?? ''] ?? null);
        $put($g, 'ครรภ์ที่', isset($case['gravida']) ? (string) $case['gravida'] : null);
        if ($filled($case['delivery'] ?? null)) {
            $put($g, 'การคลอด', $case['delivery'] === 'abnormal' ? $note('คลอดผิดปกติ', $case['delivery_note'] ?? null) : 'คลอดปกติ', $case['delivery'] === 'abnormal');
        }
        $put($g, 'วันที่คลอด', $filled($case['delivery_date'] ?? null) ? $date($case['delivery_date']) : null);
        $put($g, 'ทารกเพศ', ['f' => 'หญิง', 'm' => 'ชาย'][$case['baby_sex'] ?? ''] ?? null);
        $put($g, 'น้ำหนักแรกคลอด', $filled($case['birth_weight_g'] ?? null) ? number_format((float) $case['birth_weight_g'], 0).' กรัม' : null);
        $put($g, 'นัดตรวจหลังคลอด', $filled($case['appointment_date'] ?? null) ? $date($case['appointment_date']) : null);
        $vaccines = array_filter([
            $filled($case['bcg_date'] ?? null) ? 'BCG '.$date($case['bcg_date']) : null,
            $filled($case['hbv1_date'] ?? null) ? 'HBV1 '.$date($case['hbv1_date']) : null,
            $filled($case['hbig_date'] ?? null) ? 'HBIG '.$date($case['hbig_date']) : null,
        ]);
        $put($g, 'วัคซีนทารก', $vaccines ? implode(' · ', $vaccines) : null);
        if ($filled($case['conditions'] ?? null) || $filled($case['conditions_other'] ?? null)) {
            $put($g, 'ประวัติเจ็บป่วยขณะตั้งครรภ์/คลอด', trim($names((array) ($case['conditions'] ?? []), self::CONDITIONS).($filled($case['conditions_other'] ?? null) ? ' ('.$case['conditions_other'].')' : '')));
        }

        return $groups;
    }

    private static function number(mixed $value): ?float
    {
        return $value !== null && $value !== '' && is_numeric($value) && (float) $value > 0 ? (float) $value : null;
    }

    private static function fmt(float $grams): string
    {
        return number_format($grams, 0);
    }
}
