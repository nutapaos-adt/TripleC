<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ประวัติการแก้ไขข้อมูลใบส่งต่อ (ใครแก้อะไรจากอะไรเป็นอะไร เมื่อไร) — ใช้ตรวจสอบย้อนหลังเมื่อมีการแก้ข้อมูลหลังยืนยันแผน
     * และดูว่าต้นทางลงข้อมูลคลาดเคลื่อนตรงไหนบ่อย
     *
     * SQL สำหรับ import ผ่าน phpMyAdmin บน production (ไม่มี CLI): ดูโฟลเดอร์ sql ในชุดอัปโหลดของรอบนี้ (deploy)
     */
    public function up(): void
    {
        Schema::create('referral_edit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referral_id')->constrained('referrals')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('changes'); // [{label, from, to}, ...]
            $table->timestamps();

            $table->index(['referral_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_edit_logs');
    }
};
