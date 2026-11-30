{{-- การ์ดเคสในทะเบียนตอบกลับ (ส่วนที่ 6.1 และ 6.2): ต้องส่ง $row และ $n --}}
    @php
        $caseLong = max(mb_strlen((string) $row['ward_concern']), mb_strlen((string) $row['visit_result']), mb_strlen((string) $row['diagnosis'])) > 900;
    @endphp
    <div class="case-card {{ $caseLong ? 'case-long' : '' }}">
        @include('reports.partials.case-head', ['row' => $row, 'n' => $n])
        <div class="case-cols">
            <div class="case-col">
                <span class="col-title">ข้อมูลผู้ป่วย</span>
                @include('reports.partials.case-patient', ['row' => $row])
            </div>
            <div class="case-col">
                <span class="col-title">ประเด็นที่ต้องการติดตาม</span>
                <div class="txt">{{ $row['ward_concern'] ?: '—' }}</div>
            </div>
            <div class="case-col">
                <span class="col-title">ผลการเยี่ยม</span>
                <div class="txt">{{ $row['visit_result'] ?: 'ยังไม่มีผลการเยี่ยม' }}</div>
            </div>
        </div>
    </div>
    @if ($caseLong)
        {{-- เคสยาว: ตอนพิมพ์ใช้ตารางจริง (หัวตารางซ้ำเองทุกหน้า) — หัวบนสุด .cp-top เป็นหัวปกติและทึบ ทับหัวตารางของหน้าแรกไว้ ส่วนหน้าถัดไปจะเห็นหัวตารางที่มี "(ต่อ)" --}}
        <div class="case-print">
            <div class="cp-top">
                @include('reports.partials.case-head', ['row' => $row, 'n' => $n])
                <div class="cp-titles"><span>ข้อมูลผู้ป่วย</span><span>ประเด็นที่ต้องการติดตาม</span><span>ผลการเยี่ยม</span></div>
            </div>
            <table class="case-print-table">
                <colgroup><col style="width:30%"><col style="width:30%"><col style="width:40%"></colgroup>
                <thead>
                    <tr><th class="cpt-th" colspan="3">
                        <div class="cpt-name"><span class="case-no">{{ $n }}</span><span class="case-name">{{ $row['patient_name'] }}</span></div>
                        <div class="cp-titles"><span>ข้อมูลผู้ป่วย (ต่อ)</span><span>ประเด็นที่ต้องการติดตาม (ต่อ)</span><span>ผลการเยี่ยม (ต่อ)</span></div>
                    </th></tr>
                </thead>
                <tbody>
                    <tr>
                        <td><div class="case-col">@include('reports.partials.case-patient', ['row' => $row])</div></td>
                        <td><div class="case-col"><div class="txt">{{ $row['ward_concern'] ?: '—' }}</div></div></td>
                        <td><div class="case-col"><div class="txt">{{ $row['visit_result'] ?: 'ยังไม่มีผลการเยี่ยม' }}</div></div></td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endif
