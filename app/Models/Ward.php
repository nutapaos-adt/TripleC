<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ward extends Model
{
    use HasFactory;

    /** ชื่อหน่วยงานห้องฉุกเฉิน (ตาม migration 2026_10_05 / WardSeeder) — ใช้ตัดสินสิทธิ์โมดูล Refer out */
    public const EMERGENCY_ROOM_NAME = 'ห้องฉุกเฉิน';

    protected $fillable = [
        'name',
        'is_active',
        'has_admission',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'has_admission' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(Referral::class);
    }
}
