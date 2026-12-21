<?php

namespace App\Http\Requests\Concerns;

use App\Models\FollowUpRecord;
use App\Models\HealthFacility;

/**
 * ช่อง "สถานพยาบาลที่ส่งต่อ" ของการตัดสินใจ "ส่งต่อ" — ใช้ร่วมกันในฟอร์มยืนยันและฟอร์มแอดมินแก้ไข
 * เลือกจากทะเบียน (refer_facility_code) หรือพิมพ์เอง (refer_facility_name) อย่างใดอย่างหนึ่ง
 * ถ้าฐานข้อมูลยังไม่พร้อม (ยังไม่รัน SQL) จะไม่บังคับและไม่บันทึกช่องนี้ — "ส่งต่อ" ทำงานแบบเดิม
 */
trait HasReferFacility
{
    protected function referFacilityRules(): array
    {
        $isRefer = fn () => FollowUpRecord::referFacilitySupported() && $this->input('nurse_decision') === FollowUpRecord::DECISION_REFER;

        return [
            'refer_facility_code' => ['nullable', 'string', 'max:12', 'exists:health_facilities,code'],
            'refer_facility_name' => ['nullable', 'string', 'max:255', \Illuminate\Validation\Rule::requiredIf(fn () => $isRefer() && blank($this->input('refer_facility_code')))],
            // เบอร์โทรสถานพยาบาล (ไม่บังคับ) — ตัวเลข ช่องว่าง - ( ) + , / # และคำว่า "ต่อ"
            'refer_facility_phone' => ['nullable', 'string', 'max:50', 'regex:/^[0-9๐-๙\s\-\(\)\+,\/#.ต่อ]+$/u'],
        ];
    }

    protected function referFacilityAttributes(): array
    {
        return [
            'refer_facility_code' => 'สถานพยาบาลที่ส่งต่อ',
            'refer_facility_name' => 'ชื่อสถานพยาบาลที่ส่งต่อ',
            'refer_facility_phone' => 'เบอร์โทรสถานพยาบาล',
        ];
    }

    protected function referFacilityMessages(): array
    {
        return [
            'refer_facility_name.required' => 'เลือกสถานพยาบาลที่ส่งต่อจากรายการ หรือพิมพ์ชื่อสถานพยาบาลเอง',
            'refer_facility_phone.regex' => 'เบอร์โทรสถานพยาบาลใส่ได้เฉพาะตัวเลข เว้นวรรค - ( ) + และคำว่า "ต่อ"',
            'refer_facility_code.exists' => 'ไม่พบสถานพยาบาลที่เลือกในทะเบียน — เลือกใหม่หรือพิมพ์ชื่อเอง',
        ];
    }

    /**
     * สถานพยาบาลที่จะบันทึกกับการตัดสินใจ — ชื่อดึงจากทะเบียนฝั่งเซิร์ฟเวอร์เสมอ (ไม่เชื่อชื่อที่ส่งมากับรหัส)
     * การตัดสินใจอื่นที่ไม่ใช่ "ส่งต่อ" = ล้างค่า
     *
     * @return array{refer_facility_code: ?string, refer_facility_name: ?string}|array{}
     */
    public function referFacilityPayload(): array
    {
        if (! FollowUpRecord::referFacilitySupported()) {
            return [];
        }

        if ($this->validated('nurse_decision') !== FollowUpRecord::DECISION_REFER) {
            return ['refer_facility_code' => null, 'refer_facility_name' => null, 'refer_facility_phone' => null];
        }

        $phone = trim((string) $this->validated('refer_facility_phone')) ?: null;

        $code = $this->validated('refer_facility_code');
        if (filled($code)) {
            $facility = HealthFacility::query()->where('code', $code)->first();

            return ['refer_facility_code' => $facility?->code, 'refer_facility_name' => $facility?->name, 'refer_facility_phone' => $phone];
        }

        return ['refer_facility_code' => null, 'refer_facility_name' => trim((string) $this->validated('refer_facility_name')), 'refer_facility_phone' => $phone];
    }

    /**
     * เบอร์ที่พยาบาลกรอกให้สถานพยาบาลในทะเบียน → จำไว้ที่ทะเบียน เติมให้อัตโนมัติครั้งต่อไป (เฉพาะตอนส่งต่อ และมีเบอร์ใหม่ที่ต่างจากเดิม)
     */
    public function rememberReferFacilityPhone(): void
    {
        if (! FollowUpRecord::referFacilitySupported() || $this->validated('nurse_decision') !== FollowUpRecord::DECISION_REFER) {
            return;
        }

        $code = $this->validated('refer_facility_code');
        $phone = trim((string) $this->validated('refer_facility_phone'));
        if (blank($code) || $phone === '') {
            return;
        }

        HealthFacility::query()->where('code', $code)->where(fn ($q) => $q->whereNull('phone')->orWhere('phone', '!=', $phone))->update(['phone' => $phone]);
    }
}
