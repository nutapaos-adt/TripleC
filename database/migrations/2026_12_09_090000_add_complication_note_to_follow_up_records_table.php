<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ภาวะแทรกซ้อนหลังจำหน่ายที่ทีมพบตอนเยี่ยม/โทรติดตามครั้งนั้น — เก็บเป็นข้อความที่ "ระบุ" ไว้
     * (มีค่า = เกิดภาวะแทรกซ้อน, ว่าง = ไม่พบ) ใช้นับตัวชี้วัด "อุบัติการณ์การเกิดภาวะแทรกซ้อนที่บ้าน"
     */
    public function up(): void
    {
        Schema::table('follow_up_records', function (Blueprint $table) {
            $table->text('complication_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('follow_up_records', function (Blueprint $table) {
            $table->dropColumn('complication_note');
        });
    }
};
