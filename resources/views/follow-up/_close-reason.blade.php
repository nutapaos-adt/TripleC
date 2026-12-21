{{--
    เหตุผลที่ปิดเคส — แสดงเมื่อพยาบาลเลือก "ปิดเคส" (บังคับเลือก)
    ใช้ทั้งฟอร์มยืนยันการตัดสินใจและฟอร์มแอดมินแก้ไข · ส่ง: $id (id ของกล่อง), $selected (เหตุผลที่เลือกอยู่/null), $show (แสดงอยู่หรือไม่)
    "เสียชีวิต" ของเคส Palliative ถูกนับเป็นเสียชีวิตอย่างสงบในรายงานสรุป
--}}
@if (\App\Models\Referral::closeReasonSupported())
    <div class="field-group" id="{{ $id }}" @if (! $show) hidden @endif>
        <span class="label">เหตุผลที่ปิดเคส <span class="req">*</span></span>
        @error('close_reason')<p class="error-text" style="display:block;">{{ $message }}</p>@enderror
        <div style="display:flex;flex-direction:column;gap:6px;">
            @foreach (\App\Models\Referral::closeReasonChoices() as $value => $label)
                <label class="choice-opt" style="display:flex;gap:8px;align-items:center;font-weight:400;cursor:pointer;">
                    <input type="radio" name="close_reason" value="{{ $value }}" @checked($selected === $value) style="width:auto;flex:none;">
                    <span>{{ $label }}</span>
                </label>
            @endforeach
        </div>
    </div>
@endif
