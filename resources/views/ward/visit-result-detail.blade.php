<x-app-layout>
    <x-slot name="header">ผลการเยี่ยม — {{ $referral->patient->name }}</x-slot>

    <x-results-styles />
    @php
        $decisionLabels = ['repeat' => 'ติดตามซ้ำ', 'refer' => 'ส่งต่อ', 'close' => 'ปิดเคส'];
        $latest = $visits->first();
        $latestPoints = $latest->record->attentionPoints();
        $tone = ($latest->record->risk_flag || collect($latestPoints)->contains('level', 'critical')) ? 'risk' : ($latestPoints ? 'watch' : 'ok');
        $initials = mb_substr(preg_replace('/^(นางสาว|นาย|นาง|ด\.ช\.|ด\.ญ\.|เด็กชาย|เด็กหญิง|น\.ส\.)\s*/u', '', $referral->patient->name), 0, 2);
    @endphp

    <section class="card rs-hero {{ $tone }}">
        <div class="rs-av {{ $tone }}">{{ $initials }}</div>
        <div style="flex:1;min-width:220px;">
            <div class="rs-name">ผลการเยี่ยม — {{ $referral->patient->name }}</div>
            <div class="caption">
                HN {{ $referral->patient->hn }} · {{ $referral->caseType?->name }}@if ($referral->ward) · ส่งจาก {{ $referral->ward->name }}@endif
                · เยี่ยม/ติดตามแล้ว {{ $visits->count() }} ครั้ง · หน้านี้อ่านอย่างเดียว ไว้สื่อสารระหว่างหอผู้ป่วยกับทีมเยี่ยมบ้าน
            </div>
        </div>
        <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
            @if ($referral->status === \App\Models\Referral::STATUS_CLOSED)
                <span class="chip chip-closed">ปิดเคสแล้ว</span>
            @elseif ($nextPlan)
                <span class="chip chip-today">นัดถัดไป {{ \App\Support\ThaiDate::date($nextPlan->due_date) }} ({{ $nextPlan->method === 'home_visit' ? 'เยี่ยมบ้าน' : 'โทรติดตาม' }})</span>
            @else
                <span class="chip chip-method">ยังไม่มีนัดถัดไป</span>
            @endif
            @if ($referral->isVisibleTo(auth()->user()))
                <a href="{{ route('referrals.show', $referral) }}" class="btn btn-secondary btn-sm">ข้อมูลเคส (ประวัติ/การส่งต่อ)</a>
            @endif
        </div>
    </section>

    @if ($latestPoints)
        <div class="rs-alert">
            <div class="rs-sec">ความเสี่ยงจากการเยี่ยมล่าสุด ({{ \App\Support\ThaiDate::date($latest->record->visited_at) }})</div>
            @foreach ($latestPoints as $point)
                <span class="chip {{ $point['level'] === 'critical' ? 'chip-risk' : 'chip-warning' }}">{{ $point['text'] }}</span>
            @endforeach
            <p class="caption" style="margin:6px 0 0;">ตรวจจากข้อมูลที่ทีมเยี่ยมบันทึกด้วยเกณฑ์ตายตัวของระบบ (ไม่ใช่ AI)</p>
        </div>
    @endif

    <div class="rs-tl">
        <div class="rs-rail">
            @foreach ($visits as $plan)
                <div class="rs-dot {{ $plan->record->risk_flag ? 'risk' : '' }}"></div>
                @unless ($loop->last)<div class="rs-line"></div>@endunless
            @endforeach
        </div>
        <div style="flex:1;min-width:0;display:flex;flex-direction:column;gap:var(--space-4);">
            @foreach ($visits as $plan)
                @php $record = $plan->record; @endphp
                <div class="card" @if ($record->risk_flag) style="border-color:#F3B8B2;" @endif>
                    <div class="card-head">
                        <div>
                            <span class="h2">{{ $record->method === 'home_visit' ? 'เยี่ยมบ้าน' : 'โทรติดตาม' }} ครั้งที่ {{ $plan->plan_number }}</span>
                            <div class="caption">
                                {{ \App\Support\ThaiDate::dateTime($record->visited_at) }} น. · โดย {{ $record->performer?->name ?? '—' }}
                                @if ($record->edited_at) · แก้ไขแล้ว {{ count($record->edit_log ?? []) ?: 1 }} ครั้ง ({{ \App\Support\ThaiDate::dateTime($record->edited_at) }})@endif
                            </div>
                        </div>
                        <div>
                            @if ($loop->first)<span class="chip chip-neutral">ล่าสุด</span>@endif
                            @if ($record->risk_flag)<span class="chip chip-risk">พบความเสี่ยง</span>@endif
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="field-grid">
                            <div class="field full">
                                <div class="rs-sec">อาการ/ปัญหาที่พบ</div>
                                <div class="rs-quote">{{ $record->raw_notes }}</div>
                            </div>
                            @include('referrals._record-details', ['record' => $record, 'plan' => $plan, 'hideGeneralInfo' => ! $loop->first])
                        </div>

                        <div class="rs-sec" style="margin-top:var(--space-4);">การตัดสินใจของพยาบาล</div>
                        @if ($record->isConfirmed())
                            <div class="rs-kv"><span>ตัดสินใจ</span><b>{{ $decisionLabels[$record->nurse_decision] ?? $record->nurse_decision }}@if ($record->nurse_decision === 'refer' && $record->referFacilityLabel()) — {{ $record->referFacilityLabel() }}@endif @if ($record->nurse_decision === 'refer' && $record->referFacilityPhone()) · โทร {{ $record->referFacilityPhone() }}@endif</b></div>
                            @if ($record->decision_notes)
                                <div class="rs-kv"><span>หมายเหตุ</span><b>{{ $record->decision_notes }}</b></div>
                            @endif
                            <div class="rs-kv"><span>ยืนยันโดย</span><b>{{ $record->confirmer?->name }} · {{ \App\Support\ThaiDate::dateTime($record->confirmed_at) }}</b></div>
                        @else
                            <span class="chip chip-method">รอพยาบาลทีมเยี่ยมบ้านยืนยันการตัดสินใจ</span>
                        @endif

                        @if (! empty($record->edit_log))
                            <div class="rs-sec" style="margin-top:var(--space-4);">ประวัติการแก้ไขหลังบันทึก</div>
                            @foreach ($record->edit_log as $editNo => $entry)
                                <div class="rs-kv">
                                    <span>ครั้งที่ {{ $editNo + 1 }}</span>
                                    <b>{{ \App\Support\ThaiDate::dateTime(\Illuminate\Support\Carbon::parse($entry['at'])) }} · {{ $entry['by_name'] ?? '—' }}@if (! empty($entry['reason'])) · เหตุผล: {{ $entry['reason'] }}@endif</b>
                                </div>
                            @endforeach
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</x-app-layout>
