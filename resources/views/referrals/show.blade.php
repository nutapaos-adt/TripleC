<x-app-layout>
    <x-slot name="header">ใบส่งต่อ — {{ $referral->patient->name }} (HN {{ $referral->patient->hn }})</x-slot>

    <style>
        /* จอแคบ: กรอบข้อมูลผู้ป่วย/แหล่งที่มา เรียงคอลัมน์เดียว (แบบ 2 คอลัมน์ทำให้หน้าล้นจอมือถือ) */
        @media (max-width: 700px) {
            .grid-2 { grid-template-columns: minmax(0, 1fr) !important; }
            .info-value { min-width: 0; overflow-wrap: anywhere; }
            .info-value .chip { white-space: normal; }
        }
    </style>

    <x-results-styles />
    @php
        $heroTone = 'ok';
        $latestRecordForHero = $referral->followUpPlans->pluck('record')->filter()->sortByDesc('visited_at')->first();
        $heroPoints = $latestRecordForHero?->attentionPoints() ?? [];
        if ($latestRecordForHero && ($latestRecordForHero->risk_flag || collect($heroPoints)->contains('level', 'critical'))) {
            $heroTone = 'risk';
        } elseif ($heroPoints) {
            $heroTone = 'watch';
        } elseif (! $latestRecordForHero) {
            $heroTone = '';
        }
        $heroInitials = mb_substr(preg_replace('/^(นางสาว|นาย|นาง|ด\.ช\.|ด\.ญ\.|เด็กชาย|เด็กหญิง|น\.ส\.)\s*/u', '', $referral->patient->name), 0, 2);
    @endphp

    <section class="card rs-hero {{ $heroTone }}">
        <div class="rs-av {{ $heroTone }}" style="width:54px;height:54px;font-size:19px;">{{ $heroInitials }}</div>
        <div style="flex:1;min-width:220px;">
            <div class="rs-name" style="font-size:21px;">{{ $referral->patient->name }}</div>
            <div class="caption">HN {{ $referral->patient->hn }}@if ($referral->patient->dob) · อายุ {{ $referral->patient->dob->age }} ปี @endif</div>
            <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:var(--space-2);">
                <span class="chip {{ $referral->zone === 'in_area' ? 'chip-inzone' : 'chip-outzone' }}">{{ $referral->zone === 'in_area' ? 'ในเขต' : 'นอกเขต' }}</span>
                @if ($referral->caseType)
                    <span class="chip chip-casetype">{{ $referral->caseType->name }}</span>
                @endif
                @if ($referral->severityLabel())
                    <span class="chip {{ $referral->severityChipClass() }}">{{ \Illuminate\Support\Str::before($referral->severityLabel(), ' (') }}</span>
                @endif
                <span class="chip {{ $referral->statusChipClass() }}">{{ $referral->statusLabel() }}</span>
            </div>
            @if ($referral->isConfirmed())
                <div class="box-label" style="margin:var(--space-2) 0 0;"><span class="dot"></span> ยืนยันแล้วโดย {{ $referral->confirmer->name }} เมื่อ {{ \App\Support\ThaiDate::dateTime($referral->confirmed_at) }}</div>
            @endif
        </div>
        <div class="rs-hero-actions">
            @if ($referral->isConfirmed())
                <a href="{{ route('referrals.care-plan', $referral) }}" class="btn btn-secondary">ดูแผนการดูแล</a>
                <a href="{{ route('referrals.care-plan.print', $referral) }}" class="btn btn-secondary">พิมพ์แผนการดูแล + แบบบันทึกการเยี่ยม</a>
            @endif
            @if ($referral->canBeEditedBy(auth()->user()))
                <a href="{{ route('referrals.edit', $referral) }}" class="btn btn-secondary">แก้ไขข้อมูล</a>
            @endif
        </div>
    </section>

    @foreach ($referral->followUpPlans->filter(fn ($p) => $p->record?->hasPendingZoneChange()) as $zonePlan)
        @if (in_array(auth()->user()->role, [\App\Models\User::ROLE_HOME_VISIT_TEAM, \App\Models\User::ROLE_ADMIN], true))
            <div class="banner" style="background:var(--color-warning-tint);border-color:var(--color-warning);">
                <div class="banner-text"><p style="margin:0;color:var(--color-warning);"><strong>มีข้อเสนอเปลี่ยนเขตรอพยาบาลยืนยัน</strong> — ที่อยู่จริงที่ทีมพบในการเยี่ยมครั้งที่ {{ $zonePlan->plan_number }} ต่างจากที่ส่งมา
                    <a href="{{ route('follow-up-plans.review', $zonePlan) }}">เปิดหน้าผลติดตามเพื่อยืนยัน/ปฏิเสธ</a></p></div>
            </div>
        @endif
    @endforeach
    @if (\App\Models\Referral::supersedeSupported() && $referral->supersededBy)
        <div class="banner" style="margin-bottom:var(--space-4);background:var(--color-warning-tint);border-color:var(--color-warning);">
            <div class="banner-text"><p style="color:var(--color-warning);margin:0;">ใบส่งต่อนี้ถูกปิดและแทนที่ด้วยใบที่ส่งเมื่อ {{ \App\Support\ThaiDate::date($referral->supersededBy->created_at) }} (ผู้ป่วย Admit ใหม่ก่อนได้เยี่ยมครั้งแรก) — ไม่นับในรายงานประจำเดือน
                <a href="{{ route('referrals.show', $referral->supersededBy) }}">เปิดดูใบใหม่</a></p></div>
        </div>
    @endif
    @foreach (\App\Models\Referral::supersedeSupported() ? $referral->supersedes : [] as $old)
        <div class="banner" style="margin-bottom:var(--space-4);">
            <div class="banner-text"><p style="margin:0;">ใบนี้เข้ามาแทนใบที่ส่งเมื่อ {{ \App\Support\ThaiDate::date($old->created_at) }} (ปิดอัตโนมัติ ไม่นับซ้ำในรายงาน)
                <a href="{{ route('referrals.show', $old) }}">เปิดดูใบเดิม</a></p></div>
        </div>
    @endforeach

    @php
        $age = null;
        if ($referral->patient->dob) {
            $age = $referral->patient->dob->age;
        }
    @endphp

    @php
        $firstPlan = $referral->followUpPlans->sortBy('plan_number')->first();
        $recordedPlans = $referral->followUpPlans->filter(fn ($p) => $p->record)->sortBy(fn ($p) => $p->record->visited_at)->values();
        $latestPlan = $recordedPlans->last();
        $upcomingPlans = $referral->followUpPlans->where('status', 'scheduled')->sortBy('due_date')->values();
        $nextPlanForTiles = $upcomingPlans->first();
        $riskPointsLatest = $latestPlan?->record?->attentionPoints() ?? [];
        $tlEvents = collect();
    @endphp

    <div class="rs-strip">
        <span>เยี่ยม/ติดตามแล้ว <b>{{ $recordedPlans->count() }} ครั้ง</b></span>
        <span>นัดถัดไป <b>{{ $nextPlanForTiles ? \App\Support\ThaiDate::date($nextPlanForTiles->due_date) : '—' }}</b></span>
        <span class="{{ $riskPointsLatest ? 'bad' : '' }}">ความเสี่ยง (ล่าสุด) <b>{{ $latestPlan ? ($riskPointsLatest ? count($riskPointsLatest).' รายการ' : 'ไม่พบ') : '—' }}</b></span>
        <span>ส่งจาก <b>{{ $referral->ward?->name ?? ($referral->source_detail ?: '—') }}</b></span>
    </div>

    <div class="card rs-tlcard">
        <div class="rs-tlhead">Timeline</div>
        <div>
            <div class="rs-htl">
                <div class="rs-hs"><div class="hd"></div><b>{{ \App\Support\ThaiDate::date($referral->created_at) }}</b><span>ส่งต่อจาก{{ $referral->ward?->name ?? ($referral->source_detail ?: 'แหล่งข้อมูล') }}</span></div>
                @if ($referral->isConfirmed())
                    <div class="rs-hs"><div class="hd"></div><b>{{ \App\Support\ThaiDate::date($referral->confirmed_at) }}</b><span>ยืนยันแผนการดูแล</span></div>
                @endif
                @foreach ($recordedPlans as $p)
                    @php $pRisk = $p->record->risk_flag || collect($p->record->attentionPoints())->contains('level', 'critical'); @endphp
                    <div class="rs-hs {{ $pRisk ? 'risk' : '' }}">
                        <div class="hd"></div>
                        <b>{{ \App\Support\ThaiDate::date($p->record->visited_at) }}</b>
                        <span>{{ $p->record->method === 'home_visit' ? 'เยี่ยมบ้าน' : 'โทรติดตาม' }} ครั้งที่ {{ $p->plan_number }}</span>
                        <em class="chip {{ $pRisk ? 'chip-risk' : 'chip-success' }}" style="margin-right:0;">{{ $pRisk ? 'พบความเสี่ยง' : 'ปกติ' }}</em>
                    </div>
                @endforeach
                @foreach ($upcomingPlans->take(3) as $p)
                    <div class="rs-hs next {{ $loop->first ? 'first-next' : '' }}">
                        <div class="hd"></div>
                        <b>{{ \App\Support\ThaiDate::date($p->due_date) }}</b>
                        <span>{{ $p->method === 'home_visit' ? 'เยี่ยมบ้าน' : 'โทรติดตาม' }} ครั้งที่ {{ $p->plan_number }}</span>
                        @if ($loop->first)<em class="chip chip-method" style="margin-right:0;">นัดถัดไป</em>@endif
                    </div>
                @endforeach
                @if ($referral->status === \App\Models\Referral::STATUS_CLOSED)
                    <div class="rs-hs"><div class="hd" style="background:var(--color-neutral-500);box-shadow:0 0 0 1.5px var(--color-neutral-500);"></div><b>{{ \App\Support\ThaiDate::date($referral->updated_at) }}</b><span>{{ $referral->close_reason === \App\Models\Referral::CLOSE_REASON_REFERRED ? 'ปิดเคส (ส่งต่อสถานพยาบาล)' : 'ปิดเคส' }}</span></div>
                @endif
            </div>
        </div>
    </div>

    <div class="rs-tabs" id="rsTabs">
        <button type="button" class="rs-tab on" data-t="overview"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>ภาพรวม</button>
        <button type="button" class="rs-tab" data-t="results"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 4h6a1 1 0 0 1 1 1v1H8V5a1 1 0 0 1 1-1z"/><path d="M8 6H6a1 1 0 0 0-1 1v13a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V7a1 1 0 0 0-1-1h-2"/><path d="M9 14l2 2 4-4"/></svg>ผลการเยี่ยม <span class="n">{{ $recordedPlans->count() }}</span></button>
        <button type="button" class="rs-tab" data-t="schedule"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>กำหนดการ</button>
        <button type="button" class="rs-tab" data-t="history"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12.5l-8.5 8.5a5.5 5.5 0 0 1-7.8-7.8l9-9a3.7 3.7 0 0 1 5.2 5.2l-9 9a1.8 1.8 0 0 1-2.6-2.6l8.3-8.3"/></svg>ไฟล์แนบ/ประวัติ</button>
    </div>

    <div class="rs-pane on" id="rs-overview" style="display:flex;flex-direction:column;gap:var(--space-6);">
        @if ($latestPlan)
            @php $latestRec = $latestPlan->record; @endphp
            <div class="card" @if ($heroTone === 'risk') style="border-color:#F3B8B2;" @endif>
                <div class="card-head">
                    <div>
                        <span class="h2">ผลการเยี่ยมล่าสุด · {{ $latestRec->method === 'home_visit' ? 'เยี่ยมบ้าน' : 'โทรติดตาม' }} ครั้งที่ {{ $latestPlan->plan_number }}</span>
                        <div class="caption">{{ \App\Support\ThaiDate::dateTime($latestRec->visited_at) }} น. · โดย {{ $latestRec->performer?->name ?? '—' }}</div>
                    </div>
                    <div>
                        @if ($latestRec->risk_flag)<span class="chip chip-risk">พบความเสี่ยง</span>@endif
                        <a href="#" class="caption" onclick="document.querySelector('#rsTabs [data-t=results]').click();return false;" style="font-weight:700;color:var(--color-primary-700);">ดูผลการเยี่ยมทั้งหมด ›</a>
                    </div>
                </div>
                <div class="card-body">
                    @if ($riskPointsLatest)
                        <div class="rs-alert" style="margin-bottom:var(--space-4);">
                            <div class="rs-sec">ความเสี่ยง</div>
                            @foreach ($riskPointsLatest as $point)
                                <span class="chip {{ $point['level'] === 'critical' ? 'chip-risk' : 'chip-warning' }}">{{ $point['text'] }}</span>
                            @endforeach
                        </div>
                    @endif
                    <div class="field-grid">
                        <div class="field full">
                            <div class="rs-sec">อาการ/ปัญหาที่พบ</div>
                            <div class="rs-quote">{{ $latestRec->raw_notes }}</div>
                        </div>
                        @include('referrals._record-details', ['record' => $latestRec, 'plan' => $latestPlan])
                    </div>
                    <p style="margin:var(--space-3) 0 0;font-size:14px;">
                        @if ($latestRec->isConfirmed())
                            การตัดสินใจของพยาบาล: <strong>{{ ['repeat' => 'ติดตามซ้ำ', 'refer' => 'ส่งต่อ', 'close' => 'ปิดเคส'][$latestRec->nurse_decision] ?? $latestRec->nurse_decision }}@if ($latestRec->nurse_decision === 'refer' && $latestRec->referFacilityLabel()) — {{ $latestRec->referFacilityLabel() }}@endif</strong>@if ($latestRec->nurse_decision === 'refer' && $latestRec->referFacilityPhone()) <span class="caption">· โทร <a href="tel:{{ preg_replace('/[^0-9+]/', '', $latestRec->referFacilityPhone()) }}">{{ $latestRec->referFacilityPhone() }}</a></span>@endif
                            <span class="caption">— {{ $latestRec->confirmer?->name }} · {{ \App\Support\ThaiDate::dateTime($latestRec->confirmed_at) }}</span>
                        @else
                            <span class="chip chip-method">รอพยาบาลทีมเยี่ยมบ้านยืนยันการตัดสินใจ</span>
                        @endif
                    </p>
                </div>
            </div>
        @endif
    <div class="grid-2" style="align-items:start;">
    <div class="card">
        <div class="card-head"><span class="h2">ข้อมูลผู้ป่วย</span></div>
        <div class="card-body">
            <div class="info-list">
                <div class="info-row">
                    <div class="info-label">HN</div>
                    <div class="info-value">{{ $referral->patient->hn }}</div>
                </div>
                <div class="info-row">
                    <div class="info-label">เลขบัตรประชาชน</div>
                    <div class="info-value">{{ $referral->patient->national_id ?: '—' }}</div>
                </div>
                <div class="info-row">
                    <div class="info-label">วันเดือนปีเกิด / อายุ</div>
                    <div class="info-value">
                        {{ \App\Support\ThaiDate::date($referral->patient->dob) ?? '—' }}
                        @if ($age !== null) ({{ $age }} ปี) @endif
                    </div>
                </div>
                <div class="info-row">
                    <div class="info-label">ความยินยอมในการเยี่ยมบ้าน</div>
                    <div class="info-value">
                        @if ($referral->visitConsentLabel())
                            <span class="chip {{ $referral->visitConsentChipClass() }}">{{ $referral->visitConsentLabel() }}</span>
                        @else
                            <span class="caption">ยังไม่ได้สอบถาม (ใบส่งต่อเดิม)</span>
                        @endif
                    </div>
                </div>
                @if ($referral->severityLabel())
                    <div class="info-row">
                        <div class="info-label">การจำแนกกลุ่มความรุนแรง</div>
                        <div class="info-value"><span class="chip {{ $referral->severityChipClass() }}">{{ $referral->severityLabel() }}</span></div>
                    </div>
                @endif
                @if ($referral->coverage_type)
                    <div class="info-row">
                        <div class="info-label">สิทธิการรักษา</div>
                        <div class="info-value">{{ $referral->coverage_type }}</div>
                    </div>
                @endif
                <div class="info-row">
                    <div class="info-label">ประวัติแพ้ยา</div>
                    <div class="info-value">
                        @if ($referral->drugAllergyText())
                            <span class="chip {{ $referral->drugAllergyChipClass() }}">{{ $referral->drugAllergyText() }}</span>
                        @else
                            <span class="caption">ยังไม่ได้สอบถาม (ใบส่งต่อเดิม)</span>
                        @endif
                    </div>
                </div>
                <div class="info-row">
                    <div class="info-label">สถานะผู้ป่วย</div>
                    <div class="info-value">
                        {{ $referral->patientStatusLabel() }}
                        @if ($referral->patient_status !== 'civilian' && $referral->military_unit)
                            <span style="color:var(--color-neutral-500);">— หน่วยต้นสังกัด: {{ $referral->military_unit }}</span>
                        @endif
                    </div>
                </div>
                <div class="info-row">
                    <div class="info-label">เบอร์โทรผู้ป่วย</div>
                    <div class="info-value">{{ $referral->patient->phone ?: 'ไม่มี (สื่อสารผ่านผู้ดูแลหลัก)' }}</div>
                </div>
                <div class="info-row">
                    <div class="info-label">{{ $referral->patient->hasActualAddress() ? 'ที่อยู่ที่ส่งมา' : 'ที่อยู่' }}</div>
                    <div class="info-value">
                        {{ $referral->patient->address }}
                        @if ($referral->patient->sub_district) ต.{{ $referral->patient->sub_district }} @endif
                        @if ($referral->patient->district) อ.{{ $referral->patient->district }} @endif
                        @if ($referral->patient->province) จ.{{ $referral->patient->province }} @endif
                    </div>
                </div>
                @if ($referral->patient->hasActualAddress())
                    <div class="info-row">
                        <div class="info-label">ที่อยู่จริง</div>
                        <div class="info-value">
                            <strong>{{ $referral->patient->actualAddressText() }}</strong>
                            <span class="chip chip-warning">ทีมพบตอนเยี่ยม/โทร</span>
                            @if ($referral->patient->actual_address_noted_at)
                                <span class="caption" style="display:block;">บันทึกเมื่อ {{ \App\Support\ThaiDate::dateTime($referral->patient->actual_address_noted_at) }}</span>
                            @endif
                        </div>
                    </div>
                @endif

                @if ($referral->caregiver_name)
                    <div class="info-subgroup" style="margin-top:var(--space-4);padding-top:var(--space-2);border-top:1px solid var(--color-neutral-200);font-size:11px;text-transform:uppercase;letter-spacing:.04em;color:var(--color-neutral-500);">
                        ผู้ดูแลหลัก (กรณีผู้ป่วยสื่อสารเองไม่ได้)
                    </div>
                    <div class="info-row">
                        <div class="info-label">ชื่อผู้ดูแลหลัก</div>
                        <div class="info-value">{{ $referral->caregiver_name }}</div>
                    </div>
                    @if ($referral->caregiver_relationship)
                        <div class="info-row">
                            <div class="info-label">ความสัมพันธ์กับผู้ป่วย</div>
                            <div class="info-value">{{ $referral->caregiver_relationship }}</div>
                        </div>
                    @endif
                    @if ($referral->caregiver_phone)
                        <div class="info-row">
                            <div class="info-label">เบอร์โทรผู้ดูแลหลัก</div>
                            <div class="info-value">{{ $referral->caregiver_phone }}</div>
                        </div>
                    @endif
                @endif
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><span class="h2">แหล่งที่มาและการส่งต่อ</span></div>
        <div class="card-body">
            <div class="info-list">
                <div class="info-row">
                    <div class="info-label">แหล่งที่มา</div>
                    <div class="info-value">
                        {{ $referral->source_detail ?: match($referral->source_type) {
                            'ward' => 'หอผู้ป่วย', 'opd' => 'OPD',
                            'internal_dept' => 'หน่วยงานภายใน รพ.', 'external_hospital' => 'โรงพยาบาลอื่น',
                            default => $referral->source_type,
                        } }}                    </div>
                </div>
                @if ($referral->caseType)
                    <div class="info-row">
                        <div class="info-label">ประเภทผู้ป่วย</div>
                        <div class="info-value">{{ $referral->caseType->name }}</div>
                    </div>
                @endif
                @if ($referral->encounter_date)
                    <div class="info-row">
                        <div class="info-label">วันที่พบผู้ป่วย</div>
                        <div class="info-value due-date">{{ \App\Support\ThaiDate::date($referral->encounter_date) }}</div>
                    </div>
                @endif
                @if ($referral->admit_date)
                    <div class="info-row">
                        <div class="info-label">วันที่ Admit</div>
                        <div class="info-value due-date">{{ \App\Support\ThaiDate::date($referral->admit_date) }}</div>
                    </div>
                @endif
                @if ($referral->discharge_date)
                    <div class="info-row">
                        <div class="info-label">วันที่จำหน่าย</div>
                        <div class="info-value due-date">{{ \App\Support\ThaiDate::date($referral->discharge_date) }}</div>
                    </div>
                @endif
                @if ($referral->opd_followup_date)
                    <div class="info-row">
                        <div class="info-label">วันที่นัดติดตามอาการ</div>
                        <div class="info-value due-date">{{ \App\Support\ThaiDate::date($referral->opd_followup_date) }}</div>
                    </div>
                @endif
                @if ($referral->attending_physician)
                    <div class="info-row">
                        <div class="info-label">ชื่อแพทย์เจ้าของไข้</div>
                        <div class="info-value">{{ $referral->attending_physician }}</div>
                    </div>
                @endif
                <div class="info-row">
                    <div class="info-label">ส่งข้อมูลโดย</div>
                    <div class="info-value">{{ $referral->creator->name }}</div>
                </div>
                <div class="info-row">
                    <div class="info-label">วันที่ส่งต่อข้อมูล</div>
                    <div class="info-value due-date">{{ \App\Support\ThaiDate::date($referral->created_at) }} · {{ $referral->created_at->format('H:i') }} น.</div>
                </div>
            </div>
        </div>
    </div>
    </div>

    <div class="card">
        <div class="card-head"><span class="h2">ปัญหา/อาการปัจจุบัน</span></div>
        <div class="card-body">
            <div class="info-list" style="margin-bottom:var(--space-4);">
                @if ($referral->diagnosis)
                    <div class="info-row">
                        <div class="info-label">การวินิจฉัยโรค</div>
                        <div class="info-value">{{ $referral->diagnosis }}</div>
                    </div>
                @endif
                @if ($referral->underlying_disease)
                    <div class="info-row">
                        <div class="info-label">โรคประจำตัว</div>
                        <div class="info-value">{{ $referral->underlying_disease }}</div>
                    </div>
                @endif
                @if ($referral->surgery_history)
                    <div class="info-row">
                        <div class="info-label">การผ่าตัดครั้งนี้</div>
                        <div class="info-value">{{ $referral->surgery_history }}@if ($referral->surgery_date) — เมื่อวันที่ {{ \App\Support\ThaiDate::date($referral->surgery_date) }}@endif</div>
                    </div>
                @endif
                @if (!empty($referral->equipment))
                    <div class="info-row">
                        <div class="info-label">อุปกรณ์ของผู้ป่วย</div>
                        <div class="info-value">{{ implode(', ', $referral->equipment) }}</div>
                    </div>
                @endif
                @if (!empty($referral->clinical_tracers))
                    <div class="info-row">
                        <div class="info-label">Clinical tracer</div>
                        <div class="info-value">{{ implode(', ', $referral->clinical_tracers) }}</div>
                    </div>
                @endif
            </div>

            @if ($referral->dischargeVitalsText())
                <div class="section-title" style="margin-top:var(--space-5);"><span class="h3">สัญญาณชีพก่อนกลับบ้าน</span></div>
                <div class="field-value">{{ $referral->dischargeVitalsText() }}</div>
            @endif

            <div class="section-title" style="margin-top:var(--space-5);"><span class="h3">บันทึกอาการและสถานการณ์ผู้ป่วย (จากผู้ส่งต่อ)</span></div>
            <div class="field-value multiline">{{ $referral->raw_notes }}</div>
        </div>
    </div>

    @php
        $firstPlan = $referral->followUpPlans->sortBy('plan_number')->first();
    @endphp

    @if (! $referral->isConfirmed() && $referral->ai_summary)
        <div class="ai-box">
            <div class="box-label"><span class="dot"></span> ร่างจาก AI — ยังไม่ยืนยัน</div>
            <p style="margin:0 0 var(--space-4);color:var(--color-primary-800);">AI สรุปข้อมูลแล้ว รอพยาบาลตรวจสอบและยืนยันแผนการพยาบาล</p>
            <a href="{{ route('referrals.care-plan', $referral) }}" class="btn btn-primary">วิเคราะห์แผนการพยาบาล</a>
        </div>
    @elseif (! $referral->isConfirmed())
        <div class="banner">
            <div class="banner-text">
                <p class="h3">ขั้นตอนถัดไป: ให้ AI ช่วยสรุปข้อมูลและแนะนำแผนติดตาม</p>
            </div>
            <form method="POST" action="{{ route('referrals.ai-summary', $referral) }}">
                @csrf
                <button type="submit" class="btn btn-primary">ให้ AI ช่วยสรุปข้อมูล</button>
            </form>
        </div>
    @endif

    </div>

    <div class="rs-pane" id="rs-results" style="display:none;flex-direction:column;gap:var(--space-6);">
    @php
        $decisionLabels = ['repeat' => 'ติดตามซ้ำ', 'refer' => 'ส่งต่อ', 'close' => 'ปิดเคส'];
        $confirmedPlans = $referral->followUpPlans->sortByDesc('plan_number')->filter(fn ($plan) => $plan->record)->values();
    @endphp
    @if ($confirmedPlans->isNotEmpty())
        <div class="card">
            <div class="card-head"><span class="h2">ผลการติดตามที่บันทึกไว้ ({{ $confirmedPlans->count() }} ครั้ง · ล่าสุดก่อน)</span></div>
            <div class="card-body">
                @foreach ($confirmedPlans as $plan)
                    @php $record = $plan->record; @endphp
                    <div class="confirmed-box" @if(!$loop->last) style="margin-bottom:var(--space-4);" @endif>
                        <div class="box-label">
                            <span class="dot"></span>
                            {{ $plan->method === 'home_visit' ? 'เยี่ยมบ้าน' : 'โทรติดตาม' }}ครั้งที่ {{ $plan->plan_number }}
                            — {{ \App\Support\ThaiDate::dateTime($record->visited_at) }} น.
                        </div>
                        <div class="field-grid">
                            @include('referrals._record-details', ['record' => $record, 'plan' => $plan])
                            <div class="field full">
                                <div class="rs-sec">อาการ/ปัญหาที่พบ</div>
                                <div class="field-value multiline">{{ $record->raw_notes }}</div>
                            </div>
                            @if ($record->risk_flag)
                                <div class="field full">
                                    <label>สัญญาณเสี่ยง</label>
                                    <div class="field-value"><span class="chip chip-risk">พบความเสี่ยง</span></div>
                                </div>
                            @endif
                        </div>
                        <p style="margin:var(--space-3) 0 0;font-size:14px;color:var(--color-neutral-900);">
                            @if ($record->isConfirmed())
                                การตัดสินใจของพยาบาล: <strong>{{ $decisionLabels[$record->nurse_decision] ?? $record->nurse_decision }}@if ($record->nurse_decision === 'refer' && $record->referFacilityLabel()) — {{ $record->referFacilityLabel() }}@endif</strong>@if ($record->nurse_decision === 'refer' && $record->referFacilityPhone()) <span class="caption">· โทร <a href="tel:{{ preg_replace('/[^0-9+]/', '', $record->referFacilityPhone()) }}">{{ $record->referFacilityPhone() }}</a></span>@endif
                                <span class="caption">— ยืนยันโดย {{ $record->confirmer?->name }} เมื่อ {{ \App\Support\ThaiDate::dateTime($record->confirmed_at) }}</span>
                            @else
                                <span class="chip chip-method">รอพยาบาลทีมเยี่ยมบ้านยืนยันการตัดสินใจ</span>
                            @endif
                        </p>
                        @if ($record->decision_notes)
                            <p style="margin:6px 0 0;font-size:14px;color:var(--color-neutral-700);">{{ $record->decision_notes }}</p>
                        @endif
                        <p style="margin:8px 0 0;"><a href="{{ route('follow-up-plans.review', $plan) }}" style="color:var(--color-primary-700);font-size:13px;">เปิดหน้าผลติดตามฉบับเต็ม →</a></p>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    </div>

    <div class="rs-pane" id="rs-schedule" style="display:none;flex-direction:column;gap:var(--space-6);">
    <div class="card">
        <div class="card-head"><span class="h2">กำหนดการติดตาม</span></div>
        <div class="card-body">
            @php
                $canSeeTeamTools = in_array(auth()->user()->role, ['home_visit_team', 'admin'], true);
                $needsMilestonePlan = $canSeeTeamTools
                    && $referral->isTkaUkaCase()
                    && in_array($referral->status, [\App\Models\Referral::STATUS_PLAN_CONFIRMED, \App\Models\Referral::STATUS_IN_PROGRESS], true)
                    && $referral->followUpPlans->where('status', 'scheduled')->isEmpty()
                    && $referral->followUpPlans->contains(fn ($p) => $p->record);
            @endphp
            @if ($needsMilestonePlan)
                <div class="banner" style="margin-bottom:var(--space-4);">
                    <div class="banner-text">
                        <p class="h3">เคส TKA/UKA ยังไม่มีนัดครั้งถัดไป</p>
                        <p>ระบบสร้างนัดตามเกณฑ์ (นับจากวันผ่าตัด) ให้อัตโนมัติเมื่อบันทึกผลเยี่ยม กดปุ่มเพื่อสร้างนัดที่ขาดอยู่</p>
                    </div>
                    <form method="POST" action="{{ route('referrals.milestone-plan', $referral) }}">
                        @csrf
                        <button type="submit" class="btn btn-primary">สร้างนัดตามเกณฑ์ TKA/UKA</button>
                    </form>
                </div>
            @endif
            @if ($referral->followUpPlans->isNotEmpty())
                <style>
                    @media (max-width: 700px) {
                        .plan-table, .plan-table tbody, .plan-table tr, .plan-table td { display: block; width: 100%; }
                        .plan-table tr { padding: var(--space-3) 0; border-top: 1px solid var(--color-neutral-200); }
                        .plan-table td { padding: 2px 0; border: 0; }
                    }
                </style>
                <table class="plan-table">
                    <tbody>
                        @foreach ($referral->followUpPlans->sortBy('plan_number') as $plan)
                            <tr>
                                <td>
                                    <span class="patient-name">ครั้งที่ {{ $plan->plan_number }}</span>
                                    <span class="caption">— {{ $plan->method === 'home_visit' ? 'เยี่ยมบ้าน' : 'โทรติดตาม' }}</span>
                                </td>
                                <td class="due-date">กำหนด {{ \App\Support\ThaiDate::date($plan->due_date) }}</td>
                                <td>
                                    <span class="chip {{ match(true) {
                                        $plan->status === 'done' => 'chip-done',
                                        $plan->status === 'cancelled' => 'chip-neutral',
                                        $plan->isOverdue() => 'chip-overdue',
                                        default => 'chip-today',
                                    } }}">
                                        {{ match(true) {
                                            $plan->status === 'done' => 'เยี่ยมแล้ว',
                                            $plan->status === 'cancelled' => 'ยกเลิกแล้ว',
                                            $plan->isOverdue() => 'เกินกำหนด',
                                            default => 'รอถึงกำหนด',
                                        } }}
                                    </span>
                                </td>
                                <td>
                                    @if (! in_array($plan->status, ['done', 'cancelled'], true))
                                        <a href="{{ route('follow-up-plans.record.create', $plan) }}" style="color:var(--color-primary-700);font-weight:600;">เริ่มติดตาม →</a>
                                    @elseif ($plan->record && ! $plan->record->isConfirmed())
                                        <a href="{{ route('follow-up-plans.review', $plan) }}" style="color:var(--color-warning);font-weight:600;">รอวิเคราะห์/ยืนยัน →</a>
                                    @elseif ($plan->record)
                                        <a href="{{ route('follow-up-plans.review', $plan) }}" style="color:var(--color-primary-700);font-size:13px;">ดู/จัดการผลที่บันทึก →</a>
                                    @endif
                                    @if ($plan->status === 'scheduled' && in_array(auth()->user()->role, ['home_visit_team', 'admin'], true))
                                        <details style="margin-top:6px;">
                                            <summary style="cursor:pointer;color:var(--color-primary-700);font-size:13px;">เปลี่ยนวันนัด</summary>
                                            <form method="POST" action="{{ route('follow-up-plans.reschedule', $plan) }}" style="margin-top:6px;display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                                                @csrf
                                                <div style="min-width:300px;"><x-thai-date name="due_date" :value="$plan->due_date" :years-back="0" :years-forward="2" :required="true" /></div>
                                                <button type="submit" class="btn btn-primary btn-sm">บันทึกวันนัดใหม่</button>
                                            </form>
                                        </details>
                                        @unless ($plan->record)
                                            <form method="POST" action="{{ route('follow-up-plans.cancel', $plan) }}" style="margin-top:4px;" onsubmit="return confirm('ยกเลิกนัดครั้งที่ {{ $plan->plan_number }} ใช่หรือไม่?');">
                                                @csrf
                                                <button type="submit" style="background:none;border:0;padding:0;cursor:pointer;color:var(--color-risk);font-size:13px;">ยกเลิกนัดนี้</button>
                                            </form>
                                        @endunless
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="empty-note">ยังไม่มีกำหนดการติดตาม — จะสร้างขึ้นหลังยืนยันแผนดูแล</div>
            @endif
        </div>
    </div>

    </div>

    <div class="rs-pane" id="rs-history" style="display:none;flex-direction:column;gap:var(--space-6);">
    @if ($referral->attachments->isNotEmpty())
        <div class="card">
            <div class="card-head"><span class="h2">เอกสารแนบ</span></div>
            <div class="card-body">
                <ul class="attachment-list">
                    @foreach ($referral->attachments as $attachment)
                        @php
                            $ext = strtoupper(pathinfo($attachment->original_name, PATHINFO_EXTENSION));
                            $sizeLabel = $attachment->size >= 1048576
                                ? number_format($attachment->size / 1048576, 1).' MB'
                                : number_format($attachment->size / 1024).' KB';
                        @endphp
                        <li>
                            <div class="attachment-icon">{{ in_array($ext, ['JPG', 'JPEG', 'PNG']) ? '🖼️' : '📄' }}</div>
                            <div>
                                <div class="attachment-name">{{ $attachment->original_name }}</div>
                                <div class="attachment-meta">{{ $ext }} · {{ $sizeLabel }} · อัปโหลดโดย {{ $attachment->uploader->name }}</div>
                            </div>
                            <a class="download" href="{{ route('referrals.attachments.download', [$referral, $attachment]) }}">ดาวน์โหลด</a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    @if ($editLogs->isNotEmpty())
        <div class="card">
            <div class="card-head"><span class="h2">ประวัติการแก้ไขข้อมูล</span></div>
            <div class="card-body">
                @foreach ($editLogs as $log)
                    <div style="padding:var(--space-3) 0;{{ $loop->first ? '' : 'border-top:1px solid var(--color-neutral-200);' }}">
                        <div class="caption" style="margin-bottom:4px;">{{ \App\Support\ThaiDate::dateTime($log->created_at) }} น. · แก้ไขโดย {{ $log->user?->name ?? '—' }}</div>
                        <ul style="margin:0;padding-left:var(--space-5);font-size:13.5px;">
                            @foreach ($log->changes as $change)
                                <li><strong>{{ $change['label'] }}:</strong> <span style="color:var(--color-neutral-500);">{{ $change['from'] }}</span> → {{ $change['to'] }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-head"><span class="h2">ประวัติเคสโดยละเอียด</span></div>
        <div class="card-body">
            <div class="timeline">
                <div class="timeline-item">
                    <div class="timeline-dot"></div>
                    <div class="timeline-date">{{ \App\Support\ThaiDate::date($referral->created_at) }} · {{ $referral->created_at->format('H:i') }} น.</div>
                    <div class="timeline-title">ส่งข้อมูลเยี่ยมบ้านจาก{{ $referral->source_detail ?: 'แหล่งข้อมูล' }}</div>
                    <div class="timeline-desc">
                        สร้างใบส่งต่อโดย{{ $referral->creator->name }}
                        @if ($referral->attachments->isNotEmpty()) พร้อมเอกสารแนบ {{ $referral->attachments->count() }} รายการ @endif
                    </div>
                </div>
                @if ($referral->ai_summary_generated_at)
                    <div class="timeline-item">
                        <div class="timeline-dot"></div>
                        <div class="timeline-date">{{ \App\Support\ThaiDate::date($referral->ai_summary_generated_at) }} · {{ $referral->ai_summary_generated_at->format('H:i') }} น.</div>
                        <div class="timeline-title">AI ประมวลผลสรุปข้อมูลและประเภทเคสเบื้องต้น</div>
                        <div class="timeline-desc">
                            @if ($referral->ai_summary['parse_error'] ?? false)
                                AI ไม่สามารถแปลผลลัพธ์เป็นข้อมูลที่ใช้ได้ — รอพยาบาลกรอกข้อมูลด้วยตนเองหรือขอสรุปใหม่
                            @else
                                ระบบจัดทำร่างแผนติดตามแล้ว — รอพยาบาลตรวจสอบ
                            @endif
                        </div>
                    </div>
                @endif
                @if ($referral->isConfirmed())
                    <div class="timeline-item">
                        <div class="timeline-dot"></div>
                        <div class="timeline-date">{{ \App\Support\ThaiDate::date($referral->confirmed_at) }} · {{ $referral->confirmed_at->format('H:i') }} น.</div>
                        <div class="timeline-title">ยืนยันแผนดูแลโดย {{ $referral->confirmer->name }}</div>
                        <div class="timeline-desc">สร้างกำหนดการติดตามครั้งแรกให้อัตโนมัติ</div>
                    </div>
                @else
                    <div class="timeline-item">
                        <div class="timeline-dot future"></div>
                        <div class="timeline-date">ยังไม่เกิดขึ้น</div>
                        <div class="timeline-title future">ยืนยันแผนดูแล <span class="timeline-tag-future">รอดำเนินการ</span></div>
                        <div class="timeline-desc">จะบันทึกเมื่อพยาบาลวิเคราะห์แผนการพยาบาลจากร่าง AI ด้านล่าง</div>
                    </div>
                @endif
                @if ($firstPlan?->record)
                    <div class="timeline-item">
                        <div class="timeline-dot"></div>
                        <div class="timeline-date">{{ \App\Support\ThaiDate::date($firstPlan->record->visited_at) }} · {{ $firstPlan->record->visited_at->format('H:i') }} น.</div>
                        <div class="timeline-title">{{ $firstPlan->method === 'home_visit' ? 'เยี่ยมบ้าน' : 'โทรติดตาม' }}ครั้งที่ 1</div>
                        <div class="timeline-desc">บันทึกผลติดตามแล้ว</div>
                    </div>
                @else
                    <div class="timeline-item">
                        <div class="timeline-dot future"></div>
                        <div class="timeline-date">ยังไม่เกิดขึ้น</div>
                        <div class="timeline-title future">เยี่ยมบ้านครั้งที่ 1 <span class="timeline-tag-future">รอดำเนินการ</span></div>
                        <div class="timeline-desc">จะเกิดขึ้นตามกำหนดการติดตามหลังยืนยันแผนดูแล</div>
                    </div>
                @endif
            </div>
        </div>
    </div>
    </div>

    <script>
        (function () {
            var tabs = document.querySelectorAll('#rsTabs .rs-tab');
            function show(name) {
                tabs.forEach(function (t) { t.classList.toggle('on', t.dataset.t === name); });
                ['overview', 'results', 'schedule', 'history'].forEach(function (n) {
                    var p = document.getElementById('rs-' + n);
                    p.style.display = n === name ? 'flex' : 'none';
                });
                try { history.replaceState(null, '', '#' + name); } catch (e) {}
            }
            tabs.forEach(function (t) { t.addEventListener('click', function () { show(t.dataset.t); }); });
            var h = (location.hash || '').replace('#', '');
            if (['results', 'schedule', 'history'].indexOf(h) !== -1) { show(h); }
        })();
    </script>
</x-app-layout>
