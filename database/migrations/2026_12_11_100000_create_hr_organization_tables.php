<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_departments', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('company_id');
            $table->foreign('company_id')->references('id')->on('companies')->restrictOnDelete();
            $table->string('name_en', 120);
            $table->string('name_th', 120)->nullable();
            $table->string('code', 32)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'active']);
        });

        Schema::create('hr_positions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('company_id');
            $table->foreign('company_id')->references('id')->on('companies')->restrictOnDelete();
            $table->string('title_en', 120);
            $table->string('title_th', 120)->nullable();
            $table->string('code', 32)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'active']);
        });

        Schema::create('hr_employees', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('company_id');
            $table->unsignedInteger('branch_id');
            $table->foreign('company_id')->references('id')->on('companies')->restrictOnDelete();
            $table->foreign('branch_id')->references('id')->on('branches')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('hr_departments')->restrictOnDelete();
            $table->foreignId('position_id')->nullable()->constrained('hr_positions')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('employee_code', 64);
            $table->string('first_name_en', 100);
            $table->string('last_name_en', 100);
            $table->string('first_name_th', 100)->nullable();
            $table->string('last_name_th', 100)->nullable();
            $table->date('employment_start_date')->nullable();
            $table->string('employment_status', 24)->default('active');
            $table->string('photo_path')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'employee_code']);
            $table->index(['branch_id', 'employment_status']);
            $table->index(['department_id', 'employment_status']);
            $table->index(['user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_employees');
        Schema::dropIfExists('hr_positions');
        Schema::dropIfExists('hr_departments');
    }
};
