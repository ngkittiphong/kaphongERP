<?php

namespace App\Services\Hr;

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class HrScope
{
    /** @return Builder<Branch> */
    public function branches(User $user): Builder
    {
        $branches = Branch::query()->active()->whereHas('company');

        if (! $user->hasRole('super_admin')) {
            $branches->whereIn('branches.id', DB::table('hr_branch_access')
                ->select('branch_id')->where('user_id', $user->id));
        }

        return $branches;
    }

    /** @return Builder<Company> */
    public function companies(User $user): Builder
    {
        return Company::query()->when(! $user->hasRole('super_admin'), fn (Builder $query) => $query
            ->whereIn('companies.id', $this->branches($user)->select('branches.company_id')));
    }

    public function forBranches(Builder $query, User $user, string $column = 'branch_id'): Builder
    {
        return $query->whereIn($column, $this->branches($user)->select('branches.id'));
    }

    public function forCompanies(Builder $query, User $user, string $column = 'company_id'): Builder
    {
        return $query->whereIn($column, $this->companies($user)->select('companies.id'));
    }

    public function authorizeCompanyManagement(User $user, int $companyId): void
    {
        $this->companies($user)->findOrFail($companyId);

        abort_if(Branch::query()->active()->where('company_id', $companyId)
            ->whereNotIn('branches.id', $this->branches($user)->select('branches.id'))->exists(), 403);
    }
}
