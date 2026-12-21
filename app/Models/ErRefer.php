<?php

namespace App\Models;

use App\Support\ThaiDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * ผู้ป่วยที่ห้องฉุกเฉิน (ER) Refer ไป รพ.ปลายทาง และพยาบาล ER โทรติดตามผลเอง — โมดูลแยกจาก Referral (ใบส่งต่อเยี่ยมบ้าน)
 * ไม่ใช้ AI ใดๆ ทั้งสิ้น กติกาธุรกิจอยู่ที่ App\Services\ErReferService และ displayStatus()/canForwardToHomeVisit() ในโมเดลนี้
 */
class ErRefer extends Model
{
    public const STATUS_FOLLOWING = 'following';
    public const STATUS_CLOSED = 'closed';

    public const CLOSE_REASON_DISCHARGED = 'discharged';
    public const CLOSE_REASON_DIED = 'died';
    public const CLOSE_REASON_COMPLETED = 'completed';

    public const CLOSE_REASON_LABELS = [
        self::CLOSE_REASON_DISCHARGED => 'จำหน่าย',
        self::CLOSE_REASON_DIED => 'เสียชีวิต',
        self::CLOSE_REASON_COMPLETED => 'ติดตามครบ 2 ครั้ง (กำลังพล)',
    ];

    public const TYPE_STROKE = 'stroke_fast_track';
    public const TYPE_STEMI = 'stemi';
    public const TYPE_TRAUMA = 'trauma';
    public const TYPE_OTHER = 'other';

    /** ป้ายสั้น (ตาราง/สรุป) */
    public const TYPE_LABELS = [
        self::TYPE_STROKE => 'Stroke Fast Track',
        self::TYPE_STEMI => 'STEMI',
        self::TYPE_TRAUMA => 'อุบัติเหตุ-บาดเจ็บ',
        self::TYPE_OTHER => 'อื่นๆ',
    ];

    /** ป้ายเต็ม (ตัวเลือกในฟอร์ม) */
    public const TYPE_LABELS_LONG = [
        self::TYPE_STROKE => 'Stroke Fast Track',
        self::TYPE_STEMI => 'STEMI',
        self::TYPE_TRAUMA => 'อุบัติเหตุ-บาดเจ็บ (Trauma)',
        self::TYPE_OTHER => 'อื่นๆ',
    ];

    public const SHIFT_MORNING = 'morning';
    public const SHIFT_AFTERNOON = 'afternoon';
    public const SHIFT_NIGHT = 'night';

    public const SHIFT_LABELS = [
        self::SHIFT_MORNING => 'เวรเช้า',
        self::SHIFT_AFTERNOON => 'เวรบ่าย',
        self::SHIFT_NIGHT => 'เวรดึก',
    ];

    public const ALLERGY_NONE = 'none';
    public const ALLERGY_ALLERGIC = 'allergic';
    public const ALLERGY_UNKNOWN = 'unknown';

    public const ALLERGY_LABELS = [
        self::ALLERGY_NONE => 'ไม่มีประวัติแพ้ยา',
        self::ALLERGY_ALLERGIC => 'แพ้ยา',
        self::ALLERGY_UNKNOWN => 'ไม่ทราบประวัติแพ้ยา',
    ];

    public const PRIOR_CARE_LABELS = [
        'regular' => 'รักษาสม่ำเสมอ',
        'missed_meds' => 'ขาดยา',
        'loss_fu' => 'Loss F/U',
    ];

    public const OUTCOME_ADMIT = 'admit';
    public const OUTCOME_DISCHARGED = 'discharged';
    public const OUTCOME_DIED = 'died';
    public const OUTCOME_UNKNOWN = 'unknown';

    public const OUTCOME_LABELS = [
        self::OUTCOME_ADMIT => 'Admit',
        self::OUTCOME_DISCHARGED => 'จำหน่าย',
        self::OUTCOME_DIED => 'เสียชีวิต',
        self::OUTCOME_UNKNOWN => 'ยังไม่ทราบ',
    ];

    public const ROLE_STAFF = 'staff';
    public const ROLE_INTERN = 'intern';

    public const DOCTOR_ROLE_LABELS = [
        self::ROLE_STAFF => 'Staff',
        self::ROLE_INTERN => 'Intern',
    ];

