<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisitRule extends Model
{
    use HasFactory;

    public const TYPE_FIXED_COUNT = 'fixed_count';
    public const TYPE_SCORE_BASED = 'score_based';
    public const TYPE_MILESTONE_BASED = 'milestone_based';

    protected $fillable = [
        'case_type_id',
        'rule_type',
        'fixed_visit_count',
        'fixed_interval_days',
        'score_rules',
        'milestones',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'score_rules' => 'array',
            'milestones' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function caseType(): BelongsTo
    {
        return $this->belongsTo(CaseType::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * หาความถี่การติดตาม (จำนวนวัน) จากคะแนนที่ให้มา — ใช้เมื่อ rule_type = score_based
     */
    public function intervalDaysForScore(int $score): ?int
    {
        foreach ($this->score_rules ?? [] as $range) {
            if ($score >= $range['min'] && $score <= $range['max']) {
                return $range['interval_days'];
            }
        }

        return null;
    }

    /**
     * หาจำนวนวัน (นับจากวันผ่าตัด หรือ visited_at ของแผนครั้งที่ 1 ถ้าไม่มีวันผ่าตัด) ที่ครั้งเยี่ยมที่ระบุควรครบกำหนด — ใช้เมื่อ
     * rule_type = milestone_based เช่น TKA/UKA ที่มี milestone คงที่ (3 เดือน/4 เดือน/1 ปี) ไม่ขึ้นกับ
     * คะแนนใดๆ คืนค่า null ถ้าไม่มี milestone สำหรับครั้งนั้น (เช่น เลยครั้งสุดท้ายไปแล้ว)
     */
    public function dueDateOffsetForVisit(int $visitNumber): ?int
    {
        foreach ($this->milestones ?? [] as $milestone) {
            if ((int) ($milestone['visit_number'] ?? null) === $visitNumber) {
                return (int) $milestone['offset_days'];
            }
        }

        return null;
    }
}
