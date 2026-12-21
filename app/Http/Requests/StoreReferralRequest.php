<?php

namespace App\Http\Requests;

use App\Models\Referral;
use Illuminate\Foundation\Http\FormRequest;

class StoreReferralRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'source_type' => ['required', 'in:'.implode(',', [
                Referral::SOURCE_WARD,
                Referral::SOURCE_OPD,
                Referral::SOURCE_INTERNAL_DEPT,
                Referral::SOURCE_EXTERNAL_HOSPITAL,
            ])],
            'source_detail' => ['nullable', 'string', 'max:255'],

            'patient_hn' => ['required', 'string', 'max:50'],
            'patient_name' => ['required', 'string', 'max:255'],
            'patient_national_id' => ['nullable', 'string', 'max:20'],
            'patient_dob' => ['nullable', 'date'],
            'patient_phone' => ['nullable', 'string', 'max:30'],
            'patient_address' => ['nullable', 'string'],
            'patient_sub_district' => ['nullable', 'string', 'max:255'],
            'patient_district' => ['nullable', 'string', 'max:255'],
            'patient_province' => ['nullable', 'string', 'max:255'],

            // ไม่มีค่าเริ่มต้น "ในเขต" — ถ้าระบบตรวจเขตจากตำบลไม่ได้ ต้องเลือกเขตเองอย่างชัดเจน
            'zone' => ['required', 'in:in_area,out_area'],
            'zone_override' => ['nullable', 'boolean'],
            'case_type_id' => ['required', 'exists:case_types,id'],
            'raw_notes' => ['required', 'string'],

            'caregiver_name' => ['nullable', 'string', 'max:255'],
            'caregiver_phone' => ['nullable', 'string', 'max:30'],
            'caregiver_relationship' => ['nullable', 'string', 'max:255'],

            // ใช้ตัวเลือกที่ฐานข้อมูลรองรับจริง (ทหารบำนาญ/ครอบครัวทหารบำนาญ ต้องรอ SQL บน production)
            'patient_status' => ['required', 'in:'.implode(',', array_keys(Referral::patientStatusChoices()))],
            'visit_consent' => ['required', 'in:'.implode(',', array_keys(Referral::VISIT_CONSENT_LABELS))],
            'military_unit' => ['nullable', 'required_if:patient_status,'.implode(',', Referral::militaryRelatedStatuses()), 'string', 'max:255'],
            'military_unit_other' => ['nullable', 'required_if:military_unit,other', 'string', 'max:255'],
            'coverage_type' => ['nullable', 'string', 'max:255'],
            'drug_allergy_status' => ['required', 'in:'.implode(',', array_keys(Referral::DRUG_ALLERGY_LABELS))],
            'drug_allergy_detail' => ['nullable', 'required_if:drug_allergy_status,yes', 'string', 'max:255'],

            'diagnosis' => ['required', 'string', 'max:255'],
            'underlying_disease' => ['nullable', 'string'],
            'surgery_history' => ['nullable', 'string'],
            'surgery_date' => ['nullable', 'date'],
            'equipment' => ['nullable', 'array'],
            'equipment.*' => ['string', 'max:255'],
            'equipment_other' => ['nullable', 'string', 'max:255'],
            // สัญญาณชีพก่อนกลับบ้าน — ช่วงกว้างพอสำหรับค่าจริงทุกกรณี แต่กันพิมพ์ผิด เช่น 1200 แทน 120
            'discharge_vitals' => ['nullable', 'array'],
            'discharge_vitals.bp_sys' => ['nullable', 'integer', 'between:40,300'],
            'discharge_vitals.bp_dia' => ['nullable', 'integer', 'between:20,200'],
            'discharge_vitals.pr' => ['nullable', 'integer', 'between:20,250'],
            'discharge_vitals.rr' => ['nullable', 'integer', 'between:4,80'],
            'discharge_vitals.temp' => ['nullable', 'numeric', 'between:30,45'],
            'discharge_vitals.spo2' => ['nullable', 'integer', 'between:30,100'],
            'discharge_vitals.pain' => ['nullable', 'integer', 'between:0,10'],
            'clinical_tracers' => ['nullable', 'array'],
            'clinical_tracers.*' => ['string', 'max:255'],

            'admit_date' => ['nullable', 'date'],
            'discharge_date' => ['nullable', 'date'],
            'encounter_date' => ['nullable', 'date'],
            'opd_followup_date' => ['nullable', 'date'],
            'attending_physician' => ['nullable', 'string', 'max:255'],

            // บังคับเลือกทุกใบส่งต่อ (กำหนดโดยทีม 2026-10-19) — ใช้กำหนดเพดานวันเยี่ยมครั้งแรกและกระทบยอดรายงานประจำเดือน
            'severity_group' => ['required', 'in:'.implode(',', [
                Referral::SEVERITY_GREEN,
                Referral::SEVERITY_YELLOW,
                Referral::SEVERITY_RED,
                Referral::SEVERITY_PALLIATIVE,
            ])],
            'initial_pps_score' => ['nullable', 'integer', 'min:0', 'max:100'],

            'attachments' => ['nullable', 'array'],
            'attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ];
    }

    public function attributes(): array
    {
        return [
            'patient_hn' => 'HN',
            'patient_name' => 'ชื่อ-สกุลผู้ป่วย',
            'raw_notes' => 'ข้อความสรุปอาการ/สถานการณ์',
            'zone' => 'เขตพื้นที่',
            'visit_consent' => 'ความยินยอมในการเยี่ยมบ้าน',
            'severity_group' => 'การจำแนกผู้ป่วยตามระดับความรุนแรง',
            'drug_allergy_status' => 'ประวัติแพ้ยา',
            'drug_allergy_detail' => 'รายละเอียดการแพ้ยา',
            'discharge_vitals.pain' => 'Pain score',
            'discharge_vitals.bp_sys' => 'ความดันโลหิต (ตัวบน)',
            'discharge_vitals.bp_dia' => 'ความดันโลหิต (ตัวล่าง)',
            'discharge_vitals.pr' => 'ชีพจร (PR)',
            'discharge_vitals.rr' => 'อัตราการหายใจ (RR)',
            'discharge_vitals.temp' => 'อุณหภูมิ (Temp)',
            'discharge_vitals.spo2' => 'SpO2',
        ];
    }

    public function messages(): array
    {
        return [
            'zone.required' => 'กรุณาเลือกเขตพื้นที่ (ระบบตรวจเขตจากตำบลไม่ได้ — กรอกตำบล/อำเภอ/จังหวัดให้ครบ หรือเลือกเขตเองจากที่อยู่)',
            'patient_status.in' => 'สถานะผู้ป่วยไม่ถูกต้อง หรือยังไม่รองรับในฐานข้อมูลปัจจุบัน',
            'zone.in' => 'เขตพื้นที่ไม่ถูกต้อง กรุณาเลือกในเขตหรือนอกเขต',
        ];
    }
}
