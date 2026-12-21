<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $blank ? 'ใบเปล่า — ติดตามผู้ป่วย Refer out' : 'ใบสรุปติดตามผู้ป่วย Refer out — '.$erRefer->patient_name }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=sarabun:400,500,600,700,800&display=swap" rel="stylesheet" />
    @vite(['resources/css/app.css'])
    <x-er-refer-styles />
</head>
@php
    use App\Models\ErRefer;
    use App\Support\ThaiDate;

    $c = $erRefer; // null = ใบเปล่า
    $cb = fn (string $label, bool $on = false) => '<span class="cbi"><i class="cb'.($on ? ' on' : '').'"></i>'.e($label).'</span>';
    $it = fn (string $label, $val, string $cls = '') => '<span class="it '.$cls.'"><b class="sh-l">'.e($label).'</b><span class="fv">'.($val !== null && $val !== '' ? e($val) : '').'</span></span>';
    $wl = fn (int $n) => str_repeat('<div class="wl"></div>', $n);
    $cellV = fn ($val, int $n = 2) => ($val !== null && trim((string) $val) !== '') ? '<div class="fill">'.e($val).'</div>' : $wl($n);
    $dt = fn ($d) => ThaiDate::dateTime($d).' น.';

    // เลขบัตรประชาชน 13 หลัก → 3-1099-00000-01-1
    $idCard = $c?->id_card;
    if ($idCard && preg_match('/^(\d)(\d{4})(\d{5})(\d{2})(\d)$/', $idCard, $m)) {
        $idCard = $m[1].'-'.$m[2].'-'.$m[3].'-'.$m[4].'-'.$m[5];
    }

    // คอลัมน์ผลติดตาม 8 แถว ต่อ ErReferCall|null (ว่าง = เส้นประให้เขียนมือ)
    $col = function ($rec) use ($cb, $wl, $cellV, $dt) {
        $safe = $rec?->transfer_safety;
        $out = $rec?->patient_outcome;
        $prob = $rec?->problem_status;
        $informant = $rec ? trim(implode(' · ', array_filter([
            trim(($rec->informant_name ?? '').($rec->informant_position ? ' — '.$rec->informant_position : '')),
            $rec->destination_phone,
        ]))) : '';

        return [
            $rec ? '<div class="fill">'.e($dt($rec->called_at)).'</div>' : '<div class="wl">วันที่ ............ เวลา ........ น.</div>',
            $cellV($rec?->caller_name, 1),
            $cellV($informant, 1),
            $cellV($rec?->post_diagnosis),
            $cb('ปลอดภัยดี', $safe === 'safe').$cb('มีเหตุการณ์ผิดปกติ', $safe === 'incident')
                .($safe === 'incident' ? '<div class="fill">'.e((string) $rec->transfer_safety_note).'</div>' : ($rec ? '' : $wl(1))),
            $cellV($rec?->treatment_received),
            $cb('Admit', $out === 'admit').$cb('จำหน่าย', $out === 'discharged').$cb('เสียชีวิต', $out === 'died').($out === 'unknown' ? $cb('ยังไม่ทราบ', true) : '')
                .'<div class="fill">'.($out === 'admit' && $rec->ward_name ? 'หอผู้ป่วย: '.e($rec->ward_name) : ($rec ? '' : 'หอผู้ป่วย (ถ้า Admit): ....................')).'</div>',
            $cb('ไม่มีปัญหา', $prob === 'none').$cb('มีปัญหา', $prob === 'has_problem')
                .($prob === 'has_problem' ? '<div class="fill">'.e((string) $rec->problem_note).'</div>' : ($rec ? '' : $wl(1))),
        ];
    };

    $c1 = $col($followup1);
    $c2 = $showSecondColumn ? $col($followup2) : null;
    $rowLabels = ['วัน-เวลาที่ติดตาม', 'ผู้ติดตาม', 'ผู้ให้ข้อมูล รพ.ปลายทาง / เบอร์โทร', '1. การวินิจฉัยหลังส่งต่อ', '2. ความปลอดภัยระหว่างส่งต่อ', '3. การรักษาที่ได้รับ', '4. สถานะผู้ป่วย', '5. ปัญหาการ Refer / Feedback'];

    $signBlock = function (int $k, $rec) use ($showSecondColumn) {
        return '<div><div class="sl"></div>ลงชื่อ ........................................ ผู้ติดตาม'.($showSecondColumn ? ' (ครั้งที่ '.$k.')' : '')
            .'<br>( '.($rec && $rec->caller_name ? e($rec->caller_name) : '..........................................').' )'
            .'<br>วันที่ '.($rec ? e(ThaiDate::date($rec->called_at)) : '.........../.........../...........').'</div>';
    };
