<x-app-layout>
    <x-slot name="header">บันทึก Refer ใหม่</x-slot>

    <x-er-refer-styles />

    @php
        $docRows = old('doctors', $defaults['doctors']);
        $docRows = collect(is_array($docRows) ? $docRows : [])
            ->map(fn ($d) => ['role' => ($d['role'] ?? 'staff') === 'intern' ? 'intern' : 'staff', 'name' => (string) ($d['name'] ?? '')])
            ->values()->all();
        if (! $docRows) {
            $docRows = $defaults['doctors'];
        }
        $oldStatus = old('patient_status', 'civilian');
        $oldUnit = old('military_unit');
        $oldAllergy = old('drug_allergy', 'none');
        $oldZone = old('zone');
        $has = fn (string $k) => $errors->has($k);
    @endphp

    <div class="er-page">
        <div class="page-head">
            <div class="crumb"><a href="{{ route('er-refers.index') }}">ติดตาม Refer out</a> / บันทึก Refer ใหม่</div>
            <h1 class="h1">บันทึกการ Refer ผู้ป่วยออกจาก ER</h1>
            <div class="sub">ใช้โครงเดียวกับใบส่งต่อเคส — ส่วนที่มีป้าย "เฉพาะ Refer out" เป็นข้อมูลตามแบบฟอร์มกระดาษของห้องฉุกเฉิน ช่องที่มี <span class="req">*</span> จำเป็นต้องกรอก</div>
        </div>

        @include('er-refers._errors')

        <form id="referForm" class="call-steps" method="POST" action="{{ route('er-refers.store') }}" autocomplete="off">
            @csrf

            {{-- 1) ข้อมูลการส่งต่อ --}}
            <section class="card q-card" aria-labelledby="fa-t">
                <div class="card-head"><div><div class="h2" id="fa-t"><span class="qn sq">1</span>ข้อมูลการส่งต่อ <span class="sec-tag">เฉพาะ Refer out</span></div><div class="sub">ประเภท โรงพยาบาลปลายทาง และเวลาตามแบบฟอร์มกระดาษของ ER</div></div></div>
                <div class="g12">
                    <div class="field c4 @if($has('refer_type')) has-error @endif"><label for="f-type">ประเภทการส่งต่อ <span class="req">*</span></label>
                        <select id="f-type" name="refer_type" required>
                            <option value="">— เลือกประเภทการส่งต่อ —</option>
                            @foreach ($options['referTypes'] as $v => $l)<option value="{{ $v }}" @selected(old('refer_type') === $v)>{{ $l }}</option>@endforeach
                        </select><x-er-field-error name="refer_type" /></div>
                    <div class="field c4 @if($has('destination_hospital')) has-error @endif"><label for="f-hosp">รพ.ปลายทาง <span class="req">*</span></label>
                        <input type="text" id="f-hosp" name="destination_hospital" value="{{ old('destination_hospital') }}" maxlength="255" required placeholder="เช่น รพ.มหาราชนครราชสีมา"><x-er-field-error name="destination_hospital" /></div>
                    <div class="field c4 @if($has('referred_at')) has-error @endif"><label for="f-rt">วัน-เวลา Refer <span class="req">*</span></label>
                        <input type="datetime-local" id="f-rt" name="referred_at" value="{{ old('referred_at', $defaults['referred_at']) }}" required><x-er-field-error name="referred_at" /></div>
                    <div class="field c4 @if($has('er_visit_time')) has-error @endif"><label for="f-vt">เวลาที่ Visit ER <span class="req">*</span></label>
                        <input type="time" id="f-vt" name="er_visit_time" value="{{ old('er_visit_time', $defaults['er_visit_time']) }}" required><x-er-field-error name="er_visit_time" /></div>
                    <div class="field c4 @if($has('er_shift')) has-error @endif"><label for="f-shift">เวรที่ Visit ER</label>
                        <select id="f-shift" name="er_shift">
                            <option value="">— ให้ระบบกำหนดจากเวลา Visit ER —</option>
                            @foreach ($options['shifts'] as $v => $l)<option value="{{ $v }}" @selected(old('er_shift') === $v)>{{ $l }}</option>@endforeach
                        </select>
                        <span class="hint" id="shiftHint">เช้า 08:00–15:59 · บ่าย 16:00–23:59 · ดึก 00:00–07:59 (เลือกเองได้ถ้าต่างจากนี้)</span><x-er-field-error name="er_shift" /></div>
                    <div class="field c12 @if($has('doctors')) has-error @endif" role="group" aria-labelledby="doc-l">
                        <span class="label" id="doc-l">แพทย์เวร Consult <span class="req">*</span></span>
                        <div class="doc-list" id="docList"><noscript>ต้องเปิดใช้งาน JavaScript เพื่อกรอกรายชื่อแพทย์เวร</noscript></div>
                        <div class="doc-foot"><button type="button" class="btn btn-secondary btn-sm" id="addDoc">+ เพิ่มแพทย์</button>
                            <span class="hint" id="docHint">มี Intern ได้ 1 คน และต้องมี Staff อย่างน้อย 1 คน (เพิ่ม Staff ได้หลายคน)</span></div>
                        <x-er-field-error name="doctors" />
                        @foreach ($errors->get('doctors.*') as $docErr)<div class="er-err">{{ $docErr[0] }}</div>@endforeach
                    </div>
                </div>
            </section>

            {{-- 2) ข้อมูลผู้ป่วย --}}
            <section class="card q-card" aria-labelledby="fb-t">
                <div class="card-head"><div><div class="h2" id="fb-t"><span class="qn sq">2</span>ข้อมูลผู้ป่วย</div><div class="sub">ระบุตัวตน สถานะและสิทธิการรักษา ที่อยู่ และผู้ติดต่อ</div></div></div>

                <div class="fgroup">
                    <div class="fg-h">ระบุตัวตน</div>
                    <div class="g12">
                        <div class="field c3 @if($has('hn')) has-error @endif"><label for="f-hn">HN <span class="req">*</span></label><input type="text" id="f-hn" name="hn" value="{{ old('hn') }}" maxlength="20" required><x-er-field-error name="hn" /></div>
                        <div class="field c3 @if($has('id_card')) has-error @endif"><label for="f-cid">เลขบัตรประชาชน</label><input type="text" id="f-cid" name="id_card" value="{{ old('id_card') }}" inputmode="numeric" maxlength="17" placeholder="13 หลัก (ใส่ขีดได้)"><x-er-field-error name="id_card" /></div>
                        <div class="field c4 @if($has('patient_name')) has-error @endif"><label for="f-name">ชื่อ-นามสกุล <span class="req">*</span></label><input type="text" id="f-name" name="patient_name" value="{{ old('patient_name') }}" maxlength="255" required><x-er-field-error name="patient_name" /></div>
                        <div class="field c2 @if($has('age')) has-error @endif"><label for="f-age">อายุ (ปี) <span class="req">*</span></label><input type="number" id="f-age" name="age" min="0" max="130" inputmode="numeric" value="{{ old('age') }}" required><x-er-field-error name="age" /></div>
                    </div>
                </div>

                <div class="fgroup">
                    <div class="fg-h">สถานะและสิทธิการรักษา</div>
                    <div class="g12">
                        <div class="field c4 @if($has('patient_status')) has-error @endif"><label for="f-status">สถานะผู้ป่วย <span class="req">*</span></label>
                            <select id="f-status" name="patient_status" required>
                                @foreach ($options['patientStatuses'] as $v => $l)<option value="{{ $v }}" @selected($oldStatus === $v)>{{ $l }}</option>@endforeach
                            </select><x-er-field-error name="patient_status" /></div>
                        <div class="field c4 @if($has('military_unit') || $has('military_unit_other')) has-error @endif {{ $oldStatus === 'civilian' ? 'hide' : '' }}" id="unitField"><label for="f-unit">หน่วยต้นสังกัด <span class="req">*</span></label>
                            <select id="f-unit" name="military_unit">
                                <option value="">— เลือกหน่วยต้นสังกัด —</option>
                                @foreach ($options['militaryUnits'] as $u)<option value="{{ $u }}" @selected($oldUnit === $u)>{{ $u }}</option>@endforeach
                                <option value="other" @selected($oldUnit === 'other')>อื่นๆ (ระบุ)</option>
                            </select>
                            <input type="text" id="f-unit-other" name="military_unit_other" value="{{ old('military_unit_other') }}" maxlength="255" placeholder="ระบุหน่วยต้นสังกัด" style="margin-top:var(--space-2)" @if($oldUnit !== 'other') hidden @endif>
                            <span class="hint" id="unitHint">ระบุหน่วยต้นสังกัดของผู้ป่วย</span><x-er-field-error name="military_unit" /><x-er-field-error name="military_unit_other" /></div>
                        <div class="field c4 @if($has('coverage_type')) has-error @endif"><label for="f-right">สิทธิการรักษา</label>
                            <select id="f-right" name="coverage_type">
                                <option value="">— เลือกสิทธิการรักษา —</option>
                                @foreach ($options['coverageTypes'] as $c)<option value="{{ $c }}" @selected(old('coverage_type') === $c)>{{ $c }}</option>@endforeach
                            </select><x-er-field-error name="coverage_type" /></div>
                        <div class="field c4 @if($has('drug_allergy')) has-error @endif"><label for="f-alg">ประวัติแพ้ยา <span class="req">*</span></label>
                            <select id="f-alg" name="drug_allergy" required>
                                @foreach ($options['allergies'] as $v => $l)<option value="{{ $v }}" @selected($oldAllergy === $v)>{{ $l }}</option>@endforeach
                            </select>
                            <span class="hint">ต้องเลือกทุกครั้ง — ถ้าไม่ทราบให้เลือก "ไม่ทราบประวัติแพ้ยา"</span><x-er-field-error name="drug_allergy" /></div>
                        <div class="field c8 @if($has('drug_allergy_detail')) has-error @endif {{ $oldAllergy === 'allergic' ? '' : 'hide' }}" id="algField"><label for="f-alg-d">ชื่อยาและอาการที่แพ้ <span class="req">*</span></label>
                            <input type="text" id="f-alg-d" name="drug_allergy_detail" value="{{ old('drug_allergy_detail') }}" maxlength="255" placeholder="ระบุชื่อยา และอาการที่แพ้ เช่น Penicillin — ผื่นขึ้น"><x-er-field-error name="drug_allergy_detail" /></div>
                    </div>
                </div>

                <div class="fgroup">
                    <div class="fg-h">ที่อยู่และเขตรับผิดชอบ</div>
                    <div class="g12">
                        <div class="field c12 @if($has('address_line')) has-error @endif"><label for="f-house">ที่อยู่</label><input type="text" id="f-house" name="address_line" value="{{ old('address_line') }}" maxlength="255" placeholder="เช่น 12/3 หมู่ 1 ถ.สายตัวอย่าง">
                            <span class="hint">ระบุหมู่ให้ชัด เช่น "หมู่ 1" หรือ "ม.1" — ระบบใช้ตรวจว่าอยู่ในเขตรับผิดชอบหรือไม่</span><x-er-field-error name="address_line" /></div>
                        <div class="field c4 @if($has('sub_district')) has-error @endif"><label for="f-sub">ตำบล/แขวง <span class="req">*</span></label><input type="text" id="f-sub" name="sub_district" value="{{ old('sub_district') }}" maxlength="100" required placeholder="พิมพ์ชื่อตำบล"><x-er-field-error name="sub_district" /></div>
                        <div class="field c4 @if($has('district')) has-error @endif"><label for="f-amp">อำเภอ/เขต</label><input type="text" id="f-amp" name="district" value="{{ old('district') }}" maxlength="100"><x-er-field-error name="district" /></div>
                        <div class="field c4 @if($has('province')) has-error @endif"><label for="f-prov">จังหวัด</label><input type="text" id="f-prov" name="province" value="{{ old('province') }}" maxlength="100"><x-er-field-error name="province" /></div>
                        <div class="c12 @if($has('zone')) has-error @endif">
                            <div class="zone-box" id="zoneBox" aria-live="polite"><span class="chip chip-neutral">ยังไม่ระบุเขต</span><span>พิมพ์ตำบล เพื่อให้ระบบตรวจเขตจากที่อยู่</span></div>
                            <div id="zoneManual" style="margin-top:var(--space-3)">
                                <span class="label" id="lbZm" style="font-size:13.5px;font-weight:700;display:block;margin-bottom:var(--space-2)">เขตพื้นที่ <span class="req">*</span></span>
                                <div id="zoneRadios">
                                    <div class="choice-row" role="radiogroup" aria-labelledby="lbZm">
                                        <label class="choice-opt box"><input type="radio" name="zone" value="in_area" @checked($oldZone === 'in_area')> ในเขต</label>
                                        <label class="choice-opt box"><input type="radio" name="zone" value="out_area" @checked($oldZone === 'out_area')> นอกเขต</label>
                                    </div>
                                </div>
                                <label class="choice-opt" id="zoneOverrideWrap" style="margin-top:var(--space-3);font-size:13px;color:var(--color-neutral-700);"><input type="checkbox" name="zone_override" value="1" id="zoneOverride" @checked(old('zone_override'))> ปรับเขตเอง (ใช้เมื่อที่อยู่จริงไม่ตรงกับที่ระบบตรวจพบ)</label>
                            </div>
                            <x-er-field-error name="zone" />
                        </div>
                    </div>
                </div>

                <div class="fgroup">
                    <div class="fg-h">ญาติ/ผู้ติดต่อ</div>
                    <div class="g12">
                        <div class="field c4 @if($has('relative_name')) has-error @endif"><label for="f-cg">ชื่อญาติ/ผู้ติดต่อ</label><input type="text" id="f-cg" name="relative_name" value="{{ old('relative_name') }}" maxlength="255"><x-er-field-error name="relative_name" /></div>
                        <div class="field c4 @if($has('relative_relation')) has-error @endif"><label for="f-rel">ความสัมพันธ์กับผู้ป่วย</label>
                            <select id="f-rel" name="relative_relation">
                                <option value="">— เลือกความสัมพันธ์ —</option>
                                @foreach ($options['relations'] as $r)<option value="{{ $r }}" @selected(old('relative_relation') === $r)>{{ $r }}</option>@endforeach
                            </select><x-er-field-error name="relative_relation" /></div>
                        <div class="field c4 @if($has('contact_phone')) has-error @endif"><label for="f-tel">เบอร์โทรศัพท์ที่ติดต่อได้ <span class="req">*</span></label><input type="tel" id="f-tel" name="contact_phone" value="{{ old('contact_phone') }}" maxlength="30" required><span class="hint">เบอร์ของญาติหรือผู้ป่วย — ใช้แสดงในรายการติดตาม</span><x-er-field-error name="contact_phone" /></div>
                    </div>
                </div>
            </section>

            {{-- 3) อาการและการรักษา --}}
            <section class="card q-card" aria-labelledby="fc-t">
                <div class="card-head"><div><div class="h2" id="fc-t"><span class="qn sq">3</span>อาการและการรักษา</div><div class="sub">อาการสำคัญ การวินิจฉัย สถานะการรักษาเดิม และเหตุผลการส่งต่อ</div></div></div>
                <div class="fgroup">
                    <div class="fg-h">อาการและการวินิจฉัย</div>
                    <div class="g12">
                        <div class="field c12 @if($has('chief_complaint')) has-error @endif"><label for="f-cc">อาการสำคัญ (CC) <span class="req">*</span></label><input type="text" id="f-cc" name="chief_complaint" value="{{ old('chief_complaint') }}" required><x-er-field-error name="chief_complaint" /></div>
                        <div class="field c6 @if($has('diagnosis')) has-error @endif"><label for="f-dx">การวินิจฉัยโรค (Dx) <span class="req">*</span></label><input type="text" id="f-dx" name="diagnosis" value="{{ old('diagnosis') }}" required placeholder="เช่น Acute STEMI, Acute ischemic stroke"><x-er-field-error name="diagnosis" /></div>
                        <div class="field c6 @if($has('underlying_disease')) has-error @endif"><label for="f-ud">โรคประจำตัว (U/D)</label><input type="text" id="f-ud" name="underlying_disease" value="{{ old('underlying_disease') }}" placeholder="เว้นว่างได้หากไม่มี">
                            <div class="tag-row">
                                @foreach (['เบาหวาน (DM)', 'ความดันโลหิตสูง (HT)', 'ไขมันในเลือดสูง (DLP)', 'โรคหัวใจ'] as $tag)
                                    <button type="button" class="btn btn-secondary btn-sm ud-tag" data-tag="{{ $tag }}">{{ $tag }}</button>
                                @endforeach
                            </div><x-er-field-error name="underlying_disease" /></div>
                    </div>
                </div>
                <div class="fgroup">
                    <div class="fg-h">สถานะการรักษาเดิมและเหตุผลการส่งต่อ <span class="sec-tag">เฉพาะ Refer out</span></div>
                    <div class="g12">
                        <div class="field c6 @if($has('prior_care_hospital')) has-error @endif"><label for="f-oh">รักษาที่ รพ. ใด</label>
                            <input type="text" id="f-oh" name="prior_care_hospital" value="{{ old('prior_care_hospital') }}" maxlength="255"><x-er-field-error name="prior_care_hospital" /></div>
                        <div class="field c6 @if($has('prior_care_status')) has-error @endif"><span class="label" id="lbTx">ลักษณะการรักษา</span>
                            <div class="seg-row" role="radiogroup" aria-labelledby="lbTx">
                                <label class="choice-opt box"><input type="radio" name="prior_care_status" value="" @checked(! old('prior_care_status'))> ไม่ระบุ</label>
                                @foreach ($options['priorCare'] as $v => $l)
                                    <label class="choice-opt box"><input type="radio" name="prior_care_status" value="{{ $v }}" @checked(old('prior_care_status') === $v)> {{ $l }}</label>
                                @endforeach
                            </div><x-er-field-error name="prior_care_status" /></div>
                        <div class="field c12 @if($has('refer_reason')) has-error @endif"><label for="f-why">เหตุผลการส่งต่อ <span class="req">*</span></label>
                            <textarea id="f-why" name="refer_reason" required>{{ old('refer_reason') }}</textarea><x-er-field-error name="refer_reason" /></div>
                    </div>
                </div>
            </section>

            {{-- 4) กำหนดติดตามครั้งที่ 1 --}}
            <section class="card q-card" aria-labelledby="fd-t">
                <div class="card-head"><div><div class="h2" id="fd-t"><span class="qn sq">4</span>กำหนดติดตามครั้งที่ 1 <span class="sec-tag">เฉพาะ Refer out</span></div><div class="sub">ระบบตั้งให้อัตโนมัติ แก้ไขได้ตามความเหมาะสม</div></div></div>
                <div class="g12">
                    <div class="c12"><div class="banner">
                        <div class="banner-text"><div class="h3">ระบบจะตั้งกำหนดติดตามครั้งที่ 1 ภายใน {{ $defaults['first_due_hours'] }} ชม. หลัง Refer</div><p>แจ้งเตือนในหน้ารายการเมื่อเกินกำหนด — พยาบาล ER ติดต่อ รพ.ปลายทางและบันทึกผลการติดตามด้วยตนเอง</p></div>
                    </div></div>
                    <div class="field c4 @if($has('first_due_at')) has-error @endif"><label for="f-due">วัน-เวลากำหนดติดตามครั้งที่ 1 (แก้ไขได้)</label><input type="datetime-local" id="f-due" name="first_due_at" value="{{ old('first_due_at') }}"><span class="hint" id="dueHint">ค่าเริ่มต้น = เวลา Refer + {{ $defaults['first_due_hours'] }} ชม.</span><x-er-field-error name="first_due_at" /></div>
                    <div class="field c4 end"><button type="button" class="btn btn-secondary" id="resetDue">ตั้งกลับเป็น Refer + {{ $defaults['first_due_hours'] }} ชม.</button></div>
                    <div class="c12 {{ $oldStatus === 'military' ? '' : 'hide' }}" id="milNote"><div class="note info" style="margin:0"><b>ผู้ป่วยกำลังพล — มีติดตามครั้งที่ 2 ด้วย</b> หลังบันทึกผลติดตามครั้งที่ 1 พยาบาลเลือกวัน-เวลานัดติดตามครั้งที่ 2 เอง (ยังไม่มีเกณฑ์กำหนด ระบบไม่คำนวณกำหนดและไม่แจ้งเกินกำหนดให้) ผู้ป่วยสถานะอื่นติดตามครั้งเดียว</div></div>
                </div>
            </section>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-lg">บันทึก Refer และตั้งกำหนดติดตาม</button>
                <a href="{{ route('er-refers.index') }}" class="btn btn-secondary btn-lg">ยกเลิก</a>
            </div>
        </form>
    </div>

    <script>
        (function () {
            var $ = function (id) { return document.getElementById(id); };
            var FIRST_H = {{ (int) $defaults['first_due_hours'] }};
            var MAX_DOCS = {{ (int) $options['maxDoctors'] }};
            var docRows = @json($docRows);
            var ZONE_URL = @json(route('er-refers.zone-lookup'));
            var TRASH = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/></svg>';
            function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
            function pad(n) { return String(n).padStart(2, '0'); }
            function toLocal(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes()); }
            function dur(h) { h = Math.abs(h); var t = Math.round(h * 10) / 10; if (t >= 24) { var d = Math.floor(t / 24), r = Math.round(t - d * 24); return r ? d + ' วัน ' + r + ' ชม.' : d + ' วัน'; } return (Number.isInteger(t) ? t : t.toFixed(1)) + ' ชม.'; }

            /* ---- แพทย์เวร Consult: Intern ≤ 1, Staff ≥ 1 (กติกาจริงตรวจที่ server อีกชั้น) ---- */
            var docList = $('docList'), addBtn = $('addDoc'), docHint = $('docHint');
            function syncDocNames() {
                docList.querySelectorAll('.doc-row').forEach(function (row, i) {
                    row.querySelector('select').name = 'doctors[' + i + '][role]';
                    row.querySelector('input').name = 'doctors[' + i + '][name]';
                });
            }
            function renderDocs() {
                var staffN = docRows.filter(function (r) { return r.role === 'staff'; }).length;
                var internN = docRows.filter(function (r) { return r.role === 'intern'; }).length;
                docList.innerHTML = '<div class="doc-head" aria-hidden="true"><span>ตำแหน่ง</span><span>ชื่อแพทย์</span><span></span></div>' + docRows.map(function (r, i) {
                    var lockStaff = r.role === 'staff' && staffN <= 1;
                    var internBlocked = r.role !== 'intern' && internN >= 1;
                    return '<div class="doc-row r-' + r.role + '">' +
                        '<select data-i="' + i + '" aria-label="ตำแหน่งแพทย์ คนที่ ' + (i + 1) + '">' +
                        '<option value="staff"' + (r.role === 'staff' ? ' selected' : '') + '>Staff (อาจารย์/แพทย์ประจำ)</option>' +
                        '<option value="intern"' + (r.role === 'intern' ? ' selected' : '') + (internBlocked ? ' disabled' : '') + '>Intern' + (internBlocked ? ' (มีแล้ว 1 คน)' : '') + '</option></select>' +
                        '<input type="text" data-i="' + i + '" value="' + esc(r.name) + '" maxlength="255" placeholder="เช่น นพ.สมชาย ใจดี" aria-label="ชื่อแพทย์ คนที่ ' + (i + 1) + '">' +
                        '<button type="button" class="doc-del" data-i="' + i + '" aria-label="ลบแพทย์คนที่ ' + (i + 1) + '"' + (lockStaff ? ' disabled title="ต้องมี Staff อย่างน้อย 1 คน"' : ' title="ลบแถว"') + '>' + TRASH + '</button></div>';
                }).join('');
                addBtn.disabled = docRows.length >= MAX_DOCS;
                docHint.textContent = internN ? 'มี Intern ครบ 1 คนแล้ว — แถวที่เพิ่มต่อไปเป็น Staff · ต้องมี Staff อย่างน้อย 1 คน' : 'ยังไม่มี Intern — เปลี่ยนตำแหน่งเป็น Intern ได้ 1 แถว · ต้องมี Staff อย่างน้อย 1 คน';
                syncDocNames();
            }
            docList.addEventListener('input', function (e) { if (e.target.matches('input[data-i]')) docRows[+e.target.dataset.i].name = e.target.value; });
            docList.addEventListener('change', function (e) {
                if (!e.target.matches('select[data-i]')) return;
                var i = +e.target.dataset.i, role = e.target.value, prev = docRows[i].role;
                if (role === 'intern' && docRows.some(function (r, j) { return j !== i && r.role === 'intern'; })) { docHint.textContent = 'มี Intern ได้ไม่เกิน 1 คน'; }
                else {
                    docRows[i].role = role;
                    if (!docRows.some(function (r) { return r.role === 'staff'; })) { docRows[i].role = prev; docHint.textContent = 'ต้องมี Staff อย่างน้อย 1 คน'; }
                }
                renderDocs();
                var s = docList.querySelector('select[data-i="' + i + '"]'); if (s) s.focus();
            });
            docList.addEventListener('click', function (e) {
                var b = e.target.closest('.doc-del'); if (!b || b.disabled) return;
                docRows.splice(+b.dataset.i, 1); renderDocs(); addBtn.focus();
            });
            addBtn.addEventListener('click', function () {
                docRows.push({ role: 'staff', name: '' }); renderDocs();
                var ins = docList.querySelectorAll('input[data-i]'); ins[ins.length - 1].focus();
            });
            renderDocs();

            /* ---- เวร Visit ER จากเวลา (เลือกทับเองได้) ---- */
            var vt = $('f-vt'), shift = $('f-shift'), shiftTouched = !!shift.value;
            shift.addEventListener('change', function () { shiftTouched = true; });
            function autoShift() {
                if (shiftTouched || !vt.value) return;
                var h = parseInt(vt.value.slice(0, 2), 10);
                shift.value = (h >= 8 && h < 16) ? 'morning' : (h >= 16 ? 'afternoon' : 'night');
            }
            vt.addEventListener('input', autoShift); vt.addEventListener('change', autoShift); autoShift();

            /* ---- สถานะผู้ป่วย → หน่วยต้นสังกัด / แพ้ยา ---- */
            var HINTS = { military: 'ระบุหน่วยต้นสังกัดของผู้ป่วย', military_family: 'ครอบครัวกำลังพล: ระบุหน่วยต้นสังกัดของผู้มีสิทธิ (กำลังพล)', military_pensioner: 'ทหารบำนาญ: ระบุหน่วยต้นสังกัดเดิมก่อนปลดเกษียณ', military_pensioner_family: 'ครอบครัวทหารบำนาญ: ระบุหน่วยต้นสังกัดของผู้มีสิทธิ (ทหารบำนาญ)' };
            function onMil() {
                var st = $('f-status').value, on = st !== 'civilian';
                $('unitField').classList.toggle('hide', !on);
                $('f-unit').required = on;
                $('f-unit-other').hidden = !(on && $('f-unit').value === 'other');
                $('f-unit-other').required = on && $('f-unit').value === 'other';
                $('milNote').classList.toggle('hide', st !== 'military');
                $('unitHint').textContent = HINTS[st] || 'ระบุหน่วยต้นสังกัดของผู้ป่วย';
            }
            $('f-status').addEventListener('change', onMil); $('f-unit').addEventListener('change', onMil); onMil();
            function onAlg() { var y = $('f-alg').value === 'allergic'; $('algField').classList.toggle('hide', !y); $('f-alg-d').required = y; if (!y) $('f-alg-d').value = ''; }
            $('f-alg').addEventListener('change', onAlg); onAlg();
            document.querySelectorAll('.ud-tag').forEach(function (b) {
                b.addEventListener('click', function () { var i = $('f-ud'), t = b.dataset.tag; if (i.value.indexOf(t) === -1) i.value = i.value.trim() ? i.value.trim().replace(/,\s*$/, '') + ', ' + t : t; });
            });

            /* ---- เขต: เรียก er-refers.zone-lookup (ตัวเดียวกับ ZoneResolver ฝั่ง server) ---- */
            var detected = null, seq = 0, timer = null;
            var radios = document.querySelectorAll('input[name="zone"]'), override = $('zoneOverride');
            function curZone() { var c = document.querySelector('input[name="zone"]:checked'); return c ? c.value : ''; }
            function setZone(v) { radios.forEach(function (r) { r.checked = (r.value === v); }); }
            function renderZone(label) {
                var z = curZone(), box = $('zoneBox');
                var chip = z === 'in_area' ? '<span class="chip chip-inzone">ในเขต</span>' : (z === 'out_area' ? '<span class="chip chip-outzone">นอกเขต</span>' : '<span class="chip chip-neutral">ยังไม่ระบุเขต</span>');
                var txt = label || 'พิมพ์ตำบล เพื่อให้ระบบตรวจเขตจากที่อยู่';
                if (z === 'in_area') txt += ' — ส่งต่อเยี่ยมบ้านได้หลังติดตามครบถ้วน';
                else if (z === 'out_area') txt += ' — ติดตามทางโทรศัพท์ ไม่ส่งต่อเยี่ยมบ้าน';
                box.innerHTML = chip + '<span>' + esc(txt) + '</span>';
            }
            var lastLabel = '';
            function syncLock() {
                var locked = detected !== null && !override.checked;
                if (locked) setZone(detected);
                $('zoneRadios').classList.toggle('zone-lock', locked);
                $('zoneOverrideWrap').classList.toggle('hide', detected === null);
                if (detected === null) { override.checked = false; }
                renderZone(lastLabel);
            }
            radios.forEach(function (r) { r.addEventListener('change', function () { renderZone(lastLabel); }); });
            override.addEventListener('change', syncLock);
            function lookup() {
                var sub = $('f-sub').value.trim();
                var mySeq = ++seq;
                if (!sub) { detected = null; lastLabel = ''; syncLock(); return; }
                var p = new URLSearchParams({ sub_district: sub, district: $('f-amp').value.trim(), province: $('f-prov').value.trim(), address: $('f-house').value.trim() });
                fetch(ZONE_URL + '?' + p.toString(), { headers: { 'Accept': 'application/json' } })
                    .then(function (res) { return res.json(); })
                    .then(function (d) {
                        if (mySeq !== seq) return;
                        var was = detected;
                        detected = d.zone || null;
                        if (detected === null && was !== null) setZone('');
                        lastLabel = d.label || '';
                        syncLock();
                    })
                    .catch(function () { if (mySeq !== seq) return; detected = null; lastLabel = 'ตรวจเขตอัตโนมัติไม่สำเร็จ — กรุณาเลือกเขตเอง'; syncLock(); });
            }
            function schedule() { clearTimeout(timer); timer = setTimeout(lookup, 400); }
            ['f-sub', 'f-amp', 'f-prov', 'f-house'].forEach(function (id) { $(id).addEventListener('input', schedule); $(id).addEventListener('change', lookup); $(id).addEventListener('blur', lookup); });
            if ($('f-sub').value.trim()) lookup(); else syncLock();

            /* ---- กำหนดติดตามครั้งที่ 1 = Refer + 48 ชม. (เกิน = เตือน ไม่ห้าม) ---- */
            var rt = $('f-rt'), due = $('f-due'), dueHint = $('dueHint'), dueTouched = !!due.value;
            function setDue() { var d = new Date(rt.value || Date.now()); if (isNaN(d)) return; due.value = toLocal(new Date(d.getTime() + FIRST_H * 3600000)); dueHint.textContent = 'ค่าเริ่มต้น = เวลา Refer + ' + FIRST_H + ' ชม.'; dueHint.style.color = ''; }
            function checkDue() {
                var a = new Date(rt.value), b = new Date(due.value);
                if (isNaN(a) || isNaN(b)) return;
                var h = (b - a) / 3600000;
                if (h > FIRST_H) { dueHint.textContent = 'เกินเกณฑ์ ' + FIRST_H + ' ชม. หลัง Refer (' + dur(h) + ') — ควรมีเหตุผลเฉพาะ'; dueHint.style.color = 'var(--color-warning)'; }
                else { dueHint.textContent = 'ห่างจากเวลา Refer ' + dur(h); dueHint.style.color = ''; }
            }
            if (!due.value) setDue(); else checkDue();
            rt.addEventListener('change', function () { if (!dueTouched) setDue(); else checkDue(); });
            due.addEventListener('input', function () { dueTouched = true; checkDue(); });
            $('resetDue').addEventListener('click', function () { dueTouched = false; setDue(); });
        })();
    </script>
</x-app-layout>
