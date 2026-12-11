<?php

namespace App\Models\Hr;

use Illuminate\Database\Eloquent\Model;

class DeviceSyncRun extends Model
{
    public $timestamps = false;

    protected $table = 'hr_device_sync_runs';

    protected $fillable = [
        'device_id', 'user_id', 'operation', 'status', 'received', 'inserted', 'failure_code',
        'started_at', 'finished_at',
    ];

    protected $casts = [
        'started_at' => 'immutable_datetime',
        'finished_at' => 'immutable_datetime',
    ];
}
