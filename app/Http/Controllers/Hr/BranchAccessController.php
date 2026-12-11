<?php

namespace App\Http\Controllers\Hr;

use App\Models\Branch;
use App\Models\User;
use App\Services\Hr\HrAudit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BranchAccessController
{
    public function index(Request $request): View
    {
        $search = $request->string('search')->trim()->limit(100)->toString();

        return view('hr.access', [
            'search' => $search,
            'users' => User::query()->whereDoesntHave('roles', fn ($query) => $query->where('name', 'super_admin'))
                ->when($search !== '', fn ($query) => $query->where('username', 'like', '%'.$search.'%'))
                ->orderBy('username')->paginate(15)->withQueryString(),
            'branches' => Branch::query()->active()->whereHas('company')->with('company')->orderBy('company_id')->orderBy('name_th')->get(),
            'assignments' => DB::table('hr_branch_access')->get(['user_id', 'branch_id'])->groupBy('user_id'),
        ]);
    }

    public function update(Request $request, HrAudit $audit): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'branch_id' => ['required', 'integer'],
            'action' => ['required', 'in:grant,revoke'],
        ]);

        $branch = Branch::query()->whereHas('company')
            ->when($data['action'] === 'grant', fn ($query) => $query->active())->findOrFail($data['branch_id']);
        $user = User::query()->findOrFail($data['user_id']);
        abort_if($user->hasRole('super_admin'), 422);

        DB::transaction(function () use ($request, $data, $branch, $user, $audit) {
            $record = ['user_id' => $user->id, 'branch_id' => $branch->id];
            $changed = $data['action'] === 'grant'
                ? DB::table('hr_branch_access')->insertOrIgnore($record)
                : DB::table('hr_branch_access')->where($record)->delete();

            if ($changed) {
                $audit->write($request->user(), 'access.'.$data['action'], 'user', $user->id, $branch->company_id, $branch->id);
            }
        });

        return to_route('hr.access')->with('hr_status', __('hr-common.access_saved'));
    }
}
