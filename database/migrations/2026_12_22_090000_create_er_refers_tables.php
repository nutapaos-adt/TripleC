<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * โมดูล "ติดตามผู้ป่วย Refer out" ของห้องฉุกเฉิน (ER) — แยกจาก referrals (ใบส่งต่อเยี่ยมบ้าน) โดยสิ้นเชิง
 * - er_refers: ผู้ป่วยที่ ER ส่งไป รพ.ปลายทาง + กำหนดติดตาม
 * - er_refer_calls: การโทรติดตามแต่ละครั้ง (kind = followup นับครั้งที่ 1/2 | retry ติดต่อไม่ได้ ไม่นับครั้ง)
 *
 * Production ไม่มี artisan: SQL ที่เทียบเท่ากันส่งให้ผู้ใช้รันใน phpMyAdmin ทางแชต (ไม่เก็บในรีโป/โฟลเดอร์ deploy)
 * index varchar สั้นทั้งหมด (utf8mb4: hn 20 ตัว = 80 ไบต์) — ไม่ชนข้อจำกัด 1000 ไบต์ของ MySQL บนโฮสต์
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('er_refers', function (Blueprint $table) {
            $table->id();
            $table->string('hn', 20);
            $table->string('patient_name');
            $table->unsignedSmallInteger('age');
            $table->string('id_card', 13)->nullable();
            $table->string('patient_status', 30)->default('civilian');
            $table->string('military_unit')->nullable();
            $table->string('coverage_type')->nullable();
            $table->string('drug_allergy', 20)->default('unknown')->comment('none / allergic / unknown');
            $table->string('drug_allergy_detail')->nullable();

            $table->string('address_line')->nullable();
            $table->string('sub_district', 100)->nullable();
            $table->string('district', 100)->nullable();
            $table->string('province', 100)->nullable();
            $table->enum('zone', ['in_area', 'out_area']);

            $table->string('relative_name')->nullable();
            $table->string('relative_relation', 100)->nullable();
            $table->string('contact_phone', 30)->nullable();

            $table->string('refer_type', 30)->comment('stroke_fast_track / stemi / trauma / other');
            $table->string('destination_hospital');
            $table->dateTime('referred_at');
            $table->string('er_shift', 10)->comment('morning / afternoon / night');
            $table->time('er_visit_time');
            $table->json('doctors')->comment('[{role: staff|intern, name}]');

            $table->text('chief_complaint');
            $table->text('diagnosis');
            $table->text('underlying_disease')->nullable();
            $table->string('prior_care_status', 20)->nullable()->comment('regular / missed_meds / loss_fu');
            $table->string('prior_care_hospital')->nullable();
            $table->text('refer_reason');

            $table->dateTime('first_due_at');
            $table->dateTime('second_due_at')->nullable();
            $table->dateTime('retry_due_at')->nullable();

            $table->string('outcome', 20)->nullable()->comment('admit / discharged / died / unknown — จากการติดตามล่าสุดที่ได้ข้อมูล');
            $table->string('status', 20)->default('following')->comment('following / closed');
            $table->dateTime('closed_at')->nullable();
            $table->string('close_reason', 20)->nullable()->comment('discharged / died / completed');

            $table->foreignId('home_visit_referral_id')->nullable()->constrained('referrals')->nullOnDelete();
            $table->dateTime('home_visit_referred_at')->nullable();
            $table->foreignId('home_visit_referred_by')->nullable()->constrained('users')->nullOnDelete();

            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->index('hn');
            $table->index('referred_at');
            $table->index(['status', 'first_due_at']);
        });

        Schema::create('er_refer_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('er_refer_id')->constrained('er_refers')->cascadeOnDelete();
            $table->string('kind', 12)->comment('followup = ได้ข้อมูล นับครั้งที่ 1/2 | retry = ติดต่อไม่ได้ ไม่นับครั้ง');
            $table->unsignedTinyInteger('sequence')->nullable()->comment('1 หรือ 2 เฉพาะ kind=followup');
            $table->dateTime('called_at');
            $table->foreignId('caller_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('caller_name')->comment('ชื่อผู้ติดตาม (snapshot)');
            $table->string('informant_name')->nullable();
            $table->string('informant_position')->nullable();
            $table->string('destination_phone', 30)->nullable();
            $table->text('post_diagnosis')->nullable();
            $table->string('transfer_safety', 20)->nullable()->comment('safe / incident');
            $table->text('transfer_safety_note')->nullable();
            $table->text('treatment_received')->nullable();
            $table->string('patient_outcome', 20)->nullable()->comment('admit / discharged / died / unknown');
            $table->string('ward_name')->nullable();
            $table->string('problem_status', 12)->nullable()->comment('none / has_problem');
            $table->text('problem_note')->nullable();
            $table->text('note')->nullable();
            $table->dateTime('next_due_at')->nullable();
            $table->timestamps();

            $table->index(['er_refer_id', 'called_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('er_refer_calls');
        Schema::dropIfExists('er_refers');
    }
};
