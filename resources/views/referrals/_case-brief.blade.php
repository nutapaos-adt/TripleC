{{-- สรุปข้อมูลผู้ป่วยจากใบส่งต่อ ให้พยาบาลเห็นครบในหน้าวิเคราะห์แผน (ไม่ต้องสลับไปหน้าใบส่งต่อ) --}}
@php
    $brPatient = $referral->patient;
    $brAge = $brPatient->dob ? $brPatient->dob->age : null;
    $brSource = $referral->source_detail ?: match ($referral->source_type) {
        'ward' => 'หอผู้ป่วย', 'opd' => 'OPD', 'internal_dept' => 'หน่วยงานภายใน รพ.', 'external_hospital' => 'โรงพยาบาลอื่น',
        default => $referral->source_type,
    };
    $brAddress = trim(($brPatient->address ?: '')
        .($brPatient->sub_district ? ' ต.'.$brPatient->sub_district : '')
        .($brPatient->district ? ' อ.'.$brPatient->district : '')
        .($brPatient->province ? ' จ.'.$brPatient->province : ''));
@endphp
<style>
    .case-brief .info-row { padding: var(--space-2) 0; }
    .case-brief .info-row .info-label { width: 150px; }
    @media (max-width: 700px) {
        .case-brief .info-row { flex-direction: column; gap: 2px; }
        .case-brief .info-row .info-label { width: auto; }
        .case-brief .info-value { min-width: 0; overflow-wrap: anywhere; }
        .case-brief .grid-2 { grid-template-columns: minmax(0, 1fr) !important; }
    }
