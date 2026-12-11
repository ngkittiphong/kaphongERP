<x-hr-layout :title="__('hr-device.enrollment').' · '.$employee->first_name_en.' '.$employee->last_name_en">
    <section class="panel panel-flat">
        <div class="panel-body">
            @if($errors->any())
                <div class="alert alert-danger" role="alert"><ul>
                    @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul></div>
            @endif
            <p>{{ __('hr-device.external_id') }} <strong>{{ $mapping->external_employee_id }}</strong></p>
            @if($status = session('enrollment_status'))
                <dl class="dl-horizontal">
                    @foreach(['face', 'fingerprint', 'card'] as $method)
                        <dt>{{ __('hr-device.method_'.$method) }}</dt>
                        <dd>{{ $status[$method] ?? __('hr-device.unavailable') }}</dd>
                    @endforeach
                </dl>
            @endif
            <form method="POST" action="{{ route('hr.devices.people.enroll', [$device, $mapping]) }}" class="form-inline form-group">
                @csrf
                <button type="submit" name="operation" value="enrollment_status" class="btn btn-default">{{ __('hr-device.operation_enrollment_status') }}</button>
            </form>
            <p>{{ __('hr-device.enrollment_instruction') }}</p>
            @foreach(['face_upload', 'face_capture', 'finger_capture', 'card_enroll', 'card_capture'] as $operation)
                <form method="POST" action="{{ route('hr.devices.people.enroll', [$device, $mapping]) }}"
                    enctype="{{ $operation === 'face_upload' ? 'multipart/form-data' : 'application/x-www-form-urlencoded' }}"
                    class="form-group form-inline">
                    @csrf
                    @if($operation === 'face_upload')
                        <label for="face-photo">{{ __('hr-device.photo') }}</label>
                        <input class="form-control" id="face-photo" name="photo" type="file" accept="image/jpeg" required>
                    @elseif($operation === 'finger_capture')
                        <label for="finger-id">{{ __('hr-device.finger_id') }}</label>
                        <input class="form-control" id="finger-id" name="finger_id" type="number" min="1" max="10" value="1" required>
                    @elseif($operation === 'card_enroll')
                        <label for="card-number">{{ __('hr-device.card_number') }}</label>
                        <input class="form-control" id="card-number" name="card_number" inputmode="numeric" maxlength="32" required autocomplete="off">
                    @endif
                    <button type="submit" name="operation" value="{{ $operation }}" class="btn btn-primary">
                        {{ __('hr-device.operation_'.$operation) }}
                    </button>
                </form>
            @endforeach
            <p>{{ __('hr-device.enrollment_fallback') }}</p>
            <a class="btn btn-default" href="{{ route('hr.devices.people', $device) }}">{{ __('hr-device.people') }}</a>
        </div>
    </section>
</x-hr-layout>
