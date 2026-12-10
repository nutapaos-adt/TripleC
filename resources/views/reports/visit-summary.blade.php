<x-app-layout>
    <x-slot name="header">สรุปข้อมูลสำคัญงานเยี่ยมบ้าน</x-slot>

    <style>
        .vs{--p900:#0B3C47;--p800:#14606E;--p700:#17707F;--p600:#1F8596;--p500:#3D9DAD;--p300:#A7D3DB;--p100:#DFF0F3;--p50:#F1F6F7;--n900:#12262C;--n700:#3F5760;--n500:#58707A;--n300:#B9CBD2;--n200:#D9E4E8;--n100:#EBF2F4;--risk:#B42318;--risk-t:#FDECEA;--warn:#8F5F0A;--warn-t:#FEF1D6;--ok:#1F7A3A;--ok-t:#E2F5E8;--amber:#D9A22B;--r-lg:14px;--r-md:10px;--sh:0 1px 2px rgba(18,38,44,.06),0 2px 8px rgba(18,38,44,.05);display:flex;flex-direction:column;gap:18px;color:var(--n900)}
        .vs *{box-sizing:border-box}
        .vs .cap{font-size:12.5px;color:var(--n500)}
        .vs .vcard{background:#fff;border:1px solid var(--n200);border-radius:var(--r-lg);box-shadow:var(--sh);padding:16px 18px}
        .vs .vh2{font-size:16.5px;font-weight:700;margin:0}
        .vs .vsec{font-size:13px;font-weight:700;color:var(--p700);margin:6px 0 0;display:flex;align-items:center;gap:8px}
        .vs .vsec::after{content:"";flex:1;height:1px;background:var(--n200)}
        .vs .vchip{display:inline-flex;align-items:center;font-size:12px;border-radius:999px;padding:1px 9px;white-space:nowrap}
        .vs .cr{background:var(--risk-t);color:var(--risk)}.vs .cw{background:var(--warn-t);color:var(--warn)}.vs .cs{background:var(--ok-t);color:var(--ok)}.vs .cn{background:var(--n100);color:var(--n700)}
        .vs .vtoolbar{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px}
        .vs .kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:12px}
        @media(max-width:1000px){.vs .kpis{grid-template-columns:repeat(2,1fr)}}
        .vs .kpi{background:#fff;border:1px solid var(--n200);border-radius:var(--r-lg);box-shadow:var(--sh);padding:12px 14px;display:flex;flex-direction:column;gap:2px}
        .vs .kpi .k{font-size:12.5px;color:var(--n500)}
        .vs .kpi .v{font-size:30px;font-weight:700;line-height:1.15}
        .vs .kpi .v small{font-size:14px;font-weight:600;color:var(--n500);margin-left:3px}
        .vs .kpi svg{margin-top:4px}
        .vs .grid2{display:grid;grid-template-columns:1fr 1fr;gap:16px}
        .vs .grid3{display:grid;grid-template-columns:repeat(3,1fr);gap:16px}
        @media(max-width:1000px){.vs .grid2,.vs .grid3{grid-template-columns:1fr}.vs .span2{grid-column:auto!important}}
        .vs .mc{display:flex;flex-direction:column;gap:6px}
        .vs .mc .head{display:flex;justify-content:space-between;align-items:flex-start;gap:8px}
        .vs .mc .big{font-size:26px;font-weight:700;line-height:1.1}
        .vs .mc .big small{font-size:13px;color:var(--n500);font-weight:600;margin-left:4px}
        .vs .legend{display:flex;gap:12px;flex-wrap:wrap;font-size:12.5px;color:var(--n700)}
        .vs .legend i{display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:5px;vertical-align:-1px}
        .vs .bar{height:14px;border-radius:7px;background:var(--n100);overflow:hidden;position:relative}
        .vs .bar>span{display:block;height:100%}
        .vs .goal{position:absolute;top:-3px;bottom:-3px;width:2px;background:var(--n900)}
        .vs .stack{display:flex;height:26px;border-radius:8px;overflow:hidden;background:var(--n100)}
        .vs .stack span{display:flex;align-items:center;justify-content:center;font-size:12px;color:#fff;font-weight:700}
        .vs .vrow{display:flex;align-items:center;gap:10px}
        .vs .vrow .lb{width:150px;font-size:13px;color:var(--n700)}
        .vs .vrow .val{width:64px;text-align:right;font-weight:700;font-size:13.5px}
        .vs details.fold{border:1px solid var(--n200);border-radius:var(--r-md);overflow:hidden;background:#fff}
        .vs details.fold>summary{background:var(--p50);padding:10px 14px;font-weight:700;cursor:pointer}
        .vs details.fold>div{padding:14px}
        .vs .fyw{overflow-x:auto}
        .vs table.fy{width:100%;border-collapse:collapse;font-size:12.5px;margin-top:6px}
        .vs table.fy th{background:var(--n100);padding:9px 6px;white-space:nowrap;text-align:center;color:var(--n500);font-weight:600;border-bottom:1px solid var(--n300)}
        .vs table.fy th:first-child{text-align:left}
        .vs table.fy td{padding:10px 6px;vertical-align:top;border-bottom:1px solid var(--n100);text-align:center;white-space:nowrap}
        .vs table.fy td.nm{text-align:left;white-space:normal;min-width:300px;max-width:380px}
        .vs table.fy td.nm small{display:block;margin-top:2px;font-size:11px;color:var(--n500)}
        .vs table.fy td.dim{color:var(--n300)}
        .vs table.fy td.low{color:var(--risk);font-weight:700}
        .vs table.fy tr.need td{background:var(--warn-t);color:var(--warn)}
        .vs table.fy tr.need td.nm small{color:var(--warn)}
    </style>

    <div class="vs">
        <div class="vtoolbar">
            <div>
                <h1 class="h1" style="margin:0;">สรุปข้อมูลสำคัญงานเยี่ยมบ้าน</h1>
                <div class="cap">ภาพรวมผลงานและการดูแลต่อเนื่อง — {{ $periodLabel }}{{ $periodType === 'month' ? ' (เทียบกับเดือนก่อน)' : '' }}</div>
            </div>
            <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                <div class="btn-row" style="margin-top:0;">
                    @foreach (['month' => 'รายเดือน', 'quarter' => 'รายไตรมาส', 'year' => 'รายปี'] as $type => $label)
                        @php
                            $defaultValueForType = match ($type) {
                                'quarter' => array_key_last($quarterOptions),
                                'year' => array_key_last($yearOptions),
                                default => array_key_last($monthOptions),
                            };
                        @endphp
                        <a href="{{ route('reports.visit-summary', ['period_type' => $type, 'period_value' => $defaultValueForType]) }}"
                           class="btn btn-sm {{ $periodType === $type ? 'btn-primary' : 'btn-secondary' }}">{{ $label }}</a>
                    @endforeach
                </div>
                <form method="GET" action="{{ route('reports.visit-summary') }}">
                    <input type="hidden" name="period_type" value="{{ $periodType }}">
                    <select name="period_value" onchange="this.form.submit()">
                        @php
                            $currentOptions = match ($periodType) {
                                'quarter' => $quarterOptions,
                                'year' => $yearOptions,
                                default => $monthOptions,
                            };
                        @endphp
                        @foreach ($currentOptions as $value => $label)
                            <option value="{{ $value }}" @selected($value === $periodValue)>{{ $label }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
        </div>

        <section class="kpis" id="kpis" aria-label="สรุปตัวเลขหลัก"></section>

        <div class="vsec">การส่งเยี่ยมและความทันเวลา</div>
        <div class="grid2">
            <div class="vcard">
                <span class="vh2">จำนวนการส่งเยี่ยมรายเดือน</span>
                <div class="cap" style="margin-bottom:8px;">6 เดือนล่าสุด แยกในเขต/นอกเขต</div>
                <svg id="trend" viewBox="0 0 520 210" width="100%"></svg>
                <div class="legend"><span><i style="background:var(--p700)"></i>ในเขต</span><span><i style="background:var(--p300)"></i>นอกเขต</span></div>
            </div>
            <div class="vcard" style="display:flex;flex-direction:column;gap:12px;">
                <span class="vh2">ความทันเวลาเยี่ยมครั้งแรก</span>
                <div class="cap" id="timelyCap"></div>
                <div class="stack" id="timely"></div>
                <div class="legend"><span><i style="background:var(--ok)"></i>ใน 5 วัน (ด่วน)</span><span><i style="background:var(--p600)"></i>ใน 14 วัน</span><span><i style="background:var(--amber)"></i>ใน 30 วัน</span><span><i style="background:var(--risk)"></i>เกิน 30 วัน</span><span><i style="background:var(--n300)"></i>ยังไม่เยี่ยม</span></div>
                <div class="vsec" style="margin-top:2px;">เทียบเป้าหมายตัวชี้วัด</div>
                <div id="compare" style="display:flex;flex-direction:column;gap:12px;"></div>
            </div>
        </div>

        <div class="vsec">ที่มาและประเภทผู้ป่วยที่ส่งเยี่ยม</div>
        <div class="grid3">
            <div class="vcard mc">
                <div class="head"><span class="vh2">ในเขต / นอกเขต</span></div>
                <div style="display:flex;align-items:center;gap:14px;"><svg id="dz" viewBox="0 0 120 120" width="116"></svg><div class="legend" id="dzLegend" style="flex-direction:column;gap:5px;"></div></div>
            </div>
            <div class="vcard mc"><div class="head"><span class="vh2">ตามหอผู้ป่วยต้นทาง</span></div><div id="hw"></div></div>
            <div class="vcard mc"><div class="head"><span class="vh2">ตามประเภทผู้ป่วย</span></div><div id="hc"></div></div>
            <div class="vcard mc"><div class="head"><span class="vh2">ตามสถานะผู้ป่วย</span></div><div id="hs"></div></div>
            <div class="vcard mc span2" style="grid-column:span 2;">
                <div class="head"><span class="vh2">เยี่ยมตาม Clinical Tracer</span></div>
                <div class="cap">นับตามแท็กในใบส่งต่อ (1 รายอาจเข้าเงื่อนไขมากกว่า 1 แท็ก)</div>
                <div id="ht"></div>
            </div>
        </div>

        <div class="vsec">การดูแลต่อเนื่อง</div>
        <div class="grid3">
            <div class="vcard mc">
                <div class="head"><span class="vh2">ติดตามตรงนัด</span></div>
                <div class="cap">สัดส่วนนัดที่เยี่ยม/โทรได้ภายในวันนัดหรือก่อน</div>
                <div class="big" id="onsched"></div>
                <svg id="l1" viewBox="0 0 300 80" width="100%"></svg>
            </div>
            <div class="vcard mc">
                <div class="head"><span class="vh2">ผลการตัดสินใจของพยาบาล</span></div>
                <div class="cap" id="decCap"></div>
                <div style="display:flex;align-items:center;gap:14px;"><svg id="donut" viewBox="0 0 120 120" width="116"></svg><div class="legend" id="decLegend" style="flex-direction:column;gap:5px;"></div></div>
            </div>
            <div class="vcard mc">
                <div class="head"><span class="vh2">ส่งกลับ/เข้ารักษาซ้ำหลังจำหน่าย</span></div>
                <div class="cap">ผู้ป่วยที่กลับมาให้ตึกส่งเข้าระบบอีกครั้งภายใน 28 วันหลังวันจำหน่ายของใบเดิม — พยาบาลตอบ "ใช่/ไม่ใช่" ในหน้ายืนยันแผนดูแล · ไม่นับรายที่ไปรักษา รพ.อื่น</div>
                <div class="big" id="rd"></div>
                <div class="cap" id="rdCap"></div>
            </div>
        </div>

        <div class="vsec">ความเสี่ยงและความพึงพอใจ</div>
        <div class="grid2">
            <div class="vcard">
                <span class="vh2">พบความเสี่ยงจากการเยี่ยม</span>
                <div class="cap" style="margin-bottom:6px;">สัดส่วนการเยี่ยมที่พยาบาลยืนยันว่าพบความเสี่ยง — 6 เดือนล่าสุด</div>
                <svg id="risk" viewBox="0 0 520 170" width="100%"></svg>
                <div class="cap" id="riskCap"></div>
            </div>
            <div class="vcard">
                <span class="vh2">ความพึงพอใจ</span>
                <div class="cap" style="margin-bottom:6px;">อัตราความพึงพอใจของผู้รับบริการเยี่ยมบ้าน เป้า &gt; 80% — ปีงบประมาณนี้</div>
                <svg id="sat" viewBox="0 0 520 170" width="100%"></svg>
            </div>
        </div>

        <details class="fold">
            <summary>การดูแลแบบประคับประคอง (Palliative Care) ▾</summary>
            <div>
                <div class="grid3">
                    <div class="vcard mc"><div class="head"><span class="vh2">จำนวนผู้ป่วย Palliative Care ทั้งหมด</span></div><div class="big" id="palTotal"></div></div>
                    <div class="vcard mc"><div class="head"><span class="vh2">PPS V2</span></div><div id="palPps"></div></div>
                    <div class="vcard mc"><div class="head"><span class="vh2">เสียชีวิต / เสียชีวิตอย่างสงบ</span></div><div class="big" id="palDead"></div><div class="cap">เคส Palliative ที่ปิดด้วยเหตุผล "เสียชีวิต" นับเป็นเสียชีวิตอย่างสงบ</div></div>
                </div>
            </div>
        </details>

        <div class="vsec">ตารางสรุปตัวชี้วัด ปีงบประมาณ</div>
        <div class="vcard"><div class="cap">ตัวเลขสีแดง = ต่ำกว่าเป้า · แถวสีเหลือง = ยังไม่มีข้อมูลให้คำนวณ · เดือนที่ยังไม่ถึงหรือไม่มีข้อมูลแสดง "–"</div><div id="mt"></div></div>
    </div>

    <script>
        (function () {
            var D = @json($vs);
            var NS = 'http://www.w3.org/2000/svg';
            function $(id) { return document.getElementById(id); }
            function el(p, n, a, t) { var e = document.createElementNS(NS, n); for (var k in a) e.setAttribute(k, a[k]); if (t != null) e.textContent = t; p.appendChild(e); return e; }
            function show(v, suf) { return v === null || v === undefined ? '–' : v + (suf || ''); }
            function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
            function chipFor(delta, unit) {
                if (delta === null || delta === undefined) return ['', ''];
                var cls = delta > 0 ? 'cs' : delta < 0 ? 'cw' : 'cn';
                return [(delta > 0 ? '▲ ' : delta < 0 ? '▼ ' : '= ') + Math.abs(delta) + (unit || ''), cls];
            }
            function nums(a) { return a.filter(function (v) { return v !== null && v !== undefined; }); }

            // KPI tiles
            var K = [
                ['ส่งเยี่ยมทั้งหมด', D.kpi.total, 'ราย', chipFor(D.kpi.totalDelta, ' จากเดือนก่อน'), D.trend.total],
                ['ที่ยังติดตามอยู่', D.kpi.active, 'ราย', ['', ''], []],
                ['เยี่ยมครั้งแรกทันกำหนด', D.kpi.firstOnTime, '%', chipFor(D.kpi.firstOnTimeDelta, ' จุด'), D.trend.firstOnTime],
                ['ติดตามตรงนัด', D.kpi.onSchedule, '%', chipFor(D.kpi.onScheduleDelta, ' จุด'), D.trend.onSchedule]
            ];
            K.forEach(function (k, i) {
                var d = document.createElement('div'); d.className = 'kpi';
                d.innerHTML = '<span class="k">' + k[0] + '</span><span class="v">' + (k[1] === null ? '–' : k[1]) + (k[1] === null ? '' : '<small>' + k[2] + '</small>') + '</span><span>' + (k[3][0] ? '<span class="vchip ' + k[3][1] + '">' + k[3][0] + '</span>' : '') + '</span><svg viewBox="0 0 120 28" width="100%" id="sp' + i + '"></svg>';
                $('kpis').appendChild(d);
                var v = k[4].map(function (x) { return x === null ? null : x; });
                var have = nums(v);
                if (have.length >= 2) {
                    var s = $('sp' + i), mx = Math.max.apply(null, have), mn = Math.min.apply(null, have), n = v.length, pts = [];
                    v.forEach(function (y, j) { if (y !== null) pts.push([4 + j * (112 / (n - 1)), 24 - (y - mn) / ((mx - mn) || 1) * 20]); });
                    el(s, 'polyline', { points: pts.map(function (p) { return p.join(','); }).join(' '), fill: 'none', stroke: '#17707F', 'stroke-width': 2 });
                    el(s, 'circle', { cx: pts[pts.length - 1][0], cy: pts[pts.length - 1][1], r: 3, fill: '#17707F' });
                }
            });

            // stacked bars: ส่งเยี่ยมรายเดือน
            (function () {
                var s = $('trend'), a = D.trend['in'], b = D.trend.out, n = a.length, tot = a.map(function (x, i) { return x + b[i]; });
                var mx = Math.max(4, Math.ceil(Math.max.apply(null, tot) / 4) * 4), bw = 46;
                [0, 1, 2, 3, 4].forEach(function (q) { var t = Math.round(mx * q / 4), y = 170 - t / mx * 150; el(s, 'line', { x1: 30, x2: 510, y1: y, y2: y, stroke: '#D9E4E8' }); el(s, 'text', { x: 24, y: y + 4, 'text-anchor': 'end', 'font-size': 11, fill: '#58707A' }, t); });
                D.monthLabels.forEach(function (m, i) {
                    var x = 50 + i * 80, h1 = a[i] / mx * 150, h2 = b[i] / mx * 150;
                    el(s, 'rect', { x: x, y: 170 - h1, width: bw, height: h1, fill: '#17707F', rx: 3 });
                    el(s, 'rect', { x: x, y: 170 - h1 - h2, width: bw, height: h2, fill: '#A7D3DB', rx: 3 });
                    el(s, 'text', { x: x + bw / 2, y: 170 - h1 - h2 - 5, 'text-anchor': 'middle', 'font-size': 12, 'font-weight': 700, fill: '#12262C' }, tot[i]);
                    el(s, 'text', { x: x + bw / 2, y: 190, 'text-anchor': 'middle', 'font-size': 12, fill: '#58707A' }, m);
                });
            })();

            // ความทันเวลา
            (function () {
                var t = D.timely, parts = [[t.within_5, '#1F7A3A'], [t.within_14, '#1F8596'], [t.within_30, '#D9A22B'], [t.over_30, '#B42318'], [t.not_visited, '#B9CBD2']];
                var tot = parts.reduce(function (s, p) { return s + p[0]; }, 0);
                $('timelyCap').textContent = 'นับจากวันส่งต่อถึงวันเยี่ยม/โทรครั้งแรก — ' + tot + ' ราย (ไม่รวม Palliative/ยังไม่ระบุกลุ่ม ที่ไม่มีเกณฑ์วัน)';
                parts.forEach(function (x) { if (!x[0]) return; var sp = document.createElement('span'); sp.style.width = (x[0] / tot * 100) + '%'; sp.style.background = x[1]; sp.textContent = x[0] / tot > 0.05 ? x[0] : ''; $('timely').appendChild(sp); });
                var rows = [
                    ['อัตราการเยี่ยมด่วนในเขตได้รับการเยี่ยมใน 5 วัน (ประสิทธิภาพการดูแลไร้รอยต่อ)', 'เป้า ≥ 100%', D.compare.urgent5, 100, true],
                    ['ร้อยละการตอบกลับการเยี่ยมบ้านภายใน 14 วัน จากการส่งเยี่ยมบ้านทั้งหมด (ประสิทธิภาพการดูแลไร้รอยต่อ)', 'เป้า > 80%', D.compare.within14, 80, false],
                    ['ร้อยละการเยี่ยมครั้งแรกภายใน 30 วัน จากการส่งเยี่ยมบ้านทั้งหมด', 'เป้า > 80%', D.compare.within30, 80, false]
                ];
                rows.forEach(function (r) {
                    var v = r[2], ok = v !== null && (r[4] ? v >= r[3] : v > r[3]), col = v === null ? '#B9CBD2' : ok ? '#1F7A3A' : '#D9A22B';
                    var d = document.createElement('div'); d.className = 'vrow';
                    d.innerHTML = '<span class="lb" style="width:230px">' + esc(r[0]) + '<br><span class="cap">' + r[1] + '</span></span><div class="bar" style="flex:1"><span style="width:' + (v || 0) + '%;background:' + col + '"></span><i class="goal" style="left:calc(' + r[3] + '% - ' + (r[3] === 100 ? 2 : 0) + 'px)"></i></div><span class="val">' + show(v, '%') + '</span>';
                    $('compare').appendChild(d);
                });
            })();

            // donut helper
            function donut(id, data, centerNum, centerLbl) {
                var s = $(id), tot = data.reduce(function (a, x) { return a + x[0]; }, 0), r = 44, c = 2 * Math.PI * r, off = 0;
                if (tot === 0) el(s, 'circle', { cx: 60, cy: 60, r: r, fill: 'none', stroke: '#EBF2F4', 'stroke-width': 20 });
                data.forEach(function (x) { if (!x[0]) return; var len = x[0] / tot * c; el(s, 'circle', { cx: 60, cy: 60, r: r, fill: 'none', stroke: x[1], 'stroke-width': 20, 'stroke-dasharray': len + ' ' + (c - len), 'stroke-dashoffset': -off, transform: 'rotate(-90 60 60)' }); off += len; });
                el(s, 'text', { x: 60, y: 58, 'text-anchor': 'middle', 'font-size': 22, 'font-weight': 700, fill: '#12262C' }, centerNum);
                el(s, 'text', { x: 60, y: 74, 'text-anchor': 'middle', 'font-size': 10.5, fill: '#58707A' }, centerLbl);
            }
            donut('dz', [[D.zone['in'], '#17707F'], [D.zone.out, '#A7D3DB']], D.zone.total, 'ราย');
            $('dzLegend').innerHTML = '<span><i style="background:var(--p700)"></i>ในเขต ' + D.zone['in'] + ' ราย</span><span><i style="background:var(--p300)"></i>นอกเขต ' + D.zone.out + ' ราย</span><span class="cap">นอกเขตตอบกลับแล้ว ' + D.zone.outResponded + ' / ' + D.zone.out + '</span><span class="cap" style="color:var(--risk)">ยังไม่ได้เยี่ยม/ยืนยันแผน ' + D.zone.notVisited + ' ราย</span>';
            var decTot = D.decisions.repeat + D.decisions.refer + D.decisions.close;
            donut('donut', [[D.decisions.repeat, '#17707F'], [D.decisions.refer, '#D9A22B'], [D.decisions.close, '#58707A']], decTot, 'ครั้ง');
            $('decCap').textContent = 'หลังเยี่ยมแต่ละครั้งในช่วงนี้ — ' + decTot + ' ครั้ง';
            $('decLegend').innerHTML = '<span><i style="background:var(--p700)"></i>ติดตามซ้ำ ' + D.decisions.repeat + '</span><span><i style="background:var(--amber)"></i>ส่งต่อ ' + D.decisions.refer + '</span><span><i style="background:var(--n500)"></i>ปิดเคส ' + D.decisions.close + '</span>';

            function hbars(id, data, color) {
                var box = $(id);
                if (!data.length) { box.innerHTML = '<div class="cap">ไม่มีข้อมูลในช่วงเวลานี้</div>'; return; }
                var mx = Math.max.apply(null, data.map(function (d) { return d[1]; })) || 1;
                data.forEach(function (d) {
                    var r = document.createElement('div'); r.className = 'vrow'; r.style.marginBottom = '5px';
                    r.innerHTML = '<span class="lb" style="width:130px;font-size:12.5px">' + esc(d[0]) + '</span><div class="bar" style="flex:1"><span style="width:' + (d[1] / mx * 100) + '%;background:' + color + '"></span></div><span class="val" style="width:36px">' + d[1] + '</span>';
                    box.appendChild(r);
                });
            }
            hbars('hw', D.wards, '#17707F'); hbars('hc', D.caseTypes, '#3D9DAD'); hbars('hs', D.statuses, '#58707A'); hbars('ht', D.tracers, '#1F8596');

            // line chart (ข้ามจุดที่ไม่มีข้อมูล)
            function line(id, vals, opt) {
                var s = $(id), W = opt.w, H = opt.h, pl = 34, pr = 14, pt = 14, pb = 26, n = vals.length, have = nums(vals);
                var tx = opt.labels || [];
                if (!have.length) { el(s, 'text', { x: W / 2, y: H / 2, 'text-anchor': 'middle', 'font-size': 13, fill: '#B9CBD2' }, 'ยังไม่มีข้อมูลในช่วงนี้'); return; }
                var mn = opt.min !== undefined ? opt.min : Math.max(0, Math.floor(Math.min.apply(null, have) / 10) * 10 - 10);
                var mx = opt.max !== undefined ? opt.max : Math.min(100, Math.ceil(Math.max.apply(null, have) / 10) * 10 + 10);
                if (mx === mn) mx = mn + 10;
                var grid = opt.grid || [mn, Math.round((mn + mx) / 2), mx];
                function X(i) { return pl + i * (W - pl - pr) / ((n - 1) || 1); }
                function Y(v) { return H - pb - (v - mn) / (mx - mn) * (H - pb - pt); }
                grid.forEach(function (g) { el(s, 'line', { x1: pl, x2: W - pr, y1: Y(g), y2: Y(g), stroke: '#D9E4E8' }); el(s, 'text', { x: pl - 5, y: Y(g) + 4, 'text-anchor': 'end', 'font-size': 10.5, fill: '#58707A' }, g + (opt.unit || '')); });
                if (opt.goal != null) { el(s, 'line', { x1: pl, x2: W - pr, y1: Y(opt.goal), y2: Y(opt.goal), stroke: '#12262C', 'stroke-dasharray': '5 4' }); el(s, 'text', { x: W - pr, y: Y(opt.goal) - 4, 'text-anchor': 'end', 'font-size': 10.5, fill: '#12262C' }, 'เป้า ' + opt.goal + (opt.unit || '')); }
                var pts = []; vals.forEach(function (v, i) { if (v !== null) pts.push([X(i), Y(v), v, i]); });
                el(s, 'polyline', { points: pts.map(function (p) { return p[0] + ',' + p[1]; }).join(' '), fill: 'none', stroke: opt.color || '#17707F', 'stroke-width': 2.5 });
                pts.forEach(function (p, k) { el(s, 'circle', { cx: p[0], cy: p[1], r: k === pts.length - 1 ? 4.5 : 3, fill: opt.color || '#17707F' }); if (opt.showLabels || k === pts.length - 1) el(s, 'text', { x: p[0], y: p[1] - 8, 'text-anchor': 'middle', 'font-size': 11, 'font-weight': 700, fill: '#12262C' }, p[2] + (opt.unit || '')); });
                tx.forEach(function (m, i) { el(s, 'text', { x: X(i), y: H - 8, 'text-anchor': 'middle', 'font-size': 10.5, fill: '#58707A' }, m); });
            }

            $('onsched').innerHTML = D.kpi.onSchedule === null ? '–' : D.kpi.onSchedule + '<small>% ของ ' + D.kpi.onScheduleTotal + ' นัด</small>';
            line('l1', D.trend.onSchedule, { w: 300, h: 80, unit: '', labels: D.monthLabels });
            line('risk', D.trend.risk, { w: 520, h: 170, min: 0, unit: '%', showLabels: true, color: '#B42318', labels: D.monthLabels });
            $('riskCap').textContent = D.risk.visits ? 'ช่วงนี้ ' + D.risk.count + ' จาก ' + D.risk.visits + ' ครั้ง (' + show(D.risk.pct, '%') + ') · จำนวนครั้งอยู่ในตารางตัวชี้วัด' : 'ช่วงนี้ยังไม่มีการเยี่ยมที่บันทึกผล';
            line('sat', D.satisfaction.values, { w: 520, h: 170, min: 0, max: 100, grid: [0, 50, 80, 100], unit: '%', showLabels: true, goal: 80, labels: D.satisfaction.labels });

            // readmit
            if (!D.readmit.supported) { $('rd').innerHTML = '–'; $('rdCap').textContent = 'ยังไม่เปิดใช้ (ต้องเพิ่มช่องในฐานข้อมูลก่อน)'; }
            else if (!D.readmit.of) { $('rd').innerHTML = '–'; $('rdCap').textContent = 'ช่วงนี้ไม่มีผู้ป่วยที่จำหน่ายแล้วส่งเข้าระบบ'; }
            else { $('rd').innerHTML = D.readmit.count + ' ราย <small style="font-size:14px;font-weight:600;color:var(--n500)">(' + D.readmit.pct + '%)</small>'; $('rdCap').textContent = 'จากผู้ป่วยที่จำหน่ายแล้วส่งเข้าระบบช่วงนี้ ' + D.readmit.of + ' ราย'; }

            // palliative
            $('palTotal').innerHTML = D.palliative.total === null ? '–' : D.palliative.total + '<small>ราย' + (D.palliative.new ? ' · รายใหม่ช่วงนี้ ' + D.palliative.new : '') + '</small>';
            (function () {
                var items = [['70–100%', D.palliative.pps[0], '#1F7A3A'], ['40–60%', D.palliative.pps[1], '#D9A22B'], ['10–30%', D.palliative.pps[2], '#B42318']];
                var mx = Math.max.apply(null, items.map(function (i) { return i[1] || 0; })) || 1;
                items.forEach(function (i) { var r = document.createElement('div'); r.className = 'vrow'; r.innerHTML = '<span class="lb" style="width:90px">' + i[0] + '</span><div class="bar" style="flex:1"><span style="width:' + ((i[1] || 0) / mx * 100) + '%;background:' + i[2] + '"></span></div><span class="val">' + show(i[1]) + '</span>'; $('palPps').appendChild(r); });
            })();
            $('palDead').innerHTML = D.palliative.deceased === null || D.palliative.deceased === 0 ? '–' : D.palliative.deceased + ' ราย <small>(เสียชีวิตอย่างสงบ ' + D.palliative.peaceful + '%)</small>';

            // ตารางปีงบประมาณ
            (function () {
                function good(r, x) { return r.cmp === 'ge' ? x >= r.num : r.cmp === 'gt' ? x > r.num : r.cmp === 'le' ? x <= r.num : r.cmp === 'eq' ? x === r.num : true; }
                var h = '<thead><tr><th>ตัวชี้วัด</th><th>เป้าหมาย</th>' + D.table.months.map(function (m) { return '<th>' + m.label + '</th>'; }).join('') + '<th>ค่าเฉลี่ย</th></tr></thead><tbody>';
                D.table.rows.forEach(function (r) {
                    h += '<tr class="' + (r.has_data ? '' : 'need') + '"><td class="nm">' + esc(r.name) + (r.note ? '<small>' + esc(r.note) + '</small>' : '') + '</td><td>' + esc(r.target) + '</td>';
                    r.values.forEach(function (x) {
                        h += x === null ? '<td class="dim">–</td>' : '<td class="' + (r.cmp && !good(r, x) ? 'low' : '') + '">' + x + (r.percent ? '%' : '') + '</td>';
                    });
                    h += '<td><b>' + (r.average === null ? '–' : r.average + '%') + '</b></td></tr>';
                });
                $('mt').innerHTML = '<div class="fyw"><table class="fy">' + h + '</tbody></table></div>';
            })();
        })();
    </script>
</x-app-layout>
