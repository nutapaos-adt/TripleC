<?php

namespace App\Http\Requests;

use App\Models\ErRefer;
use App\Models\Referral;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * บันทึกผู้ป่วย Refer out ใหม่ของห้องฉุกเฉิน — สิทธิ์ตรวจที่ middleware (EnsureCanUseErRefer) แล้ว
 * ชื่อฟิลด์ตรงกับ prototype v8 และสัญญา view (docs/design/ER_REFER_OUT_VIEW_CONTRACT.md)
 */
class StoreErReferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canUseErRefer() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $idCard = $this->input('id_card');
        if (is_string($idCard)) {
            // รับรูปแบบมีขีด เช่น 3-1099-00000-01-1 แล้วเก็บเฉพาะตัวเลข 13 หลัก
            $this->merge(['id_card' => preg_replace('/\D+/', '', $idCard) ?: null]);
        }
    }

    public function rules(): array
    {
        $militaryRelated = implode(',', Referral::militaryRelatedStatuses());

        return [
            'hn' => ['required', 'string', 'max:20'],
            'patient_name' => ['required', 'string', 'max:255'],
            'age' => ['required', 'integer', 'between:0,130'],
            'id_card' => ['nullable', 'digits:13'],
            // ER เก็บค่าในตารางของตัวเอง (varchar) — รับครบทุกสถานะรวมทหารบำนาญได้ทันที ไม่ต้องรอ SQL ของ referrals
            'patient_status' => ['required', Rule::in(array_keys(Referral::PATIENT_STATUS_LABELS))],
            'military_unit' => ['nullable', 'required_if:patient_status,'.$militaryRelated, 'string', 'max:255'],
            'military_unit_other' => ['nullable', 'required_if:military_unit,other', 'string', 'max:255'],
            'coverage_type' => ['nullable', 'string', 'max:255'],
            'drug_allergy' => ['required', Rule::in(array_keys(ErRefer::ALLERGY_LABELS))],
            'drug_allergy_detail' => ['nullable', 'required_if:drug_allergy,'.ErRefer::ALLERGY_ALLERGIC, 'string', 'max:255'],

            'address_line' => ['nullable', 'string', 'max:255'],
            'sub_district' => ['required', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            // ไม่มีค่าเริ่มต้น — ระบบตรวจเขตจากตำบลได้ก็ใช้ค่านั้น ตรวจไม่ได้ต้องเลือกเอง (เหมือนใบส่งต่อเยี่ยมบ้าน)
            'zone' => ['required', 'in:in_area,out_area'],
            'zone_override' => ['nullable', 'boolean'],

            'relative_name' => ['nullable', 'string', 'max:255'],
            'relative_relation' => ['nullable', 'string', 'max:100'],
            'contact_phone' => ['required', 'string', 'max:30'],

            'refer_type' => ['required', Rule::in(array_keys(ErRefer::TYPE_LABELS))],
            'destination_hospital' => ['required', 'string', 'max:255'],
            'referred_at' => ['required', 'date'],
            'er_shift' => ['nullable', Rule::in(array_keys(ErRefer::SHIFT_LABELS))],
            'er_visit_time' => ['required', 'date_format:H:i'],

            'doctors' => ['required', 'array', 'min:1', 'max:8'],
            'doctors.*.role' => ['required', Rule::in(array_keys(ErRefer::DOCTOR_ROLE_LABELS))],
            'doctors.*.name' => ['nullable', 'string', 'max:255'],

            'chief_complaint' => ['required', 'string'],
            'diagnosis' => ['required', 'string'],
            'underlying_disease' => ['nullable', 'string'],
            'prior_care_status' => ['nullable', Rule::in(array_keys(ErRefer::PRIOR_CARE_LABELS))],
            'prior_care_hospital' => ['nullable', 'string', 'max:255'],
            'refer_reason' => ['required', 'string'],

            // ค่าเริ่มต้น = referred_at + 48 ชม. แก้ได้ (เกิน 48 ชม. = เตือน ไม่ห้าม)
            'first_due_at' => ['nullable', 'date', 'after_or_equal:referred_at'],
        ];
    }

    /** กติกาแพทย์เวร Consult: Intern ไม่เกิน 1 คน และต้องมี Staff อย่างน้อย 1 คนที่ระบุชื่อ */
    public function after(): array
    {
        return [function (Validator $validator) {
            $doctors = $this->cleanDoctors();
            $interns = collect($doctors)->where('role', ErRefer::ROLE_INTERN)->count();
            $staff = collect($doctors)->where('role', ErRefer::ROLE_STAFF)->count();

            if ($interns > 1) {
                $validator->errors()->add('doctors', 'แพทย์เวร Consult มี Intern ได้ไม่เกิน 1 คน');
            }
            if ($staff < 1) {
                $validator->errors()->add('doctors', 'กรุณาระบุชื่อแพทย์ Staff อย่างน้อย 1 คน');
            }
        }];
    }

    /** รายการแพทย์ที่ตัดแถวไม่มีชื่อออกแล้ว [{role, name}] */
    public function cleanDoctors(): array
    {
        return collect((array) $this->input('doctors', []))
            ->map(fn ($d) => ['role' => (string) ($d['role'] ?? ''), 'name' => trim((string) ($d['name'] ?? ''))])
            ->filter(fn ($d) => $d['name'] !== '' && isset(ErRefer::DOCTOR_ROLE_LABELS[$d['role']]))
            ->values()->all();
    }

    public function attributes(): array
    {
        return [
            'hn' => 'HN',
            'patient_name' => 'ชื่อ-สกุลผู้ป่วย',
            'age' => 'อายุ',
            'id_card' => 'เลขบัตรประชาชน',
            'patient_status' => 'สถานะผู้ป่วย',
            'military_unit' => 'หน่วยต้นสังกัด',
            'drug_allergy' => 'ประวัติแพ้ยา',
            'drug_allergy_detail' => 'รายละเอียดการแพ้ยา',
            'sub_district' => 'ตำบล',
            'zone' => 'เขตพื้นที่',
            'contact_phone' => 'เบอร์โทรศัพท์ที่ติดต่อได้',
            'refer_type' => 'ประเภทการส่งต่อ',
            'destination_hospital' => 'รพ.ปลายทาง',
            'referred_at' => 'วัน-เวลา Refer',
            'er_visit_time' => 'เวลา Visit ER',
            'chief_complaint' => 'อาการสำคัญ (CC)',
            'diagnosis' => 'การวินิจฉัยโรค (Dx)',
            'refer_reason' => 'เหตุผลการส่งต่อ',
            'first_due_at' => 'กำหนดติดตามครั้งที่ 1',
        ];
    }

    public function messages(): array
    {
        return [
            'zone.required' => 'กรุณาเลือกเขตพื้นที่ (ระบบตรวจเขตจากตำบลไม่ได้ — เลือกในเขต/นอกเขตเอง)',
            'first_due_at.after_or_equal' => 'กำหนดติดตามครั้งที่ 1 ต้องไม่ก่อนเวลา Refer',
        ];
    }
}
