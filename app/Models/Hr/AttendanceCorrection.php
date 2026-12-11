<?php

namespace App\Models\Hr;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class AttendanceCorrection extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'hr_attendance_corrections';

    protected $fillable = ['corrected_by', 'reason', 'before', 'after', 'created_at'];

    protected static function booted(): void
    {
        $rejectMutation = static function (): never {
            throw new LogicException('Attendance corrections are append-only.');
        };

        static::updating($rejectMutation);
        static::deleting($rejectMutation);
    }

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }
}
