<?php

namespace App\Models\Hr;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceDay extends Model
{
    protected $table = 'hr_attendance_days';

    protected $fillable = [
        'employee_id', 'work_date', 'check_in_at', 'check_out_at', 'check_in_origin',
        'check_out_origin', 'elapsed_seconds', 'status', 'has_correction',
    ];

    protected function casts(): array
    {
        return ['has_correction' => 'boolean', 'elapsed_seconds' => 'integer'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(AttendanceCorrection::class);
    }

    public function snapshot(): array
    {
        return $this->only(['check_in_at', 'check_out_at', 'check_in_origin', 'check_out_origin', 'elapsed_seconds', 'status']);
    }
}
