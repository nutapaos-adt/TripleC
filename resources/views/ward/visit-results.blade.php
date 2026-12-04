<x-app-layout>
    <x-slot name="header">ติดตามผลการเยี่ยม</x-slot>

    @php
        $chip = function (string $key, string $label) use ($counts, $outcome) {
            $active = $outcome === $key || ($key === 'all' && ! $outcome);
            $query = array_filter(array_merge(request()->query(), ['outcome' => $key === 'all' ? null : $key, 'page' => null]));

            return [
                'href' => route('ward.visit-results', $query),
                'label' => $label.' ('.($counts[$key] ?? 0).')',
                'active' => $active,
            ];
        };
        $chips = [
            $chip('all', 'ทั้งหมด'),
            $chip('risk', 'พบความเสี่ยง'),
            $chip('normal', 'ปกติ ไม่พบความเสี่ยง'),
            $chip('closed', 'ปิดเคสแล้ว'),
        ];
    @endphp

    <div class="page-head">
        <h1 class="h1">ติดตามผลการเยี่ยม{{ auth()->user()->isWardStaff() ? ' — หอ '.(auth()->user()->ward?->name ?? '—') : '' }}</h1>
        <div class="sub">สื่อสารอาการของผู้ป่วยหลังได้รับการเยี่ยม — เคสที่ทีมเยี่ยมบ้านลงพื้นที่/โทรติดตามแล้วอย่างน้อย 1 ครั้ง แสดงทุกเคสรวมทั้งเคสที่ปกติดี กด "ดูผลการเยี่ยม" เพื่ออ่านอาการ ผลประเมิน และการตัดสินใจของพยาบาลทุกครั้งที่เยี่ยม</div>
    </div>

    <div class="btn-row">
        @foreach ($chips as $c)
            <a href="{{ $c['href'] }}" class="btn btn-sm {{ $c['active'] ? 'btn-primary' : 'btn-secondary' }}">{{ $c['label'] }}</a>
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

    <div class="card">
        <div class="card-head">
            <div class="h2">รายการเคส</div>
            <div class="sub">{{ $rows->total() }} รายการ</div>
        </div>
        <div class="card-body">
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>ผู้ป่วย</th>
                            <th>ประเภทเคส</th>
                            <th>เยี่ยมล่าสุด</th>
                            <th>อาการหลังเยี่ยมล่าสุด</th>
                            <th>นัดถัดไป</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            @php
                                $referral = $row['referral'];
                                $latestPlan = $row['latest_plan'];
                            @endphp
                            <tr>
                                <td>
                                    <div class="patient-name">{{ $referral->patient->name }}</div>
                                    <div class="patient-hn">HN {{ $referral->patient->hn }}</div>
                                </td>
                                <td>
                                    <span class="chip chip-casetype">{{ $referral->caseType?->name ?? '—' }}</span>
                                </td>
                                <td>
                                    <div class="due-date">{{ \App\Support\ThaiDate::date($row['latest_visited_at']) ?? '—' }}</div>
                                    <div class="caption">{{ $row['latest_record']->method === 'home_visit' ? 'ลงพื้นที่เยี่ยมบ้าน' : 'โทรติดตาม' }}</div>
                                </td>
                                <td style="max-width:380px;">
                                    @if ($row['is_risk'])
                                        <span class="chip chip-risk">พบความเสี่ยง</span>
                                    @elseif ($row['is_closed'])
                                        <span class="chip chip-closed">ปิดเคสแล้ว</span>
                                    @else
                                        <span class="chip chip-success">ปกติ ไม่พบความเสี่ยง</span>
                                    @endif
                                    @foreach (array_slice($row['latest_record']->attentionPoints(), 0, 3) as $point)
                                        <span class="chip {{ $point['level'] === 'critical' ? 'chip-risk' : 'chip-warning' }}">{{ $point['text'] }}</span>
                                    @endforeach
                                    <div class="caption" style="margin-top:4px;">{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', (string) $row['latest_record']->raw_notes), 110) }}</div>
                                </td>
                                <td class="due-date">{{ $row['next_plan'] ? \App\Support\ThaiDate::date($row['next_plan']->due_date) : '—' }}</td>
                                <td style="text-align:right;">
                                    <a href="{{ route('ward.visit-results.show', $referral) }}" class="btn btn-secondary btn-sm">ดูผลการเยี่ยม</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" style="text-align:center;color:var(--color-neutral-500);padding:var(--space-8) 0;">{{ $q !== '' ? 'ไม่พบผู้ป่วยที่ตรงกับ "'.$q.'" ในรายการที่ได้รับการเยี่ยมแล้ว' : 'ไม่พบรายการที่ตรงกับเงื่อนไข' }}
                                    @if ($q !== '')
                                        <div class="caption" style="margin-top:6px;">หน้านี้แสดงเฉพาะเคสที่ทีมเยี่ยมบ้านลงพื้นที่/โทรติดตามแล้วอย่างน้อย 1 ครั้ง · ถ้าผู้ป่วยยังไม่เคยได้รับการเยี่ยม ให้ค้นในหน้า <a href="{{ route('referrals.index', ['q' => $q]) }}">รายการเคส</a></div>
                                    @endif</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div style="margin-top:var(--space-4);">
                {{ $rows->links() }}
            </div>
        </div>
    </div>
</x-app-layout>
