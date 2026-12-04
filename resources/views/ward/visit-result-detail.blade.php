<x-app-layout>
    <x-slot name="header">ผลการเยี่ยม — {{ $referral->patient->name }}</x-slot>

    @php
        $decisionLabels = ['repeat' => 'ติดตามซ้ำ', 'refer' => 'ส่งต่อ', 'close' => 'ปิดเคส'];
        $latest = $visits->first();
        $latestPoints = $latest->record->attentionPoints();
    @endphp

    <div class="page-head">
        <h1 class="h1">ผลการเยี่ยม — {{ $referral->patient->name }}</h1>
        <div class="sub">อาการของผู้ป่วยหลังได้รับการเยี่ยม เรียงจากครั้งล่าสุด — หน้านี้อ่านอย่างเดียว ไว้สื่อสารระหว่างหอผู้ป่วยกับทีมเยี่ยมบ้าน</div>
    </div>

    <section class="card" style="padding:var(--space-4) var(--space-5);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:var(--space-3);">
        <div>
            <div class="patient-name">{{ $referral->patient->name }}</div>
            <div class="caption">
                HN {{ $referral->patient->hn }} · {{ $referral->caseType?->name }}@if ($referral->ward) · ส่งจาก {{ $referral->ward->name }}@endif
                · เยี่ยม/ติดตามแล้ว {{ $visits->count() }} ครั้ง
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
        <div class="banner" style="background:var(--color-warning-tint);border-color:var(--color-warning);">
            <div class="banner-text">
                <p style="margin:0 0 6px;font-weight:700;">จุดที่ควรดูจากการเยี่ยมล่าสุด ({{ \App\Support\ThaiDate::date($latest->record->visited_at) }})</p>
                <div style="display:flex;gap:6px;flex-wrap:wrap;">
                    @foreach ($latestPoints as $point)
                        <span class="chip {{ $point['level'] === 'critical' ? 'chip-risk' : 'chip-warning' }}">{{ $point['text'] }}</span>
                    @endforeach
                </div>
                <p class="caption" style="margin:6px 0 0;">ตรวจจากข้อมูลที่ทีมเยี่ยมบันทึกด้วยเกณฑ์ตายตัวของระบบ (ไม่ใช่ AI)</p>
            </div>
        </div>
    @endif

    @foreach ($visits as $plan)
        @php $record = $plan->record; @endphp
        <div class="card">
            <div class="card-head">
                <div>
                    <span class="h2">{{ $record->method === 'home_visit' ? 'เยี่ยมบ้าน' : 'โทรติดตาม' }} ครั้งที่ {{ $plan->plan_number }}</span>
                    <div class="caption">{{ \App\Support\ThaiDate::dateTime($record->visited_at) }} น. · โดย {{ $record->performer?->name ?? '—' }}</div>
                </div>
                @if ($record->risk_flag)
                    <span class="chip chip-risk">พบความเสี่ยง</span>
                @endif
            </div>
            <div class="card-body">
                <div class="field-grid">
                    <div class="field full">
                        <label>อาการ/ปัญหาที่พบ</label>
                        <div class="field-value multiline">{{ $record->raw_notes }}</div>
                    </div>
                    @include('referrals._record-details', ['record' => $record, 'plan' => $plan, 'hideGeneralInfo' => ! $loop->first])
                </div>

                <p style="margin:var(--space-3) 0 0;font-size:14px;">
                    @if ($record->isConfirmed())
                        การตัดสินใจของพยาบาล: <strong>{{ $decisionLabels[$record->nurse_decision] ?? $record->nurse_decision }}</strong>
                        <span class="caption">— {{ $record->confirmer?->name }} · {{ \App\Support\ThaiDate::dateTime($record->confirmed_at) }}</span>
                        @if ($record->decision_notes)
                            <span style="display:block;margin-top:4px;color:var(--color-neutral-700);">{{ $record->decision_notes }}</span>
                        @endif
                    @else
                        <span class="chip chip-method">รอพยาบาลทีมเยี่ยมบ้านยืนยันการตัดสินใจ</span>
                    @endif
                </p>
            </div>
        </div>
    @endforeach
</x-app-layout>
