<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Referral extends Model
{
    use HasFactory;

    public const SOURCE_WARD = 'ward';
    public const SOURCE_OPD = 'opd';
    public const SOURCE_INTERNAL_DEPT = 'internal_dept';
    public const SOURCE_EXTERNAL_HOSPITAL = 'external_hospital';

    public const STATUS_PENDING_REVIEW = 'pending_review';
    public const STATUS_PLAN_CONFIRMED = 'plan_confirmed';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_CLOSED = 'closed';

    public const STATUS_LABELS = [
        self::STATUS_PENDING_REVIEW => 'รอตรวจสอบ',
        self::STATUS_PLAN_CONFIRMED => 'ยืนยันแผนแล้ว',
        self::STATUS_IN_PROGRESS => 'กำลังติดตาม',
        self::STATUS_CLOSED => 'ปิดเคสแล้ว',
    ];

    public const CLOSE_REASON_RECOVERED = 'recovered';
    public const CLOSE_REASON_TRANSFERRED = 'transferred';
    public const CLOSE_REASON_DECLINED = 'declined';
    public const CLOSE_REASON_DECEASED = 'deceased';

    /** ตั้งอัตโนมัติเมื่อพยาบาลตัดสินใจ "ส่งต่อ" สถานพยาบาล (ไม่ได้ให้เลือกในรายการเหตุผลปิดเคส) */
    public const CLOSE_REASON_REFERRED = 'referred';

    /** เหตุผลปิดเคสทั้งหมดที่ใช้แสดงผล (รวม "ส่งต่อสถานพยาบาล" ที่ระบบตั้งให้เองตอนเลือก "ส่งต่อ") */
    public const CLOSE_REASON_LABELS = [
        self::CLOSE_REASON_RECOVERED => 'หายแล้ว/พ้นภาวะที่ต้องติดตาม',
        self::CLOSE_REASON_TRANSFERRED => 'ย้ายที่รักษา/ย้ายออกนอกพื้นที่',
        self::CLOSE_REASON_DECLINED => 'ผู้ป่วย/ญาติปฏิเสธการติดตาม',
        self::CLOSE_REASON_DECEASED => 'เสียชีวิต',
        self::CLOSE_REASON_REFERRED => 'ส่งต่อสถานพยาบาล',
    ];

    /** เหตุผลที่พยาบาลเลือกได้ตอนตัดสินใจ "ปิดเคส" (ไม่รวม "ส่งต่อสถานพยาบาล" ซึ่งมาจากการตัดสินใจ "ส่งต่อ") */
    public static function closeReasonChoices(): array
    {
        return array_diff_key(self::CLOSE_REASON_LABELS, [self::CLOSE_REASON_REFERRED => true]);
    }

    /** ช่วงวันที่ถือว่าเป็นการกลับเข้ารักษาซ้ำ (Re-admit) หลังจำหน่าย */
    public const READMIT_WINDOW_DAYS = 28;

    public const STATUS_CHIP_CLASSES = [
        self::STATUS_PENDING_REVIEW => 'chip-warning',
        self::STATUS_PLAN_CONFIRMED => 'chip-success',
        self::STATUS_IN_PROGRESS => 'chip-inprogress',
        self::STATUS_CLOSED => 'chip-closed',
    ];

    public const PATIENT_STATUS_CIVILIAN = 'civilian';
    public const PATIENT_STATUS_MILITARY = 'military';
    public const PATIENT_STATUS_MILITARY_FAMILY = 'military_family';
    public const PATIENT_STATUS_MILITARY_PENSIONER = 'military_pensioner';
    public const PATIENT_STATUS_MILITARY_PENSIONER_FAMILY = 'military_pensioner_family';

    public const PATIENT_STATUS_LABELS = [
        self::PATIENT_STATUS_CIVILIAN => 'ประชาชน',
        self::PATIENT_STATUS_MILITARY => 'กำลังพล',
        self::PATIENT_STATUS_MILITARY_FAMILY => 'ครอบครัวกำลังพล',
        self::PATIENT_STATUS_MILITARY_PENSIONER => 'ทหารบำนาญ',
        self::PATIENT_STATUS_MILITARY_PENSIONER_FAMILY => 'ครอบครัวทหารบำนาญ',
    ];

    /** สถานะที่เพิ่มทีหลัง — ต้องรอ SQL ขยายคอลัมน์ patient_status บน production (เดิมเป็น enum 3 ค่า) */
    public const PATIENT_STATUSES_NEEDING_WIDE_COLUMN = [
        self::PATIENT_STATUS_MILITARY_PENSIONER,
        self::PATIENT_STATUS_MILITARY_PENSIONER_FAMILY,
    ];

    /** สถานะผู้ป่วยทั้งหมดที่ไม่ใช่ประชาชน (ต้องระบุหน่วยต้นสังกัด) */
    public static function militaryRelatedStatuses(): array
    {
        return array_values(array_diff(array_keys(self::PATIENT_STATUS_LABELS), [self::PATIENT_STATUS_CIVILIAN]));
    }

    /**
     * คอลัมน์ patient_status ถูกขยายจาก enum เป็น VARCHAR แล้วหรือยัง (production ต้องรัน SQL ก่อน)
     * ถ้ายังเป็น enum เดิม จะเสนอ/รับเฉพาะ 3 ค่าเดิม — กัน error 500 ตอนบันทึกค่าใหม่
     */
    public static function patientStatusWidened(): bool
    {
        static $widened = null;
        if ($widened !== null) {
            return $widened;
        }

        try {
            $driver = \Illuminate\Support\Facades\DB::connection()->getDriverName();
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                $row = \Illuminate\Support\Facades\DB::selectOne("SHOW COLUMNS FROM `referrals` LIKE 'patient_status'");
                $type = strtolower((string) ($row->Type ?? $row->type ?? ''));

                return $widened = ! str_starts_with($type, 'enum');
            }

            return $widened = true;
        } catch (\Throwable) {
            return $widened = false;
        }
    }

    /**
     * ตัวเลือกสถานะผู้ป่วยที่เลือก/บันทึกได้จริงตอนนี้ [ค่า => ป้าย] — ฟอร์มและ validation ควรใช้ตัวนี้แทน PATIENT_STATUS_LABELS
     * (ป้ายในค่าคงที่ครบทุกค่าไว้ใช้แสดงผลข้อมูลที่มีอยู่)
     */
    public static function patientStatusChoices(): array
    {
        return self::patientStatusWidened()
            ? self::PATIENT_STATUS_LABELS
            : array_diff_key(self::PATIENT_STATUS_LABELS, array_flip(self::PATIENT_STATUSES_NEEDING_WIDE_COLUMN));
    }

    public const VISIT_CONSENT_HOME = 'home_visit';
    public const VISIT_CONSENT_PHONE_ONLY = 'phone_only';
    public const VISIT_CONSENT_DECLINED = 'declined';

    public const VISIT_CONSENT_LABELS = [
        self::VISIT_CONSENT_HOME => 'ยินยอมให้เยี่ยมบ้าน',
        self::VISIT_CONSENT_PHONE_ONLY => 'ยินยอมให้เยี่ยมทางโทรศัพท์',
        self::VISIT_CONSENT_DECLINED => 'ไม่ยินยอมให้เยี่ยม',
    ];

    public const VISIT_CONSENT_CHIP_CLASSES = [
        self::VISIT_CONSENT_HOME => 'chip-done',
        self::VISIT_CONSENT_PHONE_ONLY => 'chip-warning',
        self::VISIT_CONSENT_DECLINED => 'chip-risk',
    ];

    public const DRUG_ALLERGY_NONE = 'none';
    public const DRUG_ALLERGY_YES = 'yes';
    public const DRUG_ALLERGY_UNKNOWN = 'unknown';

    public const DRUG_ALLERGY_LABELS = [
        self::DRUG_ALLERGY_NONE => 'ไม่มีประวัติแพ้ยา',
        self::DRUG_ALLERGY_YES => 'แพ้ยา',
        self::DRUG_ALLERGY_UNKNOWN => 'ไม่ทราบประวัติแพ้ยา',
    ];

    public const DRUG_ALLERGY_CHIP_CLASSES = [
        self::DRUG_ALLERGY_NONE => 'chip-done',
        self::DRUG_ALLERGY_YES => 'chip-risk',
        self::DRUG_ALLERGY_UNKNOWN => 'chip-warning',
    ];

    /** คำที่ถือว่าเป็นการผ่าตัดเปลี่ยนข้อเข่า (TKA/UKA) ในช่อง "การผ่าตัดครั้งนี้" — ใช้ทั้งตรวจรายเคสและกรองรายงาน */
    public const KNEE_REPLACEMENT_KEYWORDS = ['TKA', 'UKA', 'TKR', 'เปลี่ยนข้อเข่า', 'ข้อเข่าเทียม', 'total knee', 'knee replacement'];

    public const SEVERITY_GREEN = 'green';
    public const SEVERITY_YELLOW = 'yellow';
    public const SEVERITY_RED = 'red';
    public const SEVERITY_PALLIATIVE = 'palliative';

    public const SEVERITY_LABELS = [
        self::SEVERITY_GREEN => 'กลุ่ม 1 บ้านสีเขียว (ช่วยเหลือตนเองได้ทั้งหมด)',
        self::SEVERITY_YELLOW => 'กลุ่ม 2 บ้านสีเหลือง (ช่วยเหลือตนเองได้บางส่วน)',
        self::SEVERITY_RED => 'กลุ่ม 3 บ้านสีแดง (ช่วยเหลือตนเองไม่ได้เลย)',
        self::SEVERITY_PALLIATIVE => 'กลุ่ม 4 Palliative Care',
    ];

    public const SEVERITY_CHIP_CLASSES = [
        self::SEVERITY_GREEN => 'chip-severity-green',
        self::SEVERITY_YELLOW => 'chip-severity-yellow',
        self::SEVERITY_RED => 'chip-severity-red',
        self::SEVERITY_PALLIATIVE => 'chip-severity-palliative',
    ];

    // นัดเยี่ยมครั้งแรกต้องไม่เกินกี่วัน ตามกลุ่มความรุนแรง (Palliative ใช้ตาม PPS Score แทน ไม่มีเพดานนี้)
    public const SEVERITY_FIRST_VISIT_DEADLINE_DAYS = [
        self::SEVERITY_GREEN => 30,
        self::SEVERITY_YELLOW => 14,
        self::SEVERITY_RED => 5,
    ];

    // กลุ่ม 3 บ้านสีแดง (ประเภทเคสที่ไม่มีเกณฑ์เฉพาะ) เยี่ยมต่อเนื่องเดือนละครั้งจนพยาบาลปิดเคส
    public const SEVERITY_RED_FOLLOW_UP_INTERVAL_DAYS = 30;

    protected $fillable = [
        'patient_id',
        'case_type_id',
        'source_type',
        'source_detail',
        'ward_id',
        'created_by',
        'raw_notes',
        'caregiver_name',
        'caregiver_phone',
        'caregiver_relationship',
        'patient_status',
        'visit_consent',
        'military_unit',
        'coverage_type',
        'drug_allergy_status',
        'drug_allergy_detail',
        'diagnosis',
        'underlying_disease',
        'surgery_history',
        'surgery_date',
        'equipment',
        'clinical_tracers',
        'discharge_vitals',
        'admit_date',
        'discharge_date',
        'encounter_date',
        'opd_followup_date',
        'attending_physician',
        'severity_group',
        'initial_pps_score',
        'ai_summary',
        'ai_summary_generated_at',
        'confirmed_summary',
        'confirmed_by',
        'confirmed_at',
        'zone',
        'status',
        'closed_at',
        'superseded_by_id',
        'close_reason',
        'readmit_28d',
    ];

    protected function casts(): array
    {
        return [
            'ai_summary' => 'array',
            'ai_summary_generated_at' => 'datetime',
            'confirmed_summary' => 'array',
            'confirmed_at' => 'datetime',
            'closed_at' => 'datetime',
            'equipment' => 'array',
            'clinical_tracers' => 'array',
            'discharge_vitals' => 'array',
            'admit_date' => 'date',
            'discharge_date' => 'date',
            'encounter_date' => 'date',
            'surgery_date' => 'date',
            'opd_followup_date' => 'date',
            'readmit_28d' => 'boolean',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function caseType(): BelongsTo
    {
        return $this->belongsTo(CaseType::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function followUpPlans(): HasMany
    {
        return $this->hasMany(FollowUpPlan::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ReferralAttachment::class);
    }

    public function editLogs(): HasMany
    {
        return $this->hasMany(ReferralEditLog::class)->latest();
    }

    /**
     * แก้ข้อมูลใบส่งต่อได้เมื่อ: เห็นเคสนี้ได้ และ (ยังไม่ยืนยันแผน — หอที่ส่งแก้ได้ หรือ ทีมเยี่ยมบ้าน/แอดมินแก้ได้ทุกสถานะ)
     * หอผู้ป่วยแก้เองหลังยืนยันแผนไม่ได้ เพราะข้อมูลถูกใช้ตัดสินแผนและรายงานไปแล้ว — ให้ติดต่อทีมเยี่ยมบ้านแก้ให้
     */
    public function canBeEditedBy(User $user): bool
    {
        if (! $this->isVisibleTo($user)) {
            return false;
        }

        return $this->status === self::STATUS_PENDING_REVIEW
            || in_array($user->role, [User::ROLE_HOME_VISIT_TEAM, User::ROLE_ADMIN], true);
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class);
    }

    /**
     * เจ้าหน้าที่หอผู้ป่วย (ward_staff) เห็นเฉพาะใบส่งต่อของหน่วยงานตัวเอง — บัญชีที่ยังไม่ผูกหน่วยงานไม่เห็นอะไรเลย
     * (ไม่ใช่เห็นเคสที่ไม่มีหน่วยงาน) ส่วนทีมเยี่ยมบ้าน/แอดมินเห็นทุกหน่วยงาน
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (! $user->isWardStaff()) {
            return $query;
        }

        return $user->ward_id
            ? $query->where('ward_id', $user->ward_id)
            : $query->whereRaw('1 = 0');
    }

    /**
     * ผลการเยี่ยม (หน้า "ติดตามผลการเยี่ยม" อ่านอย่างเดียว) — หอผู้ป่วยเห็นผลของผู้ป่วยที่หอตัวเองเคยส่งทุกใบ
     * แม้การเยี่ยมจริงบันทึกไว้ที่ใบส่งต่อของแหล่งอื่น (เช่น ห้องตรวจโรคผู้ป่วยนอก) เพราะผู้ป่วยคนเดียวกันอาจมีหลายใบ
     * ส่วนข้อมูลเคสอื่นๆ ยังจำกัดตามหอเหมือนเดิม (ดู scopeVisibleTo)
     */
    public function scopeResultsVisibleTo(Builder $query, User $user): Builder
    {
        if (! $user->isWardStaff()) {
            return $query;
        }
        if (! $user->ward_id) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($user) {
            $q->where('ward_id', $user->ward_id)
                ->orWhereHas('patient.referrals', fn (Builder $r) => $r->where('ward_id', $user->ward_id));
        });
    }

    public function resultsVisibleTo(User $user): bool
    {
        return self::query()->whereKey($this->getKey())->resultsVisibleTo($user)->exists();
    }

    public function isVisibleTo(User $user): bool
    {
        return ! $user->isWardStaff() || ($user->ward_id !== null && $user->ward_id === $this->ward_id);
    }

    public function satisfactionSurveys(): HasMany
    {
        return $this->hasMany(SatisfactionSurvey::class);
    }

    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null;
    }

    /** ใบส่งต่อใหม่ที่เข้ามาแทนใบนี้ (ผู้ป่วย Admit ใหม่ก่อนได้เยี่ยมครั้งแรก) */
    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'superseded_by_id');
    }

    /** ใบเก่าที่ใบนี้เข้ามาแทน */
    public function supersedes(): HasMany
    {
        return $this->hasMany(self::class, 'superseded_by_id');
    }

    /** คอลัมน์ superseded_by_id มีในฐานข้อมูลแล้วหรือยัง (production ต้องรัน SQL ก่อน — ยังไม่มี = ฟีเจอร์รวมเคสปิดอยู่ ไม่ error) */
    public static function supersedeSupported(): bool
    {
        static $supported = null;

        return $supported ??= \Illuminate\Support\Facades\Schema::hasColumn('referrals', 'superseded_by_id');
    }

    /**
     * เป็นเคสแบบประคับประคองหรือไม่ — นับทั้งที่พยาบาลติ๊กกลุ่ม 4 Palliative Care และที่เลือกประเภทเคส "Palliative Care"
     * (พยาบาลมักเลือกประเภทเคสเป็น Palliative แต่จัดกลุ่มบ้านเป็นสีแดง/เหลือง) ต้องโหลด caseType มาก่อนถ้าจะเรียกหลายใบ
     */
    public function isPalliative(): bool
    {
        return $this->severity_group === self::SEVERITY_PALLIATIVE || $this->caseType?->slug === 'palliative-care';
    }

    /** เป็นเคสหลังคลอด (แม่และทารก) หรือไม่ — ใช้แบบติดตามเยี่ยมหญิงหลังคลอดและทารกแทนช่องทั่วไป */
    public function isPostpartum(): bool
    {
        return $this->caseType?->slug === 'postpartum';
    }

    /** คอลัมน์ close_reason มีในฐานข้อมูลแล้วหรือยัง (production ต้องรัน SQL ก่อน — ถ้ายังไม่มี ระบบทำงานเหมือนเดิม) */
    public static function closeReasonSupported(): bool
    {
        static $supported = null;

        return $supported ??= \Illuminate\Support\Facades\Schema::hasColumn('referrals', 'close_reason');
    }

    /** คอลัมน์ readmit_28d มีในฐานข้อมูลแล้วหรือยัง (production ต้องรัน SQL ก่อน — ถ้ายังไม่มี ระบบทำงานเหมือนเดิม) */
    public static function readmitSupported(): bool
    {
        static $supported = null;

        return $supported ??= \Illuminate\Support\Facades\Schema::hasColumn('referrals', 'readmit_28d');
    }

    /**
     * ใบส่งต่อครั้งก่อนของผู้ป่วยคนเดียวกันที่จำหน่ายไม่เกิน 28 วันก่อนวัน Admit (หรือวันที่พบผู้ป่วย/วันที่สร้างใบ) ของใบนี้
     * — ถ้ามี พยาบาลต้องตอบตอนยืนยันแผนว่าเป็น Re-admit หรือไม่ · นับเฉพาะใบที่ตึกของเราส่งมา
     */
    public function readmitCandidate(): ?self
    {
        $base = $this->admit_date ?? $this->encounter_date ?? $this->created_at;
        if (! $base) {
            return null;
        }
        $base = $base->copy()->startOfDay();

        return static::query()
            ->where('patient_id', $this->patient_id)
            ->where('id', '!=', $this->id)
            ->whereNotNull('discharge_date')
            ->whereDate('discharge_date', '<=', $base->toDateString())
            ->whereDate('discharge_date', '>=', $base->copy()->subDays(self::READMIT_WINDOW_DAYS)->toDateString())
            ->orderByDesc('discharge_date')
            ->first();
    }

    /** ตัดใบที่ถูกแทนที่แล้วออก — ใช้กับรายงาน/ตัวเลขที่ต้องนับผู้ป่วยหนึ่งราย (ต่อการส่งต่อหนึ่งรอบ) เพียงครั้งเดียว */
    public function scopeNotSuperseded(Builder $query): Builder
    {
        return self::supersedeSupported() ? $query->whereNull('superseded_by_id') : $query;
    }

    /**
     * ใบส่งต่ออื่นของผู้ป่วยคนเดียวกัน (HN เดียวกัน) ที่ยังไม่ปิดและยังไม่ถูกแทนที่
     * ใช้เตือนตอนส่งใบใหม่ และให้พยาบาลเลือกรวม/แยกตอนยืนยันแผน
     */
    public static function openForPatient(int $patientId, ?int $exceptId = null): Builder
    {
        return static::query()
            ->when(! self::supersedeSupported(), fn (Builder $q) => $q->whereRaw('1 = 0'))
            ->where('patient_id', $patientId)
            ->when($exceptId, fn (Builder $q) => $q->where('id', '!=', $exceptId))
            ->where('status', '!=', self::STATUS_CLOSED)
            ->notSuperseded();
    }

    /** เคยมีผลเยี่ยม/โทรที่บันทึกแล้วอย่างน้อยหนึ่งครั้งหรือไม่ (ต้องโหลด followUpPlans.record มาก่อน) */
    public function hasRecordedVisit(): bool
    {
        return $this->followUpPlans->contains(fn ($plan) => $plan->record !== null);
    }

    public function severityLabel(): ?string
    {
        return self::SEVERITY_LABELS[$this->severity_group] ?? null;
    }

    public function severityChipClass(): string
    {
        return self::SEVERITY_CHIP_CLASSES[$this->severity_group] ?? 'chip-neutral';
    }

    public function patientStatusLabel(): string
    {
        return self::PATIENT_STATUS_LABELS[$this->patient_status] ?? $this->patient_status;
    }

    /**
     * สัญญาณชีพก่อนกลับบ้าน เป็นข้อความสั้นสำหรับแสดงผล เช่น "BP 120/80 mmHg · PR 80 ครั้ง/นาที · SpO2 98 %"
     * คืน null ถ้าไม่ได้กรอกค่าใดเลย
     */
    public function dischargeVitalsText(): ?string
    {
        $v = $this->discharge_vitals ?? [];
        $parts = [];

        if (($v['bp_sys'] ?? null) !== null || ($v['bp_dia'] ?? null) !== null) {
            $parts[] = 'BP '.($v['bp_sys'] ?? '?').'/'.($v['bp_dia'] ?? '?').' mmHg';
        }
        foreach (['pr' => 'PR %s ครั้ง/นาที', 'rr' => 'RR %s ครั้ง/นาที', 'temp' => 'Temp %s °C', 'spo2' => 'SpO2 %s %%', 'pain' => 'Pain score %s/10'] as $key => $format) {
            if (($v[$key] ?? null) !== null && $v[$key] !== '') {
                $parts[] = sprintf($format, $v[$key]);
            }
        }

        return $parts ? implode(' · ', $parts) : null;
    }

    /** เช่น "แพ้ยา: Penicillin (ผื่น)" / "ไม่มีประวัติแพ้ยา" — null ถ้ายังไม่เคยสอบถาม (ใบส่งต่อเดิม) */
    public function drugAllergyText(): ?string
    {
        $label = self::DRUG_ALLERGY_LABELS[$this->drug_allergy_status] ?? null;

        if ($label === null) {
            return null;
        }

        return $this->drug_allergy_status === self::DRUG_ALLERGY_YES && $this->drug_allergy_detail
            ? $label.': '.$this->drug_allergy_detail
            : $label;
    }

    public function drugAllergyChipClass(): string
    {
        return self::DRUG_ALLERGY_CHIP_CLASSES[$this->drug_allergy_status] ?? 'chip-neutral';
    }

    /** เฉพาะใบส่งต่อที่ประวัติผ่าตัดเป็น TKA/UKA/TKR/เปลี่ยนข้อเข่า (ตรงกับ isTkaUkaCase) */
    public function scopeKneeReplacement(\Illuminate\Database\Eloquent\Builder $query): void
    {
        // ตรวจทั้งช่อง "การผ่าตัดครั้งนี้" และ "การวินิจฉัย" — หอมักพิมพ์ TKA ไว้ช่องใดช่องหนึ่ง
        $query->where(function ($q) {
            foreach (self::KNEE_REPLACEMENT_KEYWORDS as $keyword) {
                $q->orWhere('surgery_history', 'like', '%'.$keyword.'%')->orWhere('diagnosis', 'like', '%'.$keyword.'%');
            }
        });
    }

    public function visitConsentLabel(): ?string
    {
        return self::VISIT_CONSENT_LABELS[$this->visit_consent] ?? null;
    }

    public function visitConsentChipClass(): string
    {
        return self::VISIT_CONSENT_CHIP_CLASSES[$this->visit_consent] ?? 'chip-neutral';
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function statusChipClass(): string
    {
        return self::STATUS_CHIP_CLASSES[$this->status] ?? 'chip-neutral';
    }

    /**
     * ผ่าตัดเปลี่ยนข้อเข่า (TKA/UKA) หรือไม่ — ไม่ใช่ประเภทเคสแยก แต่ตรวจจับจาก surgery_history อิสระ
     * (เดียวกับ resources/views/follow-up/record.blade.php ที่ใช้ซ่อน/แสดงหัวข้อประเมิน TKR/UKA)
     */
    public function isTkaUkaCase(): bool
    {
        $text = ($this->surgery_history ?? '').' '.($this->diagnosis ?? '');

        // TKA/UKA/TKR และคำไทย "เปลี่ยนข้อเข่า" — พยาบาลหอผู้ป่วยมักพิมพ์ต่างกัน ไม่ได้กดปุ่มลัดทุกครั้ง
        foreach (self::KNEE_REPLACEMENT_KEYWORDS as $keyword) {
            if (mb_stripos($text, $keyword) !== false) {
                return true;
            }
        }

        return false;
    }
}