    /** ติดตามครั้งที่ 1 ภายในกี่ชั่วโมงหลัง Refer (ผู้ใช้ยืนยัน 2026-12-21) */
    public const FIRST_FOLLOW_UP_HOURS = 48;

    // สถานะที่แสดงผล (displayStatus) เรียงตามความสำคัญเหมือน prototype v8
    public const DS_OVERDUE = 'overdue';
    public const DS_DUE_TODAY = 'due_today';
    public const DS_AWAITING_FIRST = 'awaiting_first';
    public const DS_RETRY = 'retry';
    public const DS_AWAITING_SECOND = 'awaiting_second';
    public const DS_ADMIT_WAITING = 'admit_waiting';
    public const DS_COMPLETED = 'completed';

    /** [ป้ายเต็ม, ป้ายสั้น, chip class, ระดับสีแถว, ลำดับเรียง] */
    public const DISPLAY_STATUSES = [
        self::DS_OVERDUE => ['label' => 'เกินกำหนดติดตามครั้งที่ 1', 'short' => 'เกินกำหนด', 'chip' => 'chip-overdue', 'sev' => 'sev-red', 'order' => 0],
        self::DS_DUE_TODAY => ['label' => 'ครบกำหนดติดตามครั้งที่ 1 วันนี้', 'short' => 'ครบกำหนดวันนี้', 'chip' => 'chip-today', 'sev' => 'sev-yellow', 'order' => 1],
        self::DS_AWAITING_FIRST => ['label' => 'รอติดตามครั้งที่ 1', 'short' => 'รอติดตามครั้งที่ 1', 'chip' => 'chip-neutral', 'sev' => '', 'order' => 2],
        self::DS_RETRY => ['label' => 'รอติดต่อซ้ำ', 'short' => 'รอติดต่อซ้ำ', 'chip' => 'chip-inprogress', 'sev' => 'sev-palliative', 'order' => 3],
        self::DS_AWAITING_SECOND => ['label' => 'รอติดตามครั้งที่ 2 (กำลังพล)', 'short' => 'รอติดตามครั้งที่ 2 (กำลังพล)', 'chip' => 'chip-mil', 'sev' => 'sev-palliative', 'order' => 4],
        self::DS_ADMIT_WAITING => ['label' => 'อยู่ระหว่างรักษา (Admit) — รอติดตามซ้ำ', 'short' => 'Admit รอติดตามซ้ำ', 'chip' => 'chip-neutral', 'sev' => '', 'order' => 5],
        self::DS_COMPLETED => ['label' => 'ติดตามครบถ้วน', 'short' => 'ติดตามครบถ้วน', 'chip' => 'chip-done', 'sev' => 'sev-green', 'order' => 6],
    ];

    public const COVERAGE_OPTIONS = [
        'บัตรทอง (สิทธิหลักประกันสุขภาพแห่งชาติ)',
        'ประกันสังคม',
        'ข้าราชการ/รัฐวิสาหกิจ',
        'ชำระเงินเอง',
        'ประกันเอกชน',
        'อื่นๆ',
    ];

    public const MILITARY_UNIT_OPTIONS = ['มทบ.31', 'ร้อย.มทบ.31', 'ร้อย.สห.มทบ.31', 'ศฝ.นศท.มทบ.31', 'รพ.ค่ายจิรประวัติ', 'ร.4', 'ร.4 พัน.1', 'ร.4 พัน.2', 'ข.พัน.4 พล.ร.4', 'ป.4 พัน.4', 'คลังแสง3.คส.สพ.ทบ.', 'ผอส.กษส.3 กส.ทบ.', 'มว.ขบร.สน.3 กอง สพ.พล.ร.4', 'สง.สด.จว.นว.', 'สง.สด.จว.อน.'];

    public const RELATIVE_RELATIONS = ['บุตร/ธิดา', 'คู่สมรส', 'บิดา/มารดา', 'พี่/น้อง', 'ญาติ', 'ผู้ดูแลจ้าง/ไม่ใช่ญาติ', 'อื่นๆ'];

    protected $table = 'er_refers';

