<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('hr_attendance.reports') }}</title>
    <style>
        body { color: #202124; font: 14px system-ui, sans-serif; margin: 2rem; }
        h1 { font-size: 1.5rem; }
        table { width: 100%; border-collapse: collapse; text-align: start; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; }
        th, td { padding: .4rem; border: 1px solid #b8bcc2; text-align: start; vertical-align: top; }
        small { display: block; }
        button { margin-bottom: 1rem; }
        @media print { body { margin: 0; } button { display: none; } }
    </style>
</head>
<body>
<h1>{{ __('hr_attendance.reports') }}</h1>
<p>{{ $filters['from'] }} – {{ $filters['to'] }} · {{ config('hr.timezone') }}</p>
<button type="button" onclick="window.print()">{{ __('hr_attendance.print') }}</button>
@include('livewire.hr.partials.attendance-table', ['interactive' => false, 'editable' => false])
</body>
</html>
