<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "ส่งต่อ" = ส่งให้สถานพยาบาลใกล้บ้าน (รพ.สต./รพ.) ลงไปเยี่ยม/ดูแลต่อ
 * - health_facilities: ทะเบียนสถานพยาบาลของเขตสุขภาพที่ 3 (จาก hcode.moph.go.th) ใช้เสนอรายชื่อตามที่อยู่ผู้ป่วย
 * - follow_up_records.refer_facility_*: สถานพยาบาลที่พยาบาลเลือกตอนตัดสินใจ "ส่งต่อ" (เก็บชื่อไว้ด้วย เผื่อพิมพ์เองนอกรายการ)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('health_facilities', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique()->comment('รหัสหน่วยบริการ 9 หลัก (hcode)');
            $table->string('name');
            $table->string('kind', 10)->comment('primary = รพ.สต./ศสม./PCU, hospital = รพ.');
            $table->string('type')->nullable();
            $table->string('level', 4)->nullable()->comment('ระดับ รพ. เช่น F2, S, A');
            $table->string('affiliation')->nullable();
            $table->string('province', 50);
            $table->string('district', 80)->nullable();
            $table->string('sub_district', 80)->nullable();
            $table->string('address')->nullable();
            $table->string('postcode', 10)->nullable();
            $table->timestamps();

            $table->index(['province', 'district', 'sub_district']);
        });

        Schema::table('follow_up_records', function (Blueprint $table) {
            $table->string('refer_facility_code', 12)->nullable();
            $table->string('refer_facility_name')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('follow_up_records', function (Blueprint $table) {
            $table->dropColumn(['refer_facility_code', 'refer_facility_name']);
        });

        Schema::dropIfExists('health_facilities');
    }
};