</style>
<div class="card case-brief">
    <div class="card-head">
        <div>
            <div class="h2">ข้อมูลผู้ป่วยจากใบส่งต่อ</div>
            <div class="sub">ใช้ประกอบการตัดสินใจ — ดูรายละเอียดทั้งหมดและแก้ไขได้ที่ <a href="{{ route('referrals.show', $referral) }}">หน้าใบส่งต่อ</a></div>
        </div>
    </div>
    <div class="card-body">
        <div class="grid-2" style="align-items:start;gap:var(--space-5);">
            <div class="info-list">
                <div class="info-row">
                    <div class="info-label">ผู้ป่วย</div>
                    <div class="info-value">{{ $brPatient->name }} · HN {{ $brPatient->hn }}@if ($brAge !== null) · อายุ {{ $brAge }} ปี @endif</div>
                </div>
                <div class="info-row">
                    <div class="info-label">การวินิจฉัยโรค</div>
                    <div class="info-value"><strong>{{ $referral->diagnosis ?: '—' }}</strong></div>
                </div>
                @if ($referral->underlying_disease)
                    <div class="info-row">
                        <div class="info-label">โรคประจำตัว</div>
                        <div class="info-value">{{ $referral->underlying_disease }}</div>
                    </div>
                @endif
                @if ($referral->surgery_history)
                    <div class="info-row">
                        <div class="info-label">การผ่าตัดครั้งนี้</div>
                        <div class="info-value">{{ $referral->surgery_history }}@if ($referral->surgery_date) — {{ \App\Support\ThaiDate::date($referral->surgery_date) }}@endif</div>
                    </div>
                @endif
                @if (! empty($referral->equipment))
                    <div class="info-row">
                        <div class="info-label">อุปกรณ์ของผู้ป่วย</div>
                        <div class="info-value">{{ implode(', ', $referral->equipment) }}</div>
                    </div>
                @endif
                <div class="info-row">
                    <div class="info-label">ประวัติแพ้ยา</div>
                    <div class="info-value">
                        @if ($referral->drugAllergyText())
                            <span class="chip {{ $referral->drugAllergyChipClass() }}">{{ $referral->drugAllergyText() }}</span>
                        @else
                            <span class="caption">ยังไม่ได้สอบถาม</span>
                        @endif
                    </div>
                </div>
                @if ($referral->dischargeVitalsText())
                    <div class="info-row">
                        <div class="info-label">สัญญาณชีพก่อนกลับบ้าน</div>
                        <div class="info-value">{{ $referral->dischargeVitalsText() }}</div>
                    </div>
                @endif
                @if ($referral->initial_pps_score !== null)
                    <div class="info-row">
                        <div class="info-label">PPS Score</div>
                        <div class="info-value">{{ $referral->initial_pps_score }}%</div>
                    </div>
                @endif
            </div>

            <div class="info-list">
                <div class="info-row">
                    <div class="info-label">ส่งต่อจาก</div>
                    <div class="info-value">{{ $brSource }} · โดย {{ $referral->creator?->name ?? '—' }} · {{ \App\Support\ThaiDate::date($referral->created_at) }}</div>
                </div>
                @if ($referral->admit_date || $referral->discharge_date || $referral->encounter_date || $referral->opd_followup_date)
                    <div class="info-row">
                        <div class="info-label">วันที่สำคัญ</div>
                        <div class="info-value">
                            @if ($referral->encounter_date) พบผู้ป่วย {{ \App\Support\ThaiDate::date($referral->encounter_date) }}<br>@endif
                            @if ($referral->admit_date) Admit {{ \App\Support\ThaiDate::date($referral->admit_date) }}<br>@endif
                            @if ($referral->discharge_date) จำหน่าย {{ \App\Support\ThaiDate::date($referral->discharge_date) }}<br>@endif
                            @if ($referral->opd_followup_date) นัดติดตามอาการ {{ \App\Support\ThaiDate::date($referral->opd_followup_date) }}@endif
                        </div>
                    </div>
                @endif
                @if ($referral->attending_physician)
                    <div class="info-row">
                        <div class="info-label">แพทย์เจ้าของไข้</div>
                        <div class="info-value">{{ $referral->attending_physician }}</div>
                    </div>
                @endif
                <div class="info-row">
                    <div class="info-label">สถานะ / สิทธิ</div>
                    <div class="info-value">{{ $referral->patientStatusLabel() }}@if ($referral->coverage_type) · {{ $referral->coverage_type }}@endif</div>
                </div>
                <div class="info-row">
                    <div class="info-label">ความยินยอมเยี่ยมบ้าน</div>
                    <div class="info-value">
                        @if ($referral->visitConsentLabel())
                            <span class="chip {{ $referral->visitConsentChipClass() }}">{{ $referral->visitConsentLabel() }}</span>
                        @else
                            <span class="caption">ยังไม่ได้สอบถาม</span>
                        @endif
                    </div>
                </div>
                <div class="info-row">
                    <div class="info-label">ที่อยู่</div>
                    <div class="info-value">{{ $brAddress ?: '—' }}</div>
                </div>
                <div class="info-row">
                    <div class="info-label">เบอร์ติดต่อ</div>
                    <div class="info-value">
                        {{ $brPatient->phone ?: 'ผู้ป่วยไม่มีเบอร์' }}
                        @if ($referral->caregiver_name || $referral->caregiver_phone)
                            <br><span class="caption">ผู้ดูแล: {{ $referral->caregiver_name ?: '—' }}@if ($referral->caregiver_relationship) ({{ $referral->caregiver_relationship }})@endif @if ($referral->caregiver_phone) · {{ $referral->caregiver_phone }}@endif</span>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="label" style="margin:var(--space-4) 0 6px;">บันทึกอาการและสถานการณ์ผู้ป่วย (จากผู้ส่งต่อ)</div>
        <div class="field-value multiline">{{ $referral->raw_notes }}</div>
        @if ($referral->attachments->isNotEmpty())
            <div class="caption" style="margin-top:var(--space-3);">มีเอกสารแนบ {{ $referral->attachments->count() }} ไฟล์ — เปิดดูที่หน้าใบส่งต่อ</div>
        @endif
        @unless ($isConfirmed)
            <p class="caption" style="margin-top:8px;">เทียบกับร่างจาก AI ด้านล่าง เพื่อตรวจว่า AI สรุปครบถ้วนและตรงกับข้อมูลที่ส่งเข้ามาจริงหรือไม่</p>
        @endunless
    </div>
</div>
