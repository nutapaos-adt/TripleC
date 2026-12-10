<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * เหตุผลที่พยาบาลปิดเคส (recovered / transferred / declined / deceased) — ใช้นับตัวชี้วัด Palliative เสียชีวิต/เสียชีวิตอย่างสงบ
     */
    public function up(): void
    {
        Schema::table('referrals', function (Blueprint $table) {
            $table->string('close_reason', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('referrals', function (Blueprint $table) {
            $table->dropColumn('close_reason');
        });
    }
};
