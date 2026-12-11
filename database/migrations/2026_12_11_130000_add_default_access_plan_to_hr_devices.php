<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hr_devices', function (Blueprint $table) {
            $table->json('default_access_plan')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('hr_devices', function (Blueprint $table) {
            $table->dropColumn('default_access_plan');
        });
    }
};
