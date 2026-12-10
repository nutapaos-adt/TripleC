<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * คำตอบของพยาบาลตอนยืนยันแผน: ใบส่งต่อนี้เป็นการกลับเข้ารับการรักษาซ้ำ (Re-admit) ภายใน 28 วันหลังจำหน่ายครั้งก่อนหรือไม่
     * (true = ใช่, false = ไม่ใช่, null = ไม่เข้าเงื่อนไข/ยังไม่ได้ตอบ)
     */
    public function up(): void
    {
        Schema::table('referrals', function (Blueprint $table) {
            $table->boolean('readmit_28d')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('referrals', function (Blueprint $table) {
            $table->dropColumn('readmit_28d');
        });
    }
};
