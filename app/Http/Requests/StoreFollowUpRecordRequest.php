<?php

namespace App\Http\Requests;

use App\Support\BarthelAdl;
use App\Support\PalliativeAssessment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreFollowUpRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // ADL แบบบาร์เธล 10 ข้อ: adl[1]..adl[10] แต่ละข้อมีคะแนนสูงสุดต่างกัน
        $adlRules = ['adl' => ['nullable', 'array']];
        foreach (array_keys(BarthelAdl::ITEMS) as $n) {
            $adlRules['adl.'.$n] = ['nullable', 'integer', 'min:0', 'max:'.BarthelAdl::itemMax($n)];
        }

        // แบบประเมิน Palliative Care (บันทึกเฉพาะเคส Palliative — ดู FollowUpController::storeRecord)
        $palRules = [
            'pal' => ['nullable', 'array'],
            'pal.qol' => ['nullable', 'integer', 'min:'.PalliativeAssessment::QOL_MIN, 'max:'.PalliativeAssessment::QOL_MAX],
            'pal.esas_other_text' => ['nullable', 'string', 'max:255'],
            'pal.waist_cm' => ['nullable', 'numeric', 'min:0', 'max:300'],
            'pal.dtx' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'pal.complications' => ['nullable', 'string', 'max:500'],
            'pal.spiritual' => ['nullable', 'string', 'max:500'],
            'pal.expectations' => ['nullable', 'string', 'max:500'],
        ];
        foreach (array_keys(PalliativeAssessment::ESAS) as $key) {
            $palRules['pal.esas.'.$key] = ['nullable', 'integer', 'min:0', 'max:10'];
        }
        foreach (array_keys(PalliativeAssessment::DEPRESSION_QUESTIONS) as $key) {
            $palRules['pal.dep.'.$key] = ['nullable', 'in:0,1'];
        }
        foreach (array_keys(PalliativeAssessment::INHOMESSS) as $key) {
            $palRules['pal.inh.'.$key] = ['nullable', 'integer', 'min:0', 'max:'.PalliativeAssessment::inhomesssMax($key)];
        }

        return [
            ...$adlRules,
            ...$palRules,
            'method' => ['required', 'in:home_visit,phone_call'],
            'visited_at' => ['nullable', 'date'],
            'pps_score' => ['nullable', 'integer', 'min:0', 'max:100'],
            'raw_notes' => ['required', 'string'],

            // ประเมินทางกายภาพ — เฉพาะกรณีลงพื้นที่เยี่ยม (ฝั่ง client ซ่อนไว้ตอนโทรติดตาม แต่ไม่บังคับกรอก
            // เผื่อกรอกไม่ครบ ไม่ควรบล็อกการบันทึกผลหลัก)
            'general_appearance' => ['nullable', 'string', 'max:255'],
            'vs_bp' => ['nullable', 'string', 'max:20'],
            'vs_pr' => ['nullable', 'integer', 'min:0', 'max:300'],
            'vs_rr' => ['nullable', 'integer', 'min:0', 'max:100'],
            'vs_temp' => ['nullable', 'numeric', 'min:30', 'max:45'],
            'vs_spo2' => ['nullable', 'integer', 'min:0', 'max:100'],
            'weight_kg' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'height_cm' => ['nullable', 'numeric', 'min:0', 'max:250'],

            // TKR/UKA (เฉพาะเคสกระดูกและข้อ)
            'tka_wound' => ['nullable', 'array'],
            'tka_wound.*' => ['string', 'max:50'],
            'tka_wound_care' => ['nullable', 'string', 'max:50'],
            'tka_wound_care_days' => ['nullable', 'integer', 'min:0'],
            'tka_wound_care_place' => ['nullable', 'string', 'max:255'],
            'tka_pain_score' => ['nullable', 'integer', 'min:0', 'max:10'],
            'tka_adl_score' => ['nullable', 'integer', 'min:0'],
            'tka_walker' => ['nullable', 'string', 'max:50'],
            'tka_walker_reason' => ['nullable', 'string', 'max:255'],
            'tka_flexion' => ['nullable', 'string', 'max:20'],
            'tka_fall' => ['nullable', 'string', 'max:50'],
            'tka_fall_count' => ['nullable', 'integer', 'min:0'],
            'tka_home' => ['nullable', 'string', 'max:50'],
            'tka_home_risk_detail' => ['nullable', 'string', 'max:255'],
            'tka_exercise' => ['nullable', 'string', 'max:50'],
            'tka_other_findings' => ['nullable', 'string', 'max:255'],

            'visit_photos' => ['nullable', 'array'],
            'visit_photos.*' => ['file', 'image', 'max:10240'],
        ];
    }

    /** เริ่มประเมิน ADL แล้วต้องตอบให้ครบทั้ง 10 ข้อ (ไม่เก็บคะแนนที่ไม่ครบ เพราะคะแนนรวมจะคลาดเคลื่อน) */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $answered = collect((array) $this->input('adl', []))->filter(fn ($value) => $value !== null && $value !== '')->count();
            if ($answered > 0 && $answered < BarthelAdl::ITEM_COUNT) {
                $v->errors()->add('adl', 'กรุณาประเมิน ADL (บาร์เธล) ให้ครบทั้ง '.BarthelAdl::ITEM_COUNT.' ข้อ — ตอบแล้ว '.$answered.' ข้อ');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'raw_notes' => 'อาการ/ปัญหาที่พบ',
            'method' => 'วิธีการติดตามครั้งนี้',
        ];
    }
}
