{{-- ผลที่บันทึกแบบมีโครงสร้างของการติดตามครั้งหนึ่ง (สำหรับหน้ารายละเอียดเคส) — ครบเท่าที่หน้าผลติดตามแสดง แต่ย่อไม่มีการเทียบครั้งก่อน --}}
@once
    <x-results-styles />
@endonce
@php
    $vitals = $record->vital_signs ?? [];
    $vitalFlags = \App\Services\VitalSignFlags::flags($vitals);
    $vitalLabels = ['bp' => 'BP', 'pr' => 'PR', 'rr' => 'RR', 'temp' => 'Temp', 'spo2' => 'SpO2'];
    $facts = array_values(array_filter([
        $record->weight_kg ? ['น้ำหนัก', $record->weight_kg.' กก.'] : null,
        $record->height_cm ? ['ส่วนสูง', $record->height_cm.' ซม.'] : null,
        $record->bmi() ? ['BMI · '.$record->bmiCategory(), $record->bmi()] : null,
        ($record->adlTotal() !== null && ($record->adlMax() === \App\Support\BarthelAdl::MAX_TOTAL || $plan->referral->severity_group === \App\Models\Referral::SEVERITY_RED || $plan->referral->isPalliative())) ? ['ADL', $record->adlTotal().' / '.$record->adlMax()] : null,
        $plan->referral->isPalliative() && $record->pps_score !== null ? ['PPS Score', $record->pps_score] : null,
    ]));
    $hasVitals = collect($vitalLabels)->contains(fn ($l, $k) => isset($vitals[$k]) && $vitals[$k] !== '');
    $tkaRows = $record->tkaSummary();
    $pal = $record->palliative_assessment ?? [];
    $pp = $record->postpartum_assessment ?? [];
    $ppFlags = \App\Support\PostpartumAssessment::flags($pp);
    $ppGroups = \App\Support\PostpartumAssessment::summary($pp);
    // หน้าผลการเยี่ยมของหอผู้ป่วยแสดงข้อมูลทั่วไป (วันคลอด น้ำหนักแรกคลอด วัคซีน) เฉพาะครั้งล่าสุด ไม่ซ้ำทุกครั้ง
    if (! empty($hideGeneralInfo)) {
        unset($ppGroups['ข้อมูลทั่วไปของมารดาและทารก']);
    }
@endphp

@if (\App\Models\FollowUpRecord::selfCareSupported() && filled($record->self_care_note))
    <div class="field full rs-blk">
        <span class="chip chip-warning">ผู้ป่วยดูแลตนเองไม่ถูกต้อง (DM, COPD)</span> <b>{{ $record->self_care_note }}</b>
    </div>
@endif

@if (\App\Models\FollowUpRecord::complicationSupported() && filled($record->complication_note))
    <div class="field full rs-blk">
        <span class="chip chip-risk">เกิดภาวะแทรกซ้อนหลังจำหน่าย</span> <b>{{ $record->complication_note }}</b>
    </div>
@endif

@if (\App\Models\FollowUpRecord::addressUpdateSupported() && is_array($record->address_update))
    @include('follow-up._address-update', ['record' => $record, 'plan' => $plan])
@endif

@if ($record->general_appearance)
    <div class="field full rs-blk">
        <div class="rs-kv" style="border-bottom:0;padding:0;"><span>ลักษณะทั่วไป</span><b>{{ $record->general_appearance }}</b></div>
    </div>
@endif

@if ($hasVitals || $facts)
    <div class="field full rs-blk">
        <div class="rs-sec">สัญญาณชีพและร่างกาย</div>
        <div class="rs-tiles">
            @foreach ($vitalLabels as $key => $label)
                @if (isset($vitals[$key]) && $vitals[$key] !== '')
                    @php $vitalBad = collect($vitalFlags)->contains(fn ($f) => $f['key'] === $key); @endphp
                    <div class="rs-tile {{ $vitalBad ? 'bad' : '' }}"><span class="k">{{ $label }}</span><b>{{ $vitals[$key] }}</b></div>
                @endif
            @endforeach
            @foreach ($facts as [$factLabel, $factValue])
                <div class="rs-tile"><span class="k">{{ $factLabel }}</span><b>{{ $factValue }}</b></div>
            @endforeach
        </div>
        @if ($vitalFlags)
            <div style="margin-top:6px;">
                @foreach ($vitalFlags as $flag)
                    <span class="chip {{ $flag['level'] === 'critical' ? 'chip-risk' : 'chip-warning' }}">{{ $flag['text'] }}</span>
                @endforeach
            </div>
        @endif
    </div>
@endif

