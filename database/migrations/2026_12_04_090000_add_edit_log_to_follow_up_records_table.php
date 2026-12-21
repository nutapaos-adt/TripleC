<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ประวัติการแก้ไขผลติดตามหลังบันทึก: [{by_id, by_name, at, reason, after_confirm, changes:[{label, from, to}]}]
     */
    public function up(): void
    {
        Schema::table('follow_up_records', function (Blueprint $table) {
            $table->json('edit_log')->nullable();
            $table->timestamp('edited_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('follow_up_records', function (Blueprint $table) {
            $table->dropColumn(['edit_log', 'edited_at']);
        });
    }
};
