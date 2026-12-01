<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * referrals.superseded_by_id: ใบส่งต่อเก่าที่พยาบาลเลือก "ปิดใบเก่า ใช้ใบใหม่แทน" (ผู้ป่วย Admit ใหม่ก่อนได้เยี่ยมครั้งแรก)
     * ชี้ไปที่ใบใหม่ — ใบเก่าถูกปิดและไม่นับในรายงานประจำเดือน แต่ยังเก็บไว้ในประวัติ
     *
     * SQL ธรรมดาสำหรับ import ผ่าน phpMyAdmin บน production (ไม่มี CLI):
     *   ALTER TABLE referrals ADD COLUMN superseded_by_id BIGINT UNSIGNED NULL AFTER closed_at, ADD INDEX referrals_superseded_by_id_index (superseded_by_id);
     */
    public function up(): void
    {
        Schema::table('referrals', function (Blueprint $table) {
            $table->unsignedBigInteger('superseded_by_id')->nullable()->after('closed_at')->index();
        });
    }

    public function down(): void
    {
        Schema::table('referrals', function (Blueprint $table) {
            $table->dropIndex(['superseded_by_id']);
            $table->dropColumn('superseded_by_id');
        });
    }
};
