{{-- Hands the flash message (or validation errors) of a normal redirect to the global iOS alert. --}}
@php
    $lines = $errors->any() ? array_values(array_unique($errors->all())) : [];
    $payload = match (true) {
        (bool) session('alert_shown') => null,
        $lines !== [] => ['error' => true, 'title' => session('error_title', 'Please check the following'), 'lines' => $lines],
        filled(session('status')) => ['status' => session('status'), 'title' => session('status_title', 'Done')],
        default => null,
    };
@endphp
@if ($payload)
    <script type="application/json" data-ios-flash>@json($payload)</script>
    <noscript>
        <div role="status" class="mx-auto mb-4 max-w-6xl rounded-lg border border-line bg-white px-4 py-3 text-sm">{{ $payload['status'] ?? implode(' ', $lines) }}</div>
    </noscript>
@endif
