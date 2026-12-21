{{--
    ข้อมูลเคส (background) บนหน้าตัดสินใจหลังเยี่ยม — ให้พยาบาลเห็นที่มาของผู้ป่วยรายนี้ครบ ไม่ใช่แค่ผลติดตามครั้งนี้ จะได้ตรวจสอบผลวิเคราะห์ของ AI ได้
    ต้องส่ง: $plan (FollowUpPlan พร้อม record, referral.patient/caseType, referral.followUpPlans.record)
    หมายเหตุ: ข้อมูลชุดเดียวกับที่ AI ได้รับเป็นบริบท (ไม่รวมชื่อ/HN/เบอร์โทร) — เป็นบริบทเท่านั้น ไม่ใช่ผลที่พบในครั้งนี้
--}}
@php
    $plan->referral->loadMissing('followUpPlans.record');
    $bgRef = $plan->referral;
    $bgPatient = $bgRef->patient;
    $bgSummary = $bgRef->confirmed_summary ?? $bgRef->ai_summary ?? [];
    $bgConcerns = collect($bgSummary['risk_signals'] ?? [])->filter()->values();
    $bgAge = $bgPatient->dob ? $bgPatient->dob->age : null;
    $bgPrevious = $bgRef->followUpPlans
        ->where('plan_number', '<', $plan->plan_number)
        ->filter(fn ($p) => $p->record)
        ->sortByDesc('plan_number')
        ->take(3)
        ->values();
    $bgDecisionLabels = ['repeat' => 'ติดตามซ้ำ', 'refer' => 'ส่งต่อ', 'close' => 'ปิดเคส'];
    $bgSurgeryDays = ($bgRef->surgery_date && $plan->record?->visited_at) ? (int) $bgRef->surgery_date->diffInDays($plan->record->visited_at) : null;
