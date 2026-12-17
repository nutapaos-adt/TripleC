<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * สถานพยาบาลที่ใช้เป็นปลายทางของการ "ส่งต่อ" (รพ.สต./ศสม./PCU และ รพ.) — ข้อมูลจากทะเบียนหน่วยบริการ hcode.moph.go.th
 * เขตสุขภาพที่ 3 (นครสวรรค์ กำแพงเพชร ชัยนาท พิจิตร อุทัยธานี) นำเข้าจาก database/data/health_facilities_r3.csv
 */
class HealthFacility extends Model
{
    public const KIND_PRIMARY = 'primary';
    public const KIND_HOSPITAL = 'hospital';

    protected $fillable = [
        'code', 'name', 'kind', 'type', 'level', 'affiliation',
        'province', 'district', 'sub_district', 'address', 'postcode', 'phone',
    ];

    /** ตาราง health_facilities + คอลัมน์ refer_facility_* มีในฐานข้อมูลแล้วหรือยัง (production ต้องรัน SQL ก่อน — ยังไม่มี = ฟีเจอร์ปิดอยู่ ไม่ error) */
    public static function supported(): bool
    {
        static $supported = null;

        return $supported ??= Schema::hasTable('health_facilities')
            && Schema::hasColumn('health_facilities', 'phone')
            && Schema::hasColumn('follow_up_records', 'refer_facility_code')
            && Schema::hasColumn('follow_up_records', 'refer_facility_phone');
    }

    public function kindLabel(): string
    {
        return $this->kind === self::KIND_HOSPITAL ? 'โรงพยาบาล' : 'รพ.สต./หน่วยปฐมภูมิ';
    }

    /** "ต.… อ.… จ.…" ไว้แสดงใต้ชื่อสถานพยาบาล */
    public function placeLabel(): string
    {
        return trim(collect([
            $this->sub_district ? 'ต.'.$this->sub_district : null,
            $this->district ? 'อ.'.$this->district : null,
            $this->province ? 'จ.'.$this->province : null,
        ])->filter()->implode(' '));
    }
}
