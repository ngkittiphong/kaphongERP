<div class="pb-4">
    @php($display = \App\Services\Hr\AttendancePresentation::class)
    @include('livewire.hr.partials.attendance-filters')
    @if($corrected)
        <div class="alert alert-success" role="status">{{ __('hr_attendance.saved') }}</div>
    @endif
    @if($editing)
        <section class="card mb-3" wire:key="attendance-edit-{{ $editing->id }}">
            <div class="card-body">
                <h2 class="h5">{{ __('hr_attendance.correct') }}</h2>
                <p>{{ $display::employeeName($editing->employee) }} · {{ $editing->work_date }} · {{ config('hr.timezone') }}</p>
                <form wire:submit="save">
                    <div class="row g-3">
                        @foreach(['arrival', 'departure'] as $field)
                            <div class="col-md-6">
                                <label class="form-label" for="attendance-{{ $field }}">{{ __('hr_attendance.'.$field) }}</label>
                                <input class="form-control" id="attendance-{{ $field }}" type="datetime-local" step="1" wire:model="{{ $field }}">
                                @error($field)<span class="text-danger">{{ $message }}</span>@enderror
                            </div>
                        @endforeach
                        <div class="col-12">
                            <label class="form-label" for="attendance-reason">{{ __('hr_attendance.reason') }}</label>
                            <textarea class="form-control" id="attendance-reason" maxlength="1000" required wire:model="reason"></textarea>
                            @error('reason')<span class="text-danger">{{ $message }}</span>@enderror
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary mt-3" wire:loading.attr="disabled" wire:target="save">{{ __('hr_attendance.save') }}</button>
                    <button type="button" class="btn btn-secondary mt-3" wire:click="cancel">{{ __('hr_attendance.cancel') }}</button>
                </form>
            </div>
        </section>
    @endif
    @include('livewire.hr.partials.attendance-history')
    @include('livewire.hr.partials.attendance-table', ['interactive' => true, 'editable' => true])
    <div class="mt-3">{{ $rows->links() }}</div>
</div>
