<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Patient extends Model
{
    use HasFactory;

    public const ZONE_IN_AREA = 'in_area';
    public const ZONE_OUT_AREA = 'out_area';

    protected $fillable = [
        'hn',
        'national_id',
        'name',
        'dob',
        'phone',
        'address',
        'sub_district',
        'district',
        'province',
        'zone',
    ];

    /**
     * ค้นหาผู้ป่วยด้วยชื่อ / HN / เบอร์โทร — ใช้ร่วมกันทุกหน้าที่มีช่องค้นหา
     * ชื่อค้นได้แม้พิมพ์คำนำหน้าไม่ตรงกับที่บันทึก (นาง/นางสาว/น.ส./นาย ...) หรือมีเว้นวรรค/จุดต่างกัน
     * เช่น พิมพ์ "นางสมศักดิ์" ก็เจอ "สมศักดิ์ ใจดี", "นาง สมศักดิ์ ใจดี", "น.ส.สมศักดิ์ ใจดี"
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim(mb_substr((string) $term, 0, 60));
        if ($term === '') {
            return $query;
        }

        $like = fn (string $s) => '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%';
        $compact = preg_replace('/[\s.]+/u', '', $term);
        $core = preg_replace('/^(นางสาว|นาย|นาง|นส|ดช|ดญ|เด็กชาย|เด็กหญิง|คุณ)/u', '', $compact);
        if ($core === '' || $core === null) {
            $core = $compact;
        }

        return $query->where(function (Builder $q) use ($term, $compact, $core, $like) {
            $q->where('name', 'like', $like($term))
                ->orWhereRaw("REPLACE(REPLACE(name, ' ', ''), '.', '') like ?", [$like($core)])
                ->orWhere('hn', 'like', $like($term))
                ->orWhere('phone', 'like', $like($term))
                ->orWhereRaw("REPLACE(REPLACE(phone, '-', ''), ' ', '') like ?", [$like($compact)]);
        });
    }

    protected function casts(): array
    {
        return [
            'dob' => 'date',
        ];
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(Referral::class);
    }

    public function isInArea(): bool
    {
        return $this->zone === self::ZONE_IN_AREA;
    }
}
