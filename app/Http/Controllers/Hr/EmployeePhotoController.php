<?php

namespace App\Http\Controllers\Hr;

use App\Models\Hr\Employee;
use App\Services\Hr\HrScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeePhotoController
{
    public function __invoke(Request $request, int $employee, HrScope $scope): StreamedResponse
    {
        abort_unless($request->user()->can('hr.employees.view'), 403);
        $record = $scope->forBranches(Employee::query(), $request->user())->findOrFail($employee);
        abort_unless($record->photo_path && Storage::disk('local')->exists($record->photo_path), 404);

        return Storage::disk('local')->response($record->photo_path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
