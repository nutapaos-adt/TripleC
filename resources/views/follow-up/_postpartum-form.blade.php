{{--
    แบบติดตามการเยี่ยมหญิงหลังคลอดและทารก (จังหวัดเชียงใหม่) — ใช้เฉพาะเคสหลังคลอด
    ฟิลด์ทั้งหมดส่งเป็น pp[...] (ดู StoreFollowUpRecordRequest) · ข้อมูลทั่วไปของมารดา/ทารกเติมจากครั้งก่อนให้ ($ppDefaults)
    ครั้งที่ 1 (1–7 วัน) / 2 (8–14 วัน) / 3 (15–42 วัน): ครั้งที่ 2–3 มี "อาหารเสริม", ครั้งที่ 3 มี "การตรวจหลังคลอด/การคุมกำเนิด"
--}}
@php
    use App\Support\PostpartumAssessment as PP;

    $visitNo = PP::visitNo($plan->plan_number);
    $defaults = $ppDefaults ?? [];

    // ค่าที่แสดง: ค่าที่เพิ่งกรอก/ค่าเดิมตอนแก้ไข (old) → ถ้าไม่มี ใช้ข้อมูลทั่วไปจากครั้งก่อน (เฉพาะ case.*)
    $v = fn (string $path) => old('pp.'.$path, str_starts_with($path, 'case.') ? data_get($defaults, substr($path, 5)) : null);
    $nameOf = fn (string $path) => 'pp['.str_replace('.', '][', $path).']';

    $radios = function (string $path, array $options) use ($v, $nameOf) {
        $html = '';
        foreach ($options as $value => $label) {
            $checked = (string) $v($path) === (string) $value ? ' checked' : '';
            $html .= '<label class="choice-opt"><input type="radio" name="'.$nameOf($path).'" value="'.e($value).'"'.$checked.'> '.e($label).'</label>';
        }

        return new \Illuminate\Support\HtmlString($html);
    };
    $checks = function (string $path, array $options) use ($v, $nameOf) {
        $selected = (array) $v($path);
        $html = '';
        foreach ($options as $value => $label) {
            $checked = in_array((string) $value, array_map('strval', $selected), true) ? ' checked' : '';
            $html .= '<label class="choice-opt"><input type="checkbox" name="'.$nameOf($path).'[]" value="'.e($value).'"'.$checked.'> '.e($label).'</label>';
        }

        return new \Illuminate\Support\HtmlString($html);
    };
    $text = fn (string $path, string $placeholder = 'ระบุ', string $width = '220px') => new \Illuminate\Support\HtmlString(
        '<input type="text" name="'.$nameOf($path).'" value="'.e((string) $v($path)).'" maxlength="255" placeholder="'.e($placeholder).'" style="width:'.$width.';max-width:100%;padding:6px 10px;font-size:13px;">'
    );
    $num = fn (string $path, string $step, string $placeholder, string $width = '110px') => new \Illuminate\Support\HtmlString(
        '<input type="number" min="0" step="'.$step.'" name="'.$nameOf($path).'" value="'.e((string) $v($path)).'" placeholder="'.e($placeholder).'" style="width:'.$width.';padding:6px 10px;font-size:13px;">'
    );

    $rowStyle = 'display:flex;align-items:center;gap:6px 16px;flex-wrap:wrap;padding:7px 0;border-bottom:1px solid var(--color-neutral-100);';
    $labelStyle = 'min-width:170px;font-size:14px;';
    $headStyle = 'display:block;margin:18px 0 4px;font-size:15px;font-weight:700;';
@endphp

