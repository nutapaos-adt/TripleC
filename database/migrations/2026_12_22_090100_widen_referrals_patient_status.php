<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * referrals.patient_status: enum('civilian','military','military_family') → VARCHAR(30) DEFAULT 'civilian'
 * เพื่อรองรับ "ทหารบำนาญ" (military_pensioner) และ "ครอบครัวทหารบำนาญ" (military_pensioner_family)
 *
 * SQL บน production (phpMyAdmin):
 *   ALTER TABLE referrals MODIFY patient_status VARCHAR(30) NOT NULL DEFAULT 'civilian';
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('referrals', function (Blueprint $table) {
            $table->string('patient_status', 30)->default('civilian')->change();
        });
    }

    public function down(): void
    {
        // ไม่แปลงกลับเป็น enum: ข้อมูลที่ใช้ค่าใหม่จะหายหรือ error — เก็บเป็น varchar ต่อไปไม่มีผลเสีย
    }
};
