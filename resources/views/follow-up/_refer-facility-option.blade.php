{{-- ตัวเลือกสถานพยาบาลหนึ่งแห่งในกล่อง "สถานพยาบาลที่ส่งต่อ" — ส่ง: $f (HealthFacility), $selectedCode --}}
<label class="choice-opt" style="display:flex;gap:8px;align-items:flex-start;font-weight:400;cursor:pointer;">
    <input type="radio" name="refer_facility_code" value="{{ $f->code }}" data-phone="{{ $f->phone }}" @checked($selectedCode === $f->code) style="width:auto;flex:none;margin-top:4px;">
    <span>
        <strong>{{ $f->name }}</strong>
        <span class="caption" style="display:block;">{{ $f->kindLabel() }} · {{ $f->placeLabel() }}@if ($f->phone) · โทร {{ $f->phone }}@endif</span>
    </span>
</label>
