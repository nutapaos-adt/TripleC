<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * แบบติดตามเยี่ยมหญิงหลังคลอดและทารก (จังหวัดเชียงใหม่) ต่อการเยี่ยมแต่ละครั้ง — เก็บเป็น JSON เดียว
     * ดู App\Support\PostpartumAssessment
     */
    public function up(): void
    {
        Schema::table('follow_up_records', function (Blueprint $table) {
            $table->json('postpartum_assessment')->nullable()->after('palliative_assessment');
        });
    }

    public function down(): void
    {
        Schema::table('follow_up_records', function (Blueprint $table) {
            $table->dropColumn('postpartum_assessment');
        });
    }
};
