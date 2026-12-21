<?php

namespace App\Http\Requests;

use App\Models\ErRefer;
use App\Models\ErReferCall;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * บันทึกการติดตามหนึ่งครั้ง: kind=followup (ได้ข้อมูลจาก รพ.ปลายทาง) หรือ kind=retry (ติดต่อไม่ได้ → นัดติดต่อซ้ำ)
 * กติกาลำดับ/การปิดเคสอยู่ใน App\Services\ErReferService::recordCall (ตรวจจากสถานะเคสจริง ไม่เชื่อค่าที่ส่งมา)
 */
class StoreErReferCallRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canUseErRefer() ?? false;
    }

    public function rules(): array
    {
        $followup = fn () => $this->input('kind') === ErReferCall::KIND_FOLLOWUP;

        return [
            'kind' => ['required', Rule::in([ErReferCall::KIND_FOLLOWUP, ErReferCall::KIND_RETRY])],
            // ถ้าส่งมาต้องตรงกับลำดับถัดไปของเคส (ครั้งที่ 2 ได้เฉพาะกำลังพล) — ไม่ส่งมาระบบกำหนดให้เอง
            'sequence' => ['nullable', 'integer', 'in:1,2'],
            'called_at' => ['required', 'date'],
            'caller_name' => ['nullable', 'string', 'max:255'],
            'informant_name' => ['nullable', 'string', 'max:255'],
            'informant_position' => ['nullable', 'string', 'max:255'],
            'destination_phone' => ['nullable', 'string', 'max:30'],

            'post_diagnosis' => ['nullable', 'string'],
            'transfer_safety' => ['nullable', Rule::in(array_keys(ErReferCall::SAFETY_LABELS))],
            'transfer_safety_note' => [Rule::requiredIf(fn () => $followup() && $this->input('transfer_safety') === ErReferCall::SAFETY_INCIDENT), 'nullable', 'string'],
            'treatment_received' => ['nullable', 'string'],
            'patient_outcome' => [Rule::requiredIf($followup), 'nullable', Rule::in(array_keys(ErRefer::OUTCOME_LABELS))],
            'ward_name' => ['nullable', 'string', 'max:255'],
            'problem_status' => ['nullable', Rule::in(array_keys(ErReferCall::PROBLEM_LABELS))],
            'problem_note' => [Rule::requiredIf(fn () => $followup() && $this->input('problem_status') === ErReferCall::PROBLEM_HAS), 'nullable', 'string'],

            // retry: เหตุผลที่ติดต่อไม่ได้ (เลือกจาก ErReferCall::RETRY_REASONS) + หมายเหตุเพิ่ม
            'retry_reason' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string'],

            // retry: วัน-เวลาติดต่อซ้ำ (บังคับ) · followup: กำหนดติดตามซ้ำเมื่อ Admit/ยังไม่ทราบ (บังคับ — ตรวจใน service)
            'next_due_at' => ['nullable', 'date'],
            // กำลังพล: นัดครั้งที่ 2 (พยาบาลเลือกวันเอง ไม่มีเกณฑ์) — ว่างไว้นัดภายหลังได้
            'second_due_at' => ['nullable', 'date'],
        ];
    }

    public function attributes(): array
    {
        return [
            'called_at' => 'วัน-เวลาที่ติดตาม',
            'patient_outcome' => 'สถานะผู้ป่วยปัจจุบัน',
            'transfer_safety_note' => 'รายละเอียดเหตุการณ์ผิดปกติ',
            'problem_note' => 'รายละเอียดปัญหาในการ Refer',
            'next_due_at' => 'วัน-เวลาติดต่อ/ติดตามครั้งถัดไป',
            'second_due_at' => 'วัน-เวลานัดติดตามครั้งที่ 2',
        ];
    }
}
