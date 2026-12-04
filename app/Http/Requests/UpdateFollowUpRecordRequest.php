<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * แก้ไขผลติดตามที่บันทึกแล้ว — กติกาเดียวกับตอนบันทึก (StoreFollowUpRecordRequest) บวกเหตุผลการแก้ไข
 * ซึ่งบังคับกรอกเมื่อพยาบาลยืนยันการตัดสินใจของครั้งนั้นไปแล้ว
 */
class UpdateFollowUpRecordRequest extends StoreFollowUpRecordRequest
{
    /** ไม่มีสิทธิ์แก้ไข (เช่น ยืนยันการตัดสินใจแล้วและไม่ใช่แอดมิน) ตอบ 403 ก่อนตรวจข้อมูลที่กรอก */
    public function authorize(): bool
    {
        $record = $this->route('plan')?->record;

        return $record !== null && $this->user() !== null && $record->canBeEditedBy($this->user());
    }

    public function rules(): array
    {
        $record = $this->route('plan')?->record;

        return parent::rules() + [
            'edit_reason' => [Rule::requiredIf(fn () => (bool) $record?->isConfirmed()), 'nullable', 'string', 'max:500'],
        ];
    }

    public function attributes(): array
    {
        return parent::attributes() + ['edit_reason' => 'เหตุผลที่แก้ไข'];
    }
}