    protected $fillable = [
        'hn', 'patient_name', 'age', 'id_card', 'patient_status', 'military_unit', 'coverage_type',
        'drug_allergy', 'drug_allergy_detail',
        'address_line', 'sub_district', 'district', 'province', 'zone',
        'relative_name', 'relative_relation', 'contact_phone',
        'refer_type', 'destination_hospital', 'referred_at', 'er_shift', 'er_visit_time', 'doctors',
        'chief_complaint', 'diagnosis', 'underlying_disease', 'prior_care_status', 'prior_care_hospital', 'refer_reason',
        'first_due_at', 'second_due_at', 'retry_due_at',
        'outcome', 'status', 'closed_at', 'close_reason',
        'home_visit_referral_id', 'home_visit_referred_at', 'home_visit_referred_by',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'age' => 'integer',
            'doctors' => 'array',
            'referred_at' => 'datetime',
            'first_due_at' => 'datetime',
            'second_due_at' => 'datetime',
            'retry_due_at' => 'datetime',
            'closed_at' => 'datetime',
            'home_visit_referred_at' => 'datetime',
        ];
    }

    private static ?bool $supportedCache = null;

    /** ตาราง er_refers + er_refer_calls มีในฐานข้อมูลแล้วหรือยัง (production ต้องรัน SQL ก่อน — ยังไม่มี = โมดูลปิดอยู่ ไม่ error) */
    public static function supported(): bool
    {
        if (self::$supportedCache !== null) {
            return self::$supportedCache;
        }

        try {
            return self::$supportedCache = Schema::hasTable('er_refers') && Schema::hasTable('er_refer_calls');
        } catch (\Throwable) {
            return self::$supportedCache = false;
        }
    }

    /** ล้างผลที่จำไว้ของ supported() (ใช้ในเทสต์) */
    public static function forgetSupportedCache(): void
    {
        self::$supportedCache = null;
    }

    // ---------------------------------------------------------------- relations

    public function calls(): HasMany
    {
        return $this->hasMany(ErReferCall::class, 'er_refer_id')->orderBy('called_at')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function homeVisitReferral(): BelongsTo
    {
        return $this->belongsTo(Referral::class, 'home_visit_referral_id');
    }

    public function homeVisitReferrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'home_visit_referred_by');
    }

    // ---------------------------------------------------------------- scopes

    public function scopeFollowing(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_FOLLOWING);
    }

    /** ค้นหาด้วยชื่อ / HN / รพ.ปลายทาง / Dx */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim(mb_substr((string) $term, 0, 60));
        if ($term === '') {
            return $query;
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return $query->where(function (Builder $q) use ($like) {
            $q->where('patient_name', 'like', $like)
                ->orWhere('hn', 'like', $like)
                ->orWhere('destination_hospital', 'like', $like)
                ->orWhere('diagnosis', 'like', $like);
        });
    }

    // ---------------------------------------------------------------- patient info helpers

    public function isMilitary(): bool
    {
        return $this->patient_status === Referral::PATIENT_STATUS_MILITARY;
    }

    public function isInArea(): bool
    {
        return $this->zone === Patient::ZONE_IN_AREA;
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }

    public function patientStatusLabel(): string
    {
        return Referral::PATIENT_STATUS_LABELS[$this->patient_status] ?? (string) $this->patient_status;
    }

    public function referTypeLabel(): string
    {
        return self::TYPE_LABELS[$this->refer_type] ?? self::TYPE_LABELS[self::TYPE_OTHER];
    }

    public function shiftLabel(): string
    {
        return self::SHIFT_LABELS[$this->er_shift] ?? (string) $this->er_shift;
    }

    public function priorCareLabel(): ?string
    {
        return self::PRIOR_CARE_LABELS[$this->prior_care_status] ?? null;
    }

    /** "แพ้ยา: Penicillin (ผื่น)" / "ไม่มีประวัติแพ้ยา" / "ไม่ทราบประวัติแพ้ยา" */
    public function drugAllergyText(): string
    {
        $label = self::ALLERGY_LABELS[$this->drug_allergy] ?? self::ALLERGY_LABELS[self::ALLERGY_UNKNOWN];

        return $this->drug_allergy === self::ALLERGY_ALLERGIC && $this->drug_allergy_detail
            ? $label.': '.$this->drug_allergy_detail
            : $label;
    }

    public function hasDrugAllergy(): bool
    {
        return $this->drug_allergy === self::ALLERGY_ALLERGIC;
    }

    /** แพทย์ตามตำแหน่ง ('staff' | 'intern') เป็นรายชื่อ */
    public function doctorNames(string $role): array
    {
        return collect($this->doctors ?? [])
            ->filter(fn ($d) => ($d['role'] ?? null) === $role && trim((string) ($d['name'] ?? '')) !== '')
            ->pluck('name')->values()->all();
    }

    /** "Staff: นพ.A, พญ.B · Intern: นพ.C" */
    public function doctorsLine(): string
    {
        $parts = [];
        foreach (self::DOCTOR_ROLE_LABELS as $role => $label) {
            $names = $this->doctorNames($role);
            if ($names) {
                $parts[] = $label.': '.implode(', ', $names);
            }
        }

        return implode(' · ', $parts);
    }

    /** "ต.ในเมือง อ.เมือง จ.นครสวรรค์" (ไม่รวมบ้านเลขที่) */
    public function areaText(): string
    {
        return trim(collect([
            $this->sub_district ? 'ต.'.preg_replace('/^(ตำบล|ต\.)\s*/u', '', $this->sub_district) : null,
            $this->district ? 'อ.'.preg_replace('/^(อำเภอ|อ\.)\s*/u', '', $this->district) : null,
            $this->province ? 'จ.'.preg_replace('/^(จังหวัด|จ\.)\s*/u', '', $this->province) : null,
        ])->filter()->implode(' '));
    }

    /** ที่อยู่ทั้งบรรทัด (บ้านเลขที่ + ตำบล อำเภอ จังหวัด) */
    public function fullAddressText(): string
    {
        return trim(implode(' ', array_filter([$this->address_line, $this->areaText()])));
    }

    // ---------------------------------------------------------------- follow-up state

    /** @return Collection<int, ErReferCall> */
    private function callList(): Collection
    {
        return $this->calls;
    }

    /** การติดตามที่ได้ข้อมูลจริง (kind=followup) เรียงตามเวลา */
    public function followupCalls(): Collection
    {
        return $this->callList()->where('kind', ErReferCall::KIND_FOLLOWUP)->values();
    }

    public function retryCalls(): Collection
    {
        return $this->callList()->where('kind', ErReferCall::KIND_RETRY)->values();
    }

    public function latestFollowup(): ?ErReferCall
    {
        return $this->followupCalls()->last();
    }

    public function hasFollowup(): bool
    {
        return $this->followupCalls()->isNotEmpty();
    }

    /** ลำดับ (1/2) ที่ "เสร็จสิ้น" แล้ว = ติดตามที่ได้ผลเป็นจำหน่ายหรือเสียชีวิต — Admit/ยังไม่ทราบ ยังไม่นับว่าครบลำดับนั้น */
    public function resolvedSequences(): array
    {
        return $this->followupCalls()
            ->filter(fn (ErReferCall $c) => in_array($c->patient_outcome, [self::OUTCOME_DISCHARGED, self::OUTCOME_DIED], true))
            ->pluck('sequence')->filter()->unique()->sort()->values()->map(fn ($s) => (int) $s)->all();
    }

    /**
     * ลำดับของการติดตามที่ได้ข้อมูลครั้งถัดไป: 1 (หรือ 1 ต่อ ถ้ายัง Admit อยู่) / 2 (เฉพาะกำลังพลหลังครั้งที่ 1 จำหน่ายแล้ว)
     * null = ไม่มีลำดับถัดไปแล้ว (ปิดเคสแล้ว หรือไม่ใช่กำลังพลและครบครั้งที่ 1 แล้ว)
     * การติดต่อไม่ได้ (retry) ไม่ทำให้ลำดับเลื่อน
     */
    public function nextSequence(): ?int
    {
        if ($this->isClosed()) {
            return null;
        }

        $resolved = $this->resolvedSequences();
        if (! in_array(1, $resolved, true)) {
            return 1;
        }

        return $this->isMilitary() && ! in_array(2, $resolved, true) ? 2 : null;
    }

    /** ผลล่าสุดที่ได้จากการติดตาม (outcome) — fallback จากการติดตามล่าสุดถ้าคอลัมน์ยังว่าง */
    public function latestOutcome(): ?string
    {
        return $this->outcome ?? $this->latestFollowup()?->patient_outcome;
    }

    public function displayStatus(): string
    {
        if ($this->isClosed()) {
            return self::DS_COMPLETED;
        }
        if ($this->retry_due_at !== null) {
            return self::DS_RETRY;
        }

        $resolved = $this->resolvedSequences();
        // กำลังพล: ครั้งที่ 1 ได้ข้อมูลและจำหน่ายแล้ว ยังไม่ได้ครั้งที่ 2 — ไม่คำนวณเกินกำหนดเอง (ไม่มีเกณฑ์)
        if ($this->isMilitary() && in_array(1, $resolved, true) && ! in_array(2, $resolved, true)
            && (int) $this->latestFollowup()?->sequence === 1) {
            return self::DS_AWAITING_SECOND;
        }
        if ($this->hasFollowup()) {
            return self::DS_ADMIT_WAITING;
        }

        $due = $this->first_due_at;
        if ($due === null) {
            return self::DS_AWAITING_FIRST;
        }
        if ($due->lt(now())) {
            return self::DS_OVERDUE;
        }

        return $due->lte(now()->endOfDay()) ? self::DS_DUE_TODAY : self::DS_AWAITING_FIRST;
    }

    public function displayStatusInfo(): array
    {
        return self::DISPLAY_STATUSES[$this->displayStatus()];
    }

    public function displayStatusLabel(): string
    {
        return $this->displayStatusInfo()['label'];
    }

    public function displayStatusChipClass(): string
    {
        return $this->displayStatusInfo()['chip'];
    }

    public function displayStatusOrder(): int
    {
        return $this->displayStatusInfo()['order'];
    }

    /** วัน-เวลาที่ต้องดำเนินการครั้งถัดไป ตามสถานะ (null = ไม่มี เช่น ปิดแล้ว หรือกำลังพลที่ยังไม่ได้นัดครั้งที่ 2) */
    public function nextDueAt(): ?Carbon
    {
        return match ($this->displayStatus()) {
            self::DS_COMPLETED => null,
            self::DS_RETRY => $this->retry_due_at,
            self::DS_AWAITING_SECOND => $this->second_due_at,
            self::DS_ADMIT_WAITING => $this->latestFollowup()?->next_due_at,
            default => $this->first_due_at,
        };
    }

    /** เลยวัน-เวลาดำเนินการครั้งถัดไปแล้วหรือยัง (ครั้งที่ 2 ของกำลังพลไม่เคยถือว่าเกินกำหนดอัตโนมัติ — ไม่มีเกณฑ์) */
    public function isNextDueOverdue(): bool
    {
        if ($this->displayStatus() === self::DS_AWAITING_SECOND) {
            return false;
        }
        $due = $this->nextDueAt();

        return $due !== null && $due->lt(now());
    }

    /** กำหนดมาตรฐาน = เวลา Refer + 48 ชม. */
    public function standardFirstDueAt(): ?Carbon
    {
        return $this->referred_at?->copy()->addHours(self::FIRST_FOLLOW_UP_HOURS);
    }

    /** กำหนดติดตามครั้งที่ 1 ที่ตั้งไว้เกินเกณฑ์ 48 ชม. หลัง Refer หรือไม่ (เตือนให้มีเหตุผล ไม่ได้ห้าม) */
    public function firstDueExceedsStandard(): bool
    {
        $std = $this->standardFirstDueAt();

        return $std !== null && $this->first_due_at !== null && $this->first_due_at->gt($std);
    }

    /** เวลาที่เกินกำหนดติดตามครั้งที่ 1 เป็นชั่วโมง (0 ถ้ายังไม่เกิน) */
    public function overdueHours(): float
    {
        $due = $this->nextDueAt();

        return $due !== null && $due->lt(now()) ? round($due->diffInMinutes(now()) / 60, 1) : 0.0;
    }

    // ---------------------------------------------------------------- home visit forwarding

    /**
     * ส่งต่อเยี่ยมบ้านได้เมื่อ: อยู่ในเขต + ปิดการติดตามแล้ว (ไม่ใช่เสียชีวิต) + ผลล่าสุดคือจำหน่าย + ยังไม่เคยส่งต่อ
     * + (กำลังพล) ติดตามครบ 2 ครั้งแล้ว — ส่งต่อแล้วเป็นแค่ "สร้างเคสรอตรวจสอบ" ทีมเยี่ยมบ้านยืนยันแผนเอง
     */
    public function canForwardToHomeVisit(): bool
    {
        return $this->homeVisitState() === 'ready';
    }

    /**
     * สถานะปุ่มส่งต่อเยี่ยมบ้าน (ตรงกับ hvState ใน prototype):
     * dead = เสียชีวิต · out = นอกเขต (ปิดแล้ว) · none = นอกเขต (ยังติดตามอยู่) · fwd = ส่งต่อแล้ว · ready = ส่งต่อได้ · wait = ในเขตแต่ยังไม่ครบเงื่อนไข
     */
    public function homeVisitState(): string
    {
        if ($this->close_reason === self::CLOSE_REASON_DIED || $this->latestOutcome() === self::OUTCOME_DIED) {
            return 'dead';
        }
        if (! $this->isInArea()) {
            return $this->isClosed() ? 'out' : 'none';
        }
        if ($this->home_visit_referral_id !== null || $this->home_visit_referred_at !== null) {
            return 'fwd';
        }
        if (! $this->isClosed() || $this->latestOutcome() !== self::OUTCOME_DISCHARGED) {
            return 'wait';
        }
        if ($this->isMilitary() && count(array_intersect([1, 2], $this->resolvedSequences())) < 2) {
            return 'wait';
        }

        return 'ready';
    }

    /** ข้อความอธิบายว่าทำไมยังส่งต่อเยี่ยมบ้านไม่ได้ (null = ส่งได้ หรือไม่ต้องแสดง) */
    public function homeVisitNote(): ?string
    {
        return match ($this->homeVisitState()) {
            'dead' => 'เสียชีวิต — ไม่ส่งต่อเยี่ยมบ้าน',
            'out', 'none' => 'นอกเขต — ไม่ส่งต่อเยี่ยมบ้าน',
            'wait' => $this->isMilitary() ? 'กำลังพลต้องติดตามให้ครบ 2 ครั้งก่อน' : 'ต้องติดตามให้ครบถ้วนก่อน',
            default => null,
        };
    }

    // ---------------------------------------------------------------- timeline

    /**
     * เหตุการณ์ตามลำดับเวลาสำหรับหน้าไทม์ไลน์ — แต่ละรายการ: type (refer|call_ok|call_fail|closed|forwarded), at, title, call (ถ้าเป็นการโทร)
     * ไม่รวมรายการ "ยังไม่ดำเนินการ" — view ใช้ nextDueAt()/displayStatus() แสดงรายการข้างหน้าเอง
     *
     * @return array<int, array<string, mixed>>
     */
    public function timelineEvents(): array
    {
        $events = [['type' => 'refer', 'at' => $this->referred_at, 'title' => 'Refer ออกจาก ER', 'call' => null]];

        foreach ($this->callList() as $call) {
            $events[] = $call->kind === ErReferCall::KIND_RETRY
                ? ['type' => 'call_fail', 'at' => $call->called_at, 'title' => 'ติดต่อ รพ.ปลายทางไม่ได้ (นัดติดต่อซ้ำ — ไม่นับเป็นการติดตามครั้งที่ 2)', 'call' => $call]
                : ['type' => 'call_ok', 'at' => $call->called_at, 'title' => 'ติดตามครั้งที่ '.$call->sequence, 'call' => $call];
        }

        if ($this->isClosed() && $this->closed_at) {
            $events[] = ['type' => 'closed', 'at' => $this->closed_at, 'title' => 'ปิดการติดตาม — '.(self::CLOSE_REASON_LABELS[$this->close_reason] ?? ''), 'call' => null];
        }
        if ($this->home_visit_referred_at) {
            $events[] = ['type' => 'forwarded', 'at' => $this->home_visit_referred_at, 'title' => 'ส่งต่อเยี่ยมบ้าน', 'call' => null];
        }

        usort($events, fn ($a, $b) => $a['at'] <=> $b['at']);

        return $events;
    }

    /** เวร (morning/afternoon/night) จากเวลา "HH:MM" — เหมือน prototype: 08:00–15:59 เช้า, 16:00–23:59 บ่าย, นอกนั้นดึก */
    public static function shiftForTime(?string $time): string
    {
        $hour = (int) substr((string) $time, 0, 2);

        return match (true) {
            $hour >= 8 && $hour < 16 => self::SHIFT_MORNING,
            $hour >= 16 => self::SHIFT_AFTERNOON,
            default => self::SHIFT_NIGHT,
        };
    }

    public function referredAtThai(): string
    {
        return ThaiDate::dateTime($this->referred_at);
    }
}