@endphp
<details class="card" id="caseBackground" open>
    <summary style="cursor:pointer;list-style:none;padding:var(--space-4) var(--space-5);display:flex;align-items:center;justify-content:space-between;gap:var(--space-3);flex-wrap:wrap;">
        <span>
            <span class="h2" style="display:block;">ข้อมูลเคส (ที่มาของผู้ป่วย)</span>
            @if (! empty($bgForRecord))
                <span class="caption">ดูก่อนกรอก — วินิจฉัย ประเด็นที่หอฝากติดตาม และผลการติดตามครั้งก่อน</span>
            @else
                <span class="caption">ใช้เทียบกับผลที่ AI วิเคราะห์ — ข้อมูลพื้นฐานเหล่านี้ AI ได้รับเป็นบริบท (ยกเว้นชื่อ/HN/เบอร์โทรที่ไม่ส่งให้ AI) และไม่ใช่ผลที่พบในครั้งนี้</span>
            @endif
        </span>
        <span class="caption">กดเพื่อย่อ/ขยาย</span>
    </summary>
    <div class="card-body" style="display:flex;flex-direction:column;gap:var(--space-4);">
        <div class="info-list">
            <div class="info-row">
                <div class="info-label">ผู้ป่วย</div>
                <div class="info-value">
                    {{ $bgPatient->name }}@if ($bgAge !== null) · อายุ {{ $bgAge }} ปี @endif
                    <span class="chip {{ $bgRef->zone === 'in_area' ? 'chip-inzone' : 'chip-outzone' }}">{{ $bgRef->zone === 'in_area' ? 'ในเขต' : 'นอกเขต' }}</span>
                    @if ($bgRef->caseType)<span class="chip chip-casetype">{{ $bgRef->caseType->name }}</span>@endif
                    @if ($bgRef->severityLabel())<span class="chip {{ $bgRef->severityChipClass() }}">{{ \Illuminate\Support\Str::before($bgRef->severityLabel(), ' (') }}</span>@endif
                </div>
            </div>
            <div class="info-row">
                <div class="info-label">การวินิจฉัยโรค</div>
                <div class="info-value"><strong>{{ $bgRef->diagnosis ?: '—' }}</strong></div>
            </div>
            @if ($bgRef->underlying_disease)
                <div class="info-row">
                    <div class="info-label">โรคประจำตัว</div>
                    <div class="info-value">{{ $bgRef->underlying_disease }}</div>
                </div>
            @endif
            @if ($bgRef->surgery_history || $bgRef->surgery_date)
                <div class="info-row">
                    <div class="info-label">การผ่าตัด</div>
                    <div class="info-value">
                        {{ $bgRef->surgery_history ?: '—' }}
                        @if ($bgRef->surgery_date) · วันที่ผ่าตัด {{ \App\Support\ThaiDate::date($bgRef->surgery_date) }}@if ($bgSurgeryDays !== null) (ผ่านมา {{ $bgSurgeryDays }} วัน ณ วันที่ติดตาม)@endif @endif
                    </div>
                </div>
            @endif
            @if (! empty($bgRef->equipment))
                <div class="info-row">
                    <div class="info-label">อุปกรณ์ของผู้ป่วย</div>
                    <div class="info-value">{{ implode(', ', $bgRef->equipment) }}</div>
                </div>
            @endif
            <div class="info-row">
                <div class="info-label">ประวัติแพ้ยา</div>
                <div class="info-value">
                    @if ($bgRef->drugAllergyText())
                        <span class="chip {{ $bgRef->drugAllergyChipClass() }}">{{ $bgRef->drugAllergyText() }}</span>
                    @else
                        <span class="caption">ยังไม่ได้สอบถาม</span>
                    @endif
                </div>
            </div>
        </div>

        <div class="field-grid">
            <div class="field">
                <label>สรุปสภาพผู้ป่วย / ปัญหาหลัก (ที่พยาบาลยืนยันตอนรับเคส)</label>
                <div class="field-value">
                    @if (! empty($bgSummary['patient_type']) || ! empty($bgSummary['main_problem']))
                        @if (! empty($bgSummary['patient_type']))<div>{{ $bgSummary['patient_type'] }}</div>@endif
                        @if (! empty($bgSummary['main_problem']))<div style="margin-top:4px;">{{ $bgSummary['main_problem'] }}</div>@endif
                    @else
                        —
                    @endif
                </div>
            </div>
            <div class="field">
                <label>ประเด็นที่หอ/ทีมฝากติดตาม <span class="hint" style="display:inline;margin:0;">(สิ่งที่ควรดูในครั้งนี้ — ไม่ใช่ผลที่พบ)</span></label>
                <div class="field-value">
                    @if ($bgConcerns->isNotEmpty())
                        <ul>@foreach ($bgConcerns as $concern)<li>{{ $concern }}</li>@endforeach</ul>
                    @else
                        <span class="caption">ไม่มีประเด็นที่ฝากไว้</span>
                    @endif
                </div>
            </div>
        </div>

        <div class="field">
            <label>การติดตามครั้งก่อนหน้า</label>
            @forelse ($bgPrevious as $prevPlan)
                @php $prev = $prevPlan->record; @endphp
                <div class="field-value" style="margin-bottom:var(--space-2);">
                    <div style="font-weight:700;">
                        ครั้งที่ {{ $prevPlan->plan_number }} · {{ \App\Support\ThaiDate::date($prev->visited_at) }} · {{ $prev->method === 'home_visit' ? 'เยี่ยมบ้าน' : 'โทรติดตาม' }}
                        @if ($prev->performer) · โดย {{ $prev->performer->name }}@endif
                        @if ($prev->nurse_decision) · ตัดสินใจ: {{ $bgDecisionLabels[$prev->nurse_decision] ?? $prev->nurse_decision }}@endif
                    </div>
                    <div class="multiline" style="margin-top:2px;">{{ \Illuminate\Support\Str::limit((string) $prev->raw_notes, 300) }}</div>
                </div>
            @empty
                <div class="field-value"><span class="caption">นี่คือการติดตามครั้งแรก — ยังไม่มีผลครั้งก่อน</span></div>
            @endforelse
        </div>

        <details>
            <summary style="cursor:pointer;font-weight:700;color:var(--color-primary-700);">ข้อความที่หอผู้ป่วยส่งต่อมา (บันทึกอาการและสถานการณ์)</summary>
            <div class="field-value multiline" style="margin-top:var(--space-2);">{{ $bgRef->raw_notes }}</div>
        </details>

        <div>
            <a href="{{ route('referrals.show', $bgRef) }}" class="btn btn-secondary btn-sm">เปิดใบส่งต่อฉบับเต็ม</a>
        </div>
    </div>
</details>
