<x-app-layout>
    <x-slot name="header">แดชบอร์ด</x-slot>

    @php
        // ลิงก์กรอง/จัดกลุ่มของส่วนงาน — คงตัวกรองเดือนไว้ และกระโดดกลับมาที่ส่วนงาน (ค่าเริ่มต้น "ต้องทำ" ไม่ต้องใส่ใน URL)
        $workLink = fn (array $params, string $anchor = 'work') => route('dashboard', array_filter(array_merge(request()->only('month'), ['due' => $dueFilter === 'must' ? null : $dueFilter, 'group' => $groupBySubDistrict ? 'subdistrict' : null, 'day' => $dayFilter], $params), fn ($v) => $v !== null)).'#'.$anchor;
        $dueChips = ['must' => 'ต้องทำ', 'overdue' => 'เกินกำหนด', 'today' => 'ครบวันนี้', 'all' => 'ทั้งหมด'];
        $toneChip = ['risk' => ['เร่งด่วน', 'M12 3l10 18H2zM12 10v5M12 18h.01'], 'warning' => ['มีค้าง', 'M12 7v5l3 2M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Z'], 'success' => ['ไม่มีค้าง', 'm5 12 5 5 9-10']];
        $userFirstName = \Illuminate\Support\Str::before((string) auth()->user()->name, ' ');
        $heroParts = array_values(array_filter([
            $newReferralCount > 0 ? 'เคสใหม่รอตรวจแผน '.$newReferralCount.' ราย' : null,
            $visitCounts['all'] > 0 ? 'ลงพื้นที่เยี่ยมบ้าน '.$visitCounts['all'].' ราย' : null,
            $callCounts['all'] > 0 ? 'โทรติดตาม '.$callCounts['all'].' ราย' : null,
        ]));
        $overdueTotal = $visitCounts['overdue'] + $callCounts['overdue'];
        $initials = function (string $name): string {
            $core = preg_replace('/^(นางสาว|น\.ส\.|นาง|นาย|เด็กชาย|เด็กหญิง|ด\.ช\.|ด\.ญ\.|พระ)\s*/u', '', trim($name));

            return mb_substr($core !== '' ? $core : $name, 0, 2);
        };
        $weekMax = max(1, $weekStrip['overdue']['visit'] + $weekStrip['overdue']['call'], ...array_map(fn ($d) => $d['visit'] + $d['call'], $weekStrip['days']));
        $dayShort = ['อา', 'จ', 'อ', 'พ', 'พฤ', 'ศ', 'ส'];
        // สีช่องงาน: แดง = ด่วนจริง (บ้านแดงรอตรวจแผน / ผลเยี่ยมค้างยืนยันตั้งแต่ 5 วัน / นัดเกินกำหนดตั้งแต่ 3 วัน) · ส้ม = มีงานค้าง · เขียว = ไม่มีค้าง
        // (ผลที่ AI พบเสี่ยงมีแถบเตือนด้านบนอยู่แล้ว จึงไม่ทำให้ช่องแดงซ้ำ)
        $newTone = $newReferralRed > 0 ? 'risk' : ($newReferralCount > 0 ? 'warning' : 'success');
        $decisionTone = ($oldestPendingDecisionDays ?? 0) >= 5 ? 'risk' : ($pendingDecisionCount > 0 ? 'warning' : 'success');
        $visitTone = $visitMaxLate >= 3 ? 'risk' : (($visitCounts['overdue'] + $visitCounts['today'] + $visitCounts['week']) > 0 ? 'warning' : 'success');
        $callTone = $callMaxLate >= 3 ? 'risk' : (($callCounts['overdue'] + $callCounts['today'] + $callCounts['week']) > 0 ? 'warning' : 'success');
    @endphp


    {{-- แถบทักทาย: สรุปงานวันนี้ในประโยคเดียว + ปุ่มเริ่มงานแรก --}}
    <section class="dash-hero">
        <svg class="hero-rings" viewBox="0 0 320 170" aria-hidden="true">
            <circle cx="95" cy="95" r="62" fill="none" stroke="#6DB0D6" stroke-width="20" opacity=".55"/>
            <circle cx="170" cy="75" r="62" fill="none" stroke="#5CCB97" stroke-width="20" opacity=".5"/>
            <circle cx="245" cy="95" r="62" fill="none" stroke="#F0BC55" stroke-width="20" opacity=".55"/>
        </svg>
        <div class="hero-body">
            <div class="hero-date">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>
                วันนี้ {{ \App\Support\ThaiDate::date(today()) }}
            </div>
            <h1 class="hero-title">ภาพรวมทีมเยี่ยมบ้าน</h1>
            <p class="hero-greet">
                สวัสดี {{ $userFirstName }} —
                @if (count($heroParts) > 0)
                    วันนี้มี {{ implode(' และ ', $heroParts) }}@if ($overdueTotal > 0) (เกินกำหนด {{ $overdueTotal }} ราย)@endif
                @else
                    ตอนนี้ไม่มีงานค้าง
                @endif
            </p>
            <div class="hero-actions">
                @if ($newReferralCount > 0)
                    <a href="{{ route('care-plan.pending') }}" class="btn hero-cta">ตรวจสอบแผน</a>
                @else
                    <a href="#work" class="btn hero-cta">ดูงานที่ต้องทำ</a>
                @endif
                <span class="hero-note">เยี่ยม/โทรแล้ววันนี้ {{ $visitedTodayCount }} ราย</span>
            </div>
        </div>
    </section>

    {{-- ส่วนที่ 1: ตัวเลขสรุปเดิมครบทุกช่อง อยู่บนสุดของเนื้อหา (ต่อจากแถบทักทาย) --}}
    <div class="section-bar">
        <h2 class="h2">สรุปประจำเดือน</h2>
        <form method="GET" action="{{ route('dashboard') }}" class="section-bar-form">
            @if ($dueFilter !== 'must')<input type="hidden" name="due" value="{{ $dueFilter }}">@endif
            @if ($groupBySubDistrict)<input type="hidden" name="group" value="subdistrict">@endif
            <label for="month" class="caption" style="margin:0;">ข้อมูลรายเดือน:</label>
            <select id="month" name="month" onchange="this.form.submit()" style="width:auto;">
                @foreach ($monthOptions as $value => $label)
                    <option value="{{ $value }}" @selected($value === $monthValue)>{{ $label }}</option>
                @endforeach
            </select>
        </form>
    </div>

    <div class="kpi-grid" style="margin-bottom:var(--space-5);">
        <div class="kpi-tile k-teal">
            <div class="kpi-top"><span class="kpi-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="8" r="3.2"/><path d="M2.5 20c0-3.3 2.9-6 6.5-6s6.5 2.7 6.5 6"/><circle cx="17.5" cy="9" r="2.6"/><path d="M15.5 14.2c2.6.5 4.5 2.6 4.5 5.3"/></svg></span><span class="caption">ผู้ป่วยในการดูแล &middot; {{ $monthLabel }}</span></div>
            <a href="{{ route('dashboard.patients', ['month' => $monthValue, 'group' => 'total']) }}" class="kpi-value" style="text-decoration:none;color:inherit;">{{ $monthCounts['total'] }} <span style="font-size:14px;font-weight:600;">ราย</span></a>
            <div class="kpi-split-row">
                <div class="kpi-split-item">
                    <div class="kpi-split-top">
                        <a href="{{ route('dashboard.patients', ['month' => $monthValue, 'group' => 'new']) }}" class="kpi-split-label" style="text-decoration:none;">{{ $isCurrentMonth ? 'ส่งเยี่ยมเดือนนี้' : 'ส่งเยี่ยมในเดือนนั้น' }}</a>
                        <span class="kpi-split-value">{{ $monthCounts['new'] }}</span>
                    </div>
                </div>
                <div class="kpi-split-item">
                    <div class="kpi-split-top">
                        <a href="{{ route('dashboard.patients', ['month' => $monthValue, 'group' => 'continuing']) }}" class="kpi-split-label" style="text-decoration:none;">เยี่ยมต่อเนื่อง</a>
                        <span class="kpi-split-value">{{ $monthCounts['continuing'] }}</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="kpi-tile k-amber">
            <div class="kpi-top"><span class="kpi-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 7v5l3 2"/><circle cx="12" cy="12" r="9"/></svg></span><span class="caption">รอเยี่ยม &middot; {{ $waitingCount }} ราย</span></div>
            <div class="kpi-split-row">
                <div class="kpi-split-item">
                    <div class="kpi-split-top">
                        <span class="kpi-split-label">เยี่ยมบ้าน</span>
                        <span class="kpi-split-value">{{ $waitingHomeVisitCount }}</span>
                    </div>
                    <span class="kpi-split-sub">ในเขต {{ $waitingInAreaCount }} &middot; นอกเขต {{ $waitingOutAreaCount }}</span>
                </div>
                <div class="kpi-split-item">
                    <div class="kpi-split-top">
                        <span class="kpi-split-label">โทรติดตาม</span>
                        <span class="kpi-split-value">{{ $waitingPhoneCallCount }}</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="kpi-tile k-green">
            <div class="kpi-top"><span class="kpi-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8.5 12.5 2.5 2.5 4.5-5"/></svg></span><span class="caption">เคสที่ได้รับการเยี่ยมวันนี้</span></div>
            <span class="kpi-value">{{ $visitedTodayCount }}</span>
            <span class="hint">บันทึกผลเยี่ยม/โทรติดตามแล้ววันนี้</span>
        </div>
        <div class="kpi-tile k-blue">
            <div class="kpi-top"><span class="kpi-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12h4l3-7 4 14 3-7h4"/></svg></span><span class="caption">ผู้ป่วย TKA &middot; {{ $monthLabel }}</span></div>
            <a href="{{ route('dashboard.patients', ['month' => $monthValue, 'group' => 'tka']) }}" class="kpi-value" style="text-decoration:none;color:inherit;">{{ $monthCounts['tka'] }} <span style="font-size:14px;font-weight:600;">ราย</span></a>
            <div class="kpi-split-row">
                <div class="kpi-split-item">
                    <div class="kpi-split-top">
                        <a href="{{ route('dashboard.patients', ['month' => $monthValue, 'group' => 'tka_new']) }}" class="kpi-split-label" style="text-decoration:none;">{{ $isCurrentMonth ? 'ส่งเยี่ยมเดือนนี้' : 'ส่งเยี่ยมในเดือนนั้น' }}</a>
                        <span class="kpi-split-value">{{ $monthCounts['tka_new'] }}</span>
                    </div>
                </div>
                <div class="kpi-split-item">
                    <div class="kpi-split-top">
                        <a href="{{ route('dashboard.patients', ['month' => $monthValue, 'group' => 'tka_continuing']) }}" class="kpi-split-label" style="text-decoration:none;">เยี่ยมต่อเนื่อง</a>
                        <span class="kpi-split-value">{{ $monthCounts['tka_continuing'] }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- แจ้งเตือน: เรื่องที่ไม่ควรรอ (แสดงเฉพาะเมื่อมี) --}}
    @php
        $alertIcon = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 3l10 18H2z"/><path d="M12 10v5M12 18h.01"/></svg>';
    @endphp
    @if ($newReferralCount > 0 || $redContinuingReferrals->isNotEmpty() || $pendingDecisionRisk > 0)
        <div class="wb-alerts">
            @if ($newReferralCount > 0)
                <div class="wb-alert {{ $newReferralRed > 0 ? 'risk' : 'warn' }}" role="alert">
                    {!! $alertIcon !!}
                    <span class="txt">ส่งเยี่ยมรายใหม่ {{ $newReferralCount }} ราย รอยืนยันแผน@if ($newReferralRed > 0) — บ้านสีแดง {{ $newReferralRed }} ราย@endif · รอมานานสุด {{ $oldestNewReferralDays <= 0 ? 'วันนี้' : $oldestNewReferralDays.' วัน' }}</span>
                    <a href="{{ route('care-plan.pending') }}" class="btn btn-secondary btn-sm">ตรวจสอบแผน</a>
                </div>
            @endif
            @if ($redContinuingReferrals->isNotEmpty())
                <div class="wb-alert risk" role="alert">
                    {!! $alertIcon !!}
                    <span class="txt">บ้านสีแดง {{ $redContinuingReferrals->count() }} ราย ยังไม่มีนัดถัดไป — ผู้ป่วยอาจหลุดจากการติดตาม</span>
                    <a href="#red-no-next" class="btn btn-secondary btn-sm">ดูรายชื่อ</a>
                </div>
            @endif
            @if ($pendingDecisionRisk > 0)
                <div class="wb-alert risk" role="alert">
                    {!! $alertIcon !!}
                    <span class="txt">ผลเยี่ยมที่ AI พบสัญญาณเสี่ยง {{ $pendingDecisionRisk }} ราย รอพยาบาลยืนยัน</span>
                    <a href="#results" class="btn btn-secondary btn-sm">ตรวจสอบ</a>
                </div>
            @endif
        </div>
    @endif

    {{-- สัปดาห์นี้: งานรายวัน 7 วัน (เยี่ยมบ้าน/โทร) + เกินกำหนดแยกไว้หน้าสุด — กดวันเพื่อกรองรายการด้านล่าง --}}
    <section class="card week-card" id="week">
        <div class="card-head">
            <div>
                <div class="h2">สัปดาห์นี้</div>
                <div class="sub">{{ \App\Support\ThaiDate::date(today()) }} ถึง {{ \App\Support\ThaiDate::date(today()->copy()->addDays(6)) }} — กดวันเพื่อกรองรายการด้านล่าง · นัดที่ไกลกว่านี้อยู่ในรายการเมื่อเลือก "ทั้งหมด"</div>
            </div>
            <div class="week-legend" aria-hidden="true">
                <span><i class="lg lg-visit"></i>เยี่ยมบ้าน</span>
                <span><i class="lg lg-call"></i>โทรติดตาม</span>
                <span><i class="lg lg-late"></i>เกินกำหนด</span>
            </div>
        </div>
        <div class="week-scroll">
            <div class="week-grid">
                @php $lateTotal = $weekStrip['overdue']['visit'] + $weekStrip['overdue']['call']; @endphp
                <a href="{{ $workLink(['due' => 'overdue', 'day' => null]) }}" class="wday is-late {{ $lateTotal === 0 ? 'is-zero' : '' }}" title="เกินกำหนด: เยี่ยมบ้าน {{ $weekStrip['overdue']['visit'] }} · โทร {{ $weekStrip['overdue']['call'] }}">
                    <span class="wnum">{{ $lateTotal }}</span>
                    <span class="wbar"><i class="seg seg-late" style="height:{{ $lateTotal > 0 ? max(10, round($lateTotal / $weekMax * 100)) : 0 }}%"></i></span>
                    <span class="wlabel">เกินกำหนด<small>ก่อนวันนี้</small></span>
                </a>
                @foreach ($weekStrip['days'] as $day)
                    @php
                        $dayTotal = $day['visit'] + $day['call'];
                        $selected = $dayFilter === $day['key'];
                    @endphp
                    <a href="{{ $selected ? $workLink(['day' => null]) : $workLink(['day' => $day['key'], 'due' => null]) }}" class="wday {{ $day['isToday'] ? 'is-today' : '' }} {{ $selected ? 'is-selected' : '' }} {{ $dayTotal === 0 ? 'is-zero' : '' }}" title="เยี่ยมบ้าน {{ $day['visit'] }} · โทร {{ $day['call'] }}" @if($selected) aria-current="true" @endif>
                        <span class="wnum">{{ $dayTotal }}</span>
                        <span class="wbar">
                            <i class="seg seg-call" style="height:{{ $day['call'] > 0 ? max(8, round($day['call'] / $weekMax * 100)) : 0 }}%"></i>
                            <i class="seg seg-visit" style="height:{{ $day['visit'] > 0 ? max(8, round($day['visit'] / $weekMax * 100)) : 0 }}%"></i>
                        </span>
                        <span class="wlabel">{{ $dayShort[$day['date']->dayOfWeek] }} {{ $day['date']->day }}<small>{{ $day['isToday'] ? 'วันนี้' : ' ' }}</small></span>
                    </a>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ต้องทำตอนนี้: 4 งานหลัก กดไปทำต่อได้ทันที (แดง = ด่วนจริง, เหลือง = มีค้าง, เขียว = ไม่มีค้าง — มีข้อความและไอคอนกำกับเสมอ) --}}
    <h2 class="h2 section-h">ต้องทำตอนนี้</h2>
    <div class="act-grid">
        @php
            $acts = [
                ['href' => route('care-plan.pending'), 'tone' => $newTone, 'label' => '1 · เคสใหม่รอตรวจสอบแผน', 'count' => $newReferralCount, 'icon' => '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="m9 14 2 2 4-4"/>'],
                ['href' => '#results', 'tone' => $decisionTone, 'label' => '2 · ผลเยี่ยมรอยืนยันการตัดสินใจ', 'count' => $pendingDecisionCount, 'icon' => '<path d="M7 3h7l4 4v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1Z"/><path d="M14 3v4h4M9 13h6M9 17h4"/>'],
                ['href' => $workLink([], 'visits'), 'tone' => $visitTone, 'label' => '3 · ลงพื้นที่เยี่ยมบ้าน', 'count' => $visitCounts['all'], 'icon' => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>'],
                ['href' => $workLink([], 'calls'), 'tone' => $callTone, 'label' => '4 · โทรติดตาม', 'count' => $callCounts['all'], 'icon' => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z"/>'],
            ];
        @endphp
        @foreach ($acts as $i => $act)
            <a href="{{ $act['href'] }}" class="act-tile tone-{{ $act['tone'] }}">
                <div class="act-top">
                    <span class="act-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $act['icon'] !!}</svg></span>
                    <span class="act-chip"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $toneChip[$act['tone']][1] }}"/></svg>{{ $toneChip[$act['tone']][0] }}</span>
                </div>
                <span class="caption act-label">{{ $act['label'] }}</span>
                <span class="act-count">{{ $act['count'] }} <span class="act-unit">ราย</span></span>
                @if ($i === 0)
                    <span class="caption">
                        @if ($newReferralCount > 0)
                            บ้านสีแดง {{ $newReferralRed }} · รอมานานสุด {{ $oldestNewReferralDays <= 0 ? 'วันนี้' : $oldestNewReferralDays.' วัน' }}
                        @else
                            ไม่มีค้าง ✓
                        @endif
                    </span>
                @elseif ($i === 1)
                    <span class="caption">
                        @if ($pendingDecisionCount > 0)
                            AI พบสัญญาณเสี่ยง {{ $pendingDecisionRisk }} · เก่าสุด {{ $oldestPendingDecisionDays <= 0 ? 'วันนี้' : $oldestPendingDecisionDays.' วัน' }}
                        @else
                            ไม่มีค้าง ✓
                        @endif
                    </span>
                @elseif ($i === 2)
                    <span class="caption">เกินกำหนด {{ $visitCounts['overdue'] }} · วันนี้ {{ $visitCounts['today'] }} · 7 วันข้างหน้า {{ $visitCounts['week'] }}</span>
                @else
                    <span class="caption">เกินกำหนด {{ $callCounts['overdue'] }} · วันนี้ {{ $callCounts['today'] }} · 7 วันข้างหน้า {{ $callCounts['week'] }}</span>
                @endif
            </a>
        @endforeach
    </div>

    <div class="card filter-card" id="work">
        <div class="card-body">
            <div class="filter-title">กรองรายการ <span>— ใช้กับทั้ง "ลงพื้นที่เยี่ยมบ้าน" และ "โทรติดตาม" ด้านล่าง</span></div>
            <div class="pill-row">
                @foreach ($dueChips as $value => $label)
                    <a href="{{ $workLink(['due' => $value === 'must' ? null : $value, 'day' => null]) }}" class="pill {{ ($dayFilter === null && $dueFilter === $value) ? 'is-on' : '' }}">{{ $label }} ({{ $workCounts[$value] }})</a>
                @endforeach
                @if ($dayFilter !== null)
                    <a href="{{ $workLink(['day' => null]) }}" class="pill is-on" title="ล้างตัวกรองวัน">กรองตามวัน: {{ \App\Support\ThaiDate::date(\Illuminate\Support\Carbon::parse($dayFilter)) }} ✕</a>
                @endif
            </div>
            <div class="caption">"ต้องทำ" = เกินกำหนด + วันนี้ + 7 วันข้างหน้า (นัดที่ยังอีกไกลจะถูกซ่อนไว้)</div>
        </div>
    </div>

    <div class="card" id="visits">
        <div class="card-head">
            <div>
                <div class="h2">ลงพื้นที่เยี่ยมบ้าน <span class="caption">(แสดง {{ $visitPlans->count() }} จาก {{ $visitCounts['all'] }} ราย)</span></div>
                <div class="sub">นัดถัดไปของแต่ละเคสที่ต้องไปที่บ้าน เรียงตามกำหนด — เยี่ยมก่อนกำหนดได้ · ป้ายแพ้ยา/ความยินยอมเป็นข้อเตือน ไม่ได้บล็อกการเยี่ยม</div>
            </div>
            <div class="btn-row" style="align-items:center;">
                <a href="{{ $workLink(['group' => $groupBySubDistrict ? null : 'subdistrict'], 'visits') }}" class="btn btn-sm {{ $groupBySubDistrict ? 'btn-primary' : 'btn-secondary' }}">{{ $groupBySubDistrict ? '✓ ' : '' }}จัดกลุ่มตามตำบล</a>
                <a href="{{ route('dashboard.daily-sheet') }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">🖨 พิมพ์ใบนัดวันนี้</a>
                <a class="btn btn-secondary btn-sm" href="{{ route('referrals.index') }}">ดูรายการเคสทั้งหมด</a>
            </div>
        </div>
        @include('partials.dashboard-work-table', ['plans' => $visitPlans, 'empty' => $dueFilter === 'all' ? 'ไม่มีเคสที่รอลงพื้นที่เยี่ยม' : 'ไม่มีงานเยี่ยมบ้านในหมวดนี้', 'groupBySubDistrict' => $groupBySubDistrict, 'kind' => 'visit', 'hidden' => $hiddenLater['visit'], 'allLink' => $workLink(['due' => 'all'], 'visits')])
    </div>

    <div class="card" id="calls">
        <div class="card-head">
            <div>
                <div class="h2">โทรติดตาม <span class="caption">(แสดง {{ $callPlans->count() }} จาก {{ $callCounts['all'] }} ราย)</span></div>
                <div class="sub">นัดถัดไปของแต่ละเคสที่ติดตามทางโทรศัพท์ (เช่น นอกเขต) — กดเบอร์เพื่อโทรได้เลย</div>
            </div>
        </div>
        @include('partials.dashboard-work-table', ['plans' => $callPlans, 'empty' => $dueFilter === 'all' ? 'ไม่มีเคสที่รอโทรติดตาม' : 'ไม่มีงานโทรติดตามในหมวดนี้', 'groupBySubDistrict' => false, 'kind' => 'call', 'hidden' => $hiddenLater['call'], 'allLink' => $workLink(['due' => 'all'], 'calls')])
    </div>

    <div class="card" id="results">
        <div class="card-head">
            <div>
                <div class="h2">ผลเยี่ยมรอพยาบาลยืนยัน <span class="caption">({{ $pendingDecisionCount }} ราย)</span></div>
                <div class="sub">เรียงเก่าสุดก่อน · ผลวิเคราะห์ของ AI เป็นร่างเท่านั้น พยาบาลต้องยืนยันเสมอ</div>
            </div>
        </div>
        <ul class="wb-list">
            @forelse ($awaitingTop as $record)
                @php
                    $analysis = $record->ai_analysis;
                    $waitDays = (int) floor($record->visited_at->diffInDays(now()));
                    $referral = $record->plan->referral;
                @endphp
                <li class="wb-result">
                    <div>
                        <div class="wb-l1">
                            <span class="patient-name">{{ $referral->patient->name }}</span>
                            <span class="patient-hn">HN {{ $referral->patient->hn }}</span>
                            @if ($analysis === null)
                                <span class="chip chip-neutral">ยังไม่มีผล AI</span>
                            @elseif ($analysis['parse_error'] ?? false)
                                <span class="chip chip-warning">AI ตอบไม่สำเร็จ</span>
                            @elseif ($analysis['risk_detected'] ?? false)
                                <span class="chip chip-risk">AI พบสัญญาณเสี่ยง</span>
                            @else
                                <span class="chip chip-done">AI ไม่พบสัญญาณเสี่ยง</span>
                            @endif
                        </div>
                        <div class="wb-l2">
                            <span>เยี่ยมเมื่อ {{ \App\Support\ThaiDate::date($record->visited_at) }}</span>
                            <span class="chip {{ $record->method === 'home_visit' ? 'chip-inzone' : 'chip-method' }}">{{ $record->method === 'home_visit' ? 'เยี่ยมบ้าน' : 'โทรติดตาม' }}</span>
                            @if ($record->performer)<span>โดย {{ $record->performer->name }}</span>@endif
                            <span class="chip chip-neutral">{{ $waitDays <= 0 ? 'เพิ่งบันทึกวันนี้' : 'รอมา '.$waitDays.' วัน' }}</span>
                        </div>
                    </div>
                    <a href="{{ route('follow-up-plans.review', $record->plan) }}" class="btn btn-secondary btn-sm">ตรวจสอบและยืนยัน</a>
                </li>
            @empty
                <li class="wb-empty">ไม่มีผลเยี่ยมที่รอพยาบาลยืนยัน</li>
            @endforelse
        </ul>
        @if ($pendingDecisionCount > $awaitingTop->count())
            <div class="wb-foot"><a href="{{ route('care-plan.pending', ['tab' => 'after']) }}">ดูทั้งหมด ({{ $pendingDecisionCount }})</a></div>
        @endif
    </div>

    @if ($redContinuingReferrals->isNotEmpty())
        <div class="card" id="red-no-next">
            <div class="card-head">
                <div>
                    <div class="h2">บ้านสีแดงในเขต — ควรเยี่ยมต่อเนื่อง แต่ยังไม่มีนัดถัดไป <span class="caption">({{ $redContinuingReferrals->count() }} ราย)</span></div>
                    <div class="sub">เคยได้รับการเยี่ยมแล้ว แต่ยังไม่มีนัดครั้งถัดไป — เปิดผลเยี่ยมล่าสุดเพื่อให้พยาบาลยืนยันการตัดสินใจ (ติดตามซ้ำ ระบบจะนัดต่อเดือนละครั้ง) หรือเลือกวันนัดเอง</div>
                </div>
            </div>
            <div class="card-body">
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr><th>ผู้ป่วย</th><th>เยี่ยมล่าสุด</th><th></th></tr>
                        </thead>
                        <tbody>
                            @foreach ($redContinuingReferrals as $referral)
                                @php $last = $referral->last_visited_plan; @endphp
                                <tr>
                                    <td>
                                        <div class="patient-name">{{ $referral->patient->name }}</div>
                                        <div class="patient-hn">HN {{ $referral->patient->hn }} <span class="chip chip-severity-red" style="margin-left:4px;">บ้านสีแดง</span></div>
                                    </td>
                                    <td class="due-date">ครั้งที่ {{ $last->plan_number }} — {{ \App\Support\ThaiDate::date($last->record->visited_at) }}</td>
                                    <td><a href="{{ route('follow-up-plans.review', $last) }}" class="btn btn-secondary btn-sm">ดูผลล่าสุด / ตัดสินใจ</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <details class="card wb-watch">
        <summary>
            <div class="h2">เฝ้าระวัง: สัญญาณความเสี่ยงที่ยืนยันแล้วล่าสุด <span class="caption">({{ $recentRiskRecords->count() }})</span></div>
            <div class="sub">พยาบาลยืนยันความเสี่ยงจากการวิเคราะห์ของ AI แล้ว — ต้องพิจารณาดำเนินการต่อ (กดเพื่อดูรายการ)</div>
        </summary>
        <div class="risk-list">
            @forelse ($recentRiskRecords as $record)
                <div class="risk-item">
                    <div class="info">
                        <div class="row1">
                            <span class="name">{{ $record->plan->referral->patient->name }}</span>
                            <span class="patient-hn">HN {{ $record->plan->referral->patient->hn }}</span>
                            <span class="chip chip-risk">พบความเสี่ยง</span>
                        </div>
                        <div class="snippet">{{ Str::limit($record->decision_notes ?: $record->raw_notes, 120) }}</div>
                        <div class="meta">ยืนยันความเสี่ยงโดย {{ $record->confirmer?->name }} เมื่อ {{ \App\Support\ThaiDate::dateTime($record->confirmed_at) }}</div>
                    </div>
                    <div class="actions">
                        <a class="btn btn-secondary btn-sm" href="{{ route('follow-up-plans.review', $record->plan) }}">ดูรายละเอียด</a>
                    </div>
                </div>
            @empty
                <div class="caption" style="padding:0 var(--space-5) var(--space-5);">ยังไม่มีสัญญาณเสี่ยงที่ยืนยันแล้ว</div>
            @endforelse
        </div>
    </details>
</x-app-layout>
