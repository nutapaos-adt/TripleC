<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ที่อยู่จริงที่ทีมพบตอนลงพื้นที่/โทรติดตาม แยกจากที่อยู่ที่หอส่งมา (ไม่ทับที่อยู่เดิม)
     * - patients.actual_*: ที่อยู่จริงล่าสุด
     * - follow_up_records.address_update: รายละเอียดการแก้ในการเยี่ยมครั้งนั้น + ข้อเสนอเปลี่ยนเขตที่พยาบาลต้องยืนยัน
     */
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->string('actual_address')->nullable()->after('province');
            $table->string('actual_sub_district')->nullable()->after('actual_address');
            $table->string('actual_district')->nullable()->after('actual_sub_district');
            $table->string('actual_province')->nullable()->after('actual_district');
            $table->timestamp('actual_address_noted_at')->nullable()->after('actual_province');
            $table->unsignedBigInteger('actual_address_noted_by')->nullable()->after('actual_address_noted_at');
            $table->unsignedBigInteger('actual_address_record_id')->nullable()->after('actual_address_noted_by');
        });

        Schema::table('follow_up_records', function (Blueprint $table) {
            $table->json('address_update')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('follow_up_records', function (Blueprint $table) {
            $table->dropColumn('address_update');
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->dropColumn(['actual_address', 'actual_sub_district', 'actual_district', 'actual_province', 'actual_address_noted_at', 'actual_address_noted_by', 'actual_address_record_id']);
        });
    }
};
