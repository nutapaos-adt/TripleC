@php
    use App\Models\ErRefer;
    use App\Support\ThaiDate;
@endphp
<x-app-layout>
    <x-slot name="header">ติดตาม Refer out</x-slot>

    <x-er-refer-styles />

    @if (! $supported)
        <div class="er-page">
            <div class="card">
                <div class="card-head"><div><h1 class="h2">ติดตามผู้ป่วย Refer out</h1></div></div>
                <div class="card-body">
                    <div class="note warn" style="margin-top:0;"><b>ยังไม่ได้ติดตั้งฐานข้อมูลของโมดูลนี้ (ติดต่อผู้ดูแลระบบให้รัน SQL)</b></div>
                </div>
            </div>
        </div>
    @else
        @php
            $activeCount = $counts['all'] - $counts[ErRefer::DS_COMPLETED];
            $iconPath = [
                'overdue' => '<path d="M12 3l10 18H2zM12 10v5M12 18h.01"/>',
                'due_today' => '<path d="M12 7v5l3 2"/><circle cx="12" cy="12" r="9"/>',
                'retry' => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z"/>',
                'awaiting_second' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
                'admit_waiting' => '<path d="M3 12a9 9 0 1 0 3-6.7M3 4v5h5"/>',
                'completed' => '<circle cx="12" cy="12" r="9"/><path d="m8.5 12.5 2.5 2.5 4.5-5"/>',
            ];
            // ช่องสรุป 6 ช่อง: [key, สีช่อง, ป้าย, คำอธิบาย]
            $kpis = [
                ['overdue', 'k-red', 'เกินกำหนดติดตามครั้งที่ 1', 'เกิน 48 ชม. หลัง Refer — ควรติดตามโดยเร็ว'],
                ['due_today', 'k-amber', 'ครบกำหนดวันนี้', 'ครบกำหนดติดตามครั้งที่ 1 ภายในวันนี้'],
                ['retry', 'k-teal', 'รอติดต่อซ้ำ', 'ติดต่อ รพ.ปลายทางไม่ได้ — นัดติดต่อซ้ำ (ทุกสถานะผู้ป่วย)'],
                ['awaiting_second', 'k-blue', 'รอติดตามครั้งที่ 2 (กำลังพล)', 'เฉพาะกำลังพล — พยาบาลเลือกวันเอง ยังไม่มีเกณฑ์กำหนด'],
                ['admit_waiting', 'k-teal', 'Admit รอติดตามซ้ำ', 'ติดตามต่อจนกว่าจะจำหน่าย'],
                ['completed', 'k-green', 'ติดตามครบถ้วน', 'จำหน่าย / เสียชีวิต / ปิดการติดตาม (กำลังพลครบ 2 ครั้ง)'],
            ];
            $periodKeep = $summaryPeriod !== 'month' ? ['period' => $summaryPeriod] : [];
            // ลิงก์กรอง: คง ?period= และ ?q= ไว้ (status=all = ไม่กรอง)
            $filterUrl = fn (string $status) => route('er-refers.index', array_filter(
                ['status' => $status !== 'all' ? $status : null, 'q' => $search !== '' ? $search : null] + $periodKeep
            ));
            $periodUrl = fn (string $p) => route('er-refers.index', array_filter(
                ['status' => $statusFilter !== 'all' ? $statusFilter : null, 'q' => $search !== '' ? $search : null, 'period' => $p !== 'month' ? $p : null]
            ));
            $typeColors = ['stroke_fast_track' => '#17707F', 'stemi' => '#2B6CB0', 'trauma' => '#B7791F', 'other' => '#58707A'];
            $hospMax = max(1, collect($summary['by_hospital'])->max('total') ?? 1);
            $statusPills = [
                ['all', 'ทั้งหมด'],
                [ErRefer::DS_OVERDUE, $displayStatuses[ErRefer::DS_OVERDUE]['short']],
                [ErRefer::DS_DUE_TODAY, $displayStatuses[ErRefer::DS_DUE_TODAY]['short']],
                [ErRefer::DS_AWAITING_FIRST, $displayStatuses[ErRefer::DS_AWAITING_FIRST]['short']],
                [ErRefer::DS_RETRY, $displayStatuses[ErRefer::DS_RETRY]['short']],
                [ErRefer::DS_AWAITING_SECOND, $displayStatuses[ErRefer::DS_AWAITING_SECOND]['short']],
                [ErRefer::DS_ADMIT_WAITING, $displayStatuses[ErRefer::DS_ADMIT_WAITING]['short']],
                [ErRefer::DS_COMPLETED, $displayStatuses[ErRefer::DS_COMPLETED]['short']],
            ];
        @endphp

        <div class="er-page">
            @include('er-refers._errors')

            <section class="dash-hero">
                <svg class="hero-rings" viewBox="0 0 320 170" aria-hidden="true">
                    <circle cx="95" cy="95" r="62" fill="none" stroke="#6DB0D6" stroke-width="20" opacity=".55"/>
                    <circle cx="170" cy="75" r="62" fill="none" stroke="#5CCB97" stroke-width="20" opacity=".5"/>
                    <circle cx="245" cy="95" r="62" fill="none" stroke="#F0BC55" stroke-width="20" opacity=".55"/>
                </svg>
                <div class="hero-body">
                    <div class="hero-date"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>วันนี้ {{ ThaiDate::date(now()) }} · {{ now()->format('H:i') }}</div>
                    <h1 class="hero-title">ติดตามผู้ป่วย Refer out</h1>
                    <p class="hero-greet">ยินดีต้อนรับ {{ auth()->user()->name }} — ขณะนี้มีผู้ป่วย Refer out ที่ต้องติดตาม {{ $activeCount }} ราย@if ($counts[ErRefer::DS_OVERDUE] > 0) (เกินกำหนดแล้ว {{ $counts[ErRefer::DS_OVERDUE] }} ราย)@endif</p>
                    <div class="hero-actions">
                        <a class="btn hero-cta" href="{{ route('er-refers.create') }}">+ บันทึก Refer ใหม่</a>
                        <span class="hero-note">อยู่ระหว่างติดตาม {{ $activeCount }} ราย · ติดตามครบถ้วน {{ $counts[ErRefer::DS_COMPLETED] }} ราย · พร้อมส่งต่อเยี่ยมบ้าน {{ $readyToForwardCount }} ราย</span>
                    </div>
                </div>
            </section>

            <div class="kpi-grid" role="group" aria-label="สรุปจำนวนเคสตามสถานะ (กดเพื่อกรอง)">
                @foreach ($kpis as [$kKey, $kClass, $kLabel, $kHint])
                    @php $kSelected = $statusFilter === $kKey; @endphp
                    <a class="kpi-tile {{ $kClass }} {{ $kSelected ? 'sel' : '' }}" href="{{ $filterUrl($kSelected ? 'all' : $kKey) }}#er-cases" @if ($kSelected) aria-current="true" @endif>
                        <div class="kpi-top"><span class="kpi-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $iconPath[$kKey] !!}</svg></span><span class="caption">{{ $kLabel }}</span></div>
                        <span class="kpi-value">{{ $counts[$kKey] }} <small>ราย</small></span>
                        <span class="hint">{{ $kHint }}</span>
                    </a>
                @endforeach
            </div>

            @php
                $svgWarn = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 3l10 18H2z"/><path d="M12 10v5M12 18h.01"/></svg>';
            @endphp
            @if ($overdueCases->isNotEmpty() || $counts[ErRefer::DS_AWAITING_SECOND] > 0 || $counts[ErRefer::DS_ADMIT_WAITING] > 0)
                <div class="wb-alerts">
                    @if ($overdueCases->isNotEmpty())
                        <div class="wb-alert risk" role="alert">{!! $svgWarn !!}<span class="txt">มีผู้ป่วย Refer out เกินกำหนดติดตามครั้งที่ 1 (48 ชม. หลัง Refer) {{ $overdueCases->count() }} ราย — เกินกำหนดนานที่สุด <x-er-dur :hours="$worstOverdueHours" /> ควรติดตามกับ รพ.ปลายทางโดยเร็ว</span><a class="btn btn-secondary btn-sm" href="{{ $filterUrl(ErRefer::DS_OVERDUE) }}#er-cases">ดูเฉพาะเคสที่เกินกำหนด</a></div>
                    @endif
                    @if ($counts[ErRefer::DS_AWAITING_SECOND] > 0)
                        <div class="wb-alert warn" role="status">{!! $svgWarn !!}<span class="txt">ผู้ป่วยกำลังพลรอติดตามครั้งที่ 2 {{ $counts[ErRefer::DS_AWAITING_SECOND] }} ราย (ยังไม่ได้นัด {{ $awaitingSecondUnscheduled }} ราย) — ยังไม่มีเกณฑ์กำหนด พยาบาลเลือกวัน-เวลานัดเอง</span><a class="btn btn-secondary btn-sm" href="{{ $filterUrl(ErRefer::DS_AWAITING_SECOND) }}#er-cases">ดูรายชื่อ</a></div>
                    @endif
                    @if ($counts[ErRefer::DS_ADMIT_WAITING] > 0)
                        <div class="wb-alert warn" role="status">{!! $svgWarn !!}<span class="txt">ผู้ป่วยที่อยู่ระหว่างรักษา (Admit) และรอติดตามซ้ำ {{ $counts[ErRefer::DS_ADMIT_WAITING] }} ราย — ต้องติดตามจนกว่าจะจำหน่าย</span><a class="btn btn-secondary btn-sm" href="{{ $filterUrl(ErRefer::DS_ADMIT_WAITING) }}#er-cases">ดูรายชื่อ</a></div>
                    @endif
                </div>
            @endif

            <section class="card" aria-labelledby="sumTitle">
                <div class="card-head">
                    <div>
                        <div class="h2" id="sumTitle">สรุปการส่งต่อ</div>
                        <div class="sub">จำนวนผู้ป่วย Refer out จาก ER · {{ $summary['label'] }}</div>
                    </div>
                    <div class="sum-ctl">
                        <div class="pill-row" role="group" aria-label="เลือกช่วงเวลา">
                            @foreach ($periodOptions as $pKey => $pLabel)
                                <a class="pill {{ $summaryPeriod === $pKey ? 'is-on' : '' }}" href="{{ $periodUrl($pKey) }}#sumTitle" @if ($summaryPeriod === $pKey) aria-current="true" @endif>{{ $pLabel }}</a>
                            @endforeach
                        </div>
                    </div>
                </div>
                <div class="card-body sum-body">
                    <div class="sum-tiles">
                        <div class="sum-tile total"><span class="sum-lbl">Refer ทั้งหมด</span><span class="sum-num">{{ $summary['total'] }} <small>เคส</small></span><span class="caption">ไป {{ $summary['hospital_count'] }} โรงพยาบาลปลายทาง</span></div>
                        @foreach ($summary['by_type'] as $tKey => $tRow)
                            <div class="sum-tile" style="--tc:{{ $typeColors[$tKey] ?? '#58707A' }}"><span class="sum-lbl">{{ $tRow['label'] }}</span><span class="sum-num">{{ $tRow['count'] }} <small>เคส</small></span><span class="caption">{{ $tRow['percent'] }}% ของทั้งหมด</span><span class="sum-bar" aria-hidden="true"><i style="width:{{ $tRow['percent'] }}%"></i></span></div>
                        @endforeach
                    </div>

                    <div>
                        <div class="sum-h">Refer ไปโรงพยาบาลใด จำนวนกี่เคส (เรียงจากมากไปน้อย)</div>
                        <div class="legend">
                            @foreach ($typeLabels as $tKey => $tLabel)
                                <span><i class="lg-dot" style="background:{{ $typeColors[$tKey] ?? '#58707A' }}"></i>{{ $tLabel }}</span>
                            @endforeach
                        </div>
                        @forelse ($summary['by_hospital'] as $hRow)
                            <div class="hbar-row">
                                <span class="hbar-name">{{ $hRow['hospital'] }}</span>
                                <span class="hbar-track" aria-hidden="true">
                                    @foreach ($hRow['by_type'] as $tKey => $n)
                                        @if ($n > 0)<i class="hbar-seg" style="width:{{ round($n * 100 / $hospMax, 2) }}%;background:{{ $typeColors[$tKey] ?? '#58707A' }}" title="{{ $typeLabels[$tKey] ?? $tKey }} {{ $n }} เคส"></i>@endif
                                    @endforeach
                                </span>
                                <span class="hbar-val">{{ $hRow['total'] }}</span>
                            </div>
                        @empty
                            <div class="caption">ไม่มีข้อมูลในช่วงเวลานี้</div>
                        @endforelse
                    </div>

                    <details class="sum-det">
                        <summary>ตารางข้อมูล รพ.ปลายทาง × ประเภทการส่งต่อ (จำนวนเคส)</summary>
                        <div class="tbl-wrap">
                            <table class="xt">
                                <caption class="hide">ตารางไขว้ รพ.ปลายทางและประเภทการส่งต่อ (จำนวนเคส)</caption>
                                <thead>
                                    <tr>
                                        <th scope="col">รพ.ปลายทาง</th>
                                        @foreach ($typeLabels as $tLabel)<th scope="col" class="num">{{ $tLabel }}</th>@endforeach
                                        <th scope="col" class="num">รวม</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($summary['by_hospital'] as $hRow)
                                        <tr>
                                            <th scope="row" style="font-weight:600">{{ $hRow['hospital'] }}</th>
                                            @foreach ($typeLabels as $tKey => $tLabel)<td class="num">{{ $hRow['by_type'][$tKey] ?? 0 }}</td>@endforeach
                                            <td class="num"><b>{{ $hRow['total'] }}</b></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <td>รวมทั้งหมด</td>
                                        @foreach ($typeLabels as $tKey => $tLabel)<td class="num">{{ $summary['by_type'][$tKey]['count'] ?? 0 }}</td>@endforeach
                                        <td class="num">{{ $summary['total'] }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </details>
                </div>
            </section>

            <div class="card filter-card">
                <div class="card-body">
                    <div class="filter-title">ค้นหาและกรองรายการ</div>
                    <form method="GET" action="{{ route('er-refers.index') }}" class="filter-rows" role="search">
                        @if ($statusFilter !== 'all')<input type="hidden" name="status" value="{{ $statusFilter }}">@endif
                        @if ($summaryPeriod !== 'month')<input type="hidden" name="period" value="{{ $summaryPeriod }}">@endif
                        <div class="field"><label for="q">ค้นหา</label><input type="search" id="q" name="q" value="{{ $search }}" maxlength="60" placeholder="ชื่อผู้ป่วย, HN, รพ.ปลายทาง หรือ Dx"></div>
                        <button type="submit" class="btn btn-primary" style="min-height:46px;">ค้นหา</button>
                        @if ($search !== '')<a class="btn btn-secondary" style="min-height:46px;" href="{{ route('er-refers.index', array_filter(['status' => $statusFilter !== 'all' ? $statusFilter : null] + $periodKeep)) }}">ล้างคำค้น</a>@endif
                    </form>
                    <div class="pill-row" role="group" aria-label="กรองตามสถานะ">
                        <span class="pill-label">สถานะ</span>
                        @foreach ($statusPills as [$pKey, $pLabel])
                            <a class="pill {{ $statusFilter === $pKey ? 'is-on' : '' }}" href="{{ $filterUrl($pKey) }}#er-cases" @if ($statusFilter === $pKey) aria-current="true" @endif>{{ $pLabel }} ({{ $counts[$pKey] }})</a>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="card" id="er-cases">
                <div class="card-head">
                    <div>
                        <div class="h2">เคส Refer out ที่ต้องติดตาม <span class="caption">(แสดง {{ $cases->count() }} จาก {{ $counts['all'] }} ราย)</span></div>
                        <div class="sub">เรียงเคสที่เกินกำหนดติดตามไว้บนสุด — กดแถวเพื่อดูรายละเอียดและพิมพ์ใบสรุป กดชื่อเพื่อดูไทม์ไลน์@if ($search === '') · แสดงเคสที่ยังติดตามอยู่และที่ปิดแล้วใน 90 วันล่าสุด (ค้นหาจะค้นทั้งหมด)@endif</div>
                    </div>
                    <a class="btn btn-secondary btn-sm" href="{{ route('er-refers.print-blank') }}" target="_blank" rel="noopener">พิมพ์ใบเปล่า (เขียนด้วยมือ)</a>
                </div>
                <ul class="wb-list">
                    @forelse ($cases as $case)
                        @php
                            $ds = $case->displayStatus();
                            $info = $displayStatuses[$ds];
                            $hvState = $case->homeVisitState();
                            $nextDue = $case->nextDueAt();
                            $hours = $nextDue ? ($nextDue->timestamp - now()->timestamp) / 3600 : null;
                            $seq = $case->nextSequence() ?? 1;
                            $isDone = $ds === ErRefer::DS_COMPLETED;
                            $core = trim(preg_replace('/^(นางสาว|น\.ส\.|นาง|นาย|เด็กชาย|เด็กหญิง|ด\.ช\.|ด\.ญ\.|พระ)\s*/u', '', (string) $case->patient_name));
                            $initials = mb_substr($core !== '' ? $core : (string) $case->patient_name, 0, 2);
                            $noLabel = $isDone
                                ? (ErRefer::CLOSE_REASON_LABELS[$case->close_reason] ?? 'ปิดการติดตามแล้ว')
                                : ($ds === ErRefer::DS_RETRY ? 'นัดติดต่อซ้ำ · ' : '').'ติดตามครั้งที่ '.$seq;
                            $nxt = match ($ds) {
                                ErRefer::DS_AWAITING_SECOND => ['นัดติดตามครั้งที่ 2 (กำลังพล)', $nextDue ? ThaiDate::dateTime($nextDue).' น. (พยาบาลเลือกวันเอง)' : 'ยังไม่ได้นัด — ยังไม่มีเกณฑ์กำหนด พยาบาลเลือกวันเอง'],
                                ErRefer::DS_RETRY => ['นัดติดต่อซ้ำ (ไม่นับเป็นติดตามครั้งที่ 2)', ThaiDate::dateTime($nextDue).' น.'],
                                ErRefer::DS_ADMIT_WAITING => ['นัดติดตามซ้ำ (Admit)', ThaiDate::dateTime($nextDue).' น.'],
                                ErRefer::DS_COMPLETED => ['สถานะการติดตาม', 'ปิดการติดตามแล้ว'.($case->close_reason === ErRefer::CLOSE_REASON_COMPLETED ? ' (กำลังพล — ติดตามครบ 2 ครั้ง)' : '')],
                                default => ['สถานะการติดตาม', 'ยังไม่มีการติดตาม'.($case->isMilitary() ? ' · กำลังพลมีติดตามครั้งที่ 2 หลังครั้งที่ 1' : '')],
                            };
                        @endphp
                        <li>
                            <details class="wb-row {{ $info['sev'] }} {{ $ds === ErRefer::DS_OVERDUE ? 'late' : '' }}">
                                <summary class="wb-sum">
                                    <div class="wb-z wb-z1">
                                        <span class="wb-avatar" aria-hidden="true">{{ $initials }}</span>
                                        <div class="wb-main">
                                            <div class="wb-l1"><a class="patient-name" href="{{ route('er-refers.show', $case->id) }}">{{ $case->patient_name }}</a></div>
                                            <div class="wb-sub">HN {{ $case->hn }} · อายุ {{ $case->age }} ปี</div>
                                            <div class="wb-chips">
                                                <span class="chip {{ $case->isInArea() ? 'chip-inzone' : 'chip-outzone' }}">{{ $case->isInArea() ? 'ในเขต' : 'นอกเขต' }}</span>
                                                @if ($case->isMilitary())<span class="mil-tag">กำลังพล</span>@endif
                                                <span class="chip {{ $info['chip'] }}">{{ $info['label'] }}</span>
                                                <span class="wb-no">{{ $noLabel }}</span>
                                                @if ($case->hasDrugAllergy())<span class="alg-tag" title="ประวัติแพ้ยา">{{ $case->drugAllergyText() }}</span>@endif
                                            </div>
                                        </div>
                                    </div>
                                    <div class="wb-z wb-z2">
                                        <div class="wb-hosp">{{ $case->destination_hospital }}</div>
                                        <div><span class="chip chip-t-{{ $case->refer_type }}">{{ $case->referTypeLabel() }}</span></div>
                                        <div class="wb-dxl">Dx: {{ $case->diagnosis }}</div>
                                        @if ($case->contact_phone)
                                            <span class="wb-inl"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z"/></svg><span>ญาติ/ผู้ป่วย {{ $case->contact_phone }}</span></span>
                                        @endif
                                    </div>
                                    <div class="wb-z wb-z3">
                                        <div class="hv-line">
                                            @if ($isDone && in_array($hvState, ['fwd', 'out'], true))
                                                @include('er-refers._hv', ['case' => $case])
                                            @elseif ($isDone)
                                                <span class="chip chip-neutral">ปิดการติดตามแล้ว</span>
                                            @elseif ($ds === ErRefer::DS_AWAITING_SECOND)
                                                <span class="chip chip-neutral">{{ $nextDue ? 'นัดครั้งที่ 2 · '.ThaiDate::dateTime($nextDue).' น.' : 'ยังไม่ได้นัดครั้งที่ 2' }}</span>
                                            @elseif ($hours !== null && $hours < 0)
                                                <span class="chip chip-overdue">{{ $ds === ErRefer::DS_RETRY ? 'ติดต่อซ้ำ ' : '' }}เกินกำหนด <x-er-dur :hours="$hours" /></span>
                                            @elseif ($hours !== null)
                                                <span class="chip {{ $hours <= 9.5 ? 'chip-today' : 'chip-neutral' }}">{{ $ds === ErRefer::DS_RETRY ? 'ติดต่อซ้ำ ' : '' }}อีก <x-er-dur :hours="$hours" /></span>
                                            @endif
                                        </div>
                                        <div class="wb-acts">
                                            @if (! $isDone)
                                                <a class="btn btn-primary btn-sm" href="{{ route('er-refers.call.create', $case->id) }}">{{ $ds === ErRefer::DS_ADMIT_WAITING ? 'บันทึกผลการติดตามซ้ำ' : 'บันทึกผลการติดตาม' }}</a>
                                            @elseif ($hvState === 'ready')
                                                @include('er-refers._hv', ['case' => $case])
                                            @endif
                                            <a class="btn btn-secondary btn-sm" href="{{ route('er-refers.show', $case->id) }}">ไทม์ไลน์</a>
                                            <span class="wb-chev" aria-hidden="true">&#9662;</span>
                                        </div>
                                    </div>
                                </summary>
                                <div class="wb-detail">
                                    <dl class="wb-dl">
                                        <div class="full"><dt>เหตุผลการส่งต่อ</dt><dd>{{ $case->refer_reason }}</dd></div>
                                        <div><dt>Refer เมื่อ</dt><dd class="tnum">{{ ThaiDate::dateTime($case->referred_at) }} น. · {{ $case->shiftLabel() }}</dd></div>
                                        <div><dt>แพทย์เวร Consult</dt><dd>{{ $case->doctorsLine() !== '' ? $case->doctorsLine() : '—' }}</dd></div>
                                        <div><dt>ประเภทการส่งต่อ</dt><dd><span class="chip chip-t-{{ $case->refer_type }}">{{ $case->referTypeLabel() }}</span></dd></div>
                                        <div><dt>กำหนดติดตามครั้งที่ 1 (Refer + 48 ชม.)</dt><dd class="tnum">{{ ThaiDate::dateTime($case->standardFirstDueAt()) }} น.@if ($case->firstDueExceedsStandard()) (ที่ตั้งไว้: {{ ThaiDate::dateTime($case->first_due_at) }} น.)@endif</dd></div>
                                        <div><dt>{{ $nxt[0] }}</dt><dd>{{ $nxt[1] }}</dd></div>
                                        <div><dt>สถานะผู้ป่วย</dt><dd>{{ $case->patientStatusLabel() }}@if ($case->military_unit) · {{ $case->military_unit }}@endif @if ($case->isMilitary())<span class="mil-tag">กำลังพล</span>@endif</dd></div>
                                        <div><dt>สิทธิการรักษา</dt><dd>{{ $case->coverage_type ?: '—' }}</dd></div>
                                        <div><dt>ประวัติแพ้ยา</dt><dd>@if ($case->hasDrugAllergy())<span class="alg-tag">{{ $case->drugAllergyText() }}</span>@else{{ $case->drugAllergyText() }}@endif</dd></div>
                                        <div><dt>ที่อยู่ (คำนวณเขตจากตำบล)</dt><dd>{{ $case->areaText() ?: '—' }} <span class="chip {{ $case->isInArea() ? 'chip-inzone' : 'chip-outzone' }}">{{ $case->isInArea() ? 'ในเขต' : 'นอกเขต' }}</span></dd></div>
                                        <div><dt>เบอร์ผู้ป่วย/ญาติ</dt><dd>{{ $case->contact_phone ?: '—' }}</dd></div>
                                        <div class="full"><dt>ส่งต่อเยี่ยมบ้าน</dt><dd class="hv-line">@include('er-refers._hv', ['case' => $case, 'wait' => true])</dd></div>
                                    </dl>
                                    <div class="btn-row" style="margin-top:0;">
                                        <a class="btn btn-secondary btn-sm" href="{{ route('er-refers.show', $case->id) }}">เปิดไทม์ไลน์เคส</a>
                                        <a class="btn btn-secondary btn-sm" href="{{ route('er-refers.print', $case->id) }}" target="_blank" rel="noopener">พิมพ์ใบสรุป</a>
                                    </div>
                                </div>
                            </details>
                        </li>
                    @empty
                        <li class="wb-empty"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8.5 12.5 2.5 2.5 4.5-5"/></svg><span>ไม่พบเคสตามเงื่อนไขที่เลือก — ลองล้างตัวกรองหรือเปลี่ยนคำค้นหา</span></li>
                    @endforelse
                </ul>
            </div>

            @foreach ($cases as $case)
                @include('er-refers._forward-modal', ['case' => $case])
            @endforeach
        </div>
    @endif
</x-app-layout>
