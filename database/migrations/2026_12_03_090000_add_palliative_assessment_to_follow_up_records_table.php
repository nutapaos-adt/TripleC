<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * แบบประเมิน Palliative Care ต่อการเยี่ยมแต่ละครั้ง (คุณภาพชีวิต, ESAS, ซึมเศร้า 2Q, INHOMESSS, รอบเอว, DTX, โรคแทรกซ้อน, Spiritual)
     * เก็บเป็น JSON เดียว — ดู App\Support\PalliativeAssessment
     */
    public function up(): void
    {
        Schema::table('follow_up_records', function (Blueprint $table) {
            $table->json('palliative_assessment')->nullable()->after('adl_scores');
        });
    }

    public function down(): void
    {
        Schema::table('follow_up_records', function (Blueprint $table) {
            $table->dropColumn('palliative_assessment');
        });
    }
};
