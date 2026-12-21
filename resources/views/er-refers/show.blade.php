@php
    use App\Models\ErRefer;
    use App\Support\ThaiDate;
@endphp
<x-app-layout>
    <x-slot name="header">ไทม์ไลน์เคส</x-slot>

    <x-er-refer-styles />

    @php
        $isDone = $displayStatus === ErRefer::DS_COMPLETED;
        $statusInfo = ErRefer::DISPLAY_STATUSES[$displayStatus];
        $dt = fn ($d) => ThaiDate::dateTime($d).' น.';
        $nextHours = $nextDueAt ? ($nextDueAt->timestamp - now()->timestamp) / 3600 : null;

        $referRows = [
            ['รพ.ปลายทาง', $erRefer->destination_hospital],
            ['ประเภทการส่งต่อ', ErRefer::TYPE_LABELS_LONG[$erRefer->refer_type] ?? $erRefer->referTypeLabel()],
            ['Visit ER', $erRefer->shiftLabel().($erRefer->er_visit_time ? ' · เวลา '.substr((string) $erRefer->er_visit_time, 0, 5).' น.' : '')],
            ['สถานะผู้ป่วย', $erRefer->patientStatusLabel().($erRefer->military_unit ? ' · '.$erRefer->military_unit : '')],
            ['สิทธิการรักษา', $erRefer->coverage_type],
            ['ประวัติแพ้ยา', $erRefer->drugAllergyText()],
            ['CC', $erRefer->chief_complaint],
            ['Dx', $erRefer->diagnosis],
            ['U/D', $erRefer->underlying_disease],
            ['สถานะการรักษาเดิม', trim(($erRefer->priorCareLabel() ?? '').($erRefer->prior_care_hospital ? ' · '.$erRefer->prior_care_hospital : ''))],
            ['กำหนดติดตามครั้งที่ 1', 'ภายใน 48 ชม. หลัง Refer — '.$dt($erRefer->first_due_at)],
            ['ที่อยู่ (ตำบล) / เขต', $erRefer->fullAddressText().' — '.($erRefer->isInArea() ? 'ในเขต' : 'นอกเขต')],
            ['เหตุผลส่งต่อ', $erRefer->refer_reason],
            ['แพทย์เวร Consult', $erRefer->doctorsLine()],
            ['ญาติ/ผู้ติดต่อ', trim(($erRefer->relative_name ?? '').($erRefer->relative_relation ? ' ('.$erRefer->relative_relation.')' : ''))],
            ['เบอร์ติดต่อผู้ป่วย/ญาติ', $erRefer->contact_phone],
        ];
    @endphp

    <div class="er-page">
        <div class="page-head">
            <div class="crumb"><a href="{{ route('er-refers.index') }}">ติดตาม Refer out</a> / ไทม์ไลน์เคส</div>
            <h1 class="h1">ไทม์ไลน์เคส</h1>
        </div>

        @include('er-refers._errors')

        @if (session('first_due_exceeds_standard'))
            <div class="note warn" style="margin:0;" role="status"><b>กำหนดติดตามครั้งที่ 1 ที่ตั้งไว้เกิน 48 ชม. หลัง Refer</b> — ระบบบันทึกให้ตามที่เลือก แต่ควรมีเหตุผลเฉพาะรองรับ</div>
        @endif
        @if (session('forwarded_referral_id'))
            <div class="note ok" style="margin:0;" role="status"><b>ส่งต่อเยี่ยมบ้านเรียบร้อย</b> — เคสเข้าสู่สถานะรอตรวจสอบของทีมเยี่ยมบ้าน พยาบาลทีมเยี่ยมบ้านเป็นผู้ยืนยันแผนดูแล</div>
        @endif

        @include('er-refers._strip', ['case' => $erRefer])

        <div class="btn-row" style="margin-top:0;">
            @if (! $isDone)
                <a class="btn btn-primary" href="{{ route('er-refers.call.create', $erRefer->id) }}">บันทึกผลการติดตาม</a>
            @endif
            <span class="hv-line">@include('er-refers._hv', ['case' => $erRefer, 'size' => 'lg', 'wait' => true])</span>
            <a class="btn btn-secondary" href="{{ route('er-refers.print', $erRefer->id) }}" target="_blank" rel="noopener">พิมพ์ใบสรุป</a>
            <a class="btn btn-secondary" href="{{ route('er-refers.index') }}">กลับรายการ</a>
        </div>

        <div class="card">
            <div class="card-head"><div class="h2">ลำดับเหตุการณ์</div></div>
            <div class="timeline">
                @foreach ($timeline as $event)
                    @php $call = $event['call']; @endphp
                    @if ($event['type'] === 'refer')
                        <div class="timeline-item"><span class="timeline-dot"></span>
                            <div class="timeline-date">{{ $dt($event['at']) }} · {{ $erRefer->shiftLabel() }}</div>
                            <div class="timeline-title">{{ $event['title'] }} <span class="chip chip-primary">บันทึกโดย {{ $erRefer->creator?->name ?? 'พยาบาล ER' }}</span></div>
                            @include('er-refers._kv', ['rows' => $referRows])
                        </div>
                    @elseif ($event['type'] === 'call_fail')
                        <div class="timeline-item"><span class="timeline-dot risk"></span>
                            <div class="timeline-date">{{ $dt($event['at']) }}</div>
                            <div class="timeline-title">{{ $event['title'] }} <span class="chip chip-overdue">ติดต่อไม่ได้</span></div>
                            @php
                                $failRows = [
                                    ['ผู้ติดตาม', $call->caller_name],
                                    ['หมายเหตุ', $call->note],
                                    ['ผู้ให้ข้อมูล', trim(($call->informant_name ?? '').($call->informant_position ? ' — '.$call->informant_position : ''))],
                                    ['เบอร์ รพ.ปลายทาง', $call->destination_phone],
                                    ['การดำเนินการ', $call->next_due_at ? 'นัดติดต่อซ้ำ '.$dt($call->next_due_at).' (ไม่นับเป็นติดตามครั้งที่ 2)' : 'นัดติดต่อซ้ำ (ไม่นับเป็นติดตามครั้งที่ 2)'],
                                ];
                            @endphp
                            @include('er-refers._kv', ['rows' => $failRows])
                        </div>
                    @elseif ($event['type'] === 'call_ok')
                        <div class="timeline-item"><span class="timeline-dot ok"></span>
                            <div class="timeline-date">{{ $dt($event['at']) }}</div>
                            <div class="timeline-title">{{ $event['title'] }} <span class="chip chip-done">ได้ข้อมูล</span></div>
                            @php
                                $okRows = [
                                    ['ผู้ติดตาม', $call->caller_name],
                                    ['Dx หลังส่งต่อ', $call->post_diagnosis],
                                    ['ความปลอดภัย', $call->safetyText()],
                                    ['การรักษาที่ได้รับ', $call->treatment_received],
                                    ['สถานะผู้ป่วย', ($call->outcomeLabel() ?? '').($call->ward_name ? ' — '.$call->ward_name : '')],
                                    ['ปัญหาในการ Refer', $call->problemText()],
                                    ['ผู้ให้ข้อมูล', trim(($call->informant_name ?? '').($call->informant_position ? ' — '.$call->informant_position : ''))],
                                    ['เบอร์ รพ.ปลายทาง', $call->destination_phone],
                                    ['หมายเหตุ', $call->note],
                                    ['กำหนดติดตามซ้ำ', $call->next_due_at ? $dt($call->next_due_at) : null],
                                ];
                            @endphp
                            @include('er-refers._kv', ['rows' => $okRows])
                        </div>
                    @elseif ($event['type'] === 'closed')
                        <div class="timeline-item"><span class="timeline-dot ok"></span>
                            <div class="timeline-date">{{ $dt($event['at']) }}</div>
                            <div class="timeline-title">ปิดการติดตาม <span class="chip chip-done">ติดตามครบถ้วน</span></div>
                            <div class="note ok"><b>{{ ErRefer::CLOSE_REASON_LABELS[$erRefer->close_reason] ?? '' }}</b> — ระบบปิดการติดตามอัตโนมัติ ไม่มีการแจ้งเตือนติดตามอีก</div>
                        </div>
                    @elseif ($event['type'] === 'forwarded')
                        <div class="timeline-item"><span class="timeline-dot ok"></span>
                            <div class="timeline-date">{{ $dt($event['at']) }}</div>
                            <div class="timeline-title">{{ $event['title'] }} <span class="chip chip-done">ส่งต่อแล้ว</span></div>
                            @php
                                $fwdRows = [
                                    ['ส่งโดย', $erRefer->homeVisitReferrer?->name],
                                    ['สถานะเคสที่ทีมเยี่ยมบ้าน', 'รอตรวจสอบ — พยาบาลทีมเยี่ยมบ้านเป็นผู้ยืนยันแผนดูแล'],
                                ];
                            @endphp
                            @include('er-refers._kv', ['rows' => $fwdRows])
                        </div>
                    @endif
                @endforeach

                {{-- รายการ "ยังไม่ดำเนินการ" (สร้างจากสถานะ/กำหนดครั้งถัดไป) --}}
                @if ($displayStatus === ErRefer::DS_AWAITING_SECOND)
                    <div class="timeline-item"><span class="timeline-dot future"></span>
                        <div class="timeline-date">{{ $nextDueAt ? 'นัด '.$dt($nextDueAt) : 'ยังไม่ได้นัด' }}</div>
                        <div class="timeline-title future">ติดตามครั้งที่ 2 <span class="mil-tag">กำลังพล</span> (ยังไม่ดำเนินการ) <span class="chip {{ $statusInfo['chip'] }}">{{ $statusInfo['label'] }}</span></div>
                        <div class="caption">ยังไม่มีเกณฑ์กำหนด — พยาบาลเลือกวันเอง · ไม่คำนวณเกินกำหนดอัตโนมัติ</div>
                    </div>
                @elseif (! $isDone)
                    <div class="timeline-item"><span class="timeline-dot future"></span>
                        <div class="timeline-date">{{ $nextDueAt ? 'กำหนด '.$dt($nextDueAt) : 'ยังไม่ได้กำหนด' }}</div>
                        <div class="timeline-title future">{{ $displayStatus === ErRefer::DS_RETRY ? 'นัดติดต่อซ้ำ · ' : '' }}ติดตามครั้งที่ {{ $nextSequence ?? 1 }} (ยังไม่ดำเนินการ) <span class="chip {{ $statusInfo['chip'] }}">{{ $statusInfo['label'] }}</span></div>
                        @if ($nextHours !== null)
                            <div class="caption">@if ($nextHours < 0)เกินกำหนดมาแล้ว <x-er-dur :hours="$nextHours" />@else อีก <x-er-dur :hours="$nextHours" />@endif</div>
                        @endif
                    </div>
                    @if ($erRefer->isMilitary() && ($nextSequence ?? 1) === 1)
                        <div class="timeline-item"><span class="timeline-dot future"></span>
                            <div class="timeline-date">หลังบันทึกครั้งที่ 1</div>
                            <div class="timeline-title future">ติดตามครั้งที่ 2 <span class="mil-tag">กำลังพล</span> <span class="chip chip-neutral">เฉพาะกำลังพล</span></div>
                            <div class="caption">ยังไม่มีเกณฑ์กำหนด — พยาบาลเลือกวัน-เวลานัดเอง</div>
                        </div>
                    @endif
                @endif
            </div>
        </div>

        @include('er-refers._forward-modal', ['case' => $erRefer])
    </div>
</x-app-layout>
