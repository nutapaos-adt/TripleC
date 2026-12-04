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
        $record->bmi() ? ['BMI', $record->bmi().' ('.$record->bmiCategory().')'] : null,
        ($record->adlTotal() !== null && ($record->adlMax() === \App\Support\BarthelAdl::MAX_TOTAL || $plan->referral->severity_group === \App\Models\Referral::SEVERITY_RED || $plan->referral->isPalliative())) ? ['ADL', $record->adlTotal().' / '.$record->adlMax()] : null,
        $plan->referral->isPalliative() && $record->pps_score !== null ? ['PPS Score', $record->pps_score] : null,
    ]));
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

@if (\App\Models\FollowUpRecord::addressUpdateSupported() && is_array($record->address_update))
    @include('follow-up._address-update', ['record' => $record, 'plan' => $plan])
@endif

@if ($facts)
    <div class="field full">
        <div class="rs-tiles">
            @foreach ($facts as [$factLabel, $factValue])
                <div class="rs-tile"><span class="k">{{ $factLabel }}</span><b style="font-size:17px;">{{ $factValue }}</b></div>
            @endforeach
        </div>
    </div>
@endif

@if ($record->general_appearance)
    <div class="field full"><label>ลักษณะทั่วไป</label><div class="field-value">{{ $record->general_appearance }}</div></div>
@endif

@if (! empty($vitals))
    <div class="field full">
        <label>สัญญาณชีพ</label>
        <div class="rs-tiles">
            @foreach ($vitalLabels as $key => $label)
                @if (isset($vitals[$key]) && $vitals[$key] !== '')
                    @php $vitalBad = collect($vitalFlags)->contains(fn ($f) => $f['key'] === $key); @endphp
                    <div class="rs-tile {{ $vitalBad ? 'bad' : '' }}"><span class="k">{{ $label }}</span><b>{{ $vitals[$key] }}</b></div>
                @endif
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

@if ($pal)
    <div class="field full">
        <label>ผลประเมิน Palliative Care</label>
        <div class="field-value">
            @if (isset($pal['qol']))
                <div style="margin-bottom:4px;"><strong>คุณภาพชีวิต</strong> {{ $pal['qol'] }} / {{ \App\Support\PalliativeAssessment::QOL_MAX }} · {{ \App\Support\PalliativeAssessment::qolLevel($pal['qol']) }}</div>
            @endif
            @if (! empty($pal['esas']))
                <div style="margin-bottom:4px;"><strong>ESAS</strong>
                    @foreach (\App\Support\PalliativeAssessment::ESAS as $key => $label)
                        @if (isset($pal['esas'][$key]))<span style="margin-right:10px;white-space:nowrap;">{{ $label }} <strong>{{ $pal['esas'][$key] }}</strong></span>@endif
                    @endforeach
                </div>
            @endif
            @if (! empty($pal['dep']))
                <div style="margin-bottom:4px;"><strong>ซึมเศร้า 2Q</strong>
                    @foreach (\App\Support\PalliativeAssessment::DEPRESSION_QUESTIONS as $key => $text)
                        @if (isset($pal['dep'][$key]))<span style="margin-right:10px;">ข้อ {{ $loop->iteration }}: {{ $pal['dep'][$key] ? 'มี' : 'ไม่มี' }}</span>@endif
                    @endforeach
                </div>
            @endif
            @if (! empty($pal['inh']))
                <div style="margin-bottom:4px;"><strong>INHOMESSS</strong>
                    @foreach (\App\Support\PalliativeAssessment::INHOMESSS as $key => [$letter, $title, $max])
                        @if (isset($pal['inh'][$key]))<span style="margin-right:10px;white-space:nowrap;">{{ $title }} <strong>{{ $pal['inh'][$key] }}/{{ $max }}</strong></span>@endif
                    @endforeach
                </div>
            @endif
            @foreach (['waist_cm' => 'รอบเอว (ซม.)', 'dtx' => 'DTX (mg%)', 'complications' => 'โรคแทรกซ้อน', 'spiritual' => 'Spiritual', 'expectations' => 'ความคาดหวังของผู้ป่วย/ญาติ'] as $key => $label)
                @if (isset($pal[$key]) && $pal[$key] !== '')<div style="margin-bottom:2px;"><strong>{{ $label }}</strong> {{ $pal[$key] }}</div>@endif
            @endforeach
        </div>
    </div>
@endif

@if ($pp)
    <div class="field full">
        <label>แบบติดตามหลังคลอดและทารก — เยี่ยมครั้งที่ {{ $pp['visit_no'] ?? $plan->plan_number }} ({{ \App\Support\PostpartumAssessment::VISITS[$pp['visit_no'] ?? 1] ?? '' }})</label>
        <div style="margin:2px 0 8px;display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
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
