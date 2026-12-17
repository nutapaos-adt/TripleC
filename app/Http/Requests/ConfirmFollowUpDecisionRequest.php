<?php

namespace App\Http\Requests;

use App\Models\FollowUpRecord;
use App\Models\Referral;
use App\Http\Requests\Concerns\HasReferFacility;
use Illuminate\Foundation\Http\FormRequest;

class ConfirmFollowUpDecisionRequest extends FormRequest
{
    use HasReferFacility;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return array_merge([
            'nurse_decision' => ['required', 'in:'.implode(',', [
                FollowUpRecord::DECISION_REPEAT,
                FollowUpRecord::DECISION_REFER,
                FollowUpRecord::DECISION_CLOSE,
            ])],
            'decision_notes' => ['nullable', 'string'],
            // วันนัดครั้งต่อไปที่ทีมเลือกเอง (ไม่บังคับ — เว้นว่าง = ใช้ตามกติกาของระบบ)
            'next_follow_up_date' => ['nullable', 'date', 'after_or_equal:today'],
            'risk_flag' => ['nullable', 'boolean'],
            // เหตุผลปิดเคส — บังคับเมื่อเลือก "ปิดเคส" (ใช้นับเสียชีวิต/เสียชีวิตอย่างสงบของ Palliative)
            'close_reason' => [Referral::closeReasonSupported() ? 'required_if:nurse_decision,close' : 'nullable', 'nullable', 'in:'.implode(',', array_keys(Referral::closeReasonChoices()))],
            // เกตบังคับ human-in-the-loop (DESIGN.md §4.1 / review-decide.html) — พยาบาลต้องติ๊กยืนยันว่า
            // ตรวจสอบผลวิเคราะห์ AI แล้วก่อนส่งการตัดสินใจเสมอ ไม่ได้บันทึกลง DB (แค่เกตการ submit — เวลา/
            // ผู้ยืนยันจริงบันทึกที่ confirmed_at/confirmed_by อยู่แล้ว)
            'ai_review_confirmed' => ['accepted'],
        ], $this->referFacilityRules());
    }

    public function attributes(): array
    {
        return array_merge([
            'nurse_decision' => 'การตัดสินใจ',
            'close_reason' => 'เหตุผลที่ปิดเคส',
            'next_follow_up_date' => 'วันนัดครั้งต่อไป',
            'ai_review_confirmed' => 'ยืนยันว่าตรวจสอบแล้ว',
        ], $this->referFacilityAttributes());
    }

    public function messages(): array
    {
        return array_merge([
            'next_follow_up_date.after_or_equal' => 'วันนัดครั้งต่อไปต้องไม่ย้อนหลังก่อนวันนี้',
            'ai_review_confirmed.accepted' => 'กรุณาติ๊ก "ยืนยันว่าตรวจสอบแล้ว" ก่อนยืนยันการตัดสินใจ',
        ], $this->referFacilityMessages());
    }
}
