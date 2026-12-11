<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hr_devices', function (Blueprint $table) {
            $table->string('transport', 24)->default('isapi');
            $table->boolean('automatic_sync_enabled')->default(true);
            $table->unsignedSmallInteger('sync_interval_minutes')->default(5);
            $table->dateTime('next_sync_at')->nullable();
            $table->dateTime('last_health_checked_at')->nullable();
            $table->string('health_status', 12)->nullable();
            $table->date('last_reconciled_on')->nullable();

            $table->index(['active', 'automatic_sync_enabled', 'next_sync_at'], 'hr_devices_attendance_due_idx');
            $table->index(['active', 'last_health_checked_at'], 'hr_devices_health_due_idx');
        });
    }

    public function down(): void
    {
        Schema::table('hr_devices', function (Blueprint $table) {
            $table->dropIndex('hr_devices_attendance_due_idx');
            $table->dropIndex('hr_devices_health_due_idx');
            $table->dropColumn([
                'transport', 'automatic_sync_enabled', 'sync_interval_minutes', 'next_sync_at',
                'last_health_checked_at', 'health_status', 'last_reconciled_on',
            ]);
        });
    }
};
