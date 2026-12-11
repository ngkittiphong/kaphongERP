<?php

namespace App\Services\Hr;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class HrAudit
{
    /** Pass safe metadata only. Never include credentials, device payloads, or biometric samples. */
    public function write(
        ?User $actor,
        string $action,
        string $subject,
        int $subjectId,
        ?int $companyId,
        ?int $branchId,
        array $details = [],
    ): void {
        DB::table('hr_audit_entries')->insert([
            'user_id' => $actor?->id,
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'action' => $action,
            'subject_type' => $subject,
            'subject_id' => $subjectId,
            'details' => $details === [] ? null : json_encode($details, JSON_THROW_ON_ERROR),
            'created_at' => now('UTC'),
        ]);
    }
}
