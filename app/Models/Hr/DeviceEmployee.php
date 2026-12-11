<?php

namespace App\Models\Hr;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceEmployee extends Model
{
    protected $table = 'hr_device_employees';

    protected $fillable = [
        'device_id', 'employee_id', 'external_employee_id', 'sync_status', 'last_synced_at', 'last_error',
    ];

    protected $casts = ['last_synced_at' => 'immutable_datetime'];

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }
}
