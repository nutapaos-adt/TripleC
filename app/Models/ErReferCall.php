<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * การโทรติดตามผู้ป่วย Refer out หนึ่งครั้ง
 * - followup = ได้ข้อมูลจาก รพ.ปลายทาง (sequence 1 หรือ 2; Admit ที่ต้องติดตามซ้ำใช้ลำดับเดิมจนกว่าจะจำหน่าย/เสียชีวิต)
 * - retry = ติดต่อไม่ได้ → นัดติดต่อซ้ำ (ไม่มี sequence ไม่ทำให้ลำดับเลื่อน)
 */
class ErReferCall extends Model
{
    public const KIND_FOLLOWUP = 'followup';
    public const KIND_RETRY = 'retry';

    public const SAFETY_SAFE = 'safe';
    public const SAFETY_INCIDENT = 'incident';

    public const SAFETY_LABELS = [
        self::SAFETY_SAFE => 'ปลอดภัยดี',
        self::SAFETY_INCIDENT => 'มีเหตุการณ์ผิดปกติ',
    ];

    public const PROBLEM_NONE = 'none';
    public const PROBLEM_HAS = 'has_problem';

    public const PROBLEM_LABELS = [
        self::PROBLEM_NONE => 'ไม่มีปัญหา',
        self::PROBLEM_HAS => 'มีปัญหา',
    ];

    /** เหตุผลที่ติดต่อไม่ได้ (ตัวเลือกใน prototype) — เก็บในช่อง note */
    public const RETRY_REASONS = [
        'ติดต่อไม่ได้ / ไม่มีผู้รับสาย',
        'ผู้รับสายไม่ใช่ผู้ที่ให้ข้อมูลได้',
        'รพ.ปลายทางขอให้ติดต่อกลับภายหลัง',
        'อื่นๆ',
    ];

    protected $table = 'er_refer_calls';

    protected $fillable = [
        'er_refer_id', 'kind', 'sequence', 'called_at', 'caller_user_id', 'caller_name',
        'informant_name', 'informant_position', 'destination_phone',
        'post_diagnosis', 'transfer_safety', 'transfer_safety_note', 'treatment_received',
        'patient_outcome', 'ward_name', 'problem_status', 'problem_note', 'note', 'next_due_at',
    ];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'called_at' => 'datetime',
            'next_due_at' => 'datetime',
        ];
    }

    public function erRefer(): BelongsTo
    {
        return $this->belongsTo(ErRefer::class, 'er_refer_id');
    }

    public function caller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'caller_user_id');
    }

    public function isFollowup(): bool
    {
        return $this->kind === self::KIND_FOLLOWUP;
    }

    public function outcomeLabel(): ?string
    {
        return ErRefer::OUTCOME_LABELS[$this->patient_outcome] ?? null;
    }

    public function safetyText(): ?string
    {
        if (! isset(self::SAFETY_LABELS[$this->transfer_safety])) {
            return null;
        }

        return $this->transfer_safety === self::SAFETY_INCIDENT && $this->transfer_safety_note
            ? self::SAFETY_LABELS[$this->transfer_safety].' — '.$this->transfer_safety_note
            : self::SAFETY_LABELS[$this->transfer_safety];
    }

    public function problemText(): ?string
    {
        if (! isset(self::PROBLEM_LABELS[$this->problem_status])) {
            return null;
        }

        return $this->problem_status === self::PROBLEM_HAS && $this->problem_note
            ? self::PROBLEM_LABELS[$this->problem_status].' — '.$this->problem_note
            : self::PROBLEM_LABELS[$this->problem_status];
    }
}
