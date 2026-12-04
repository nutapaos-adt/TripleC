{{-- ผลที่บันทึกแบบมีโครงสร้างของการติดตามครั้งหนึ่ง (สำหรับหน้ารายละเอียดเคส) — ครบเท่าที่หน้าผลติดตามแสดง แต่ย่อไม่มีการเทียบครั้งก่อน --}}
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

@if ($facts)
    <div class="field full">
        <div style="display:flex;gap:18px;flex-wrap:wrap;">
            @foreach ($facts as [$factLabel, $factValue])
                <span><span class="caption">{{ $factLabel }}</span> <strong>{{ $factValue }}</strong></span>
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
        <div class="field-value">
            @foreach ($vitalLabels as $key => $label)
                @if (isset($vitals[$key]) && $vitals[$key] !== '')
                    <span style="margin-right:12px;white-space:nowrap;"><strong>{{ $label }}</strong> {{ $vitals[$key] }}</span>
                @endif
            @endforeach
            @foreach ($vitalFlags as $flag)
                <span class="chip {{ $flag['level'] === 'critical' ? 'chip-risk' : 'chip-warning' }}">{{ $flag['text'] }}</span>
            @endforeach
        </div>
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
        <div class="field-value">
            @foreach ($ppGroups as $groupTitle => $groupRows)
                <div style="font-weight:700;margin:{{ $loop->first ? '0' : '10px' }} 0 2px;">{{ $groupTitle }}</div>
                @foreach ($groupRows as [$ppLabel, $ppText, $ppWatch])
                    <div style="display:flex;gap:8px;align-items:baseline;padding:2px 0;">
                        <span style="min-width:200px;color:var(--color-neutral-600);">{{ $ppLabel }}</span>
                        <span><strong>{{ $ppText }}</strong>@if ($ppWatch) <span class="chip chip-warning" style="margin-left:6px;">ควรดู</span>@endif</span>
                    </div>
                @endforeach
            @endforeach
        </div>
    </div>
@endif
