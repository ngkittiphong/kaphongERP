<?php

namespace App\Models\Hr;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class AttendanceEvent extends Model
{
    public $timestamps = false;

    protected $table = 'hr_attendance_events';

    protected $casts = ['safe_metadata' => 'array'];

    protected static function booted(): void
    {
        $rejectMutation = static function (): never {
            throw new LogicException('Attendance events are append-only.');
        };

        static::updating($rejectMutation);
        static::deleting($rejectMutation);
    }

    protected function occurredAt(): Attribute
    {
        return Attribute::get(fn (string $value) => CarbonImmutable::parse($value, 'UTC'));
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class)->withTrashed();
    }
}
