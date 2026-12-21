<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ประวัติการแก้ไขข้อมูลใบส่งต่อ 1 ครั้ง — changes = [['label' => 'เขตพื้นที่', 'from' => 'ในเขต', 'to' => 'นอกเขต'], ...]
 */
class ReferralEditLog extends Model
{
    protected $fillable = ['referral_id', 'user_id', 'changes'];

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }

    public function referral(): BelongsTo
    {
        return $this->belongsTo(Referral::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