<div class="field" id="ppField">
    <span class="hint-note">แสดงเฉพาะเคสหลังคลอด — ตามแบบติดตามการเยี่ยมหญิงหลังคลอดและทารก จังหวัดเชียงใหม่ · ช่องที่ไม่ได้ตรวจเว้นว่างได้ ระบบจะเตือนสัญญาณที่ควรดู (เช่น ทารกตัวเหลือง ไข้ ขาดนัด) ให้พยาบาลเห็นในหน้าตัดสินใจ</span>
    <label>แบบติดตามการเยี่ยมหญิงหลังคลอดและทารก — เยี่ยมครั้งที่ {{ $visitNo }} ({{ PP::VISITS[$visitNo] }})</label>

    <details style="margin:8px 0 0;" @if ($visitNo === 1 || $defaults === []) open @endif>
        <summary style="cursor:pointer;font-weight:700;font-size:14px;">ข้อมูลทั่วไปของมารดาและทารก <span class="caption" style="font-weight:400;">— กรอกครั้งแรกครั้งเดียว ครั้งถัดไประบบเติมให้ แก้ได้</span></summary>
        <div style="padding:6px 0 0;">
            <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">ผู้ติดตาม</span>{{ $radios('case.reporter', PP::REPORTERS) }}</div>
            <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">ครรภ์ที่</span>{{ $num('case.gravida', '1', '1', '80px') }}</div>
            <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">การคลอด</span>{{ $radios('case.delivery', ['normal' => 'คลอดปกติ', 'abnormal' => 'คลอดผิดปกติ']) }}{{ $text('case.delivery_note', 'ระบุ (ถ้าผิดปกติ)') }}</div>
            <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">วันที่คลอด</span><div style="min-width:300px;"><x-thai-date name="pp[case][delivery_date]" :value="$v('case.delivery_date')" :years-back="1" :years-forward="0" /></div></div>
            <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">ทารกเพศ</span>{{ $radios('case.baby_sex', ['f' => 'หญิง', 'm' => 'ชาย']) }}</div>
            <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">น้ำหนักแรกคลอด</span>{{ $num('case.birth_weight_g', '1', '3000') }}<span class="caption">กรัม</span></div>
            <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">นัดตรวจหลังคลอดวันที่</span><div style="min-width:300px;"><x-thai-date name="pp[case][appointment_date]" :value="$v('case.appointment_date')" :years-back="1" :years-forward="1" /></div></div>
            <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">วัคซีน BCG วันที่</span><div style="min-width:300px;"><x-thai-date name="pp[case][bcg_date]" :value="$v('case.bcg_date')" :years-back="1" :years-forward="0" /></div></div>
            <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">วัคซีน HBV1 วันที่</span><div style="min-width:300px;"><x-thai-date name="pp[case][hbv1_date]" :value="$v('case.hbv1_date')" :years-back="1" :years-forward="0" /></div></div>
            <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">HBIG วันที่ <span class="caption">(กรณีแม่ Hep B post)</span></span><div style="min-width:300px;"><x-thai-date name="pp[case][hbig_date]" :value="$v('case.hbig_date')" :years-back="1" :years-forward="0" /></div></div>
            <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">ประวัติเจ็บป่วยขณะตั้งครรภ์/คลอด</span>{{ $checks('case.conditions', PP::CONDITIONS) }}{{ $text('case.conditions_other', 'ระบุ (อื่นๆ)') }}</div>
        </div>
    </details>

    <span style="{{ $headStyle }}">การเยี่ยมครั้งนี้</span>
    <div style="{{ $rowStyle }}">
        {{ $radios('met', ['met' => 'พบ', 'not_met' => 'ไม่พบ']) }}
        <span class="caption">เพราะ</span>{{ $text('not_met_reason', 'เหตุผลที่ไม่พบ (เช่น ไม่อยู่บ้าน ติดต่อไม่ได้)') }}
    </div>

    <span style="{{ $headStyle }}">การเลี้ยงลูกด้วยนมแม่</span>
    <div style="{{ $rowStyle }}">{{ $radios('feeding', PP::FEEDING) }}{{ $text('formula_reason', 'เหตุผล (กรณีนมผสม)') }}</div>
    @if ($visitNo >= 2)
        <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">อาหารเสริม ได้แก่</span>{{ $text('supplement', 'ระบุ', '320px') }}</div>
    @endif

    <span style="{{ $headStyle }}">มารดา</span>
    <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">1. ไข้</span>{{ $radios('mother.fever', ['yes' => 'มี', 'no' => 'ไม่มี']) }}</div>
    <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">2. หัวนม</span>{{ $radios('mother.breast', ['normal' => 'ปกติ', 'abnormal' => 'ผิดปกติ']) }}{{ $text('mother.breast_note') }}</div>
    <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">3. น้ำนมแม่</span>{{ $radios('mother.milk', ['normal' => 'ปกติ', 'low' => 'น้อย/ไม่มี']) }}</div>
    <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">4. แผลฝีเย็บ/แผลหน้าท้อง</span>{{ $radios('mother.wound', ['normal' => 'ปกติ', 'abnormal' => 'ผิดปกติ']) }}{{ $text('mother.wound_note') }}</div>
    <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">5. น้ำคาวปลา</span>{{ $radios('mother.lochia', ['normal' => 'ปกติ', 'abnormal' => 'ผิดปกติ']) }}{{ $text('mother.lochia_note') }}</div>
    <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">6. ซึมเศร้า</span>{{ $radios('mother.depression', ['yes' => 'มี', 'no' => 'ไม่มี']) }}</div>
    <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">7. รับประทานวิตามินเสริมธาตุเหล็กและไอโอดีน</span>{{ $radios('mother.vitamin', PP::VITAMIN) }}{{ $text('mother.vitamin_reason', 'เพราะ (บางวัน/ไม่ได้รับประทาน)') }}</div>
    <p class="hint" style="margin:4px 0 0;">BP และ P (ชีพจร) ของมารดา ใช้ช่องสัญญาณชีพด้านบน (กรอกเมื่อลงพื้นที่เยี่ยม)</p>

    <span style="{{ $headStyle }}">ทันตสุขภาพ <span class="caption" style="font-weight:400;">— สิ่งที่ให้คำแนะนำในครั้งนี้</span></span>
    <div style="{{ $rowStyle }}">{{ $checks('education', PP::EDUCATION) }}</div>

    <span style="{{ $headStyle }}">บุตร</span>
    <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">1. ไข้</span>{{ $radios('baby.fever', ['yes' => 'มี', 'no' => 'ไม่มี']) }}</div>
    <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">2. ตา/สะดือ</span>{{ $radios('baby.eyes', ['normal' => 'ปกติ', 'abnormal' => 'ผิดปกติ']) }}{{ $text('baby.eyes_note') }}</div>
    <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">3. การขับถ่าย</span>{{ $radios('baby.stool', ['normal' => 'ปกติ', 'abnormal' => 'ผิดปกติ']) }}{{ $text('baby.stool_note') }}</div>
    <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">4. ตัวเหลือง</span>{{ $radios('baby.jaundice', ['no' => 'ไม่มี', 'yes' => 'มี']) }}</div>
    <div style="{{ $rowStyle }}">
        <span style="{{ $labelStyle }}">5. ขนาดตัวทารก</span>
        <span class="caption">น้ำหนัก</span>{{ $num('baby.weight_kg', '0.01', '3.20', '90px') }}<span class="caption">กก.</span>
        <span class="caption">ตัวยาว</span>{{ $num('baby.length_cm', '0.1', '50', '80px') }}<span class="caption">ซม.</span>
        <span class="caption">รอบหัว</span>{{ $num('baby.head_cm', '0.1', '34', '80px') }}<span class="caption">ซม.</span>
    </div>

    @if ($visitNo >= 3)
        <span style="{{ $headStyle }}">การตรวจหลังคลอด</span>
        <div style="{{ $rowStyle }}">
            {{ $radios('pp_check', ['done' => 'ตรวจ', 'not_done' => 'ไม่ตรวจ']) }}
            <span class="caption">วันที่</span><div style="min-width:300px;"><x-thai-date name="pp[pp_check_date]" :value="$v('pp_check_date')" :years-back="1" :years-forward="0" /></div>
        </div>
        <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">สถานบริการ</span>{{ $text('pp_check_place', 'ระบุ (กรณีตรวจ)', '280px') }}</div>
        <div style="{{ $rowStyle }}"><span style="{{ $labelStyle }}">ไม่ตรวจ เพราะ</span>{{ $text('pp_check_reason', 'ระบุเหตุผล (กรณีไม่ตรวจ)', '280px') }}</div>

        <span style="{{ $headStyle }}">การคุมกำเนิดด้วยวิธี</span>
        <div style="{{ $rowStyle }}">{{ $checks('contraception', PP::CONTRACEPTION) }}{{ $text('contraception_other', 'ระบุ (วิธีอื่นๆ)') }}</div>
    @endif

    <p class="hint" style="margin:10px 0 0;">ปัญหาอื่นๆ ที่พบ กรอกในช่อง "บันทึกผลการติดตาม" ด้านล่าง · ชื่อผู้ตรวจเยี่ยมและวันที่ตรวจเยี่ยม ระบบบันทึกให้จากผู้ที่ล็อกอินและวันเวลาที่เยี่ยมด้านบน</p>
</div>
