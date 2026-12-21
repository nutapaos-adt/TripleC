<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class FollowUpRecord extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const DECISION_REPEAT = 'repeat';
    public const DECISION_REFER = 'refer';
    public const DECISION_CLOSE = 'close';

    protected $fillable = [
        'follow_up_plan_id',
        'method',
        'performed_by',
        'visited_at',
        'pps_score',
        'raw_notes',
        'general_appearance',
        'vital_signs',
        'weight_kg',
        'height_cm',
        'tka_assessment',
        'adl_scores',
        'address_update',
        'complication_note',
        'self_care_note',
        'palliative_assessment',
        'postpartum_assessment',
        'photo_paths',
        'ai_analysis',
        'ai_analysis_generated_at',
        'risk_flag',
        'nurse_decision',
        'decision_notes',
        'refer_facility_code',
        'refer_facility_name',
        'refer_facility_phone',
        'confirmed_by',
        'confirmed_at',
        'next_follow_up_plan_id',
        'decision_previous',
        'decision_edited_by',
        'decision_edited_at',
        'decision_edit_reason',
        'edit_log',
        'edited_at',
        'deleted_by',
        'deletion_reason',
    ];

    /** คอลัมน์ address_update มีในฐานข้อมูลแล้วหรือยัง (production ต้องรัน SQL ก่อน — ยังไม่มี = ฟีเจอร์ปิดอยู่ ไม่ error) */
    public static function addressUpdateSupported(): bool
    {
        static $supported = null;

        return $supported ??= \Illuminate\Support\Facades\Schema::hasColumn('follow_up_records', 'address_update')
            && Patient::actualAddressSupported();
    }

    /** คอลัมน์ complication_note มีในฐานข้อมูลแล้วหรือยัง (production ต้องรัน SQL ก่อน — ยังไม่มี = ช่องนี้ซ่อนอยู่ ไม่ error) */
    public static function complicationSupported(): bool
    {
        static $supported = null;

        return $supported ??= \Illuminate\Support\Facades\Schema::hasColumn('follow_up_records', 'complication_note');
    }

    /** คอลัมน์ self_care_note มีในฐานข้อมูลแล้วหรือยัง (production ต้องรัน SQL ก่อน — ยังไม่มี = ช่องนี้ซ่อนอยู่ ไม่ error) */
    public static function selfCareSupported(): bool
    {
        static $supported = null;

        return $supported ??= \Illuminate\Support\Facades\Schema::hasColumn('follow_up_records', 'self_care_note');
    }

    /**
     * "ส่งต่อ" = ส่งให้สถานพยาบาลใกล้บ้านดูแลต่อ — ตารางสถานพยาบาลและคอลัมน์ refer_facility_* มีในฐานข้อมูลแล้วหรือยัง
     * (production ต้องรัน SQL ก่อน — ยังไม่มี = "ส่งต่อ" ทำงานแบบเดิม ไม่ error)
     */
    public static function referFacilitySupported(): bool
    {
        return HealthFacility::supported();
    }

    /** ชื่อสถานพยาบาลที่ส่งต่อให้ (ว่าง = ไม่ใช่การส่งต่อสถานพยาบาล เช่น ข้อมูลเก่าที่ "ส่งต่อ" หมายถึงส่งทีม/แผนกอื่น) */
    public function referFacilityLabel(): ?string
    {
        $name = $this->getAttribute('refer_facility_name');

        return filled($name) ? $name : null;
    }

    /** เบอร์โทรสถานพยาบาลที่ส่งต่อ ณ วันที่ส่งต่อ (ว่าง = ไม่ได้กรอก) */
    public function referFacilityPhone(): ?string
    {
        $phone = $this->getAttribute('refer_facility_phone');

        return filled($phone) ? $phone : null;
    }

    /**
     * การตัดสินใจนี้ยุติการติดตามของทีมเราหรือไม่ — "ปิดเคส" หรือ "ส่งต่อสถานพยาบาล"
     * (ข้อมูลเก่าที่ "ส่งต่อ" แต่ไม่มีสถานพยาบาล = ความหมายเดิม ยังติดตามต่อ)
     */
    public function endsFollowUp(): bool
    {
        return $this->nurse_decision === self::DECISION_CLOSE
            || ($this->nurse_decision === self::DECISION_REFER && $this->referFacilityLabel() !== null);
    }

    /** การแก้ที่อยู่ที่ทีมบันทึกในการเยี่ยมครั้งนี้เสนอให้เปลี่ยนเขต และพยาบาลยังไม่ได้ยืนยัน/ปฏิเสธ */
    public function hasPendingZoneChange(): bool
    {
        $au = $this->address_update;

        return is_array($au) && ! empty($au['zone_change']) && empty($au['zone_decision']);
    }

    protected function casts(): array
    {
        return [
            'visited_at' => 'datetime',
            'vital_signs' => 'array',
            'weight_kg' => 'float',
            'height_cm' => 'float',
            'tka_assessment' => 'array',
            'adl_scores' => 'array',
            'palliative_assessment' => 'array',
            'postpartum_assessment' => 'array',
            'address_update' => 'array',
            'photo_paths' => 'array',
            'ai_analysis' => 'array',
            'ai_analysis_generated_at' => 'datetime',
            'risk_flag' => 'boolean',
            'confirmed_at' => 'datetime',
            'decision_edited_at' => 'datetime',
            'edit_log' => 'array',
            'edited_at' => 'datetime',
        ];
    }

    /**
     * ผลเยี่ยม/โทรที่บันทึกแล้วแต่พยาบาลยังไม่ยืนยันการตัดสินใจ ของเคสที่ยังไม่ปิด (soft delete ถูกกรองให้อัตโนมัติ)
     * — ใช้ร่วมกันที่หน้าวิเคราะห์แผน ตัวเลขเตือนที่เมนู แบนเนอร์แดชบอร์ด และปุ่ม "ไปเคสถัดไป"
     */
    public function scopeAwaitingDecision(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->whereNull('confirmed_at')
            ->whereHas('plan.referral', fn ($q) => $q->where('status', '!=', Referral::STATUS_CLOSED));
    }

    public function bmi(): ?float
    {
        if (! $this->weight_kg || ! $this->height_cm) {
            return null;
        }

        $heightMeters = $this->height_cm / 100;

        return round($this->weight_kg / ($heightMeters ** 2), 1);
    }

    public function bmiCategory(): ?string
    {
        $bmi = $this->bmi();

        if ($bmi === null) {
            return null;
        }

        return match (true) {
            $bmi < 18.5 => 'ผอม',
            $bmi < 23 => 'น้ำหนักปกติ',
            $bmi < 25 => 'น้ำหนักเกิน',
            $bmi < 30 => 'อ้วนระดับ 1',
            default => 'อ้วนระดับ 2',
        };
    }

    public function adlTotal(): ?int
    {
        if (empty($this->adl_scores) || ! is_array($this->adl_scores)) {
            return null;
        }

        return array_sum($this->adl_scores);
    }

    /** คะแนนเต็มของแบบที่บันทึกไว้: 10 ข้อ (บาร์เธล) = 20 / ข้อมูลเก่าแบบย่อ 4 ข้อ = 8 */
    public function adlMax(): ?int
    {
        $count = is_array($this->adl_scores) ? count($this->adl_scores) : 0;
        if ($count === 0) {
            return null;
        }

        return $count === \App\Support\BarthelAdl::ITEM_COUNT ? \App\Support\BarthelAdl::MAX_TOTAL : $count * 2;
    }

    /** แปลผลตามแบบบาร์เธล (เฉพาะแบบ 10 ข้อ) */
    public function adlInterpretation(): ?array
    {
        return $this->adlMax() === \App\Support\BarthelAdl::MAX_TOTAL && $this->adlTotal() !== null
            ? \App\Support\BarthelAdl::interpret($this->adlTotal())
            : null;
    }

    /**
     * จุดที่ควรดูของผลติดตามครั้งนี้ เป็นข้อความสั้นๆ จากเกณฑ์ตายตัว (สัญญาณชีพ, แบบติดตามหลังคลอด, ผลประเมินเข่า) — ไม่ใช่ผลของ AI
     * ใช้ในหน้า "ติดตามผลการเยี่ยม" ให้หอผู้ป่วยเห็นอาการที่น่าห่วงทันที ไม่ต้องเปิดอ่านทั้งบันทึก
     *
     * @return array<int, array{text: string, level: string}>  level = critical | warning
     */
    public function attentionPoints(): array
    {
        $points = [];

        foreach (\App\Services\VitalSignFlags::flags($this->vital_signs) as $f) {
            $points[] = ['text' => $f['text'], 'level' => $f['level']];
        }
        foreach (\App\Support\PostpartumAssessment::flags($this->postpartum_assessment) as $f) {
            $points[] = ['text' => $f['text'], 'level' => $f['level']];
        }
        foreach ($this->tkaSummary() as [$label, $text, $watch]) {
            if ($watch) {
                $points[] = ['text' => $label.': '.$text, 'level' => 'warning'];
            }
        }

        // ร้ายแรงก่อน
        usort($points, fn ($a, $b) => ($a['level'] === 'critical' ? 0 : 1) <=> ($b['level'] === 'critical' ? 0 : 1));

        return $points;
    }

    /**
     * ผลประเมินหลังผ่าตัดเปลี่ยนข้อเข่า (TKR/UKA) ที่พยาบาลกรอก แปลงเป็นรายการ [ชื่อหัวข้อ, ข้อความ, เป็นสัญญาณที่ควรดูหรือไม่]
     * — เดิมเก็บไว้แต่ไม่แสดงที่ไหนเลย คืนรายการว่างถ้าไม่ได้กรอก
     *
     * @return array<int, array{0: string, 1: string, 2: bool}>
     */
    public function tkaSummary(): array
    {
        $t = $this->tka_assessment;
        if (empty($t) || ! is_array($t)) {
            return [];
        }

        $rows = [];

        if (! empty($t['wound'])) {
            $names = ['dry' => 'แห้งดี', 'swollen' => 'บวม', 'red' => 'แดง'];
            $rows[] = ['แผลผ่าตัด', collect($t['wound'])->map(fn ($v) => $names[$v] ?? $v)->implode(', ').($this->method === 'phone_call' ? ' (ผู้ป่วย/ญาติแจ้งทางโทรศัพท์)' : ''), (bool) array_intersect(['swollen', 'red'], $t['wound'])];
        }

        if (! empty($t['wound_care'])) {
            $care = match ($t['wound_care']) {
                'clinic' => 'ทำแผลที่สถานพยาบาล'.(! empty($t['wound_care_place']) ? ' ('.$t['wound_care_place'].')' : ''),
                'self' => 'ทำแผลเอง',
                'closed' => 'ปิดแผลไว้'.(isset($t['wound_care_days']) ? ' '.$t['wound_care_days'].' วัน' : ''),
                default => $t['wound_care'],
            };
            $rows[] = ['การทำแผล', $care, false];
        }

        if (isset($t['pain_score'])) {
            $rows[] = ['Pain score', $t['pain_score'].' / 10', (int) $t['pain_score'] >= 4];
        }

        if (isset($t['adl_score'])) {
            $rows[] = ['ADL (คะแนนหลังผ่าตัด)', (string) $t['adl_score'], false];
        }

        if (! empty($t['walker'])) {
            $walk = match ($t['walker']) {
                'with_walker' => 'เดินด้วย Walker',
                'without_walker' => 'เดินไม่ใช้ Walker',
                'refuse' => 'ไม่ยอมเดิน'.(! empty($t['walker_reason']) ? ' ('.$t['walker_reason'].')' : ''),
                default => $t['walker'],
            };
            $rows[] = ['การเดิน', $walk, $t['walker'] === 'refuse'];
        }

        if (! empty($t['flexion'])) {
            $rows[] = ['การงอข้อเข่า', match ($t['flexion']) {
                'gt90' => 'มากกว่า 90 องศา', 'eq90' => '90 องศา', 'lt90' => 'น้อยกว่า 90 องศา', default => $t['flexion'],
            }, $t['flexion'] === 'lt90'];
        }

        if (! empty($t['fall'])) {
            $rows[] = ['ประวัติหกล้ม', $t['fall'] === 'fell' ? 'หกล้ม '.($t['fall_count'] ?? '?').' ครั้ง' : 'ไม่เคยหกล้ม', $t['fall'] === 'fell'];
        }

        if (! empty($t['home'])) {
            $rows[] = ['สภาพบ้าน', $t['home'] === 'risky' ? 'เสี่ยงอุบัติเหตุ'.(! empty($t['home_risk_detail']) ? ' ('.$t['home_risk_detail'].')' : '') : 'ไม่เสี่ยงอุบัติเหตุ', $t['home'] === 'risky'];
        }

        if (! empty($t['exercise'])) {
            $rows[] = ['การบริหารร่างกาย', match ($t['exercise']) {
                'regular' => 'บริหารสม่ำเสมอ', 'irregular' => 'บริหารไม่สม่ำเสมอ', 'none' => 'ไม่บริหาร', default => $t['exercise'],
            }, $t['exercise'] === 'none'];
        }

        if (! empty($t['other_findings'])) {
            $rows[] = ['อาการผิดปกติอื่นๆ', $t['other_findings'], true];
        }

        return $rows;
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(FollowUpPlan::class, 'follow_up_plan_id');
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function nextPlan(): BelongsTo
    {
        return $this->belongsTo(FollowUpPlan::class, 'next_follow_up_plan_id');
    }

    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null;
    }

    public function decisionEditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decision_edited_by');
    }

    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * ลบ (ยกเลิก) บันทึกผลที่บันทึกผิด/ซ้ำได้เมื่อ: แอดมินลบได้ทุกรายการ / ทีมเยี่ยมบ้านลบได้เฉพาะรายการที่ยังไม่ผ่านการยืนยัน
     * การตัดสินใจของพยาบาล — และต้องไม่มีผลติดตามครั้งถัดไปของเคสเดียวกันบันทึกไว้แล้ว (ให้ลบจากครั้งหลังสุดย้อนกลับมา)
     */
    public function canBeVoidedBy(User $user): bool
    {
        if ($this->trashed()) {
            return false;
        }

        $allowed = $user->role === User::ROLE_ADMIN
            || ($user->role === User::ROLE_HOME_VISIT_TEAM && ! $this->isConfirmed());

        if (! $allowed) {
            return false;
        }

        $plan = $this->plan;

        return ! $plan->referral->followUpPlans()
            ->where('plan_number', '>', $plan->plan_number)
            ->whereHas('record')
            ->exists();
    }

    /**
     * แก้ไขผลติดตามที่บันทึกแล้วได้เมื่อ: แอดมินแก้ได้ทุกรายการ (ต้องระบุเหตุผลถ้าพยาบาลยืนยันการตัดสินใจไปแล้ว) /
     * ทีมเยี่ยมบ้านแก้ได้เฉพาะรายการที่ยังไม่ผ่านการยืนยัน — ส่วนใหญ่คือกรณีผู้บันทึกส่งข้อมูลมาไม่ครบและพยาบาลเพิ่งมาเห็นตอนตรวจสอบ
     */
    public function canBeEditedBy(User $user): bool
    {
        if ($this->trashed()) {
            return false;
        }

        return $user->role === User::ROLE_ADMIN
            || ($user->role === User::ROLE_HOME_VISIT_TEAM && ! $this->isConfirmed());
    }

    public function wasDecisionAmended(): bool
    {
        return $this->decision_edited_at !== null;
    }

    /**
     * แอดมินแก้การตัดสินใจได้เมื่อ: ยืนยันแล้ว, ยังไม่เคยถูกแก้ (แก้ได้ 1 ครั้ง) และนัดครั้งถัดๆ ไปของเคสนี้ยังไม่มี
     * ผลติดตามบันทึกไว้ (ถ้ามีแล้ว การแก้ย้อนหลังจะทำให้ลำดับการติดตามเพี้ยน)
     */
    public function canAmendDecision(): bool
    {
        if (! $this->isConfirmed() || $this->wasDecisionAmended()) {
            return false;
        }

        $plan = $this->plan;

        return ! $plan->referral->followUpPlans()
            ->where('plan_number', '>', $plan->plan_number)
            ->whereHas('record')
            ->exists();
    }
}