@if ($tkaRows)
    <div class="field full rs-blk">
        <div class="rs-sec">ผลประเมินหลังผ่าตัดเปลี่ยนข้อเข่า (TKR/UKA)</div>
        <details class="rs-fold" open>
            <summary><span>ผลประเมิน@if (collect($tkaRows)->where(2, true)->count()) <span class="chip chip-warning" style="margin:0 0 0 6px;">{{ collect($tkaRows)->where(2, true)->count() }} จุดควรดู</span>@endif</span></summary>
            <div class="rs-body">
                @foreach ($tkaRows as [$tkaLabel, $tkaText, $tkaWatch])
                    <div class="rs-kv">
                        <span>{{ $tkaLabel }}</span>
                        <span><strong>{{ $tkaText }}</strong>@if ($tkaWatch) <span class="chip chip-warning" style="margin-left:6px;">ควรดู</span>@endif</span>
                    </div>
                @endforeach
            </div>
        </details>
    </div>
@endif

@if ($pal)
    <div class="field full rs-blk">
        <div class="rs-sec">ผลประเมิน Palliative Care</div>
        @if (isset($pal['qol']))
            <div class="rs-tiles" style="margin-bottom:4px;">
                <div class="rs-tile" style="max-width:none;flex:0 1 auto;"><span class="k">คุณภาพชีวิต</span><b>{{ $pal['qol'] }} / {{ \App\Support\PalliativeAssessment::QOL_MAX }} <span style="font-size:14px;font-weight:600;color:var(--color-neutral-700);">· {{ \App\Support\PalliativeAssessment::qolLevel($pal['qol']) }}</span></b></div>
            </div>
        @endif
        @if (! empty($pal['esas']))
            <details class="rs-fold" open>
                <summary><span>ESAS (อาการรบกวน 0–10)</span></summary>
                <div class="rs-body">
                    <div class="rs-tiles">
                        @foreach (\App\Support\PalliativeAssessment::ESAS as $key => $label)
                            @if (isset($pal['esas'][$key]))
                                <div class="rs-tile" style="min-width:120px;"><span class="k">{{ $label }}</span><b style="font-size:18px;">{{ $pal['esas'][$key] }}</b></div>
                            @endif
                        @endforeach
                    </div>
                </div>
            </details>
        @endif
        @if (! empty($pal['dep']))
            <details class="rs-fold">
                <summary><span>ซึมเศร้า 2Q</span></summary>
                <div class="rs-body">
                    @foreach (\App\Support\PalliativeAssessment::DEPRESSION_QUESTIONS as $key => $text)
                        @if (isset($pal['dep'][$key]))
                            <div class="rs-kv"><span>ข้อ {{ $loop->iteration }}</span><b>{{ $pal['dep'][$key] ? 'มี' : 'ไม่มี' }}</b></div>
                        @endif
                    @endforeach
                </div>
            </details>
        @endif
        @if (! empty($pal['inh']))
            <details class="rs-fold">
                <summary><span>INHOMESSS</span></summary>
                <div class="rs-body">
                    @foreach (\App\Support\PalliativeAssessment::INHOMESSS as $key => [$letter, $title, $max])
                        @if (isset($pal['inh'][$key]))
                            <div class="rs-kv"><span>{{ $title }}</span><b>{{ $pal['inh'][$key] }}/{{ $max }}</b></div>
                        @endif
                    @endforeach
                </div>
            </details>
        @endif
        @php
            $palOthers = collect(['waist_cm' => 'รอบเอว (ซม.)', 'dtx' => 'DTX (mg%)', 'complications' => 'โรคแทรกซ้อน', 'spiritual' => 'Spiritual', 'expectations' => 'ความคาดหวังของผู้ป่วย/ญาติ'])
                ->filter(fn ($l, $k) => isset($pal[$k]) && $pal[$k] !== '');
        @endphp
        @if ($palOthers->isNotEmpty())
            <details class="rs-fold">
                <summary><span>ข้อมูลอื่นๆ</span></summary>
                <div class="rs-body">
                    @foreach ($palOthers as $key => $label)
                        <div class="rs-kv"><span>{{ $label }}</span><b>{{ $pal[$key] }}</b></div>
                    @endforeach
                </div>
            </details>
        @endif
    </div>
@endif

@if ($pp)
    <div class="field full rs-blk">
        <div class="rs-sec">แบบติดตามหลังคลอดและทารก — เยี่ยมครั้งที่ {{ $pp['visit_no'] ?? $plan->plan_number }} ({{ \App\Support\PostpartumAssessment::VISITS[$pp['visit_no'] ?? 1] ?? '' }})</div>
        <div style="margin:0 0 4px;display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
            @forelse ($ppFlags as $flag)
                <span class="chip {{ $flag['level'] === 'critical' ? 'chip-risk' : 'chip-warning' }}">{{ $flag['text'] }}</span>
            @empty
                <span class="chip chip-success">ไม่พบสัญญาณอันตรายจากช่องที่กรอก</span>
            @endforelse
        </div>
        <div>
            @foreach ($ppGroups as $groupTitle => $groupRows)
                @php $groupWatch = collect($groupRows)->where(2, true)->count(); @endphp
                <details class="rs-fold" @if ($loop->index < 2) open @endif>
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
