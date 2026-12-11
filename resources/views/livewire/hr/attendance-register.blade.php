<div class="hr-attendance-page">
    <x-hr-loading />
    @php($display = \App\Services\Hr\AttendancePresentation::class)
    @include('livewire.hr.partials.attendance-filters')
    @if($corrected)
        <div class="alert alert-success" role="status">{{ __('hr_attendance.saved') }}</div>
    @endif
    @if($editing)
        <section class="panel panel-flat" wire:key="attendance-edit-{{ $editing->id }}">
            <div class="panel-heading"><h2 class="panel-title">{{ __('hr_attendance.correct') }}</h2></div>
            <div class="panel-body">
                <p>{{ $display::employeeName($editing->employee) }} · {{ $editing->work_date }} · {{ config('hr.timezone') }}</p>
                <p class="text-muted">{{ __('hr_attendance.correction_notice') }}</p>
                <form wire:submit="save">
                    <div class="row">
                        @foreach(['arrival', 'departure'] as $field)
                            <div class="col-md-6 form-group">
                                <label for="attendance-{{ $field }}">{{ __('hr_attendance.'.$field) }}</label>
                                <input class="form-control" id="attendance-{{ $field }}" type="datetime-local" step="1" wire:model="{{ $field }}">
                                @error($field)<span class="text-danger">{{ $message }}</span>@enderror
                            </div>
                        @endforeach
                        <div class="col-xs-12 form-group">
                            <label for="attendance-reason">{{ __('hr_attendance.reason') }}</label>
                            <textarea class="form-control" id="attendance-reason" maxlength="1000" required wire:model="reason"></textarea>
                            @error('reason')<span class="text-danger">{{ $message }}</span>@enderror
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary" wire:confirm="{{ __('hr_attendance.confirm_correction') }}" wire:loading.attr="disabled" wire:target="save">{{ __('hr_attendance.save') }}</button>
                    <button type="button" class="btn btn-default" wire:click="cancel">{{ __('hr_attendance.cancel') }}</button>
                </form>
            </div>
        </section>
    @endif
    @include('livewire.hr.partials.attendance-history')
    @include('livewire.hr.partials.attendance-table', ['interactive' => true, 'editable' => true])
    <div class="hr-pagination">{{ $rows->links() }}</div>
</div>
