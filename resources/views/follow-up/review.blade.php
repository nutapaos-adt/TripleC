<x-app-layout>
    <x-slot name="header">
        วิเคราะห์ผลการเยี่ยม — {{ $plan->referral->patient->name }}
    </x-slot>

    @php
        $record = $plan->record;
        $analysis = $record->ai_analysis;
        $isConfirmed = $record->isConfirmed();
        // "ส่งต่อ" = ส่งให้สถานพยาบาลใกล้บ้าน (รพ.สต./รพ.) ลงไปเยี่ยมและดูแลต่อ — ถ้าฐานข้อมูลยังไม่พร้อมจะเป็นความหมายเดิม
        $referFacility = \App\Models\FollowUpRecord::referFacilitySupported();
        $decisionLabels = [
            'repeat' => 'ติดตามซ้ำ',
            'refer' => $referFacility ? 'ส่งต่อสถานพยาบาล' : 'ส่งต่อ',
            'close' => 'ปิดเคส',
        ];
        $decisionDescriptions = [
            'repeat' => 'สร้างกำหนดการติดตามครั้งถัดไปโดยอัตโนมัติ ใช้เมื่อยังต้องเฝ้าดูอาการต่อเนื่องแต่ยังไม่ถึงระดับที่ต้องส่งต่อ',
            'refer' => $referFacility
                ? 'ส่งให้ รพ.สต./โรงพยาบาลใกล้บ้านลงไปเยี่ยมและดูแลต่อ — ทีมเราจะหยุดนัดที่เหลือและปิดเคสเป็น "ส่งต่อสถานพยาบาล" (เลือกสถานพยาบาลในขั้นถัดไป)'
                : 'ส่งต่อให้ทีม/แผนกที่เกี่ยวข้อง (เช่น ทีมจิตสังคม, แพทย์เจ้าของไข้) ประเมินเพิ่มเติมนอกเหนือจากทีมเยี่ยมบ้าน',
            'close' => 'ยุติการติดตามต่อเนื่อง ใช้เมื่อผู้ป่วยพ้นภาวะที่ต้องติดตาม เสียชีวิต หรือย้ายออกจากพื้นที่รับผิดชอบ',
        ];
        $suggested = $analysis['suggested_decision'] ?? null;
        $selectedDecision = old('nurse_decision', $suggested);
    @endphp

    <x-results-styles />
    @php
        $attention = $record->attentionPoints();
        $hasCritical = collect($attention)->contains('level', 'critical');
        $tone = ($record->risk_flag || $hasCritical) ? 'risk' : ($attention ? 'watch' : 'ok');
        $initials = mb_substr(preg_replace('/^(นางสาว|นาย|นาง|ด\.ช\.|ด\.ญ\.|เด็กชาย|เด็กหญิง|น\.ส\.)\s*/u', '', $plan->referral->patient->name), 0, 2);
        $hasAnalysis = $analysis !== null && ! ($analysis['parse_error'] ?? false);
    @endphp

    <section class="card rs-hero {{ $tone }}">
        <div class="rs-av {{ $tone }}">{{ $initials }}</div>
        <div style="flex:1;min-width:220px;">
            <div class="rs-name">{{ $plan->referral->patient->name }} <span class="caption" style="font-weight:400;">HN {{ $plan->referral->patient->hn }}</span></div>
            <div class="caption">
                {{ $plan->referral->caseType?->name }} · {{ $record->method === 'home_visit' ? 'เยี่ยมบ้าน' : 'โทรติดตาม' }} ครั้งที่ {{ $plan->plan_number }}
                · {{ \App\Support\ThaiDate::dateTime($record->visited_at) }} น. · โดย {{ $record->performer?->name ?? '—' }}
            </div>
        </div>
        <div class="rs-steps">
            <span class="rs-step done">1 บันทึกผล ✓</span>
            <span class="rs-step {{ $hasAnalysis ? 'done' : '' }}">2 AI วิเคราะห์{{ $hasAnalysis ? ' ✓' : '' }}</span>
            <span class="rs-step {{ $isConfirmed ? 'done' : 'now' }}">3 พยาบาลตัดสินใจ{{ $isConfirmed ? ' ✓' : '' }}</span>
        </div>
    </section>

    @if ($attention)
        <div class="rs-alert">
            <div class="rs-sec">ความเสี่ยง · ตรวจด้วยเกณฑ์ตายตัวของระบบ (ไม่ใช่ AI)</div>
            @foreach ($attention as $point)
                <span class="chip {{ $point['level'] === 'critical' ? 'chip-risk' : 'chip-warning' }}">{{ $point['text'] }}</span>
            @endforeach
        </div>
    @endif

    @if (\App\Models\FollowUpRecord::addressUpdateSupported())
        <div class="field-grid" style="display:block;">@include('follow-up._address-update', ['record' => $record, 'plan' => $plan])</div>
    @endif

    @if ($errors->any())
        <div class="card" style="border-color:var(--color-risk);">
            <div class="card-body" style="padding-top:var(--space-5);">
                <ul style="margin:0;padding-left:18px;color:var(--color-risk);font-size:13px;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    <div class="rs-stack">
    <div style="display:flex;flex-direction:column;gap:var(--space-4);min-width:0;">
    {{-- ข้อมูลเคส (background): ให้เห็นที่มาของผู้ป่วยก่อนอ่านผลติดตามและผลวิเคราะห์ของ AI --}}
    @include('follow-up._case-background', ['plan' => $plan])

    <div class="card">
        <div class="card-head">
            <div>
                <h2 class="h2">ผลติดตามที่บันทึกไว้</h2>
                @php
                    $isHomeVisit = $record->method === 'home_visit';
                    $methodChanged = $plan->method !== $record->method;
                    $lateEntry = $record->created_at && $record->visited_at && ! $record->created_at->isSameDay($record->visited_at);
                @endphp
                {{-- แท็กบอกที่มา: ครั้งที่ / วิธี (เยี่ยมบ้าน-โทร) / ใครบันทึก / บันทึกย้อนหลังหรือไม่ / วิธีที่ทำจริงต่างจากที่วางแผนหรือไม่ --}}
                <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:6px;">
                    <span class="chip chip-neutral">ครั้งที่ {{ $plan->plan_number }}</span>
                    <span class="chip chip-neutral">ติดตามเมื่อ {{ \App\Support\ThaiDate::dateTime($record->visited_at) }}</span>
                    <span class="chip {{ $isHomeVisit ? 'chip-inzone' : 'chip-method' }}">{{ $isHomeVisit ? 'ลงพื้นที่เยี่ยมบ้าน' : 'โทรติดตาม' }}</span>
                    <span class="chip chip-neutral">บันทึกโดย {{ $record->performer?->name ?? '—' }}</span>
                    @if ($lateEntry)
                        <span class="chip chip-warning" title="วันที่เยี่ยม/โทรกับวันที่บันทึกเข้าระบบคนละวัน">บันทึกย้อนหลัง · เข้าระบบ {{ \App\Support\ThaiDate::dateTime($record->created_at) }}</span>
                    @endif
                    @if ($methodChanged)
                        <span class="chip chip-warning" title="วิธีที่ทำจริงต่างจากที่วางแผนไว้">วางแผนไว้: {{ $plan->method === 'home_visit' ? 'เยี่ยมบ้าน' : 'โทรติดตาม' }} · ทำจริง: {{ $isHomeVisit ? 'เยี่ยมบ้าน' : 'โทรติดตาม' }}</span>
                    @endif
                    @if ($record->edited_at)
                        <span class="chip chip-warning" title="ผลติดตามนี้ถูกแก้ไขหลังบันทึก — ดูประวัติด้านล่าง">แก้ไขแล้ว {{ \App\Support\ThaiDate::dateTime($record->edited_at) }}</span>
                    @endif
                </div>
            </div>
            @if ($record->canBeEditedBy(auth()->user()))
                <a href="{{ route('follow-up-plans.record.edit', $plan) }}" class="btn btn-secondary">แก้ไขผลติดตาม</a>
            @endif
        </div>
        <div class="card-body">
            <div class="field-grid">
                <div class="field full">
                    <label>อาการ/ปัญหาที่พบ</label>
                    <div class="rs-quote">{{ $record->raw_notes }}</div>
                </div>
                @if (\App\Models\FollowUpRecord::selfCareSupported() && filled($record->self_care_note))
                    <div class="field full">
                        <span class="chip chip-warning">ผู้ป่วยดูแลตนเองไม่ถูกต้อง (DM, COPD)</span> <b>{{ $record->self_care_note }}</b>
                    </div>
                @endif
                @if (\App\Models\FollowUpRecord::complicationSupported() && filled($record->complication_note))
                    <div class="field full">
                        <span class="chip chip-risk">เกิดภาวะแทรกซ้อนหลังจำหน่าย</span> <b>{{ $record->complication_note }}</b>
                    </div>
                @endif
                @php
                    // แถวข้อมูลสั้นๆ: PPS / น้ำหนัก / ส่วนสูง / BMI / ADL — ช่องขนาดเท่ากัน เรียงในแถวเดียว (แสดงเฉพาะที่มีค่า)
                    $factFields = array_values(array_filter([
                        $plan->referral->isPalliative() ? ['PPS Score', $record->pps_score ?? '—'] : null,
                        $record->weight_kg ? ['น้ำหนัก', $record->weight_kg.' กก.'] : null,
                        $record->height_cm ? ['ส่วนสูง', $record->height_cm.' ซม.'] : null,
                        $record->bmi() ? ['BMI', $record->bmi().' ('.$record->bmiCategory().')'] : null,
                        ($record->adlTotal() !== null && ($record->adlMax() === \App\Support\BarthelAdl::MAX_TOTAL || $plan->referral->severity_group === \App\Models\Referral::SEVERITY_RED || $plan->referral->isPalliative())) ? ['ADL', $record->adlTotal().' / '.$record->adlMax().($record->adlInterpretation() ? ' · '.$record->adlInterpretation()['label'] : '')] : null,
                    ]));
                @endphp
                @if ($factFields !== [])
                <div class="field full">
                    <div class="rs-tiles">
                        @foreach ($factFields as [$factLabel, $factValue])
                            <div class="rs-tile"><span class="k">{{ $factLabel }}</span><b style="font-size:17px;">{{ $factValue }}</b></div>
                        @endforeach
                    </div>
                </div>
                @endif
                @php
                    $vitals = $record->vital_signs ?? [];
                    $vitalFlags = \App\Services\VitalSignFlags::flags($vitals);
                    $vitalLabels = ['bp' => 'BP', 'pr' => 'PR', 'rr' => 'RR', 'temp' => 'Temp', 'spo2' => 'SpO2'];
                    $vitalUnits = ['bp' => 'mmHg', 'pr' => '/นาที', 'rr' => '/นาที', 'temp' => '°C', 'spo2' => '%'];
                @endphp
                @if ($record->general_appearance)
                    <div class="field full">
                        <label>ลักษณะทั่วไป</label>
                        <div class="field-value">{{ $record->general_appearance }}</div>
                    </div>
                @endif
                @if (! empty($vitals))
                    <div class="field full">
                        <label>สัญญาณชีพ</label>
                        <div class="rs-tiles">
                            @foreach ($vitalLabels as $key => $label)
                                @if (isset($vitals[$key]) && $vitals[$key] !== '')
                                    @php $vitalBad = collect($vitalFlags)->contains(fn ($f) => $f['key'] === $key); @endphp
                                    <div class="rs-tile {{ $vitalBad ? 'bad' : '' }}"><span class="k">{{ $label }} <span style="font-weight:400;">({{ $vitalUnits[$key] }})</span></span><b>{{ $vitals[$key] }}</b></div>
                                @endif
                            @endforeach
                        </div>
                        <div style="margin-top:6px;display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                            @forelse ($vitalFlags as $flag)
                                <span class="chip {{ $flag['level'] === 'critical' ? 'chip-risk' : 'chip-warning' }}">{{ $flag['text'] }}</span>
                            @empty
                                <span class="chip chip-success">สัญญาณชีพอยู่ในเกณฑ์</span>
                            @endforelse
                            <span class="caption">ตรวจจากตัวเลขที่กรอก ด้วยเกณฑ์ตายตัวของระบบ (ไม่ใช่ AI) — พิจารณาตามบริบทผู้ป่วยเสมอ</span>
                        </div>
                    </div>
                @endif
                @php
                    // เทียบ ADL (บาร์เธล) กับครั้งก่อนที่ประเมินแบบ 10 ข้อไว้ — เพิ่มขึ้น/ลดลง/เท่าเดิม
                    $prevAdlRecord = $record->adlMax() === \App\Support\BarthelAdl::MAX_TOTAL
                        ? $plan->referral->followUpPlans->where('plan_number', '<', $plan->plan_number)->sortByDesc('plan_number')
                            ->map(fn ($p) => $p->record)->filter(fn ($r) => $r && $r->adlMax() === \App\Support\BarthelAdl::MAX_TOTAL)->first()
                        : null;
                @endphp
                @if ($prevAdlRecord)
                    <div class="field full">
                        <div class="caption">ADL เทียบครั้งก่อน (เยี่ยม/โทรเมื่อ {{ \App\Support\ThaiDate::date($prevAdlRecord->visited_at) }}): {{ $prevAdlRecord->adlTotal() }} → {{ $record->adlTotal() }} คะแนน · <strong>{{ \App\Support\BarthelAdl::compare($record->adlTotal(), $prevAdlRecord->adlTotal()) }}</strong></div>
                    </div>
                @endif
                @php $tkaRows = $record->tkaSummary(); @endphp
                @if ($tkaRows)
                    <div class="field full">
                        <label>ผลประเมินหลังผ่าตัดเปลี่ยนข้อเข่า (TKR/UKA)</label>
                        <div class="field-value">
                            @foreach ($tkaRows as [$tkaLabel, $tkaText, $tkaWatch])
                                <div style="display:flex;gap:8px;align-items:baseline;padding:2px 0;">
                                    <span style="min-width:150px;color:var(--color-neutral-600);">{{ $tkaLabel }}</span>
                                    <span><strong>{{ $tkaText }}</strong>@if ($tkaWatch) <span class="chip chip-warning" style="margin-left:6px;">ควรดู</span>@endif</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
                @php
                    // ผลประเมิน Palliative (คุณภาพชีวิต/ESAS/2Q/INHOMESSS ...) พร้อมเทียบกับครั้งก่อนที่ประเมินไว้
                    $pal = $record->palliative_assessment ?? [];
                    $prevPalRecord = $pal
                        ? $plan->referral->followUpPlans->where('plan_number', '<', $plan->plan_number)->sortByDesc('plan_number')
                            ->map(fn ($p) => $p->record)->filter(fn ($r) => $r && ! empty($r->palliative_assessment))->first()
                        : null;
                    $prevPal = $prevPalRecord?->palliative_assessment ?? [];
                    $arrow = fn ($now, $before) => $before === null ? '' : ($now > $before ? ' ↑' : ($now < $before ? ' ↓' : ' ='));
                @endphp
                @if ($pal)
                    <div class="field full">
                        <label>ผลประเมิน Palliative Care</label>
                        <div class="field-value">
                            @if (isset($pal['qol']))
                                <div style="margin-bottom:6px;"><strong>คุณภาพชีวิต</strong> {{ $pal['qol'] }} / {{ \App\Support\PalliativeAssessment::QOL_MAX }} · {{ \App\Support\PalliativeAssessment::qolLevel($pal['qol']) }}@if (isset($prevPal['qol'])) <span class="caption">(ครั้งก่อน {{ $prevPal['qol'] }}{{ $arrow($pal['qol'], $prevPal['qol']) }})</span>@endif</div>
                            @endif
                            @if (! empty($pal['esas']))
                                <div style="margin-bottom:6px;">
                                    <strong>ESAS</strong>
                                    @foreach (\App\Support\PalliativeAssessment::ESAS as $key => $label)
                                        @if (isset($pal['esas'][$key]))
                                            <span style="margin-right:10px;white-space:nowrap;">{{ $label }}@if ($key === 'other' && ! empty($pal['esas_other_text'])) ({{ $pal['esas_other_text'] }})@endif <strong>{{ $pal['esas'][$key] }}</strong>@if (isset($prevPal['esas'][$key])) <span class="caption">ก่อน {{ $prevPal['esas'][$key] }}{{ $arrow($pal['esas'][$key], $prevPal['esas'][$key]) }}</span>@endif</span>
                                        @endif
                                    @endforeach
                                </div>
                            @endif
                            @if (! empty($pal['dep']))
                                <div style="margin-bottom:6px;"><strong>ซึมเศร้า 2Q</strong>
                                    @foreach (\App\Support\PalliativeAssessment::DEPRESSION_QUESTIONS as $key => $text)
                                        @if (isset($pal['dep'][$key]))<span style="margin-right:10px;">ข้อ {{ $loop->iteration }}: {{ $pal['dep'][$key] ? 'มี' : 'ไม่มี' }}</span>@endif
                                    @endforeach
                                    @if (\App\Support\PalliativeAssessment::depressionPositive($pal['dep']))
                                        <span class="chip chip-warning">ตอบ "มี" — ประเมิน 9Q ต่อ หรือส่งปรึกษาเครือข่าย</span>
                                    @endif
                                </div>
                            @endif
                            @if (! empty($pal['inh']))
                                <div style="margin-bottom:6px;"><strong>INHOMESSS</strong>
                                    @foreach (\App\Support\PalliativeAssessment::INHOMESSS as $key => [$letter, $title, $max])
                                        @if (isset($pal['inh'][$key]))<span style="margin-right:10px;white-space:nowrap;">{{ $title }} <strong>{{ $pal['inh'][$key] }}/{{ $max }}</strong></span>@endif
                                    @endforeach
                                </div>
                            @endif
                            @if (isset($pal['waist_cm']) || isset($pal['dtx']))
                                <div style="margin-bottom:6px;">
                                    @if (isset($pal['waist_cm']))<span style="margin-right:12px;"><strong>รอบเอว</strong> {{ $pal['waist_cm'] }} ซม.</span>@endif
                                    @if (isset($pal['dtx']))<span><strong>DTX</strong> {{ $pal['dtx'] }} mg%</span>@endif
                                </div>
                            @endif
                            @foreach (['complications' => 'โรคแทรกซ้อน', 'spiritual' => 'Spiritual', 'expectations' => 'ความคาดหวังของผู้ป่วย/ญาติ'] as $key => $label)
                                @if (! empty($pal[$key]))<div style="margin-bottom:4px;"><strong>{{ $label }}</strong> {{ $pal[$key] }}</div>@endif
                            @endforeach
                        </div>
                        @if ($prevPalRecord)
                            <div class="caption" style="margin-top:4px;">เทียบกับครั้งก่อน (เยี่ยม/โทรเมื่อ {{ \App\Support\ThaiDate::date($prevPalRecord->visited_at) }}) — ↑ เพิ่มขึ้น ↓ ลดลง = เท่าเดิม</div>
                        @endif
                    </div>
                @endif
                @php
                    $pp = $record->postpartum_assessment ?? [];
                    $ppFlags = \App\Support\PostpartumAssessment::flags($pp);
                    $ppGroups = \App\Support\PostpartumAssessment::summary($pp);
                @endphp
                @if ($pp)
                    <div class="field full">
                        <label>แบบติดตามหลังคลอดและทารก — เยี่ยมครั้งที่ {{ $pp['visit_no'] ?? $plan->plan_number }} ({{ \App\Support\PostpartumAssessment::VISITS[$pp['visit_no'] ?? 1] ?? '' }})</label>
                        <div style="margin:2px 0 8px;display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                            @forelse ($ppFlags as $flag)
                                <span class="chip {{ $flag['level'] === 'critical' ? 'chip-risk' : 'chip-warning' }}">{{ $flag['text'] }}</span>
                            @empty
                                <span class="chip chip-success">ไม่พบสัญญาณอันตรายจากช่องที่กรอก</span>
                            @endforelse
                            <span class="caption">ตรวจจากช่องที่กรอกด้วยเกณฑ์ตายตัวของระบบ (ไม่ใช่ AI) — พิจารณาตามบริบทผู้ป่วยเสมอ</span>
                        </div>
                        <div>
                            @foreach ($ppGroups as $groupTitle => $groupRows)
                                @php $groupWatch = collect($groupRows)->where(2, true)->count(); @endphp
                                <details class="rs-fold" @if ($loop->index < 2 || $groupWatch) open @endif>
                                    <summary><span>{{ $groupTitle }}@if ($groupWatch) <span class="chip chip-warning" style="margin:0 0 0 6px;">{{ $groupWatch }} จุดควรดู</span>@endif</span></summary>
                                    <div class="rs-body">
                                        @foreach ($groupRows as [$ppLabel, $ppText, $ppWatch])
                                            <div class="rs-kv">
                                                <span>{{ $ppLabel }}</span>
                                                <span><strong>{{ $ppText }}</strong>@if ($ppWatch) <span class="chip chip-warning" style="margin-left:6px;">ควรดู</span>@endif</span>
                                            </div>
                                        @endforeach
                                    </div>
                                </details>
                            @endforeach
                        </div>
                    </div>
                @endif
                @if (! empty($record->edit_log))
                    <div class="field full">
                        @foreach ($record->edit_log as $editNo => $entry)
                            <div class="caption">แก้ไขครั้งที่ {{ $editNo + 1 }} · {{ \App\Support\ThaiDate::dateTime(\Illuminate\Support\Carbon::parse($entry['at'])) }} · โดย {{ $entry['by_name'] ?? '—' }}@if (! empty($entry['reason'])) · เหตุผล: {{ $entry['reason'] }}@endif</div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>

    </div>
    <div class="rs-side" style="display:flex;flex-direction:column;gap:var(--space-4);min-width:0;">
    {{-- ร่างวิเคราะห์ของ AI แสดงเฉพาะระหว่างรอพยาบาลตัดสินใจ — ยืนยันแล้วหน้านี้แสดงผลการติดตามและการตัดสินใจของพยาบาลเท่านั้น (ไม่ต้องแสดงร่าง AI ซ้ำ) --}}
    @if ($isConfirmed)
        {{-- ไม่แสดงร่าง AI --}}
    @elseif ($analysis && ! ($analysis['parse_error'] ?? false))
        <div class="ai-box">
            <span class="box-label"><span class="dot"></span>ร่างจาก AI — ยังไม่ยืนยัน · ผลวิเคราะห์ความเสี่ยง</span>

            <div class="field-grid">
                <div class="field full">
                    <label>พบสัญญาณเสี่ยง</label>
                    <div class="field-value">
                        @if ($analysis['risk_detected'] ?? false)
                            <span class="chip chip-risk">พบ</span> {{ $analysis['risk_summary'] ?? '' }}
                        @else
                            <span class="chip chip-success">ไม่พบ</span>
                        @endif
                    </div>
                    @if (($analysis['risk_dropped'] ?? 0) > 0)
                        <span class="hint">ระบบตัดสัญญาณเสี่ยงที่ AI เสนอออก {{ $analysis['risk_dropped'] }} รายการ เพราะไม่พบข้อความรองรับในผลการติดตามครั้งนี้ (อาจยกมาจากปัญหาเดิมที่ใบส่งต่อ) — ตรวจจากบันทึกด้านบนได้เสมอ</span>
                    @endif
                </div>
                <div class="field full">
                    <label>คำแนะนำเบื้องต้น</label>
                    <div class="field-value multiline">{{ $analysis['recommendation'] ?? '—' }}</div>
                </div>
            </div>
        </div>
    @elseif ($analysis['parse_error'] ?? false)
        <div class="banner" style="background:var(--color-warning-tint);border-color:var(--color-warning);">
            <div class="banner-text">
                <p style="color:var(--color-warning);">AI ไม่สามารถแปลผลลัพธ์เป็นข้อมูลที่ใช้ได้ในครั้งนี้ กรุณาตัดสินใจด้วยตนเองด้านล่าง หรือลองขอวิเคราะห์ใหม่</p>
            </div>
        </div>
    @endif

    @if (! $isConfirmed)
        {{-- ระบบให้ AI วิเคราะห์ให้เองเบื้องหลังตั้งแต่บันทึกผล — กล่องนี้แสดงความคืบหน้าและโหลดผลให้เองเมื่อเสร็จ (ไม่ต้องกดปุ่ม) --}}
        <div class="banner" id="aiPanel" @if ($analysis !== null) hidden @endif
             data-status-url="{{ route('follow-up-plans.analysis-status', $plan) }}" data-analyze-url="{{ route('follow-up-plans.analyze', $plan) }}">
            <div class="banner-text">
                <p class="h3" id="aiPanelTitle">AI กำลังวิเคราะห์ผลเยี่ยมให้อัตโนมัติ</p>
                <p id="aiPanelText">ใช้เวลาราว 1-3 นาที ระหว่างนี้ดูข้อมูลและเลือกการตัดสินใจด้านล่างได้เลย ผลวิเคราะห์จะขึ้นเองเมื่อเสร็จ</p>
            </div>
        </div>
        <form method="POST" action="{{ route('follow-up-plans.analyze', $plan) }}" class="btn-row" id="aiRerunForm">
            @csrf
            <input type="hidden" name="force" value="1">
            <button type="submit" class="btn btn-secondary btn-sm">
                {{ $analysis ? '↻ ให้ AI วิเคราะห์ใหม่' : 'ให้ AI วิเคราะห์ตอนนี้' }}
            </button>
        </form>
    @endif

    @if ($isConfirmed)
        <div class="nurse-decision confirmed">
            <span class="nurse-decision-label">การตัดสินใจของพยาบาล — ยืนยันแล้วโดย {{ $record->confirmer->name }} เมื่อ {{ \App\Support\ThaiDate::dateTime($record->confirmed_at) }}</span>
            <p style="margin:0;font-size:14px;color:var(--color-neutral-900);">
                การตัดสินใจ:
                <strong>{{ $decisionLabels[$record->nurse_decision] ?? $record->nurse_decision }}</strong>
                @if ($record->nurse_decision === 'refer' && $record->referFacilityLabel())
                    — {{ $record->referFacilityLabel() }}@if ($record->referFacilityPhone()) · โทร <a href="tel:{{ preg_replace('/[^0-9+]/', '', $record->referFacilityPhone()) }}">{{ $record->referFacilityPhone() }}</a>@endif
                @endif
                @if ($record->nurse_decision === 'close' && \App\Models\Referral::closeReasonSupported() && $plan->referral->close_reason)
                    — {{ \App\Models\Referral::CLOSE_REASON_LABELS[$plan->referral->close_reason] ?? $plan->referral->close_reason }}
                @endif
            </p>
            @if ($record->decision_notes)
                <p style="margin:6px 0 0;font-size:14px;color:var(--color-neutral-700);">{{ $record->decision_notes }}</p>
            @endif
            @if ($record->wasDecisionAmended())
                <p style="margin:10px 0 0;font-size:13px;color:var(--color-warning);">
                    แก้ไขโดย {{ $record->decisionEditor?->name }} เมื่อ {{ \App\Support\ThaiDate::dateTime($record->decision_edited_at) }}
                    — เดิมเลือก "{{ $decisionLabels[$record->decision_previous] ?? $record->decision_previous }}" · เหตุผล: {{ $record->decision_edit_reason }}
                </p>
            @endif
        </div>

        @if (auth()->user()->role === 'admin' && $record->canAmendDecision())
            <details class="card" style="margin-top:var(--space-4);padding:var(--space-4);">
                <summary style="cursor:pointer;font-weight:700;color:var(--color-primary-700);">แก้ไขการตัดสินใจ (เฉพาะแอดมิน — แก้ได้ 1 ครั้ง)</summary>
                <form method="POST" action="{{ route('follow-up-plans.decision.amend', $plan) }}" id="amendForm" style="margin-top:var(--space-4);">
                    @csrf
                    <div class="radio-cards">
                        @foreach ($decisionLabels as $value => $label)
                            <label class="radio-card @if(old('nurse_decision', $record->nurse_decision) === $value) selected @endif" data-value="{{ $value }}">
                                <input type="radio" name="nurse_decision" value="{{ $value }}" @checked(old('nurse_decision', $record->nurse_decision) === $value)>
                                <div class="rc-title">{{ $label }}</div>
                            </label>
                        @endforeach
                    </div>

                    @include('follow-up._close-reason', ['id' => 'amendCloseReason', 'selected' => old('close_reason', $plan->referral->close_reason), 'show' => old('nurse_decision', $record->nurse_decision) === 'close'])
                    @include('follow-up._refer-facility', ['id' => 'amendReferFacility', 'show' => old('nurse_decision', $record->nurse_decision) === 'refer', 'suggestions' => $facilitySuggestions, 'selectedCode' => $record->refer_facility_code, 'selectedName' => $record->refer_facility_name, 'selectedPhone' => $record->referFacilityPhone()])

                    <div class="field-group" id="amendDateField" style="margin-top:var(--space-4);" @if(old('nurse_decision', $record->nurse_decision) === 'close' && $record->nurse_decision === 'close') hidden @endif @if($referFacility && old('nurse_decision', $record->nurse_decision) === 'refer') hidden @endif>
                        <label>วันนัดครั้งต่อไป
                            <span class="hint" style="display:inline;margin:0;">
                                @if ($record->endsFollowUp()) (บังคับเมื่อเปิดเคสกลับ — นัดเดิมถูกยกเลิกไปแล้ว) @else (ไม่บังคับ) @endif
                            </span>
                        </label>
                        <x-thai-date name="next_follow_up_date" :value="old('next_follow_up_date')" :years-back="0" :years-forward="2" />
                    </div>

                    <div class="field-group">
                        <div class="checkbox-row" style="background:var(--color-neutral-100);border-color:var(--color-neutral-300);">
                            <input type="checkbox" id="amend_risk_flag" name="risk_flag" value="1" @checked(old('risk_flag', $record->risk_flag))>
                            <label for="amend_risk_flag">พบสัญญาณเสี่ยงที่ต้องติดตามต่อ</label>
                        </div>
                    </div>

                    <div class="field-group">
                        <label for="amend_notes">หมายเหตุการตัดสินใจ</label>
                        <textarea id="amend_notes" name="decision_notes" rows="2">{{ old('decision_notes', $record->decision_notes) }}</textarea>
                    </div>

                    <div class="field-group">
                        <label for="edit_reason">เหตุผลที่แก้ไข <span class="req">*</span></label>
                        <textarea id="edit_reason" name="edit_reason" rows="2" required>{{ old('edit_reason') }}</textarea>
                        <span class="hint">จะถูกบันทึกพร้อมชื่อผู้แก้และเวลา เพื่อตรวจสอบย้อนหลัง</span>
                    </div>

                    <div class="field-group">
                        <div class="checkbox-row">
                            <input type="checkbox" id="amend_confirmed" name="ai_review_confirmed" value="1" required>
                            <label for="amend_confirmed">
                                <span class="cb-title">ยืนยันการแก้ไข</span>
                                <span class="cb-sub">ข้าพเจ้าตรวจสอบแล้วว่าการตัดสินใจใหม่ถูกต้อง และเข้าใจว่าจะแก้ได้เพียงครั้งเดียว (ถ้าเปลี่ยนเป็น/จาก "ปิดเคส" หรือ "ส่งต่อสถานพยาบาล" ระบบจะยกเลิก/เปิดนัดที่เหลือให้สอดคล้อง)</span>
                            </label>
                        </div>
                    </div>

                    <div class="btn-row">
                        <button type="submit" class="btn btn-primary">บันทึกการแก้ไข</button>
                    </div>
                </form>
            </details>
        @endif
    @else
        <div class="nurse-decision">
            <span class="nurse-decision-label">การตัดสินใจของพยาบาล — ต้องยืนยันเสมอ</span>

            <form method="POST" action="{{ route('follow-up-plans.decision', $plan) }}" id="decisionForm">
                @csrf

                <div class="field-group">
                    <span class="label">เลือกการตัดสินใจ</span>
                    <div class="radio-cards">
                        @foreach ($decisionLabels as $value => $label)
                            <label class="radio-card @if($selectedDecision === $value) selected @endif" data-value="{{ $value }}">
                                <input type="radio" name="nurse_decision" value="{{ $value }}" @checked($selectedDecision === $value)>
                                <div class="rc-title">{{ $label }}</div>
                                <div class="rc-desc">{{ $decisionDescriptions[$value] }}</div>
                            </label>
                        @endforeach
                    </div>
                </div>

                @include('follow-up._close-reason', ['id' => 'closeReasonField', 'selected' => old('close_reason'), 'show' => $selectedDecision === 'close'])
                @include('follow-up._refer-facility', ['id' => 'referFacilityField', 'show' => $selectedDecision === 'refer', 'suggestions' => $facilitySuggestions])

                <div class="field-group">
                    <div class="checkbox-row" style="background:var(--color-neutral-100);border-color:var(--color-neutral-300);">
                        <input type="checkbox" id="risk_flag" name="risk_flag" value="1"
                               @checked(old('risk_flag', $analysis['risk_detected'] ?? false))>
                        <label for="risk_flag">
                            <span class="cb-title">พบสัญญาณเสี่ยงที่ต้องติดตามต่อ</span>
                            <span class="cb-sub">ติ๊กเมื่อพยาบาลประเมินแล้วว่าพบความเสี่ยงจริง — เคสนี้จะแสดงบน Dashboard ให้ทีมพิจารณาดำเนินการ (ไม่ติ๊ก = ไม่พบความเสี่ยง)</span>
                        </label>
                    </div>
                </div>

                @php
                    $upcomingPlan = $plan->referral->followUpPlans
                        ->where('plan_number', '>', $plan->plan_number)->where('status', 'scheduled')->sortBy('plan_number')->first();
                @endphp
                <div class="field-group" id="nextDateField" @if($selectedDecision === 'close' || ($referFacility && $selectedDecision === 'refer')) hidden @endif>
                    <label>วันนัดครั้งต่อไป <span class="hint" style="display:inline;margin:0;">(ไม่บังคับ)</span></label>
                    <x-thai-date name="next_follow_up_date" :value="old('next_follow_up_date')" :years-back="0" :years-forward="2" />
                    <span class="hint">
                        @if ($upcomingPlan)
                            ตอนนี้มีนัดครั้งที่ {{ $upcomingPlan->plan_number }} รออยู่วันที่ {{ \App\Support\ThaiDate::date($upcomingPlan->due_date) }} — เลือกวันที่นี่เพื่อเปลี่ยนวันนัด
                        @else
                            เว้นว่าง = ระบบกำหนดวันให้ตามกติกาของประเภทเคส เลือกวันเองได้ถ้าต้องการเยี่ยมห่างหรือถี่กว่านั้น
                        @endif
                    </span>
                    @if (! empty($kneeNote))
                        <div class="banner" style="margin-top:var(--space-3);background:var(--color-warning-tint);border-color:var(--color-warning);">
                            <div class="banner-text"><p style="color:var(--color-warning);"><strong>เคส TKA/UKA:</strong> {{ $kneeNote }}</p></div>
                        </div>
                    @endif
                </div>

                <div class="field-group">
                    <label for="decision_notes">
                        หมายเหตุการตัดสินใจ
                    </label>
                    <textarea id="decision_notes" name="decision_notes" rows="3">{{ old('decision_notes', $analysis['recommendation'] ?? '') }}</textarea>
                    <span class="hint">ข้อความเริ่มต้นดึงมาจากคำแนะนำของ AI — สามารถแก้ไขได้ก่อนยืนยัน</span>
                </div>

                @php
                    $remainingAfter = \App\Models\FollowUpRecord::awaitingDecision()
                        ->whereHas('plan.referral', fn ($q) => $q->visibleTo(auth()->user()))
                        ->where('id', '!=', $record->id)
                        ->count();
                @endphp
                <div class="field-group">
                    <div class="checkbox-row">
                        <input type="checkbox" id="ai_review_confirmed" name="ai_review_confirmed" value="1" required
                               @checked(old('ai_review_confirmed'))>
                        <label for="ai_review_confirmed">
                            <span class="cb-title">ยืนยันว่าตรวจสอบแล้ว</span>
                            @if ($analysis && ! ($analysis['parse_error'] ?? false))
                                <span class="cb-sub">ข้าพเจ้าได้ตรวจสอบผลติดตามและผลวิเคราะห์จาก AI ข้างต้นแล้ว และตัดสินใจตามการประเมินทางคลินิกของข้าพเจ้า</span>
                            @else
                                <span class="cb-sub">ข้าพเจ้าได้ตรวจสอบผลการเยี่ยมและสัญญาณชีพข้างต้นแล้ว และตัดสินใจตามการประเมินทางคลินิกของข้าพเจ้า (ยังไม่มีผลวิเคราะห์จาก AI)</span>
                            @endif
                        </label>
                    </div>
                </div>

                <div class="btn-row">
                    <button type="submit" class="btn btn-primary" id="submitBtn">ยืนยันการตัดสินใจ</button>
                    @if ($remainingAfter > 0)
                        <button type="submit" name="go_next" value="1" class="btn btn-secondary" id="submitNextBtn">ยืนยันและไปเคสถัดไป (เหลือ {{ $remainingAfter }})</button>
                    @endif
                    <a href="{{ route('referrals.show', $plan->referral) }}" class="btn btn-secondary">ยกเลิก</a>
                </div>
            </form>
        </div>

        <div class="banner" style="margin-top:var(--space-4);">
            <div class="banner-text">
                <p class="h3">จะเกิดอะไรขึ้นต่อ</p>
                @if ($referFacility)
                    <p>หากเลือก "ติดตามซ้ำ" ระบบจะสร้างกำหนดการติดตามครั้งถัดไปให้อัตโนมัติ (คำนวณช่วงเวลาใหม่จาก PPS Score หากเป็นเคส Palliative, เดือนละครั้งหากเป็นกลุ่ม 3 บ้านสีแดง) — หากเลือก "ส่งต่อสถานพยาบาล" หรือ "ปิดเคส" ระบบจะยกเลิกกำหนดการที่เหลือทั้งหมดและปิดเคส (ส่งต่อ = ปิดเคสด้วยเหตุผล "ส่งต่อสถานพยาบาล" และบันทึกชื่อสถานพยาบาลไว้ในประวัติ)</p>
                @else
                    <p>หากเลือก "ติดตามซ้ำ" หรือ "ส่งต่อ" ระบบจะสร้างกำหนดการติดตามครั้งถัดไปให้อัตโนมัติ (คำนวณช่วงเวลาใหม่จาก PPS Score หากเป็นเคส Palliative, เดือนละครั้งหากเป็นกลุ่ม 3 บ้านสีแดง) — หากเลือก "ปิดเคส" ระบบจะยกเลิกกำหนดการที่เหลือทั้งหมดและปิดเคส</p>
                @endif
            </div>
        </div>
    @endif

    @if ($record->canBeVoidedBy(auth()->user()))
        <details class="card" style="margin-top:var(--space-4);padding:var(--space-4);border-color:var(--color-risk);">
            <summary style="cursor:pointer;font-weight:700;color:var(--color-risk);">ลบบันทึกผลนี้ (กรณีบันทึกผิดหรือบันทึกซ้ำ)</summary>
            <form method="POST" action="{{ route('follow-up-plans.record.void', $plan) }}" style="margin-top:var(--space-4);">
                @csrf
                <p style="margin:0 0 var(--space-3);font-size:14px;color:var(--color-neutral-700);">
                    บันทึกผลครั้งที่ {{ $plan->plan_number }} จะถูกยกเลิกและไม่ถูกนับในรายงาน (ระบบยังเก็บประวัติการลบไว้) นัดครั้งนี้จะกลับเป็น "รอถึงกำหนด" เพื่อบันทึกผลใหม่ได้
                    @if ($record->isConfirmed()) — การตัดสินใจของพยาบาลที่ยืนยันไว้ในรายการนี้จะถูกยกเลิกด้วย และนัดที่ระบบสร้างต่อจากการตัดสินใจนี้จะถูกยกเลิก @endif
                </p>
                <div class="field-group">
                    <label for="deletion_reason">เหตุผลที่ลบ <span class="req">*</span></label>
                    <textarea id="deletion_reason" name="deletion_reason" rows="2" required>{{ old('deletion_reason') }}</textarea>
                </div>
                <div class="field-group">
                    <div class="checkbox-row">
                        <input type="checkbox" id="confirm_delete" name="confirm_delete" value="1" required>
                        <label for="confirm_delete"><span class="cb-title">ยืนยันการลบ</span><span class="cb-sub">ข้าพเจ้าตรวจสอบแล้วว่าบันทึกผลนี้บันทึกผิดหรือซ้ำจริง</span></label>
                    </div>
                </div>
                <div class="btn-row">
                    <button type="submit" class="btn btn-secondary" style="border-color:var(--color-risk);color:var(--color-risk);">ลบบันทึกผลนี้</button>
                </div>
            </form>
        </details>
    @endif

    </div>
    </div>

    @if (! $isConfirmed)
        <script>
            // ให้ AI วิเคราะห์เบื้องหลัง: หน้านี้ตามดูสถานะ (และเริ่มให้เองถ้ายังไม่มีใครเริ่ม) แล้วโหลดผลให้เมื่อเสร็จ
            (function () {
                var panel = document.getElementById('aiPanel');
                if (! panel) return;
                var title = document.getElementById('aiPanelTitle');
                var text = document.getElementById('aiPanelText');
                var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
                var decisionForm = document.getElementById('decisionForm');
                var touched = false;
                if (decisionForm) {
                    decisionForm.addEventListener('input', function () { touched = true; });
                    decisionForm.addEventListener('change', function () { touched = true; });
                }
                var stopped = false;

                function show(t, msg, extra) {
                    panel.hidden = false;
                    title.textContent = t;
                    text.textContent = msg;
                    if (extra) { text.appendChild(document.createTextNode(' ')); text.appendChild(extra); }
                }

                function ready() {
                    if (! touched) { location.reload(); return; }
                    var btn = document.createElement('button');
                    btn.type = 'button'; btn.className = 'btn btn-primary btn-sm'; btn.textContent = 'โหลดผลวิเคราะห์ (ข้อมูลที่เลือกไว้ในฟอร์มจะหายไป)';
                    btn.onclick = function () { location.reload(); };
                    show('AI วิเคราะห์เสร็จแล้ว', 'เลือกโหลดผลเมื่อสะดวก', btn);
                }

                function handle(s) {
                    if (stopped) return;
                    if (s.state === 'ready') return ready();
                    if (s.state === 'error') {
                        show('AI วิเคราะห์ไม่สำเร็จ', (s.error || 'กรุณากด "ให้ AI วิเคราะห์ใหม่" หรือตัดสินใจด้วยตนเอง') + ' — ยังยืนยันการตัดสินใจได้ตามปกติ');
                        return;
                    }
                    if (s.state === 'queued') {
                        show('รอคิว AI', 'AI กำลังวิเคราะห์เคสอื่นอยู่ (วิเคราะห์ทีละเคส) จะเริ่มเคสนี้ต่อโดยอัตโนมัติ');
                        return setTimeout(function () { kick(false); }, 15000);
                    }
                    if (s.state === 'running') {
                        show('AI กำลังวิเคราะห์ผลเยี่ยมให้อัตโนมัติ', 'ใช้เวลาราว 1-3 นาที ระหว่างนี้ดูข้อมูลและเลือกการตัดสินใจด้านล่างได้เลย ผลวิเคราะห์จะขึ้นเองเมื่อเสร็จ');
                        return setTimeout(poll, 5000);
                    }
                    kick(false); // none — ยังไม่มีใครเริ่ม
                }

                function poll() {
                    fetch(panel.dataset.statusUrl, { headers: { 'Accept': 'application/json' } })
                        .then(function (r) { return r.json(); }).then(handle)
                        .catch(function () { setTimeout(poll, 8000); });
                }

                function kick(force) {
                    show('AI กำลังวิเคราะห์ผลเยี่ยมให้อัตโนมัติ', 'ใช้เวลาราว 1-3 นาที ระหว่างนี้ดูข้อมูลและเลือกการตัดสินใจด้านล่างได้เลย ผลวิเคราะห์จะขึ้นเองเมื่อเสร็จ');
                    fetch(panel.dataset.analyzeUrl, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: force ? 'force=1' : ''
                    }).then(function (r) { return r.json(); }).then(handle)
                      .catch(function () { setTimeout(poll, 8000); }); // เช่น proxy ตัดการเชื่อมต่อระหว่างรอ — ไปตามดูสถานะแทน
                }

                var rerun = document.getElementById('aiRerunForm');
                if (rerun) {
                    rerun.addEventListener('submit', function (e) { e.preventDefault(); stopped = false; kick(true); });
                }

                if (! panel.hidden) poll();
            })();
        </script>
    @endif

    <script>
        (function () {
            var referFacilityOn = @json($referFacility);
            var amendCards = document.querySelectorAll('#amendForm .radio-card');
            amendCards.forEach(function (card) {
                card.addEventListener('click', function () {
                    amendCards.forEach(function (c) { c.classList.remove('selected'); });
                    card.classList.add('selected');
                    card.querySelector('input[type="radio"]').checked = true;
                    var endsFollowUp = card.dataset.value === 'close' || (referFacilityOn && card.dataset.value === 'refer');
                    var f = document.getElementById('amendDateField');
                    if (f) f.hidden = card.dataset.value === 'close';
                    if (f && referFacilityOn && card.dataset.value === 'refer') f.hidden = true;
                    var cr = document.getElementById('amendCloseReason');
                    if (cr) cr.hidden = card.dataset.value !== 'close';
                    var rf = document.getElementById('amendReferFacility');
                    if (rf) rf.hidden = card.dataset.value !== 'refer';
                });
            });

            var cards = document.querySelectorAll('#decisionForm .radio-card');
            cards.forEach(function (card) {
                card.addEventListener('click', function () {
                    cards.forEach(function (c) { c.classList.remove('selected'); });
                    card.classList.add('selected');
                    card.querySelector('input[type="radio"]').checked = true;
                    var nextField = document.getElementById('nextDateField');
                    if (nextField) nextField.hidden = card.dataset.value === 'close' || (referFacilityOn && card.dataset.value === 'refer');
                    var closeReason = document.getElementById('closeReasonField');
                    if (closeReason) closeReason.hidden = card.dataset.value !== 'close';
                    var referField = document.getElementById('referFacilityField');
                    if (referField) referField.hidden = card.dataset.value !== 'refer';
                });
            });
        })();
    </script>
</x-app-layout>
