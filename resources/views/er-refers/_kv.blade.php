{{-- รายการ label/value ในไทม์ไลน์ — $rows = [[label, value], ...] (ข้ามแถวที่ไม่มีค่า) --}}
@php $kvRows = array_values(array_filter($rows, fn ($r) => isset($r[1]) && trim((string) $r[1]) !== '')); @endphp
@if ($kvRows)
    <div class="info-list">
        @foreach ($kvRows as [$kvLabel, $kvValue])
            <div class="info-row"><div class="info-label">{{ $kvLabel }}</div><div class="info-value">{{ $kvValue }}</div></div>
        @endforeach
    </div>
@endif
