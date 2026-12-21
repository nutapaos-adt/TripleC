<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * เบอร์โทรสถานพยาบาลที่ส่งต่อ — ทะเบียน hcode ไม่มีเบอร์ ทีมเยี่ยมบ้านกรอกเองครั้งแรกที่ส่งต่อให้แห่งนั้น แล้วระบบจำไว้ให้ครั้งต่อไป
 * - health_facilities.phone: เบอร์ที่ทีมกรอกสะสมไว้ (ใช้เติมให้อัตโนมัติ)
 * - follow_up_records.refer_facility_phone: เบอร์ ณ วันที่ส่งต่อ (เก็บสำเนาไว้กับประวัติ)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('health_facilities', function (Blueprint $table) {
            $table->string('phone', 50)->nullable()->after('postcode');
        });

        Schema::table('follow_up_records', function (Blueprint $table) {
            $table->string('refer_facility_phone', 50)->nullable()->after('refer_facility_name');
        });
    }

    public function down(): void
    {
        Schema::table('follow_up_records', function (Blueprint $table) {
            $table->dropColumn('refer_facility_phone');
        });

        Schema::table('health_facilities', function (Blueprint $table) {
            $table->dropColumn('phone');
        });
    }
};