@endphp
<body style="background:var(--color-neutral-100);">
<div class="pm-wrap">
    <div class="pm-bar no-print">
        <div>
            <h1 class="h2" style="margin:0;">ตัวอย่างก่อนพิมพ์ — ใบสรุปติดตามผู้ป่วย Refer out</h1>
            <div class="caption">{{ $blank ? 'ใบเปล่าสำหรับเขียนด้วยมือ · A4 แนวตั้ง ขาว-ดำ' : $erRefer->patient_name.' · HN '.$erRefer->hn.' · A4 แนวตั้ง ขาว-ดำ' }}</div>
        </div>
        <div class="btn-row">
            <button type="button" class="btn btn-primary" id="prPrint">พิมพ์</button>
            <a class="btn btn-secondary" href="{{ route('er-refers.index') }}">กลับรายการ</a>
        </div>
    </div>

    <div class="pm-scroll">
        <div class="sheet">
            <h2 class="sh-title">ติดตามผู้ป่วย Refer out</h2>
            <div class="sh-sub">ห้องอุบัติเหตุและฉุกเฉิน (ER)</div>

            <div class="sh-line"><b class="sh-l">Visit ER</b>
                @foreach (ErRefer::SHIFT_LABELS as $sk => $sl){!! $cb($sl, $c && $c->er_shift === $sk) !!}@endforeach
                {!! $it('เวลา', $c && $c->er_visit_time ? substr((string) $c->er_visit_time, 0, 5).' น.' : '', 'g1') !!}{!! $it('Refer รพ.', $c?->destination_hospital, 'g2') !!}</div>
            <div class="sh-line">{!! $it('วัน-เวลา Refer', $c ? $dt($c->referred_at) : '', 'g2') !!}<span><b class="sh-l">ประเภท</b> @foreach (ErRefer::TYPE_LABELS as $tk => $tl){!! $cb($tl, $c && $c->refer_type === $tk) !!}@endforeach</span></div>
            <div class="sh-line">{!! $it('ชื่อ-สกุล', $c?->patient_name, 'g3') !!}{!! $it('อายุ', $c ? $c->age.' ปี' : '', 'g1') !!}{!! $it('HN', $c?->hn, 'g1') !!}</div>
            <div class="sh-line">{!! $it('สิทธิการรักษา', $c?->coverage_type, 'g2') !!}{!! $it('เลขบัตรประชาชน', $idCard, 'g2') !!}</div>
            <div class="sh-line"><b class="sh-l">สถานะผู้ป่วย</b>@foreach (\App\Models\Referral::PATIENT_STATUS_LABELS as $pk => $pl){!! $cb($pl, $c && $c->patient_status === $pk) !!}@endforeach</div>
            <div class="sh-line">{!! $it('หน่วยต้นสังกัด (กรณีกำลังพล/ทหารบำนาญ/ครอบครัว)', $c?->military_unit, 'full') !!}</div>
            <div class="sh-line">{!! $it('ที่อยู่ปัจจุบัน', $c?->fullAddressText(), 'g3') !!}<span>{!! $cb('ในเขต', $c && $c->zone === 'in_area') !!}{!! $cb('นอกเขต', $c && $c->zone === 'out_area') !!}</span></div>
            <div class="sh-line">{!! $it('เบอร์โทร', $c?->contact_phone, 'g2') !!}{!! $it('ชื่อญาติ', $c?->relative_name, 'g2') !!}{!! $it('ความสัมพันธ์', $c?->relative_relation, 'g2') !!}</div>
            <div class="sh-line"><b class="sh-l">ประวัติแพ้ยา</b>{!! $cb('ไม่มี', $c && $c->drug_allergy === 'none') !!}{!! $cb('ไม่ทราบ', $c && $c->drug_allergy === 'unknown') !!}{!! $cb('มี ระบุ', $c && $c->drug_allergy === 'allergic') !!}{!! $it('', $c && $c->hasDrugAllergy() ? $c->drug_allergy_detail : '', 'g2') !!}</div>
            <div class="sh-line">{!! $it('CC', $c?->chief_complaint, 'full') !!}</div>
            <div class="sh-line">{!! $it('Dx', $c?->diagnosis, 'g3') !!}{!! $it('U/D', $c?->underlying_disease, 'g2') !!}</div>
            <div class="sh-line"><b class="sh-l">สถานะการรักษาเดิม</b>{!! $it('รักษาที่ รพ.', $c?->prior_care_hospital, 'g2') !!}@foreach (ErRefer::PRIOR_CARE_LABELS as $pk => $pl){!! $cb($pl, $c && $c->prior_care_status === $pk) !!}@endforeach</div>
            <div class="sh-line"><b class="sh-l">แพทย์เวร Consult</b>{!! $it('Staff', $c ? implode(', ', $c->doctorNames(ErRefer::ROLE_STAFF)) : '', 'g2') !!}{!! $it('Intern', $c ? implode(', ', $c->doctorNames(ErRefer::ROLE_INTERN)) : '', 'g2') !!}</div>
            <div class="sh-line">{!! $it('เหตุผลการส่งต่อ', $c?->refer_reason, 'full') !!}</div>

            <div class="sh-sec">ผลการติดตาม</div>
            <table class="sh-tab">
                <thead>
                    <tr>
                        <th style="width:{{ $showSecondColumn ? '22%' : '27%' }}">หัวข้อการติดตาม</th>
                        <th>ติดตามครั้งที่ 1<small>ภายใน 48 ชม. หลัง Refer{{ $c && $c->first_due_at ? ' — '.$dt($c->first_due_at) : '' }}</small></th>
                        @if ($showSecondColumn)
                            <th>ติดตามครั้งที่ 2 (เฉพาะกำลังพล)<small>ยังไม่มีเกณฑ์กำหนด — พยาบาลเลือกวันเอง{{ $c && $c->second_due_at ? ' · นัด '.$dt($c->second_due_at) : '' }}</small></th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rowLabels as $i => $label)
                        <tr>
                            <th scope="row">{{ $label }}</th>
                            <td>{!! $c1[$i] !!}</td>
                            @if ($showSecondColumn)<td>{!! $c2[$i] !!}</td>@endif
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="sh-sign">{!! $signBlock(1, $followup1) !!}@if ($showSecondColumn){!! $signBlock(2, $followup2) !!}@endif</div>
            <div class="sh-foot"><span>หน่วยงาน: ห้องอุบัติเหตุและฉุกเฉิน (ER) · ระบบ Chira Continuity Care (Triple C)</span><span>พิมพ์เมื่อ {{ $dt($printedAt) }} · พิมพ์โดย {{ $printedBy }}</span></div>
        </div>
    </div>
</div>
<script>
    document.getElementById('prPrint').addEventListener('click', function () { window.print(); });
</script>
</body>
</html>
