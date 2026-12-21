{{-- แถบสรุปเคส (หน้าไทม์ไลน์/บันทึกผลติดตาม) — ต้องส่ง $case (ErRefer โหลด calls แล้ว) --}}
@php
    $stInfo = $case->displayStatusInfo();
    $stKey = $case->displayStatus();
    $stNext = $case->nextDueAt();
    $stSeq = $case->nextSequence() ?? 1;
    $stHours = $stNext ? ($stNext->timestamp - now()->timestamp) / 3600 : null;
    $stDueLabel = 'กำหนดติดตามครั้งที่ '.$stSeq;
    $stDueValue = $stNext ? \App\Support\ThaiDate::dateTime($stNext).' น.' : '—';
    $stDueCap = null;
    if ($stKey === \App\Models\ErRefer::DS_COMPLETED) {
        $stDueLabel = 'กำหนดติดตาม';
        $stDueValue = 'ปิดการติดตามแล้ว';
    } elseif ($stKey === \App\Models\ErRefer::DS_AWAITING_SECOND) {
        $stDueLabel = 'นัดติดตามครั้งที่ 2';
        $stDueValue = $stNext ? \App\Support\ThaiDate::dateTime($stNext).' น.' : 'ยังไม่ได้นัด';
        $stDueCap = 'ยังไม่มีเกณฑ์กำหนด — พยาบาลเลือกวันเอง';
    } elseif ($stKey === \App\Models\ErRefer::DS_RETRY) {
        $stDueLabel = 'นัดติดต่อซ้ำ';
    }
    $stCore = trim(preg_replace('/^(นางสาว|น\.ส\.|นาง|นาย|เด็กชาย|เด็กหญิง|ด\.ช\.|ด\.ญ\.|พระ)\s*/u', '', (string) $case->patient_name));
    $stInitials = mb_substr($stCore !== '' ? $stCore : (string) $case->patient_name, 0, 2);
@endphp
<div class="card strip {{ $stInfo['sev'] }}">
    <div class="strip-head">
        <span class="wb-avatar {{ $stInfo['sev'] }}" aria-hidden="true">{{ $stInitials }}</span>
        <div>
            <div class="t">
                {{ $case->patient_name }}
                <span class="chip {{ $case->isInArea() ? 'chip-inzone' : 'chip-outzone' }}">{{ $case->isInArea() ? 'ในเขต' : 'นอกเขต' }}</span>
                @if ($case->isMilitary())<span class="mil-tag">กำลังพล</span>@endif
                <span class="chip chip-t-{{ $case->refer_type }}">{{ $case->referTypeLabel() }}</span>
                @if ($case->hasDrugAllergy())<span class="alg-tag" title="ประวัติแพ้ยา">{{ $case->drugAllergyText() }}</span>@endif
            </div>
            <div class="caption">อายุ {{ $case->age }} ปี · HN {{ $case->hn }} · {{ $case->patientStatusLabel() }} · {{ $case->areaText() }}</div>
            <div class="caption">Dx: {{ $case->diagnosis }}</div>
        </div>
        <a class="btn btn-secondary btn-sm" style="margin-left:auto;" href="{{ route('er-refers.print', $case->id) }}" target="_blank" rel="noopener">พิมพ์ใบสรุป</a>
    </div>
    <div class="strip-grid">
        <div class="sg"><div class="l">รพ.ปลายทาง</div><div class="v">{{ $case->destination_hospital }}</div></div>
        <div class="sg"><div class="l">Refer เมื่อ</div><div class="v">{{ \App\Support\ThaiDate::dateTime($case->referred_at) }} น.</div><div class="caption">{{ $case->shiftLabel() }}</div></div>
        <div class="sg">
            <div class="l">{{ $stDueLabel }}</div>
            <div class="v">{{ $stDueValue }}</div>
            @if ($stDueCap)
                <div class="caption">{{ $stDueCap }}</div>
            @elseif ($stHours !== null && $stKey !== \App\Models\ErRefer::DS_COMPLETED)
                <div class="caption">@if ($stHours < 0)เกินกำหนดมาแล้ว <x-er-dur :hours="$stHours" />@else อีก <x-er-dur :hours="$stHours" />@endif</div>
            @endif
        </div>
        <div class="sg"><div class="l">สถานะ</div><div class="v"><span class="chip {{ $stInfo['chip'] }}">{{ $stInfo['label'] }}</span></div></div>
    </div>
    <div class="strip-reason"><b>เหตุผลส่งต่อ:</b> {{ $case->refer_reason }}</div>
    @if ($case->doctorsLine() !== '')
        <div class="strip-reason"><b>แพทย์เวร Consult:</b> {{ $case->doctorsLine() }}</div>
    @endif
</div>
