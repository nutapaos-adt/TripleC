@props(['hours'])
@php
    // ช่วงเวลาเป็นข้อความไทย เช่น "14 ชม." / "2 วัน 3 ชม." (ใช้ค่าสัมบูรณ์ — ผู้เรียกใส่คำว่า เกินกำหนด/อีก เอง)
    $erH = round(abs((float) $hours) * 10) / 10;
    if ($erH >= 24) {
        $erD = (int) floor($erH / 24);
        $erR = (int) round($erH - $erD * 24);
        if ($erR >= 24) { $erD++; $erR = 0; }
        $erOut = $erR ? $erD.' วัน '.$erR.' ชม.' : $erD.' วัน';
    } else {
        $erOut = (floor($erH) == $erH ? (int) $erH : number_format($erH, 1)).' ชม.';
    }
@endphp
{{ $erOut }}