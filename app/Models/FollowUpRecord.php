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
        'palliative_assessment',
        'photo_paths',
        'ai_analysis',
        'ai_analysis_generated_at',
        'risk_flag',
        'nurse_decision',
        'decision_notes',
        'confirmed_by',
        'confirmed_at',
        'next_follow_up_plan_id',
        'decision_previous',
        'decision_edited_by',
        'decision_edited_at',
        'decision_edit_reason',
        'deleted_by',
        'deletion_reason',
    ];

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
            'photo_paths' => 'array',
            'ai_analysis' => 'array',
            'ai_analysis_generated_at' => 'datetime',
            'risk_flag' => 'boolean',
            'confirmed_at' => 'datetime',
            'decision_edited_at' => 'datetime',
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
