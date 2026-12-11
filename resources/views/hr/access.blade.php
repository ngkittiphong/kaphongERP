<x-hr-layout :title="__('hr-common.access')">
    <div class="panel panel-flat" style="overflow-x: hidden;">
        <div class="panel-body">
            <p>{{ __('hr-common.access_help') }}</p>
            <form action="{{ route('hr.access') }}" method="GET" class="form-inline">
                <label for="user-search">{{ __('hr-common.username') }}</label>
                <input id="user-search" class="form-control" type="search" name="search" maxlength="100" value="{{ $search }}">
                <button type="submit" class="btn btn-default">{{ __('hr-common.search') }}</button>
            </form>
            @if($errors->any())
                <div class="alert alert-danger">{{ $errors->first() }}</div>
            @endif
            <div class="table-responsive">
                <table class="table table-striped">
                    <thead><tr><th>{{ __('hr-common.username') }}</th><th>{{ __('hr-common.branches') }}</th><th>{{ __('hr-common.update_access') }}</th></tr></thead>
                    <tbody>
                    @forelse($users as $user)
                        <tr>
                            <td>{{ $user->username }}</td>
                            <td>
                                @foreach($assignments->get($user->id, collect()) as $assignment)
                                    @if($branch = $branches->find($assignment->branch_id))
                                        <div>{{ $branch->company->company_name_th }} / {{ $branch->name_th }}</div>
                                    @endif
                                @endforeach
                            </td>
                            <td>
                                <form action="{{ route('hr.access.update') }}" method="POST" class="form-inline">
                                    @csrf
                                    <input type="hidden" name="user_id" value="{{ $user->id }}">
                                    <label class="sr-only" for="branch-{{ $user->id }}">{{ __('hr-common.branch') }}</label>
                                    <select id="branch-{{ $user->id }}" name="branch_id" class="form-control" required>
                                        @foreach($branches as $branch)
                                            <option value="{{ $branch->id }}">{{ $branch->company->company_name_th }} / {{ $branch->name_th }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" name="action" value="grant" class="btn btn-primary">{{ __('hr-common.grant') }}</button>
                                    <button type="submit" name="action" value="revoke" class="btn btn-default">{{ __('hr-common.revoke') }}</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3">{{ __('hr-common.no_results') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            {{ $users->links() }}
        </div>
    </div>
</x-hr-layout>
