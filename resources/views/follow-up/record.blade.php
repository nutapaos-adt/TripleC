<x-app-layout>
    <x-slot name="header">{{ isset($record) ? 'แก้ไขผลติดตาม' : 'บันทึกผลติดตาม' }} — {{ $plan->referral->patient->name }}</x-slot>

    @php
        $referral = $plan->referral;
        $editing = isset($record);
        $totalPlans = $referral->caseType?->activeVisitRule()?->fixed_visit_count;
        $hadTkaUka = $referral->isTkaUkaCase();
        $isPalliative = $referral->caseType?->slug === 'palliative-care';
        $isRedSeverity = $referral->severity_group === \App\Models\Referral::SEVERITY_RED;
        $palForm = $referral->isPalliative();
        $ppForm = $referral->isPostpartum();
        // ADL บาร์เธล 10 ข้อ: กลุ่ม 3 บ้านสีแดง และเคส Palliative (ใช้แบบเดียวกัน)
        $adlApplies = $isRedSeverity || $palForm;
    @endphp

    <div class="page-head">
        <h1 class="h1">{{ $editing ? 'แก้ไขผลติดตาม' : 'บันทึกผลติดตาม' }}</h1>
        <p class="sub">{{ $editing ? 'เติมหรือแก้ข้อมูลที่ผู้บันทึกส่งมาไม่ครบ — แก้ในช่องนั้นได้เลย ระบบเก็บเพียงว่าแก้ครั้งที่เท่าไร เมื่อไร โดยใคร' : 'กรอกผลการเยี่ยมบ้าน/โทรติดตามครั้งนี้ให้ครบก่อนส่งให้ระบบวิเคราะห์ความเสี่ยง' }}</p>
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

    <section class="card" style="padding:var(--space-4) var(--space-5);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:var(--space-3);">
        <div>
            <div class="patient-name">{{ $referral->patient->name }}</div>
            <div class="caption">
                HN {{ $referral->patient->hn }} · {{ $referral->caseType?->name }} ·
                ครั้งที่ {{ $plan->plan_number }}{{ $totalPlans ? ' จาก '.$totalPlans.' ครั้งตามแผน' : '' }}
            </div>
        </div>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
            <span class="chip chip-inzone">{{ $plan->method === 'home_visit' ? 'เยี่ยมบ้าน' : 'โทรติดตาม' }}</span>
            <span class="chip {{ $referral->zone === 'in_area' ? 'chip-inzone' : 'chip-outzone' }}">{{ $referral->zone === 'in_area' ? 'ในเขต' : 'นอกเขต' }}</span>
            @if ($referral->severityLabel())
                <span class="chip {{ $referral->severityChipClass() }}">{{ $referral->severityLabel() }}</span>
            @endif
            <span class="chip {{ $plan->isOverdue() ? 'chip-overdue' : 'chip-today' }}">กำหนด {{ \App\Support\ThaiDate::date($plan->due_date) }}</span>
        </div>
    </section>

    {{-- ข้อมูลเคสให้ผู้บันทึกเห็นก่อนกรอก: วินิจฉัย ประเด็นที่หอฝากติดตาม และผลครั้งก่อน --}}
    @include('follow-up._case-background', ['plan' => $plan, 'bgForRecord' => true])

    <div class="card">
        <div class="card-body" style="padding-top:var(--space-5);">
            <form method="POST" action="{{ $editing ? route('follow-up-plans.record.update', $plan) : route('follow-up-plans.record.store', $plan) }}" enctype="multipart/form-data" id="followupForm">
                @csrf
                @if ($editing) @method('PUT') @endif

                @if ($editing)
                    <div class="banner" style="margin-bottom:var(--space-4);">
                        <div class="banner-text">
                            @if ($record->isConfirmed())
                                พยาบาลยืนยันการตัดสินใจของครั้งนี้ไปแล้ว — การแก้ไขจะไม่เปลี่ยนการตัดสินใจและนัดที่สร้างไว้แล้วโดยอัตโนมัติ (ต้องระบุเหตุผลการแก้ไข)
                            @else
                                เมื่อบันทึกการแก้ไข ผลวิเคราะห์ของ AI เดิมจะถูกล้างและวิเคราะห์ใหม่จากข้อมูลที่แก้ — พยาบาลต้องตรวจและยืนยันอีกครั้งเสมอ
                            @endif
                        </div>
                    </div>
                @endif

                <div class="field">
                    <label>วิธีการติดตามครั้งนี้</label>
                    <div class="method-toggle">
                        <div class="method-option">
                            <input type="radio" name="method" id="methodVisit" value="home_visit" @checked(old('method', $plan->method) === 'home_visit')>
                            <label class="opt-label" for="methodVisit">ลงพื้นที่เยี่ยม</label>
                        </div>
                        <div class="method-option">
                            <input type="radio" name="method" id="methodCall" value="phone_call" @checked(old('method', $plan->method) === 'phone_call')>
                            <label class="opt-label" for="methodCall">โทรติดตาม</label>
                        </div>
                    </div>
                    <span class="hint">เลือกให้ตรงกับวิธีที่ทำจริงในครั้งนี้ — อาจต่างจากที่วางแผนไว้ได้ (เช่น วางแผนลงพื้นที่แต่ติดสถานการณ์ ต้องเปลี่ยนเป็นโทรแทน)</span>
                </div>

                <div class="field">
                    <label for="visited_at">วันเวลาที่เยี่ยม/โทร</label>
                    <x-thai-date name="visited_at" id="visited_at" :value="old('visited_at', now())" :time="true" :required="true" :years-back="1" :years-forward="0" />
                    <span class="hint">ระบบจะบันทึกเวลานี้เป็นเวลาที่ทำการติดตามจริง — แก้ไขได้หากบันทึกย้อนหลัง</span>
                </div>

                @if (\App\Models\FollowUpRecord::addressUpdateSupported())
                    @php
                        $patientRow = $referral->patient;
                        $addrChecked = (bool) old('addr_changed');
                    @endphp
                    <div class="field" id="addrBox" style="border:1px solid var(--color-neutral-200);border-radius:var(--radius-md);padding:var(--space-4);background:var(--color-primary-50);">
                        <label class="checkbox-inline" style="display:flex;gap:8px;align-items:center;font-weight:700;cursor:pointer;">
                            <input type="checkbox" name="addr_changed" id="addr_changed" value="1" @checked($addrChecked)>
                            ที่อยู่จริงไม่ตรงกับที่ส่งมา
                        </label>
                        <span class="hint">ที่อยู่ที่ส่งมา: <strong>{{ $patientRow->sentAddressText() ?: '—' }}</strong>
                            @if ($patientRow->hasActualAddress())
                                <br>ที่อยู่จริงที่เคยบันทึก: <strong>{{ $patientRow->actualAddressText() }}</strong>
                            @endif
                            <br>ติ๊กเมื่อทราบจากการลงพื้นที่/โทรว่าที่อยู่จริงต่างจากนี้ — ระบบเก็บ "ที่อยู่ที่ส่งมา" ไว้เหมือนเดิม และเก็บที่อยู่จริงแยกต่างหาก</span>
                        <div id="addrFields" @if (! $addrChecked) hidden @endif style="margin-top:var(--space-3);">
                            @php $prefill = fn ($key, $fallback) => old($key, $patientRow->hasActualAddress() ? $patientRow->{'actual_'.$fallback} : $patientRow->{$fallback}); @endphp
                            <div class="field">
                                <label for="addr_address">ที่อยู่จริง (บ้านเลขที่ หมู่ ถนน)</label>
                                <input type="text" id="addr_address" name="addr_address" value="{{ $prefill('addr_address', 'address') }}">
                            </div>
                            <div class="grid-row cols-3">
                                <div class="mini-field"><label for="addr_sub_district">ตำบล/แขวง</label><input type="text" id="addr_sub_district" name="addr_sub_district" value="{{ $prefill('addr_sub_district', 'sub_district') }}"></div>
                                <div class="mini-field"><label for="addr_district">อำเภอ/เขต</label><input type="text" id="addr_district" name="addr_district" value="{{ $prefill('addr_district', 'district') }}"></div>
                                <div class="mini-field"><label for="addr_province">จังหวัด</label><input type="text" id="addr_province" name="addr_province" value="{{ $prefill('addr_province', 'province') }}"></div>
                            </div>
                            <div class="field">
                                <label for="addr_note">ทราบที่อยู่จริงจากใคร/วิธีไหน <span class="req">*</span></label>
                                <input type="text" id="addr_note" name="addr_note" value="{{ old('addr_note') }}" placeholder="เช่น ญาติแจ้งทางโทรศัพท์ / ไปถึงบ้านตามที่อยู่เดิมแล้วไม่พบ">
                            </div>
                            <div id="addrZone" class="banner" hidden style="margin:0;background:var(--color-warning-tint);border-color:var(--color-warning);">
                                <div class="banner-text"><p id="addrZoneText" style="margin:0;color:var(--color-warning);font-size:13px;"></p></div>
                            </div>
                        </div>
                    </div>
                    <script>
                        (function () {
                            var box = document.getElementById('addr_changed'), fields = document.getElementById('addrFields');
                            var zoneBox = document.getElementById('addrZone'), zoneText = document.getElementById('addrZoneText'), timer = null;
                            var currentZone = @json($referral->zone);
                            function lookup() {
                                var q = ['address', 'sub_district', 'district', 'province'].map(function (k) { return k + '=' + encodeURIComponent(document.getElementById('addr_' + k).value); }).join('&');
                                fetch(@json(route('referrals.zone-lookup')) + '?' + q, { headers: { 'Accept': 'application/json' } })
                                    .then(function (r) { return r.ok ? r.json() : null; })
                                    .then(function (d) {
                                        if (! d || ! d.zone || d.zone === currentZone) { zoneBox.hidden = true; return; }
                                        zoneText.textContent = 'ที่อยู่จริงนี้อยู่' + (d.zone === 'in_area' ? 'ในเขต' : 'นอกเขต') + ' (เดิม' + (currentZone === 'in_area' ? 'ในเขต' : 'นอกเขต') + ') — บันทึกผลได้ตามปกติ ระบบยังไม่เปลี่ยนเขต/นัดเอง พยาบาลจะเห็นข้อเสนอเปลี่ยนเขตที่หน้าผลติดตามและเป็นผู้ยืนยัน';
                                        zoneBox.hidden = false;
                                    })
                                    .catch(function () { zoneBox.hidden = true; });
                            }
                            function schedule() { clearTimeout(timer); timer = setTimeout(lookup, 500); }
                            box.addEventListener('change', function () { fields.hidden = ! box.checked; if (box.checked) { lookup(); } else { zoneBox.hidden = true; } });
                            ['address', 'sub_district', 'district', 'province'].forEach(function (k) { document.getElementById('addr_' + k).addEventListener('input', schedule); });
                            if (box.checked) { lookup(); }
                        })();
                    </script>
                @endif

                <div class="field" id="examAppearanceField">
                    <span class="hint-note">แสดงเฉพาะกรณีลงพื้นที่เยี่ยม — ประเมินทางกายภาพไม่ได้ทางโทรศัพท์</span>
                    <label for="general_appearance">ลักษณะทั่วไป (General Appearance)</label>
                    <input type="text" id="general_appearance" name="general_appearance" value="{{ old('general_appearance') }}"
                           placeholder="เช่น รู้สึกตัวดี ไม่ซีด ไม่เหลือง หายใจสม่ำเสมอ นอนบนเตียงตลอดเวลา">
                </div>

                <div class="field" id="examVsField">
                    <span class="hint-note">แสดงเฉพาะกรณีลงพื้นที่เยี่ยม — ประเมินทางกายภาพไม่ได้ทางโทรศัพท์</span>
                    <label>สัญญาณชีพ (Vital Signs)</label>
                    <div class="grid-row cols-5">
                        <div class="mini-field">
                            <label for="vs_bp">BP</label>
                            <input type="text" id="vs_bp" name="vs_bp" value="{{ old('vs_bp') }}" placeholder="120/80">
                            <span class="unit">mmHg</span>
                        </div>
                        <div class="mini-field">
                            <label for="vs_pr">PR</label>
                            <input type="number" id="vs_pr" name="vs_pr" value="{{ old('vs_pr') }}" placeholder="80">
                            <span class="unit">ครั้ง/นาที</span>
                        </div>
                        <div class="mini-field">
                            <label for="vs_rr">RR</label>
                            <input type="number" id="vs_rr" name="vs_rr" value="{{ old('vs_rr') }}" placeholder="18">
                            <span class="unit">ครั้ง/นาที</span>
                        </div>
                        <div class="mini-field">
                            <label for="vs_temp">Temp</label>
                            <input type="number" step="0.1" id="vs_temp" name="vs_temp" value="{{ old('vs_temp') }}" placeholder="36.8">
                            <span class="unit">°C</span>
                        </div>
                        <div class="mini-field">
                            <label for="vs_spo2">SpO2</label>
                            <input type="number" id="vs_spo2" name="vs_spo2" value="{{ old('vs_spo2') }}" placeholder="98">
                            <span class="unit">%</span>
                        </div>
                    </div>
                </div>

                <div class="field" id="examBmiField">
                    <span class="hint-note">แสดงเฉพาะกรณีลงพื้นที่เยี่ยม — ประเมินทางกายภาพไม่ได้ทางโทรศัพท์</span>
                    <label>น้ำหนัก / ส่วนสูง / BMI</label>
                    <div class="grid-row cols-3">
                        <div class="mini-field">
                            <label for="weight_kg">น้ำหนัก</label>
                            <input type="number" step="0.1" id="weight_kg" name="weight_kg" value="{{ old('weight_kg') }}" placeholder="55">
                            <span class="unit">กก.</span>
                        </div>
                        <div class="mini-field">
                            <label for="height_cm">ส่วนสูง</label>
                            <input type="number" step="0.1" id="height_cm" name="height_cm" value="{{ old('height_cm') }}" placeholder="160">
                            <span class="unit">ซม.</span>
                        </div>
                        <div class="mini-field">
                            <label>BMI</label>
                            <div class="bmi-readout" id="bmiValue">—</div>
                            <span class="unit" id="bmiCategory">กรอกน้ำหนัก/ส่วนสูง</span>
                        </div>
                    </div>
                </div>

                @if ($hadTkaUka)
                    <div class="field" id="tkaField">
                        <span class="hint-note">แสดงเฉพาะเคสศัลยกรรมกระดูกที่ได้รับการผ่าตัด TKR/UKA — ติดตามอาการภายใน 14 วันหลังจำหน่าย (แผลผ่าตัดระบุได้ทางโทรศัพท์จากที่ผู้ป่วย/ญาติบอก ส่วนการงอข้อเข่าต้องวัดจริงจึงประเมินทางโทรศัพท์ไม่ได้)</span>
                        <label>การประเมินหลังผ่าตัดเปลี่ยนข้อเข่า (TKR/UKA)</label>
                        <p class="hint" style="margin:0 0 12px;">ผ่าตัด: TKR / UKA</p>

                        <div class="choice-group" id="tkaWoundGroup">
                            <span class="glabel">แผลผ่าตัด</span>
                            <span class="hint" id="tkaWoundPhoneNote" style="display:none;margin:0 0 8px;">โทรเยี่ยม — ระบุจากที่ผู้ป่วย/ญาติบอก (ไม่ได้เห็นแผลเอง)</span>
                            <div class="choice-row">
                                @foreach (['dry' => 'แห้งดี', 'swollen' => 'บวม', 'red' => 'แดง'] as $value => $label)
                                    <label class="choice-opt">
                                        <input type="checkbox" name="tka_wound[]" value="{{ $value }}" @checked(in_array($value, old('tka_wound', [])))> {{ $label }}
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        <div class="choice-group">
                            <span class="glabel">ทำแผลโดย</span>
                            <div class="choice-row">
                                <label class="choice-opt">
                                    <input type="radio" name="tka_wound_care" value="clinic" @checked(old('tka_wound_care') === 'clinic')> ทำแผลสถานพยาบาล
                                    <input type="text" name="tka_wound_care_place" value="{{ old('tka_wound_care_place') }}" class="inline-input-wide" placeholder="ระบุสถานพยาบาล" maxlength="255">
                                </label>
                                <label class="choice-opt"><input type="radio" name="tka_wound_care" value="self" @checked(old('tka_wound_care') === 'self')> ทำแผลเอง</label>
                                <label class="choice-opt">
                                    <input type="radio" name="tka_wound_care" value="closed" @checked(old('tka_wound_care') === 'closed')> ปิดแผลไว้
                                    <input type="number" min="0" name="tka_wound_care_days" value="{{ old('tka_wound_care_days') }}" class="inline-input" placeholder="0"> วัน
                                </label>
                            </div>
                        </div>

                        <div class="grid-row cols-3" style="margin-bottom:14px;">
                            <div class="mini-field">
                                <label for="tka_pain_score">Pain score</label>
                                <input type="number" min="0" max="10" id="tka_pain_score" name="tka_pain_score" value="{{ old('tka_pain_score') }}" placeholder="0">
                                <span class="unit">คะแนน</span>
                            </div>
                            <div class="mini-field">
                                <label for="tka_adl_score">ADL</label>
                                <input type="number" min="0" id="tka_adl_score" name="tka_adl_score" value="{{ old('tka_adl_score') }}" placeholder="0">
                                <span class="unit">คะแนน</span>
                            </div>
                        </div>

                        <div class="choice-group">
                            <span class="glabel">การเดินด้วย Walker</span>
                            <div class="choice-row">
                                <label class="choice-opt"><input type="radio" name="tka_walker" value="with_walker" @checked(old('tka_walker') === 'with_walker')> เดิน By walk</label>
                                <label class="choice-opt"><input type="radio" name="tka_walker" value="without_walker" @checked(old('tka_walker') === 'without_walker')> เดินไม่ใช้ Walker</label>
                                <label class="choice-opt">
                                    <input type="radio" name="tka_walker" value="refuse" @checked(old('tka_walker') === 'refuse')> ไม่ยอมเดิน
                                    <input type="text" name="tka_walker_reason" value="{{ old('tka_walker_reason') }}" class="inline-input-wide" placeholder="ระบุเหตุผล">
                                </label>
                            </div>
                        </div>

                        <div class="choice-group" id="tkaFlexionGroup">
                            <span class="glabel">การงอข้อเข่า 0-90 องศา</span>
                            <span class="phone-note" id="tkaFlexionPhoneNote">โทรเยี่ยม — ต้องวัดองศาจริงจึงประเมินไม่ได้</span>
                            <div class="choice-row">
                                <label class="choice-opt"><input type="radio" name="tka_flexion" value="gt90" @checked(old('tka_flexion') === 'gt90')> &gt;90 องศา</label>
                                <label class="choice-opt"><input type="radio" name="tka_flexion" value="eq90" @checked(old('tka_flexion') === 'eq90')> =90 องศา</label>
                                <label class="choice-opt"><input type="radio" name="tka_flexion" value="lt90" @checked(old('tka_flexion') === 'lt90')> &lt;90 องศา</label>
                            </div>
                        </div>

                        <div class="choice-group">
                            <span class="glabel">ประวัติหกล้มหลังผ่าตัด</span>
                            <div class="choice-row">
                                <label class="choice-opt"><input type="radio" name="tka_fall" value="none" @checked(old('tka_fall') === 'none')> ไม่เคยหกล้ม</label>
                                <label class="choice-opt">
                                    <input type="radio" name="tka_fall" value="fell" @checked(old('tka_fall') === 'fell')> หกล้ม
                                    <input type="number" min="0" name="tka_fall_count" value="{{ old('tka_fall_count') }}" class="inline-input" placeholder="0"> ครั้ง
                                </label>
                            </div>
                        </div>

                        <div class="choice-group">
                            <span class="glabel">สภาพสิ่งแวดล้อม/บ้าน</span>
                            <div class="choice-row">
                                <label class="choice-opt"><input type="radio" name="tka_home" value="safe" @checked(old('tka_home') === 'safe')> ไม่เสี่ยงอุบัติเหตุ</label>
                                <label class="choice-opt">
                                    <input type="radio" name="tka_home" value="risky" @checked(old('tka_home') === 'risky')> เสี่ยงอุบัติเหตุ
                                    <input type="text" name="tka_home_risk_detail" value="{{ old('tka_home_risk_detail') }}" class="inline-input-wide" placeholder="ระบุจุดเสี่ยง">
                                </label>
                            </div>
                        </div>

                        <div class="choice-group">
                            <span class="glabel">การบริหารร่างกาย</span>
                            <div class="choice-row">
                                <label class="choice-opt"><input type="radio" name="tka_exercise" value="regular" @checked(old('tka_exercise') === 'regular')> บริหารสม่ำเสมอ</label>
                                <label class="choice-opt"><input type="radio" name="tka_exercise" value="irregular" @checked(old('tka_exercise') === 'irregular')> บริหารไม่สม่ำเสมอ</label>
                                <label class="choice-opt"><input type="radio" name="tka_exercise" value="none" @checked(old('tka_exercise') === 'none')> ไม่บริหาร</label>
                            </div>
                        </div>

                        <div class="choice-group">
                            <label for="tka_other_findings">อาการผิดปกติอื่นๆ ที่พบ</label>
                            <input type="text" id="tka_other_findings" name="tka_other_findings" value="{{ old('tka_other_findings') }}" placeholder="ระบุ (ถ้ามี)">
                        </div>
                    </div>
                @endif

                <div class="field" id="ppsField" @if(!$isPalliative) hidden @endif>
                    <span class="hint-note">แสดงเฉพาะเคส Palliative Care</span>
                    <label for="pps_number">PPS Score</label>
                    <div class="pps-row">
                        <input type="range" id="pps_range" min="0" max="100" step="10" value="{{ old('pps_score', 60) }}">
                        <input type="number" id="pps_number" name="pps_score" min="0" max="100" step="10" value="{{ old('pps_score') }}" class="pps-number" placeholder="60">
                        <span class="pps-badge" id="ppsValue">{{ old('pps_score', 60) }}</span>
                    </div>
                    <span class="hint">Palliative Performance Scale — 100 = ปกติดี, 0 = เสียชีวิต</span>
                </div>

                @if ($palForm)
                    @php
                        $pal = fn ($path) => old('pal.'.$path);
                    @endphp
                    <div class="field" id="palField">
                        <span class="hint-note">แสดงเฉพาะเคส Palliative Care — ตามแบบประเมิน PPS/คุณภาพชีวิต/ESAS และแบบบันทึก INHOMESSS ของ CUP.เมือง · ช่องที่ยังไม่ได้ประเมินเว้นว่างได้</span>
                        <p class="caption" id="ppsFrequency" style="margin:0 0 12px;"></p>

                        <label for="pal_qol">คุณภาพชีวิต — คะแนนรวม ({{ \App\Support\PalliativeAssessment::QOL_MIN }}–{{ \App\Support\PalliativeAssessment::QOL_MAX }})</label>
                        <div style="display:flex;align-items:center;gap:12px;margin-bottom:16px;">
                            <input type="number" id="pal_qol" name="pal[qol]" min="{{ \App\Support\PalliativeAssessment::QOL_MIN }}" max="{{ \App\Support\PalliativeAssessment::QOL_MAX }}" value="{{ $pal('qol') }}" style="width:120px;" placeholder="26–130">
                            <strong id="palQolLevel"></strong>
                        </div>

                        <label>ESAS — ความรุนแรงของอาการ 0–10 (0 = ไม่มีอาการ, 10 = รุนแรงที่สุด)</label>
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:6px 18px;margin-bottom:6px;">
                            @foreach (\App\Support\PalliativeAssessment::ESAS as $key => $label)
                                <div style="display:flex;align-items:center;gap:8px;">
                                    <span style="flex:1;font-size:14px;">{{ $label }}</span>
                                    <input type="number" min="0" max="10" name="pal[esas][{{ $key }}]" value="{{ $pal('esas.'.$key) }}" style="width:70px;">
                                    <span class="caption" style="min-width:32px;">/ 10</span>
                                </div>
                            @endforeach
                        </div>
                        <input type="text" name="pal[esas_other_text]" value="{{ $pal('esas_other_text') }}" maxlength="255" placeholder="ปัญหาอื่นๆ ที่พบ (ระบุ)" style="margin-bottom:16px;">

                        <label>ประเมินภาวะซึมเศร้า 2 คำถาม (2Q) — ใน 2 สัปดาห์ที่ผ่านมารวมวันนี้</label>
                        @foreach (\App\Support\PalliativeAssessment::DEPRESSION_QUESTIONS as $key => $text)
                            <div style="display:flex;align-items:center;gap:12px;padding:4px 0;">
                                <span style="flex:1;font-size:14px;">{{ $text }}</span>
                                <label class="choice-opt"><input type="radio" class="pal-dep" name="pal[dep][{{ $key }}]" value="1" @checked((string) $pal('dep.'.$key) === '1')> มี</label>
                                <label class="choice-opt"><input type="radio" class="pal-dep" name="pal[dep][{{ $key }}]" value="0" @checked((string) $pal('dep.'.$key) === '0')> ไม่มี</label>
                            </div>
                        @endforeach
                        <p class="hint-note" id="palDepNote" style="display:none;margin:6px 0 0;">ตอบ "มี" 1 ข้อขึ้นไป — ให้ประเมิน 9Q ต่อ หรือส่งต่อปรึกษาเครือข่ายเพื่อช่วยในการดูแลผู้ป่วยหรือญาติ</p>

                        <label style="margin-top:16px;display:block;">INHOMESSS — ประเมินรอบด้าน (คะแนนเต็มตามแบบฟอร์ม)</label>
                        @foreach (\App\Support\PalliativeAssessment::INHOMESSS as $key => [$letter, $title, $max])
                            <div style="display:flex;align-items:center;gap:8px;padding:3px 0;max-width:560px;">
                                <span style="flex:1;font-size:14px;">@if ($letter)<strong>{{ $letter }}</strong> · @endif{{ $title }}</span>
                                <input type="number" min="0" max="{{ $max }}" name="pal[inh][{{ $key }}]" value="{{ $pal('inh.'.$key) }}" style="width:70px;">
                                <span class="caption" style="min-width:32px;">/ {{ $max }}</span>
                            </div>
                        @endforeach
                        <p class="hint" style="margin:4px 0 0;">ข้อ I (Immobility ADL) ใช้แบบประเมิน ADL ด้านล่าง · ข้อซึมเศร้าของผู้ป่วยใช้ผล 2Q ด้านบน · น้ำหนัก ส่วนสูง BP PR RR T O2 sat ใช้ช่องตรวจร่างกายด้านบน</p>

                        <div id="palExamExtra"><div class="grid-row" style="grid-template-columns:repeat(2,1fr);margin-top:12px;">
                            <div class="mini-field">
                                <label for="pal_waist">รอบเอว</label>
                                <input type="number" step="0.1" id="pal_waist" name="pal[waist_cm]" value="{{ $pal('waist_cm') }}">
                                <span class="unit">ซม.</span>
                            </div>
                            <div class="mini-field">
                                <label for="pal_dtx">DTX</label>
                                <input type="number" id="pal_dtx" name="pal[dtx]" value="{{ $pal('dtx') }}">
                                <span class="unit">mg%</span>
                            </div>
                        </div></div>

                        <label for="pal_complications" style="margin-top:16px;display:block;">โรคแทรกซ้อน (เขียนชื่อโรค)</label>
                        <input type="text" id="pal_complications" name="pal[complications]" value="{{ $pal('complications') }}" maxlength="500">
                        <label for="pal_spiritual" style="margin-top:12px;display:block;">Spiritual — ความเชื่อของผู้ป่วย (บอกความประสงค์ที่ต้องการ)</label>
                        <input type="text" id="pal_spiritual" name="pal[spiritual]" value="{{ $pal('spiritual') }}" maxlength="500">
                        <label for="pal_expectations" style="margin-top:12px;display:block;">ความคาดหวังของผู้ป่วย/ญาติ</label>
                        <input type="text" id="pal_expectations" name="pal[expectations]" value="{{ $pal('expectations') }}" maxlength="500">
                    </div>
                @endif
                @if ($ppForm)
                    @include('follow-up._postpartum-form', ['plan' => $plan, 'ppDefaults' => $ppDefaults ?? []])
                @endif
                <div class="field" id="adlField" @if(!$adlApplies) hidden @endif>
                    <span class="hint-note">แสดงเฉพาะผู้ป่วยกลุ่ม 3 — บ้านสีแดง (ช่วยเหลือตนเองไม่ได้เลย) และเคส Palliative · ใช้ทั้งลงพื้นที่เยี่ยมและโทรติดตาม</span>
                    <label>แบบประเมินกิจวัตรประจำวัน ดัชนีบาร์เธล เอดีแอล (Barthel ADL) 10 ข้อ</label>
                    @error('adl')<p class="error-text" style="display:block;">{{ $message }}</p>@enderror
                    @foreach (\App\Support\BarthelAdl::ITEMS as $n => $item)
                        <fieldset style="border:1px solid var(--color-neutral-200);border-radius:10px;padding:8px 12px;margin:0 0 8px;min-width:0;">
                            <legend style="font-weight:700;font-size:13px;padding:0 6px;">({{ $n }}) {{ $item['title'] }}</legend>
                            @foreach ($item['options'] as $score => $text)
                                <label style="display:flex;gap:8px;align-items:flex-start;padding:3px 0;font-weight:400;cursor:pointer;">
                                    <input type="radio" name="adl[{{ $n }}]" value="{{ $score }}" class="adl-radio" data-item="{{ $n }}" @checked((string) old('adl.'.$n) === (string) $score) @disabled(! $adlApplies) style="width:auto;margin-top:4px;flex:none;">
                                    <span><strong>{{ $score }}</strong> · {{ $text }}</span>
                                </label>
                            @endforeach
                        </fieldset>
                    @endforeach
                    <div class="adl-total" style="display:flex;justify-content:space-between;font-weight:600;margin-top:8px;">
                        <span>คะแนน ADL รวม <small id="adlAnswered" class="caption"></small></span>
                        <span id="adlTotal">— / 20</span>
                    </div>
                    <div id="adlLevel" class="caption" style="font-weight:700;"></div>
                    <span class="hint">ตอบให้ครบทั้ง 10 ข้อ ระบบจึงจะบันทึกคะแนน — ถ้ายังประเมินไม่ได้ ปล่อยว่างทั้งหมดได้ · 0–4 พึ่งพาโดยสมบูรณ์ · 5–8 พึ่งพารุนแรง · 9–11 พึ่งพาปานกลาง · 12–20 ไม่เป็นการพึ่งพา</span>
                </div>
                <div class="field" id="findingsField">
                    <label for="raw_notes">{{ $ppForm ? 'บันทึกผลการติดตาม / ปัญหาอื่นๆ ที่พบ' : 'บันทึกผลการติดตาม' }}</label>
                    <textarea id="raw_notes" name="raw_notes" class="textarea-lg" placeholder="เช่น อาการปวดปัจจุบัน การรับประทานยา ภาวะโภชนาการ สภาพจิตใจผู้ป่วย/ผู้ดูแล และการดำเนินการที่ทำในครั้งนี้">{{ old('raw_notes') }}</textarea>
                    <p class="error-text" id="findingsError">กรุณากรอกบันทึกผลการติดตามก่อนดำเนินการต่อ — ข้อมูลนี้จำเป็นสำหรับการวิเคราะห์ความเสี่ยงโดย AI</p>
                    <span class="hint">บันทึกให้กระชับ ครอบคลุมสิ่งที่พบและสิ่งที่ทำ — ใช้เป็นข้อมูลหลักให้ AI ช่วยวิเคราะห์ความเสี่ยงในขั้นต่อไป</span>
                </div>

                @if (\App\Models\FollowUpRecord::complicationSupported() || \App\Models\FollowUpRecord::selfCareSupported())
                    <div class="field" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:var(--space-4);">
                        @if (\App\Models\FollowUpRecord::complicationSupported())
                            @php $compChecked = (bool) old('complication'); @endphp
                            <div id="complicationBox" style="border:1px solid var(--color-neutral-200);border-radius:var(--radius-md);padding:var(--space-4);">
                                <label class="checkbox-inline" style="display:flex;gap:8px;align-items:center;font-weight:700;cursor:pointer;">
                                    <input type="checkbox" name="complication" id="complication" value="1" @checked($compChecked)>
                                    เกิดภาวะแทรกซ้อนหลังจำหน่าย
                                </label>
                                <span class="hint">ติ๊กเมื่อพบภาวะแทรกซ้อนที่เกิดขึ้นหลังผู้ป่วยออกจากโรงพยาบาล แล้วระบุว่าเป็นอะไร</span>
                                <div id="complicationFields" @if (! $compChecked) hidden @endif style="margin-top:var(--space-3);">
                                    <label for="complication_note">ระบุภาวะแทรกซ้อน <span class="req">*</span></label>
                                    <input type="text" id="complication_note" name="complication_note" maxlength="500" value="{{ old('complication_note') }}" placeholder="เช่น แผลผ่าตัดติดเชื้อ / ไข้สูง / ล้มที่บ้าน">
                                </div>
                            </div>
                        @endif
                        @if (\App\Models\FollowUpRecord::selfCareSupported())
                            @php $selfChecked = (bool) old('self_care'); @endphp
                            <div id="selfCareBox" style="border:1px solid var(--color-neutral-200);border-radius:var(--radius-md);padding:var(--space-4);">
                                <label class="checkbox-inline" style="display:flex;gap:8px;align-items:center;font-weight:700;cursor:pointer;">
                                    <input type="checkbox" name="self_care" id="self_care" value="1" @checked($selfChecked)>
                                    ผู้ป่วยดูแลตนเองไม่ถูกต้อง (DM, COPD)
                                </label>
                                <span class="hint">ติ๊กเมื่อพบว่าผู้ป่วยดูแลตนเองไม่ถูกต้อง เช่น DM ใช้ยา/ฉีดอินซูลิน COPD ใช้ยาพ่น แล้วระบุว่าไม่ถูกต้องอย่างไร</span>
                                <div id="selfCareFields" @if (! $selfChecked) hidden @endif style="margin-top:var(--space-3);">
                                    <label for="self_care_note">ระบุที่ไม่ถูกต้อง <span class="req">*</span></label>
                                    <input type="text" id="self_care_note" name="self_care_note" maxlength="500" value="{{ old('self_care_note') }}" placeholder="เช่น ฉีดอินซูลินผิดขนาด / พ่นยาไม่ถูกวิธี">
                                </div>
                            </div>
                        @endif
                    </div>
                    <script>
                        (function () {
                            [['complication', 'complicationFields'], ['self_care', 'selfCareFields']].forEach(function (p) {
                                var box = document.getElementById(p[0]), fields = document.getElementById(p[1]);
                                if (box && fields) { box.addEventListener('change', function () { fields.hidden = ! box.checked; }); }
                            });
                        })();
                    </script>
                @endif
                <div class="field" id="examPhotoField">
                    <span class="hint-note">แสดงเฉพาะกรณีลงพื้นที่เยี่ยม</span>
                    <label for="visit_photos">ภาพประกอบการเยี่ยม</label>
                    <div class="file-drop">
                        <input type="file" id="visit_photos" name="visit_photos[]" accept="image/*" multiple>
                        <p class="hint">เช่น ภาพแผล ภาพสภาพแวดล้อมที่บ้าน — รองรับ JPG/PNG หลายไฟล์ ไม่เกิน 10MB ต่อไฟล์@if ($editing && ! empty($record->photo_paths)) · มีภาพเดิม {{ count($record->photo_paths) }} ภาพ (ภาพที่เลือกใหม่จะเพิ่มต่อจากของเดิม)@endif</p>
                    </div>
                </div>

                @if ($editing && $record->isConfirmed())
                    <div class="field">
                        <label for="edit_reason">เหตุผลที่แก้ไข</label>
                        <input type="text" id="edit_reason" name="edit_reason" value="{{ old('edit_reason') }}" maxlength="500" required placeholder="เช่น ผู้บันทึกส่งน้ำหนักทารกมาภายหลัง">
                    </div>
                @endif

                <div class="btn-row">
                    <button type="submit" class="btn btn-primary">{{ $editing ? 'บันทึกการแก้ไข' : 'บันทึกผลและวิเคราะห์ความเสี่ยง →' }}</button>
                    <a href="{{ $editing ? route('follow-up-plans.review', $plan) : route('follow-up-plans.index') }}" class="btn btn-secondary">{{ $editing ? 'ยกเลิก กลับหน้าผลติดตาม' : 'กลับไปหน้าบันทึกการเยี่ยมบ้าน' }}</a>
                </div>
            </form>
        </div>
    </div>

    <script>
        // กันกดบันทึกซ้ำ (ดับเบิลคลิก/เน็ตช้า) ที่ทำให้เกิดบันทึกผลซ้ำ
        document.getElementById('followupForm').addEventListener('submit', function (e) {
            var btn = e.target.querySelector('button[type="submit"]');
            if (btn) { setTimeout(function () { btn.disabled = true; btn.textContent = 'กำลังบันทึก...'; }, 0); }
        });

        (function () {
            function syncMethod() {
                var isVisit = document.getElementById('methodVisit').checked;
                var display = isVisit ? '' : 'none';
                ['examAppearanceField', 'examVsField', 'examBmiField', 'examPhotoField', 'palExamExtra'].forEach(function (id) {
                    var el = document.getElementById(id);
                    if (el) el.style.display = display;
                });

                // ประเมิน TKR/UKA ส่วนใหญ่ถามทางโทรศัพท์ได้ — ล็อกเฉพาะแผล/องศาเข่าที่ต้องเห็น/วัดจริง
                // แผลผ่าตัดระบุได้ทางโทรศัพท์ (ผู้ป่วย/ญาติบอก) — ล็อกเฉพาะการงอข้อเข่าที่ต้องวัดองศาจริง
                var woundNote = document.getElementById('tkaWoundPhoneNote');
                if (woundNote) woundNote.style.display = isVisit ? 'none' : '';
                var flexion = document.getElementById('tkaFlexionGroup');
                if (flexion) {
                    flexion.classList.toggle('phone-locked', ! isVisit);
                    flexion.querySelectorAll('input').forEach(function (input) { input.disabled = ! isVisit; });
                }
            }
            document.getElementById('methodVisit').addEventListener('change', syncMethod);
            document.getElementById('methodCall').addEventListener('change', syncMethod);
            syncMethod();

            function syncBmi() {
                var weight = parseFloat(document.getElementById('weight_kg').value);
                var height = parseFloat(document.getElementById('height_cm').value);
                var bmiEl = document.getElementById('bmiValue');
                var catEl = document.getElementById('bmiCategory');
                if (! weight || ! height) {
                    bmiEl.textContent = '—';
                    catEl.textContent = 'กรอกน้ำหนัก/ส่วนสูง';
                    return;
                }
                var h = height / 100;
                var bmi = weight / (h * h);
                bmiEl.textContent = bmi.toFixed(1);
                var cat = 'น้ำหนักปกติ';
                if (bmi < 18.5) cat = 'ผอม';
                else if (bmi < 23) cat = 'น้ำหนักปกติ';
                else if (bmi < 25) cat = 'น้ำหนักเกิน';
                else if (bmi < 30) cat = 'อ้วนระดับ 1';
                else cat = 'อ้วนระดับ 2';
                catEl.textContent = cat;
            }
            document.getElementById('weight_kg').addEventListener('input', syncBmi);
            document.getElementById('height_cm').addEventListener('input', syncBmi);
            syncBmi();

            var adlRadios = document.querySelectorAll('.adl-radio');
            var adlLevels = [[4, 'ภาวะพึ่งพาโดยสมบูรณ์'], [8, 'ภาวะพึ่งพารุนแรง'], [11, 'ภาวะพึ่งพาปานกลาง'], [20, 'ไม่เป็นการพึ่งพา']];
            function syncAdl() {
                if (! adlRadios.length) return;
                var total = 0, answered = {};
                adlRadios.forEach(function (el) {
                    if (el.checked) { total += parseInt(el.value, 10); answered[el.dataset.item] = true; }
                });
                var n = Object.keys(answered).length;
                document.getElementById('adlAnswered').textContent = '(ตอบแล้ว ' + n + ' / 10 ข้อ)';
                document.getElementById('adlTotal').textContent = (n ? total : '—') + ' / 20';
                var level = '';
                if (n === 10) {
                    for (var i = 0; i < adlLevels.length; i++) { if (total <= adlLevels[i][0]) { level = 'แปลผล: ' + adlLevels[i][1]; break; } }
                }
                document.getElementById('adlLevel').textContent = level;
            }
            adlRadios.forEach(function (el) { el.addEventListener('change', syncAdl); });
            syncAdl();

            var palField = document.getElementById('palField');
            if (palField) {
                var ppsRangeEl = document.getElementById('pps_number');
                function syncPalPps() {
                    var el = document.getElementById('ppsFrequency');
                    var v = parseInt(ppsRangeEl.value, 10);
                    if (isNaN(v)) { el.textContent = 'กรอก PPS Score ด้านบนเพื่อดูเกณฑ์การเยี่ยมครั้งถัดไป'; return; }
                    el.textContent = 'เกณฑ์เยี่ยมตาม PPS ' + v + '%: ' + (v >= 40 ? 'เยี่ยมทุก 1 เดือน' : (v >= 30 ? 'เยี่ยมทุก 1 สัปดาห์ จำนวน 3 ครั้ง ถ้าอาการคงที่เยี่ยมทุกเดือน' : 'เยี่ยมทุก 1 สัปดาห์'));
                }
                ppsRangeEl.addEventListener('input', syncPalPps);
                document.getElementById('pps_range').addEventListener('input', syncPalPps);
                syncPalPps();

                var qolEl = document.getElementById('pal_qol');
                function syncQol() {
                    var v = parseInt(qolEl.value, 10), t = '';
                    if (! isNaN(v) && v >= 26 && v <= 130) { t = v <= 60 ? 'คุณภาพชีวิตไม่ดี' : (v <= 95 ? 'คุณภาพชีวิตปานกลาง' : 'คุณภาพชีวิตดี'); }
                    document.getElementById('palQolLevel').textContent = t;
                }
                qolEl.addEventListener('input', syncQol);
                syncQol();

                var depEls = document.querySelectorAll('.pal-dep');
                function syncDep() {
                    var yes = false;
                    depEls.forEach(function (el) { if (el.checked && el.value === '1') yes = true; });
                    document.getElementById('palDepNote').style.display = yes ? 'block' : 'none';
                }
                depEls.forEach(function (el) { el.addEventListener('change', syncDep); });
                syncDep();
            }
            var ppsRange = document.getElementById('pps_range');
            var ppsNumber = document.getElementById('pps_number');
            var ppsValue = document.getElementById('ppsValue');
            if (ppsRange && ppsNumber) {
                ppsRange.addEventListener('input', function () {
                    ppsNumber.value = ppsRange.value;
                    ppsValue.textContent = ppsRange.value;
                });
                ppsNumber.addEventListener('input', function () {
                    if (ppsNumber.value !== '') {
                        ppsRange.value = ppsNumber.value;
                        ppsValue.textContent = ppsNumber.value;
                    }
                });
            }

            var findingsField = document.getElementById('findingsField');
            var findings = document.getElementById('raw_notes');
            document.getElementById('followupForm').addEventListener('submit', function (e) {
                if (! findings.value.trim()) {
                    e.preventDefault();
                    findingsField.classList.add('has-error');
                    findings.focus();
                }
            });
            findings.addEventListener('input', function () {
                if (findings.value.trim()) {
                    findingsField.classList.remove('has-error');
                }
            });
        })();
    </script>
</x-app-layout>
