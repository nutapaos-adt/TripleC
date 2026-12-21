<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ผู้ป่วยดูแลตนเองไม่ถูกต้อง (เช่น DM ใช้ยา/ฉีดอินซูลินไม่ถูกต้อง, COPD ใช้ยาพ่นไม่ถูกต้อง) ที่ทีมพบตอนเยี่ยม/โทรครั้งนั้น
     * เก็บเป็นข้อความที่ "ระบุ" (มีค่า = พบ, ว่าง = ไม่พบ) — ใช้นับตัวชี้วัดอุบัติการณ์ DM/COPD ดูแลตนเองไม่ถูกต้อง
     */
    public function up(): void
    {
        Schema::table('follow_up_records', function (Blueprint $table) {
            $table->text('self_care_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('follow_up_records', function (Blueprint $table) {
            $table->dropColumn('self_care_note');
        });
    }
};
