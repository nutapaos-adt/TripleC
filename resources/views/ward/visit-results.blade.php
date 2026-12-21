<x-app-layout>
    <x-slot name="header">ติดตามผลการเยี่ยม</x-slot>

    <x-results-styles />
    @php
        $pill = function (string $key, string $label, ?string $color = null) use ($counts, $outcome) {
            $active = $outcome === $key || ($key === 'all' && ! $outcome);
            $query = array_filter(array_merge(request()->query(), ['outcome' => $key === 'all' ? null : $key, 'page' => null]));

            return ['href' => route('ward.visit-results', $query), 'label' => $label, 'n' => $counts[$key] ?? 0, 'active' => $active, 'color' => $color];
        };
        $pills = [
            $pill('all', 'ทั้งหมด'),
            $pill('risk', 'พบความเสี่ยง', 'var(--color-risk)'),
            $pill('watch', 'เฝ้าระวัง', 'var(--color-warning)'),
            $pill('normal', 'ปกติ', 'var(--color-success)'),
            $pill('closed', 'ปิดเคสแล้ว'),
        ];
    @endphp

    <div class="page-head">
        <h1 class="h1">ติดตามผลการเยี่ยม{{ auth()->user()->isWardStaff() ? ' — หอ '.(auth()->user()->ward?->name ?? '—') : '' }}</h1>
        <div class="sub">สื่อสารอาการของผู้ป่วยหลังได้รับการเยี่ยม — เคสที่ทีมเยี่ยมบ้านลงพื้นที่/โทรติดตามแล้วอย่างน้อย 1 ครั้ง แสดงทุกเคสรวมทั้งเคสที่ปกติดี กด "ดูผลการเยี่ยม" เพื่ออ่านอาการ ผลประเมิน และการตัดสินใจของพยาบาลทุกครั้งที่เยี่ยม</div>
    </div>

    <div class="rs-filters">
        @foreach ($pills as $p)
            <a href="{{ $p['href'] }}" class="rs-fpill {{ $p['active'] ? 'on' : '' }}">{{ $p['label'] }}<span class="n" @if ($p['color']) style="color:{{ $p['color'] }}" @endif>{{ $p['n'] }}</span></a>
        @endforeach
    </div>

    <div class="card">
        <div class="card-body" style="padding-top:var(--space-5);">
            <form method="GET" action="{{ route('ward.visit-results') }}" class="grid-row cols-3" style="align-items:end;">
                <input type="hidden" name="outcome" value="{{ $outcome }}">
                <div class="field" style="margin-bottom:0;">
                    <label for="q">ค้นหาผู้ป่วย (ชื่อ หรือ HN)</label>
                    <input type="text" id="q" name="q" value="{{ $q }}" class="input" placeholder="ชื่อผู้ป่วย หรือ HN">
                </div>
                <div class="field" style="margin-bottom:0;">
                    <label for="month">เดือนที่เยี่ยมล่าสุด</label>
                    <select id="month" name="month" class="input">
                        <option value="">ทุกเดือน</option>
                        @for ($m = 1; $m <= 12; $m++)
                            <option value="{{ $m }}" @selected((string) $month === (string) $m)>{{ \App\Support\ThaiDate::monthName($m) }}</option>
                        @endfor
                    </select>
                </div>
                <div class="field" style="margin-bottom:0;">
                    <label for="year">ปีที่เยี่ยมล่าสุด</label>
                    <select id="year" name="year" class="input">
                        <option value="">ทุกปี</option>
                        @for ($y = now()->year; $y >= now()->year - 5; $y--)
                            <option value="{{ $y }}" @selected((string) $year === (string) $y)>{{ \App\Support\ThaiDate::year($y) }}</option>
                        @endfor
                    </select>
                </div>
                <div class="field" style="margin-bottom:0;grid-column:1 / -1;">
                    <button type="submit" class="btn btn-primary btn-sm">ค้นหา</button>
                    <a href="{{ route('ward.visit-results') }}" class="btn btn-secondary btn-sm">ล้างตัวกรอง</a>
                </div>
            </form>
        </div>
    </div>

    <div class="caption">{{ $rows->total() }} รายการ</div>

    <div style="display:flex;flex-direction:column;gap:var(--space-3);">
        @forelse ($rows as $row)
            @php
                $referral = $row['referral'];
                $record = $row['latest_record'];
                $tone = match ($row['outcome']) { 'risk' => 'risk', 'watch' => 'watch', 'normal' => 'ok', default => '' };
                $initials = mb_substr(preg_replace('/^(นางสาว|นาย|นาง|ด\.ช\.|ด\.ญ\.|เด็กชาย|เด็กหญิง|น\.ส\.)\s*/u', '', $referral->patient->name), 0, 2);
            @endphp
            <div class="card rs-pcard {{ $tone }}">
                <div class="rs-av {{ $tone }}">{{ $initials }}</div>
                <div class="mid">
                    <div>
                        <strong>{{ $referral->patient->name }}</strong>
                        <span class="caption">HN {{ $referral->patient->hn }} · {{ $referral->caseType?->name ?? '—' }}</span>
                    </div>
                    <div style="margin-top:4px;">
                        @if ($row['is_risk'])
                            <span class="chip chip-risk">พบความเสี่ยง</span>
                        @elseif ($row['is_closed'])
                            <span class="chip chip-closed">ปิดเคสแล้ว</span>
                        @elseif ($row['outcome'] === 'watch')
                            <span class="chip chip-warning">เฝ้าระวัง</span>
                        @else
                            <span class="chip chip-success">ปกติ ไม่พบความเสี่ยง</span>
                        @endif
                        @foreach (array_slice($record->attentionPoints(), 0, 3) as $point)
                            <span class="chip {{ $point['level'] === 'critical' ? 'chip-risk' : 'chip-warning' }}">{{ $point['text'] }}</span>
                        @endforeach
                        @if ($referral->patient->hasActualAddress())
                            <span class="chip chip-warning" title="ทีมพบที่อยู่จริงที่ต่างจากที่หอส่งมา — ดูรายละเอียดในผลการเยี่ยม">ที่อยู่จริงต่างจากที่ส่งมา</span>
                        @endif
                    </div>
                    <div class="caption" style="margin-top:4px;">“{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', (string) $record->raw_notes), 110) }}”</div>
                </div>
                <div class="side">
                    <div class="caption">เยี่ยมล่าสุด {{ \App\Support\ThaiDate::date($row['latest_visited_at']) ?? '—' }} · {{ $record->method === 'home_visit' ? 'ลงพื้นที่' : 'โทร' }}</div>
                    @if ($row['next_plan'])
                        <span class="chip chip-method">นัดถัดไป {{ \App\Support\ThaiDate::date($row['next_plan']->due_date) }}</span>
                    @elseif (! $row['is_closed'])
                        <span class="chip chip-neutral">ยังไม่มีนัดถัดไป</span>
                    @endif
                    <div style="margin-top:4px;">
                        <a href="{{ route('ward.visit-results.show', $referral) }}" class="btn btn-secondary btn-sm">ดูผลการเยี่ยม ›</a>
                    </div>
                </div>
            </div>
        @empty
            <div class="card" style="text-align:center;color:var(--color-neutral-500);padding:var(--space-8);">
                {{ $q !== '' ? 'ไม่พบผู้ป่วยที่ตรงกับ "'.$q.'" ในรายการที่ได้รับการเยี่ยมแล้ว' : 'ไม่พบรายการที่ตรงกับเงื่อนไข' }}
                @if ($q !== '')
                    <div class="caption" style="margin-top:6px;">หน้านี้แสดงเฉพาะเคสที่ทีมเยี่ยมบ้านลงพื้นที่/โทรติดตามแล้วอย่างน้อย 1 ครั้ง · ถ้าผู้ป่วยยังไม่เคยได้รับการเยี่ยม ให้ค้นในหน้า <a href="{{ route('referrals.index', ['q' => $q]) }}">รายการเคส</a></div>
                @endif
            </div>
        @endforelse
    </div>

    <div style="margin-top:var(--space-2);">
        {{ $rows->links() }}
    </div>
</x-app-layout>
