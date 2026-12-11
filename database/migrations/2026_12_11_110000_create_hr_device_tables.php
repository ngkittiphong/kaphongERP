<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $mysql = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);

        Schema::create('hr_devices', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('company_id');
            $table->unsignedInteger('branch_id');
            $table->foreign('company_id')->references('id')->on('companies')->restrictOnDelete();
            $table->foreign('branch_id')->references('id')->on('branches')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('location', 180)->nullable();
            $table->string('manufacturer', 32)->default('hikvision');
            $table->string('scheme', 5)->default('https');
            $table->string('host', 253);
            $table->unsignedSmallInteger('port')->default(443);
            $table->text('username');
            $table->text('password');
            $table->boolean('active')->default(true);
            $table->string('model')->nullable();
            $table->string('firmware')->nullable();
            $table->string('serial_number', 100)->nullable();
            $table->unsignedInteger('user_count')->nullable();
            $table->json('capabilities')->nullable();
            $table->string('timezone', 80)->default('Asia/Bangkok');
            $table->dateTime('last_seen_at')->nullable();
            $table->dateTime('last_synced_at')->nullable();
            $table->string('last_sync_status', 24)->nullable();
            $table->dateTime('attendance_cursor_at')->nullable();
            $table->char('push_token_hash', 64)->nullable();
            $table->unsignedSmallInteger('notification_slot')->nullable();
            $table->text('notification_backup')->nullable();
            $table->char('notification_target_hash', 64)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['host', 'port']);
            $table->unique(['manufacturer', 'serial_number']);
            $table->index(['branch_id', 'active']);
        });

        Schema::create('hr_device_employees', function (Blueprint $table) use ($mysql) {
            $table->id();
            $table->foreignId('device_id')->constrained('hr_devices')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('hr_employees')->restrictOnDelete();
            $externalId = $table->string('external_employee_id', 64);
            if ($mysql) {
                $externalId->charset('utf8mb4')->collation('utf8mb4_bin');
            }
            $table->string('sync_status', 24)->default('pending');
            $table->dateTime('last_synced_at')->nullable();
            $table->string('last_error', 100)->nullable();
            $table->timestamps();
            $table->unique(['device_id', 'employee_id']);
            $table->unique(['device_id', 'external_employee_id']);
        });

        Schema::create('hr_device_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained('hr_devices')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('operation', 40);
            $table->string('status', 24);
            $table->unsignedInteger('received')->default(0);
            $table->unsignedInteger('inserted')->default(0);
            $table->string('failure_code', 100)->nullable();
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->index(['device_id', 'started_at']);
        });

        Schema::create('hr_attendance_events', function (Blueprint $table) use ($mysql) {
            $table->id();
            $table->foreignId('device_id')->constrained('hr_devices')->restrictOnDelete();
            $table->unsignedInteger('company_id');
            $table->unsignedInteger('branch_id');
            $table->foreign('company_id')->references('id')->on('companies')->restrictOnDelete();
            $table->foreign('branch_id')->references('id')->on('branches')->restrictOnDelete();
            $externalId = $table->string('external_employee_id', 64);
            if ($mysql) {
                $externalId->charset('utf8mb4')->collation('utf8mb4_bin');
            }
            $table->char('event_key', 64);
            $table->dateTime('occurred_at');
            $table->string('direction', 3)->nullable();
            $table->string('method', 16);
            $table->string('source', 12);
            $table->json('safe_metadata')->nullable();
            $table->dateTime('created_at');
            $table->unique(['device_id', 'event_key']);
            $table->index(['device_id', 'external_employee_id', 'occurred_at'], 'hr_events_identity_time_idx');
            $table->index(['branch_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_attendance_events');
        Schema::dropIfExists('hr_device_sync_runs');
        Schema::dropIfExists('hr_device_employees');
        Schema::dropIfExists('hr_devices');
    }
};
