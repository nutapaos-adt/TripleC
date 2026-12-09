<?php

namespace App\Http\Requests;

use App\Support\BarthelAdl;
use App\Support\PalliativeAssessment;
use App\Support\PostpartumAssessment;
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

        // แบบติดตามเยี่ยมหญิงหลังคลอดและทารก (บันทึกเฉพาะเคสหลังคลอด — ดู FollowUpController::recordAttributes)
        $yn = ['nullable', 'in:yes,no'];
        $normal = ['nullable', 'in:normal,abnormal'];
        $note = ['nullable', 'string', 'max:255'];
        $date = ['nullable', 'date'];
        $ppRules = [
            'pp' => ['nullable', 'array'],
            'pp.case.reporter' => ['nullable', 'in:'.implode(',', array_keys(PostpartumAssessment::REPORTERS))],
            'pp.case.gravida' => ['nullable', 'integer', 'min:0', 'max:30'],
            'pp.case.delivery' => $normal,
            'pp.case.delivery_note' => $note,
            'pp.case.delivery_date' => $date,
            'pp.case.baby_sex' => ['nullable', 'in:f,m'],
            'pp.case.birth_weight_g' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'pp.case.appointment_date' => $date,
            'pp.case.bcg_date' => $date,
            'pp.case.hbv1_date' => $date,
            'pp.case.hbig_date' => $date,
            'pp.case.conditions' => ['nullable', 'array'],
            'pp.case.conditions.*' => ['in:'.implode(',', array_keys(PostpartumAssessment::CONDITIONS))],
            'pp.case.conditions_other' => $note,
            'pp.met' => ['nullable', 'in:met,not_met'],
            'pp.not_met_reason' => $note,
            'pp.feeding' => ['nullable', 'in:'.implode(',', array_keys(PostpartumAssessment::FEEDING))],
            'pp.formula_reason' => $note,
            'pp.supplement' => $note,
            'pp.mother.fever' => $yn,
            'pp.mother.breast' => $normal,
            'pp.mother.breast_note' => $note,
            'pp.mother.milk' => ['nullable', 'in:normal,low'],
            'pp.mother.wound' => $normal,
            'pp.mother.wound_note' => $note,
            'pp.mother.lochia' => $normal,
            'pp.mother.lochia_note' => $note,
            'pp.mother.depression' => $yn,
            'pp.mother.vitamin' => ['nullable', 'in:'.implode(',', array_keys(PostpartumAssessment::VITAMIN))],
            'pp.mother.vitamin_reason' => $note,
            'pp.education' => ['nullable', 'array'],
            'pp.education.*' => ['in:'.implode(',', array_keys(PostpartumAssessment::EDUCATION))],
            'pp.baby.fever' => $yn,
            'pp.baby.eyes' => $normal,
            'pp.baby.eyes_note' => $note,
            'pp.baby.stool' => $normal,
            'pp.baby.stool_note' => $note,
            'pp.baby.jaundice' => $yn,
            'pp.baby.weight_kg' => ['nullable', 'numeric', 'min:0', 'max:30'],
            'pp.baby.length_cm' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'pp.baby.head_cm' => ['nullable', 'numeric', 'min:0', 'max:60'],
            'pp.pp_check' => ['nullable', 'in:done,not_done'],
            'pp.pp_check_date' => $date,
            'pp.pp_check_place' => $note,
            'pp.pp_check_reason' => $note,
            'pp.contraception' => ['nullable', 'array'],
            'pp.contraception.*' => ['in:'.implode(',', array_keys(PostpartumAssessment::CONTRACEPTION))],
            'pp.contraception_other' => $note,
        ];

        return [
            ...$adlRules,
            ...$palRules,
            ...$ppRules,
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

            // ที่อยู่จริงที่พบตอนเยี่ยม/โทร (ไม่ตรงกับที่ส่งมา) — เก็บแยกจากที่อยู่เดิม
            'addr_changed' => ['nullable', 'boolean'],
            'addr_address' => ['nullable', 'string', 'max:255'],
            'addr_sub_district' => ['nullable', 'string', 'max:100'],
            'addr_district' => ['nullable', 'string', 'max:100'],
            'addr_province' => ['nullable', 'string', 'max:100'],
            'addr_note' => ['nullable', 'required_if:addr_changed,1', 'string', 'max:500'],

            // เกิดภาวะแทรกซ้อนหลังจำหน่าย — ติ๊กแล้วต้องระบุว่าเป็นอะไร
            'complication' => ['nullable', 'boolean'],
            'complication_note' => ['nullable', 'required_if:complication,1', 'string', 'max:500'],

            // ผู้ป่วยดูแลตนเองไม่ถูกต้อง (DM/COPD ฯลฯ) — ติ๊กแล้วต้องระบุว่าเป็นอะไร
            'self_care' => ['nullable', 'boolean'],
            'self_care_note' => ['nullable', 'required_if:self_care,1', 'string', 'max:500'],

            'visit_photos' => ['nullable', 'array'],
            'visit_photos.*' => ['file', 'image', 'max:10240'],
        ];
    }

    /** เริ่มประเมิน ADL แล้วต้องตอบให้ครบทั้ง 10 ข้อ (ไม่เก็บคะแนนที่ไม่ครบ เพราะคะแนนรวมจะคลาดเคลื่อน) */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $answered = collect((array) $this->input('adl', []))->filter(fn ($value) => $value !== null && $value !== '')->count();
            if ($this->boolean('addr_changed') && trim(implode('', [$this->input('addr_address'), $this->input('addr_sub_district'), $this->input('addr_district'), $this->input('addr_province')])) === '') {
                $v->errors()->add('addr_address', 'กรุณากรอกที่อยู่จริงอย่างน้อย 1 ช่อง หรือเอาเครื่องหมายถูก "ที่อยู่จริงไม่ตรงกับที่ส่งมา" ออก');
            }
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
            'addr_note' => 'หมายเหตุที่อยู่จริง',
            'complication_note' => 'ภาวะแทรกซ้อนที่พบ (ระบุ)',
            'self_care_note' => 'การดูแลตนเองที่ไม่ถูกต้อง (ระบุ)',
        ];
    }
}
