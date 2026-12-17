{{--
    สถานพยาบาลที่ส่งต่อ — แสดงเมื่อพยาบาลเลือก "ส่งต่อ" (บังคับเลือกจากรายการ หรือพิมพ์ชื่อเอง)
    ใช้ทั้งฟอร์มยืนยันการตัดสินใจและฟอร์มแอดมินแก้ไข
    ส่ง: $id (id ของกล่อง), $show (แสดงอยู่หรือไม่), $suggestions (ผลจาก HealthFacilityFinder::suggestionsFor — null = ฟีเจอร์ยังไม่พร้อม),
         $selectedCode / $selectedName (ค่าที่เลือกอยู่เดิม)
    ระบบเสนอรายชื่อจากทะเบียนสถานพยาบาลตามที่อยู่ผู้ป่วย (ไม่ใช้ AI เดา) — พยาบาลเป็นคนเลือกและยืนยันเสมอ
--}}
@if ($suggestions !== null)
    @php
        $selectedCode = old('refer_facility_code', $selectedCode ?? null);
        $selectedName = old('refer_facility_name', $selectedName ?? null);
        $selectedPhone = old('refer_facility_phone', $selectedPhone ?? null);
        $local = $suggestions['local'];
        $district = $suggestions['district'];
        $listed = $local->merge($district);
        // สถานพยาบาลที่เลือกไว้เดิมแต่ไม่อยู่ในรายการเสนอ (เช่น ค้นหามา) — ยังต้องแสดงเป็นตัวเลือกที่เลือกอยู่
        $extra = ($selectedCode && ! $listed->contains('code', $selectedCode))
            ? \App\Models\HealthFacility::where('code', $selectedCode)->first()
            : null;
    @endphp
    <div class="field-group refer-facility" id="{{ $id }}" data-search-url="{{ route('health-facilities.search') }}" @if (! $show) hidden @endif>
        <span class="label">สถานพยาบาลที่ส่งต่อ <span class="req">*</span></span>
        <span class="hint" style="display:block;margin-bottom:var(--space-2);">
            ส่งให้ รพ.สต./โรงพยาบาลใกล้บ้านลงไปดูแลต่อ — เมื่อยืนยัน ทีมเราจะหยุดนัดที่เหลือและปิดเคสเป็น "ส่งต่อสถานพยาบาล"
            @if ($suggestions['label'] !== '')
                · ระบบเสนอรายชื่อจากที่อยู่ผู้ป่วย: <strong>{{ $suggestions['label'] }}</strong>
            @endif
        </span>
        @error('refer_facility_name')<p class="error-text" style="display:block;">{{ $message }}</p>@enderror
        @error('refer_facility_code')<p class="error-text" style="display:block;">{{ $message }}</p>@enderror

        <div class="rf-list" style="display:flex;flex-direction:column;gap:6px;">
            @if ($local->isNotEmpty())
                <span class="caption" style="font-weight:700;">ในตำบลเดียวกับผู้ป่วย</span>
                @foreach ($local as $f)
                    @include('follow-up._refer-facility-option', ['f' => $f, 'selectedCode' => $selectedCode])
                @endforeach
            @endif
            @if ($district->isNotEmpty())
                <span class="caption" style="font-weight:700;margin-top:6px;">โรงพยาบาลในอำเภอเดียวกัน</span>
                @foreach ($district as $f)
                    @include('follow-up._refer-facility-option', ['f' => $f, 'selectedCode' => $selectedCode])
                @endforeach
            @endif
            @if ($local->isEmpty() && $district->isEmpty())
                <span class="caption">ไม่พบสถานพยาบาลในทะเบียนที่ตรงกับที่อยู่ผู้ป่วย — ค้นหาด้านล่าง หรือพิมพ์ชื่อเอง</span>
            @endif
            @if ($extra)
                <span class="caption" style="font-weight:700;margin-top:6px;">ที่เลือกไว้</span>
                @include('follow-up._refer-facility-option', ['f' => $extra, 'selectedCode' => $selectedCode])
            @endif
            <div class="rf-picked" style="display:flex;flex-direction:column;gap:6px;"></div>
        </div>

        <div style="margin-top:var(--space-3);">
            <label>ค้นหาสถานพยาบาลอื่น (ชื่อ/ตำบล/อำเภอ เช่น "รพ.สต.บ้านแก่ง")</label>
            <input type="search" class="rf-search" autocomplete="off" placeholder="พิมพ์อย่างน้อย 2 ตัวอักษร">
            <div class="rf-results" style="display:flex;flex-direction:column;gap:6px;margin-top:6px;"></div>
        </div>

        <div style="margin-top:var(--space-3);">
            <label>หรือพิมพ์ชื่อสถานพยาบาลเอง (กรณีไม่มีในทะเบียน เช่น ต่างเขตสุขภาพ)</label>
            <input type="text" name="refer_facility_name" class="rf-name" maxlength="255" value="{{ $selectedCode ? '' : $selectedName }}" placeholder="เช่น รพ.สต.บ้านตัวอย่าง อ.ตัวอย่าง จ.ตัวอย่าง">
        </div>

        <div style="margin-top:var(--space-3);">
            <label>เบอร์โทรสถานพยาบาล <span class="hint" style="display:inline;margin:0;">(ไม่บังคับ — ทะเบียนทางการไม่มีเบอร์ กรอกครั้งแรกแล้วระบบจำไว้ให้ครั้งต่อไป)</span></label>
            @error('refer_facility_phone')<p class="error-text" style="display:block;">{{ $message }}</p>@enderror
            <input type="tel" name="refer_facility_phone" class="rf-phone" maxlength="50" inputmode="tel" value="{{ $selectedPhone }}" placeholder="เช่น 056-123456 ต่อ 12">
        </div>
    </div>

    @once
        <script>
            (function () {
                function optionHtml(box, f) {
                    var label = document.createElement('label');
                    label.className = 'choice-opt';
                    label.style.cssText = 'display:flex;gap:8px;align-items:flex-start;font-weight:400;cursor:pointer;';
                    var input = document.createElement('input');
                    input.type = 'radio'; input.name = 'refer_facility_code'; input.value = f.code; input.dataset.phone = f.phone || '';
                    input.style.cssText = 'width:auto;flex:none;margin-top:4px;';
                    var span = document.createElement('span');
                    var b = document.createElement('strong'); b.textContent = f.name;
                    var small = document.createElement('span'); small.className = 'caption'; small.style.display = 'block';
                    small.textContent = f.kind + ' · ' + f.place + (f.phone ? ' · โทร ' + f.phone : '');
                    span.appendChild(b); span.appendChild(small);
                    label.appendChild(input); label.appendChild(span);
                    return label;
                }

                function init(box) {
                    var nameInput = box.querySelector('.rf-name');
                    var phoneInput = box.querySelector('.rf-phone');
                    var search = box.querySelector('.rf-search');
                    var results = box.querySelector('.rf-results');
                    var picked = box.querySelector('.rf-picked');
                    var timer = null;

                    // เลือกจากรายการ = ล้างชื่อที่พิมพ์เอง / พิมพ์ชื่อเอง = ยกเลิกที่เลือกจากรายการ (เลือกได้อย่างใดอย่างหนึ่ง)
                    box.addEventListener('change', function (e) {
                        if (e.target && e.target.name === 'refer_facility_code') {
                            nameInput.value = '';
                            phoneInput.value = e.target.dataset.phone || '';   // เติมเบอร์ที่ทีมเคยกรอกไว้ (ถ้ามี) — แก้ได้
                        }
                    });
                    nameInput.addEventListener('input', function () {
                        if (nameInput.value.trim() === '') return;
                        box.querySelectorAll('input[name="refer_facility_code"]').forEach(function (r) { r.checked = false; });
                    });

                    search.addEventListener('input', function () {
                        clearTimeout(timer);
                        var q = search.value.trim();
                        if (q.length < 2) { results.innerHTML = ''; return; }
                        timer = setTimeout(function () {
                            fetch(box.dataset.searchUrl + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                                .then(function (r) { return r.ok ? r.json() : { results: [] }; })
                                .then(function (data) {
                                    results.innerHTML = '';
                                    if (!data.results.length) {
                                        var none = document.createElement('span'); none.className = 'caption';
                                        none.textContent = 'ไม่พบในทะเบียน — พิมพ์ชื่อเองด้านล่างได้';
                                        results.appendChild(none); return;
                                    }
                                    data.results.forEach(function (f) {
                                        var row = document.createElement('button');
                                        row.type = 'button'; row.className = 'btn btn-secondary btn-sm';
                                        row.style.cssText = 'text-align:left;justify-content:flex-start;white-space:normal;';
                                        row.textContent = f.name + ' — ' + f.kind + ' · ' + f.place;
                                        row.addEventListener('click', function () {
                                            var opt = optionHtml(box, f);
                                            picked.appendChild(opt);
                                            opt.querySelector('input').checked = true;
                                            nameInput.value = '';
                                            phoneInput.value = f.phone || '';
                                            results.innerHTML = ''; search.value = '';
                                        });
                                        results.appendChild(row);
                                    });
                                })
                                .catch(function () { results.innerHTML = ''; });
                        }, 300);
                    });
                }

                document.addEventListener('DOMContentLoaded', function () { document.querySelectorAll('.refer-facility').forEach(init); });
            })();
        </script>
    @endonce
@endif
