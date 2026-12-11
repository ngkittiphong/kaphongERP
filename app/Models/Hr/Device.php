<?php

namespace App\Models\Hr;

use App\Models\Branch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Device extends Model
{
    use SoftDeletes;

    protected $table = 'hr_devices';

    protected $attributes = [
        'transport' => 'isapi',
        'automatic_sync_enabled' => true,
        'sync_interval_minutes' => 5,
    ];

    protected $fillable = [
        'company_id', 'branch_id', 'name', 'location', 'manufacturer', 'scheme', 'host', 'port',
        'username', 'password', 'active', 'model', 'firmware', 'serial_number', 'capabilities',
        'user_count', 'timezone', 'last_seen_at', 'last_synced_at', 'last_sync_status',
        'attendance_cursor_at', 'push_token_hash',
        'notification_slot', 'notification_backup', 'notification_target_hash',
        'default_access_plan', 'transport', 'automatic_sync_enabled', 'sync_interval_minutes',
        'next_sync_at', 'last_health_checked_at', 'health_status', 'last_reconciled_on',
    ];

    protected $hidden = ['username', 'password', 'push_token_hash', 'notification_backup', 'notification_target_hash'];

    protected function casts(): array
    {
        return [
            'username' => 'encrypted',
            'password' => 'encrypted',
            'active' => 'boolean',
            'port' => 'integer',
            'capabilities' => 'array',
            'last_seen_at' => 'immutable_datetime',
            'last_synced_at' => 'immutable_datetime',
            'attendance_cursor_at' => 'immutable_datetime',
            'automatic_sync_enabled' => 'boolean',
            'sync_interval_minutes' => 'integer',
            'next_sync_at' => 'immutable_datetime',
            'last_health_checked_at' => 'immutable_datetime',
            'last_reconciled_on' => 'immutable_date',
            'notification_slot' => 'integer',
            'notification_backup' => 'encrypted',
            'default_access_plan' => 'array',
        ];
    }

    public function online(): bool
    {
        if (! $this->active || ! $this->last_seen_at) {
            return false;
        }

        $lastSeen = CarbonImmutable::parse($this->getRawOriginal('last_seen_at'), 'UTC');

        return $lastSeen->gte(now('UTC')->subMinutes(config('hr.offline_after_minutes')))
            && ($this->health_status !== 'offline' || $lastSeen->gt(CarbonImmutable::parse($this->getRawOriginal('last_health_checked_at'), 'UTC')));
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function scopeOperational(Builder $query): Builder
    {
        return $query->where('active', true)->whereHas('branch', fn (Builder $branch) => $branch->active()->whereHas('company'));
    }

    public function mappings(): HasMany
    {
        return $this->hasMany(DeviceEmployee::class);
    }

    public function syncRuns(): HasMany
    {
        return $this->hasMany(DeviceSyncRun::class);
    }
}
