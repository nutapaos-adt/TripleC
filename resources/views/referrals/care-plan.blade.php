<x-app-layout>
    <x-slot name="header">วิเคราะห์แผนการพยาบาล — {{ $referral->patient->name }} (HN {{ $referral->patient->hn }})</x-slot>

    <div class="page-head">
        <h1 class="h1">วิเคราะห์แผนการพยาบาล</h1>
        <p class="sub">{{ $referral->patient->name }} (HN {{ $referral->patient->hn }})</p>
    </div>

    @if ($errors->any())
        <div class="banner" style="background:var(--color-risk-tint);border-color:var(--color-risk);">
            <div class="banner-text">
                <ul style="margin:0;padding-left:18px;color:var(--color-risk);">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    {{-- ผู้ป่วยคนเดียวกันมีใบส่งต่อเดิมที่ยังไม่ปิด (เช่น Admit ใหม่ก่อนได้เยี่ยมครั้งแรก) — พยาบาลเลือกเองว่ารวมหรือแยก ระบบไม่เดาให้ --}}
    {{-- กันหน้า error ถ้า controller บนเซิร์ฟเวอร์ยังเป็นรุ่นเก่า (ยังไม่ส่งตัวแปรนี้มา) --}}
    @php $openSiblings = $openSiblings ?? collect(); @endphp
    @if (! $referral->isConfirmed() && $openSiblings->isNotEmpty())
        <div class="card" style="border-color:var(--color-warning);">
            <div class="card-head">
                <div>
                    <div class="h2">ผู้ป่วยรายนี้มีใบส่งต่อเดิมที่ยังไม่ปิด</div>
                    <div class="sub">ผู้ป่วยอาจ Admit ใหม่ก่อนได้เยี่ยมครั้งแรก — เทียบใบเดิมกับใบนี้ แล้วเลือกว่าจะรวมหรือแยก (ผู้ป่วยบางคนกลับมาด้วยเรื่องเดิม บางคนด้วยเรื่องใหม่)</div>
                </div>
            </div>
            <div class="card-body" style="display:flex;flex-direction:column;gap:var(--space-4);">
                @foreach ($openSiblings as $sibling)
                    @php $visited = $sibling->hasRecordedVisit(); @endphp
                    <div class="field-value" style="padding:var(--space-4);">
                        <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-bottom:var(--space-2);">
                            <strong>ใบเดิม ส่งเมื่อ {{ \App\Support\ThaiDate::date($sibling->created_at) }}</strong>
                            @if ($sibling->ward)<span class="chip chip-neutral">{{ $sibling->ward->name }}</span>@endif
                            <span class="chip {{ $sibling->statusChipClass() }}">{{ $sibling->statusLabel() }}</span>
                            <span class="chip {{ $visited ? 'chip-done' : 'chip-warning' }}">{{ $visited ? 'เยี่ยมแล้ว' : 'ยังไม่ได้เยี่ยมครั้งแรก' }}</span>
                            <a href="{{ route('referrals.show', $sibling) }}" target="_blank" rel="noopener" class="caption">เปิดดูใบเดิม ↗</a>
                        </div>
                        <div class="caption" style="margin-bottom:var(--space-3);">
                            วินิจฉัยใบเดิม: <strong>{{ $sibling->diagnosis ?: '—' }}</strong>
                            @if ($sibling->admit_date) · Admit {{ \App\Support\ThaiDate::date($sibling->admit_date) }}@endif
                            · วินิจฉัยใบนี้: <strong>{{ $referral->diagnosis ?: '—' }}</strong>
                            @if ($referral->admit_date) · Admit {{ \App\Support\ThaiDate::date($referral->admit_date) }}@endif
                        </div>
                        @php $pendingPlan = $sibling->followUpPlans->where('status', 'scheduled')->sortBy('due_date')->first(); @endphp
                        @if ($pendingPlan)
                            <div class="banner" style="margin:0 0 var(--space-3);background:var(--color-warning-tint);border-color:var(--color-warning);">
                                <div class="banner-text"><p style="margin:0;color:var(--color-warning);font-weight:700;">มีนัดติดตามค้างอยู่ ใช้การติดตามจากนัดเดิม</p>
                                    <p class="caption" style="margin:2px 0 0;">ใบเดิมมีนัด{{ $pendingPlan->method === 'home_visit' ? 'เยี่ยมบ้าน' : 'โทรติดตาม' }}ครั้งที่ {{ $pendingPlan->plan_number }} วันที่ {{ \App\Support\ThaiDate::date($pendingPlan->due_date) }} — ถ้าเป็นเรื่องเดิม ไม่ต้องสร้างนัดซ้ำจากใบนี้ <a href="{{ route('referrals.show', $sibling) }}" target="_blank" rel="noopener">เปิดดูใบเดิม ↗</a></p></div>
                            </div>
                        @endif
                        @if ($visited)
                            <p class="caption" style="margin:0;">ใบเดิมเคยเยี่ยมไปแล้ว จึงไม่รวมให้ — ถือเป็นอีกเคสหนึ่งของผู้ป่วยรายนี้ ดำเนินการต่อตามปกติ</p>
                        @else
                            @php $choice = old('merge.'.$sibling->id); @endphp
                            <div class="radio-cards">
                                <label class="radio-card @if($choice === 'merge') selected @endif" data-value="merge">
                                    <input type="radio" name="merge[{{ $sibling->id }}]" value="merge" form="carePlanForm" @checked($choice === 'merge')>
                                    <div class="rc-title">ปิดใบเดิม ใช้ใบนี้แทน</div>
                                    <div class="rc-desc">ใบเดิมจะถูกปิดและยกเลิกนัดที่ค้าง ไม่นับซ้ำในรายงาน (ยังเก็บไว้ในประวัติ) — ใช้เมื่อเป็นการ Admit ใหม่ที่ข้อมูลล่าสุดอยู่ในใบนี้</div>
                                </label>
                                <label class="radio-card @if($choice === 'keep') selected @endif" data-value="keep">
                                    <input type="radio" name="merge[{{ $sibling->id }}]" value="keep" form="carePlanForm" @checked($choice === 'keep')>
                                    <div class="rc-title">แยกเป็นคนละเคส</div>
                                    <div class="rc-desc">เก็บทั้งสองใบไว้ตามเดิม — ใช้เมื่อเป็นคนละเรื่องกัน และต้องติดตามทั้งสองเรื่อง</div>
                                </label>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- ผู้ป่วยเคยจำหน่ายไม่เกิน 28 วันก่อน Admit ครั้งนี้ → ถามว่าเป็น Re-admit หรือไม่ (ตัวชี้วัดเข้ารักษาซ้ำใน 28 วัน) --}}
    @php $readmitCandidate = $readmitCandidate ?? null; @endphp
    @if (! $referral->isConfirmed() && $readmitCandidate)
        @php
            $readmitBase = ($referral->admit_date ?? $referral->encounter_date ?? $referral->created_at)->copy()->startOfDay();
            $readmitGap = (int) $readmitCandidate->discharge_date->copy()->startOfDay()->diffInDays($readmitBase);
            $readmitChoice = old('readmit');
        @endphp
        <div class="card" style="border-color:var(--color-warning);">
            <div class="card-head">
                <div>
                    <div class="h2">ผู้ป่วยรายนี้เคยจำหน่ายไม่เกิน 28 วันก่อน</div>
                    <div class="sub">ใบส่งต่อเดิมจำหน่ายเมื่อ {{ \App\Support\ThaiDate::date($readmitCandidate->discharge_date) }} (ห่างกัน {{ $readmitGap }} วัน) — <a href="{{ route('referrals.show', $readmitCandidate) }}" target="_blank">ดูใบเดิม</a></div>
                </div>
            </div>
            <div class="card-body">
                <p style="margin:0 0 var(--space-3);"><strong>เป็นการกลับเข้ารับการรักษาซ้ำ (Re-admit) ภายใน 28 วันหรือไม่</strong> <span class="req">*</span></p>
                @error('readmit')<p class="error-text" style="display:block;">{{ $message }}</p>@enderror
                <div class="radio-cards">
                    <label class="radio-card @if($readmitChoice === 'yes') selected @endif" data-value="yes">
                        <input type="radio" name="readmit" value="yes" form="carePlanForm" @checked($readmitChoice === 'yes')>
                        <div class="rc-title">ใช่ — Re-admit</div>
                        <div class="rc-desc">ผู้ป่วยกลับเข้ารับการรักษาซ้ำหลังจำหน่ายครั้งก่อน</div>
                    </label>
                    <label class="radio-card @if($readmitChoice === 'no') selected @endif" data-value="no">
                        <input type="radio" name="readmit" value="no" form="carePlanForm" @checked($readmitChoice === 'no')>
                        <div class="rc-title">ไม่ใช่</div>
                        <div class="rc-desc">เป็นการรักษาใหม่ที่ไม่เกี่ยวกับครั้งก่อน</div>
                    </label>
                </div>
            </div>
        </div>
        <script>
            document.querySelectorAll('input[name="readmit"]').forEach(function (r) {
                r.addEventListener('change', function () {
                    document.querySelectorAll('input[name="readmit"]').forEach(function (x) { x.closest('.radio-card').classList.toggle('selected', x.checked); });
                });
            });
        </script>
    @endif

    @php
        $summary = $referral->confirmed_summary ?? $referral->ai_summary ?? [];
        $riskSignals = $summary['risk_signals'] ?? [];
        $suggestedCaseTypeId = $referral->case_type_id
            ?? optional($caseTypes->firstWhere('slug', $summary['suggested_case_type_slug'] ?? null))->id;
        $isConfirmed = $referral->isConfirmed();
        $suggestedCaseType = $caseTypes->firstWhere('id', (int) old('case_type_id', $suggestedCaseTypeId));
    @endphp

    @if (in_array($referral->visit_consent, [\App\Models\Referral::VISIT_CONSENT_PHONE_ONLY, \App\Models\Referral::VISIT_CONSENT_DECLINED], true) && ! $isConfirmed)
        @php $consentTone = $referral->visit_consent === 'declined' ? 'risk' : 'warning'; @endphp
        <div class="banner" style="background:var(--color-{{ $consentTone }}-tint);border-color:var(--color-{{ $consentTone }});">
            <div class="banner-text">
                <p style="color:var(--color-{{ $consentTone }});"><strong>{{ $referral->visitConsentLabel() }}</strong> —
                    @if ($referral->visit_consent === 'declined')
                        ผู้ป่วย/ญาติแจ้งว่าไม่ยินยอมให้เยี่ยม กรุณาตรวจสอบก่อนยืนยันแผนติดตาม
                    @else
                        ผู้ป่วย/ญาติยินยอมเฉพาะการติดตามทางโทรศัพท์ ไม่ควรนัดเยี่ยมบ้าน
                    @endif
                </p>
            </div>
        </div>
    @endif

    @if (($referral->ai_summary['parse_error'] ?? false) && ! $isConfirmed)
        <div class="banner" style="background:var(--color-warning-tint);border-color:var(--color-warning);">
            <div class="banner-text">
                <p style="color:var(--color-warning);">AI ไม่สามารถแปลผลลัพธ์เป็นข้อมูลที่ใช้ได้ในครั้งนี้ กรุณากรอกข้อมูลด้านล่างด้วยตนเอง หรือลองขอให้ AI สรุปใหม่อีกครั้ง</p>
            </div>
        </div>
    @endif

    @include('referrals._case-brief')

    @if ($isConfirmed)
        <div class="confirmed-box">
            <div class="box-label">
                <span class="dot"></span>
                ยืนยันแล้วโดย {{ $referral->confirmer->name }} เมื่อ {{ \App\Support\ThaiDate::dateTime($referral->confirmed_at) }}
            </div>

            <div class="field-grid">
                <div class="field">
                    <label>ประเภทเคส</label>
                    <div class="field-value">{{ $referral->caseType?->name ?? '—' }}</div>
                </div>
                <div class="field">
                    <label>การจำแนกกลุ่มความรุนแรง</label>
                    <div class="field-value">
                        @if ($referral->severityLabel())
                            <span class="chip {{ $referral->severityChipClass() }}">{{ $referral->severityLabel() }}</span>
                        @else
                            —
                        @endif
                    </div>
                </div>
                <div class="field">
                    <label>สรุปสภาพผู้ป่วย</label>
                    <div class="field-value">{{ $summary['patient_type'] ?? '—' }}</div>
                </div>
                <div class="field full">
                    <label>ปัญหาหลัก</label>
                    <div class="field-value multiline">{{ $summary['main_problem'] ?? '—' }}</div>
                </div>
                <div class="field full">
                    <label>ประเด็นที่ต้องติดตาม</label>
                    <div class="field-value">
                        @if (count($riskSignals))
                            <ul>
                                @foreach ($riskSignals as $signal)
                                    <li>{{ $signal }}</li>
                                @endforeach
                            </ul>
                        @else
                            —
                        @endif
                    </div>
                </div>
                <div class="field">
                    <label>PPS Score ปัจจุบัน</label>
                    <div class="field-value">{{ $referral->initial_pps_score ?? '—' }}</div>
                </div>
                <div class="field">
                    <label>เขตพื้นที่</label>
                    <div class="field-value">{{ $referral->zone === 'in_area' ? 'ในเขต' : 'นอกเขต' }}</div>
                </div>
                <div class="field">
                    <label>Clinical tracer</label>
                    <div class="field-value">{{ ! empty($referral->clinical_tracers) ? implode(', ', $referral->clinical_tracers) : 'ไม่เข้าเงื่อนไข' }}</div>
                </div>
            </div>
        </div>

        @if (in_array(auth()->user()->role, ['home_visit_team', 'admin'], true))
            <details class="card" style="margin-top:var(--space-4);padding:var(--space-4);" @if ($errors->has('patient_type') || $errors->has('main_problem')) open @endif>
                <summary style="cursor:pointer;font-weight:700;color:var(--color-primary-700);">แก้ไขสรุปแผนการดูแล (สรุปสภาพผู้ป่วย / ปัญหาหลัก / ประเด็นที่ต้องติดตาม)</summary>
                <form method="POST" action="{{ route('referrals.care-plan.summary', $referral) }}" style="margin-top:var(--space-4);">
                    @csrf
                    @method('PUT')
                    <div class="field-grid">
                        <div class="field full">
                            <label for="edit_patient_type">สรุปสภาพผู้ป่วย</label>
                            <textarea id="edit_patient_type" name="patient_type" rows="2">{{ old('patient_type', $summary['patient_type'] ?? '') }}</textarea>
                        </div>
                        <div class="field full">
                            <label for="edit_main_problem">ปัญหาหลัก</label>
                            <textarea id="edit_main_problem" name="main_problem" rows="2">{{ old('main_problem', $summary['main_problem'] ?? '') }}</textarea>
                        </div>
                        <div class="field full">
                            <label for="edit_risk_signals">ประเด็นที่ต้องติดตาม <span class="hint" style="display:inline;margin:0;">(บรรทัดละ 1 รายการ — แสดงในหน้าภาพรวมและส่งให้ AI ประกอบการวิเคราะห์)</span></label>
                            <textarea id="edit_risk_signals" name="risk_signals" rows="3">{{ old('risk_signals', implode("\n", $riskSignals)) }}</textarea>
                        </div>
                    </div>
                    <span class="hint">ผู้ยืนยันและเวลายืนยันเดิมไม่เปลี่ยน — ระบบบันทึกประวัติว่าใครแก้อะไร เขตพื้นที่/tracer/ข้อมูลผู้ป่วยอื่นๆ แก้ได้ที่ปุ่ม "แก้ไขข้อมูล" ในหน้าใบส่งต่อ</span>
                    <div class="btn-row" style="margin-top:var(--space-3);">
                        <button type="submit" class="btn btn-primary btn-sm">บันทึกการแก้ไขสรุปแผน</button>
                    </div>
                </form>
            </details>
        @endif

        <div class="btn-row">
            <a href="{{ route('referrals.care-plan.print', $referral) }}" class="btn btn-secondary">🖨 พิมพ์รายงานสรุปแผนการดูแล</a>
            <a href="{{ route('referrals.show', $referral) }}" class="btn btn-secondary">กลับไปหน้าใบส่งต่อ</a>
        </div>
    @else
        <form method="POST" action="{{ route('referrals.care-plan.confirm', $referral) }}" id="carePlanForm">
            @csrf
            <input type="hidden" name="origin_reviewed" value="1">

            {{-- ตรวจข้อมูลต้นทางซ้ำตอนรับเคส: ต้นทางกรอกเขต/tracer ผิดบ่อย — พยาบาลแก้ได้ที่นี่ก่อนยืนยันแผน (เขตมีผลกับวิธีติดตามครั้งแรก) --}}
            @php
                $patientRow = $referral->patient;
                $currentZone = old('zone', $referral->zone);
                $zoneText = ['in_area' => 'ในเขต', 'out_area' => 'นอกเขต'];
                $detected = $zoneDetection['zone'] ?? null;
                $zoneMismatch = $detected !== null && $detected !== $currentZone;
                $selectedTracers = old('clinical_tracers', $referral->clinical_tracers ?? []);
                $missingTracers = collect($tracerSuggestions)->reject(fn ($term, $tracer) => in_array($tracer, $selectedTracers, true));
            @endphp
            <div class="card">
                <div class="card-head">
                    <div>
                        <div class="h2">ตรวจสอบข้อมูลต้นทาง</div>
                        <div class="sub">ข้อมูลจากต้นทางอาจคลาดเคลื่อน — ตรวจเขตพื้นที่และ Clinical tracer ให้ถูกต้องก่อนยืนยัน</div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="field-grid">
                        <div class="field">
                            <label for="care_plan_zone">เขตพื้นที่</label>
                            <select name="zone" id="care_plan_zone" required>
                                <option value="in_area" @selected($currentZone === 'in_area')>ในเขต — เยี่ยมบ้านครั้งแรก</option>
                                <option value="out_area" @selected($currentZone === 'out_area')>นอกเขต — โทรติดตามครั้งแรก</option>
                            </select>
                            <span class="hint">
                                ที่อยู่ที่ต้นทางกรอก:
                                {{ $patientRow->address ?: '—' }}
                                @if ($patientRow->sub_district) ต.{{ $patientRow->sub_district }}@endif
                                @if ($patientRow->district) อ.{{ $patientRow->district }}@endif
                                @if ($patientRow->province) จ.{{ $patientRow->province }}@endif
                            </span>
                            @if ($zoneMismatch)
                                <div class="banner" style="background:var(--color-risk-tint);border-color:var(--color-risk);margin-top:var(--space-2);">
                                    <div class="banner-text"><p style="color:var(--color-risk);"><strong>เขตไม่ตรงกับที่อยู่:</strong> ระบบตรวจพบว่า{{ $zoneText[$detected] }} ({{ $zoneDetection['reason'] }}) แต่ใบส่งต่อระบุ{{ $zoneText[$currentZone] ?? '—' }} — ตรวจที่อยู่แล้วเลือกให้ถูกต้อง</p></div>
                                </div>
                            @elseif ($detected === null)
                                <div class="banner" style="background:var(--color-warning-tint);border-color:var(--color-warning);margin-top:var(--space-2);">
                                    <div class="banner-text"><p style="color:var(--color-warning);"><strong>ระบบตรวจเขตเองไม่ได้:</strong> {{ $zoneDetection['reason'] }} — ตรวจจากที่อยู่ด้านบนแล้วยืนยันเขตด้วยตัวเอง</p></div>
                                </div>
                            @else
                                <span class="chip chip-success" style="margin-top:6px;">ตรงกับที่ระบบตรวจพบ ({{ $zoneDetection['reason'] }})</span>
                            @endif
                        </div>

                        <div class="field">
                            <label>Clinical tracer (เลือกได้หลายข้อ)</label>
                            <div style="display:flex;flex-direction:column;gap:6px;">
                                @foreach (\App\Services\ClinicalTracerSuggester::TRACERS as $tracer)
                                    <label style="display:flex;align-items:center;gap:8px;font-weight:600;">
                                        <input type="checkbox" name="clinical_tracers[]" value="{{ $tracer }}" @checked(in_array($tracer, $selectedTracers, true))>
                                        {{ $tracer }}
                                        @if (isset($tracerSuggestions[$tracer]) && ! in_array($tracer, $selectedTracers, true))
                                            <span class="chip chip-warning">พบคำว่า "{{ $tracerSuggestions[$tracer] }}" ในการวินิจฉัย/ข้อความ</span>
                                        @endif
                                    </label>
                                @endforeach
                                <span class="hint">ไม่ติ๊กข้อใด = ไม่เข้าเงื่อนไข tracer</span>
                            </div>
                            @if ($missingTracers->isNotEmpty())
                                <div class="banner" style="background:var(--color-warning-tint);border-color:var(--color-warning);margin-top:var(--space-2);">
                                    <div class="banner-text"><p style="color:var(--color-warning);"><strong>ตรวจสอบ tracer:</strong> การวินิจฉัย "{{ $referral->diagnosis ?: '—' }}" มีคำที่เกี่ยวกับ {{ $missingTracers->keys()->implode(', ') }} แต่ต้นทางยังไม่ได้ติ๊ก — ตรวจแล้วติ๊กให้ตรงกับผู้ป่วยจริง (ระบบไม่ติ๊กให้เอง)</p></div>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <div class="ai-box">
                <div class="box-label">
                    <span class="dot"></span>
                    ร่างจาก AI — ยังไม่ยืนยัน
                </div>

                <div class="field-grid">
                    <div class="field">
                        <label for="care_plan_case_type">ประเภทเคส</label>
                        <select name="case_type_id" id="care_plan_case_type">
                            <option value="">— เลือก —</option>
                            @foreach ($caseTypes as $caseType)
                                <option value="{{ $caseType->id }}" data-slug="{{ $caseType->slug }}" @selected((string) old('case_type_id', $suggestedCaseTypeId) === (string) $caseType->id)>
                                    {{ $caseType->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label>การจำแนกกลุ่มความรุนแรง</label>
                        <select name="severity_group" id="care_plan_severity" required>
                            <option value="">— เลือกกลุ่ม —</option>
                            @foreach (\App\Models\Referral::SEVERITY_LABELS as $value => $label)
                                <option value="{{ $value }}" @selected(old('severity_group', $referral->severity_group) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <span class="hint" id="care_plan_severity_hint" style="color:var(--color-warning);font-weight:700;" hidden></span>
                    </div>
                    <div class="field full">
                        <label>สรุปสภาพผู้ป่วย</label>
                        <textarea name="patient_type" rows="2">{{ old('patient_type', $summary['patient_type'] ?? '') }}</textarea>
                    </div>
                    <div class="field full">
                        <label>ปัญหาหลัก</label>
                        <textarea name="main_problem" rows="2">{{ old('main_problem', $summary['main_problem'] ?? '') }}</textarea>
                    </div>
                    <div class="field full">
                        <label>ประเด็นที่ต้องติดตาม <span class="hint" style="display:inline;margin:0;">(บรรทัดละ 1 รายการ)</span></label>
                        <textarea name="risk_signals" rows="3">{{ old('risk_signals', implode("\n", $riskSignals)) }}</textarea>
                    </div>
                    <div class="field" id="care_plan_pps_field" @if($suggestedCaseType?->slug !== 'palliative-care') hidden @endif>
                        <label>PPS Score เริ่มต้น</label>
                        <div class="pps-row">
                            <input type="number" name="initial_pps_score" min="0" max="100" step="10"
                                   value="{{ old('initial_pps_score', $referral->initial_pps_score) }}" style="width:100px;">
                        </div>
                        <span class="hint">ประเมินโดยพยาบาลหอผู้ป่วยตอนส่งต่อข้อมูล — ตรวจสอบและแก้ไขได้ก่อนยืนยัน ใช้กำหนดความถี่การเยี่ยมครั้งแรกโดยอัตโนมัติ</span>
                    </div>
                </div>

                <p class="box-footnote">แก้ไขข้อความด้านบนได้ก่อนยืนยัน — พยาบาลต้องตรวจสอบและยืนยันทุกครั้งก่อนเริ่มแผนติดตาม</p>
            </div>

            @php
                $remainingBefore = in_array(auth()->user()->role, ['home_visit_team', 'admin'], true)
                    ? \App\Models\Referral::whereNull('confirmed_at')->where('id', '!=', $referral->id)->count()
                    : 0;
            @endphp
            <div class="btn-row">
                <button type="submit" class="btn btn-primary">ยืนยันแผนติดตาม</button>
                @if ($remainingBefore > 0)
                    <button type="submit" name="go_next" value="1" class="btn btn-secondary">ยืนยันและไปเคสถัดไป (เหลือ {{ $remainingBefore }})</button>
                @endif
                <a href="{{ route('referrals.show', $referral) }}" class="btn btn-secondary">กลับไปหน้าใบส่งต่อ</a>
            </div>
        </form>

        <form method="POST" action="{{ route('referrals.ai-summary', $referral) }}" style="margin-top:var(--space-4);">
            @csrf
            <button type="submit" class="btn btn-secondary btn-sm">↻ ขอให้ AI สรุปใหม่</button>
        </form>

        <script>
            (function () {
                const select = document.getElementById('care_plan_case_type');
                const ppsField = document.getElementById('care_plan_pps_field');
                const severity = document.getElementById('care_plan_severity');
                const hint = document.getElementById('care_plan_severity_hint');
                const originalSeverity = @json(old('severity_group', $referral->severity_group));
                const hasOld = @json(old('severity_group') !== null); // กลับมาจากหน้าที่ตรวจไม่ผ่าน = พยาบาลเลือกเองแล้ว ไม่ทับซ้ำ
                let autoSet = false;
                function toggle(initial) {
                    const opt = select.options[select.selectedIndex];
                    const isPalliative = !! opt && opt.dataset.slug === 'palliative-care';
                    ppsField.hidden = ! isPalliative;
                    // ประเภทเคส Palliative Care → เสนอกลุ่ม 4 ให้ (พยาบาลเปลี่ยนได้) เพื่อให้จัดกลุ่มสม่ำเสมอและนับในรายงานแบบประคับประคองถูกต้อง
                    if (isPalliative && severity.value !== 'palliative' && ! (initial === true && hasOld)) {
                        const before = severity.options[severity.selectedIndex];
                        severity.value = 'palliative';
                        autoSet = true;
                        hint.textContent = 'ระบบเลือก "กลุ่ม 4 Palliative Care" ให้ตามประเภทเคส' + (before && before.value ? ' (ต้นทางเลือกไว้: ' + before.textContent.trim().split(' (')[0] + ')' : '') + ' — เปลี่ยนได้ถ้าไม่เหมาะ';
                        hint.hidden = false;
                    } else if (! isPalliative && autoSet) {
                        severity.value = originalSeverity || '';
                        autoSet = false;
                        hint.hidden = true;
                    }
                }
                select.addEventListener('change', toggle);
                severity.addEventListener('change', function () { autoSet = false; hint.hidden = true; });
                toggle(true);
            })();
        </script>
    @endif
</x-app-layout>
