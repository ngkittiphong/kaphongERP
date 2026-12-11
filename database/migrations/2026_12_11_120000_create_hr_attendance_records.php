<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_attendance_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->restrictOnDelete();
            $table->date('work_date');
            $table->dateTime('check_in_at')->nullable();
            $table->dateTime('check_out_at')->nullable();
            $table->string('check_in_origin', 12)->nullable();
            $table->string('check_out_origin', 12)->nullable();
            $table->unsignedBigInteger('elapsed_seconds')->nullable();
            $table->string('status', 12);
            $table->boolean('has_correction')->default(false);
            $table->timestamps();

            $table->unique(['employee_id', 'work_date']);
            $table->index(['work_date', 'status']);
            $table->index('check_in_at');
            $table->index('check_out_at');
        });

        Schema::create('hr_attendance_day_sources', function (Blueprint $table) {
            $table->foreignId('attendance_day_id')->constrained('hr_attendance_days')->cascadeOnDelete();
            $table->foreignId('device_id')->constrained('hr_devices')->restrictOnDelete();
            $table->unsignedInteger('company_id');
            $table->unsignedInteger('branch_id');

            $table->primary(['attendance_day_id', 'device_id', 'company_id', 'branch_id'], 'hr_attendance_day_source_primary');
            $table->index(['device_id', 'attendance_day_id'], 'hr_attendance_day_source_device');
        });

        Schema::create('hr_attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_day_id')->constrained('hr_attendance_days')->restrictOnDelete();
            $table->foreignId('corrected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason');
            $table->json('before');
            $table->json('after');
            $table->dateTime('created_at');
            $table->index(['attendance_day_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_attendance_corrections');
        Schema::dropIfExists('hr_attendance_day_sources');
        Schema::dropIfExists('hr_attendance_days');
    }
};
