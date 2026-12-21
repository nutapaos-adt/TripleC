{{-- ปุ่ม/ข้อความสถานะ "ส่งต่อเยี่ยมบ้าน" ตาม homeVisitState() — ต้องส่ง $case; ตัวเลือก $size ('sm'|'lg'), $wait (แสดงข้อความ/ปุ่มปิดเมื่อยังส่งไม่ได้) --}}
@php
    $hvState = $case->homeVisitState();
    $hvSize = ($size ?? 'sm') === 'lg' ? 'btn-lg' : 'btn-sm';
    $hvWait = $wait ?? false;
@endphp
@if ($hvState === 'ready')
    <button type="button" class="btn btn-hv {{ $hvSize }}" data-er-open="hv-modal-{{ $case->id }}">ส่งต่อเยี่ยมบ้าน</button>
@elseif ($hvState === 'fwd')
    <span class="chip chip-done">ส่งต่อเยี่ยมบ้านแล้ว เมื่อ {{ \App\Support\ThaiDate::dateTime($case->home_visit_referred_at) }} น.</span>
@elseif ($hvState === 'out' || ($hvWait && $hvState === 'none'))
    <span class="zone-note">นอกเขต — ไม่ส่งต่อเยี่ยมบ้าน</span>
@elseif ($hvState === 'wait' && $hvWait)
    <button type="button" class="btn btn-secondary {{ $hvSize }}" disabled>ส่งต่อเยี่ยมบ้าน</button><span class="zone-note">{{ $case->homeVisitNote() }}</span>
@elseif ($hvState === 'dead' && $hvWait)
    <span class="zone-note">{{ $case->homeVisitNote() }}</span>
@endif
