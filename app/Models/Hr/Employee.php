<?php

namespace App\Models\Hr;

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use SoftDeletes;

    protected $table = 'hr_employees';

    protected $fillable = [
        'company_id', 'branch_id', 'department_id', 'position_id', 'user_id', 'employee_code',
        'first_name_en', 'last_name_en', 'first_name_th', 'last_name_th',
        'employment_start_date', 'employment_status', 'photo_path',
    ];

    protected $casts = [
        'employment_start_date' => 'date',
    ];

    protected $hidden = ['photo_path'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function deviceMappings(): HasMany
    {
        return $this->hasMany(DeviceEmployee::class);
    }

    public function scopeActive($query)
    {
        return $query->where('employment_status', 'active');
    }
}
