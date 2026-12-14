@if (session('status'))
    <div role="status" class="mx-auto mb-4 max-w-6xl rounded-lg border border-brand-100 bg-brand-50 px-4 py-3 text-sm font-medium text-brand-700">
        {{ session('status') }}
    </div>
@endif

@if ($errors->any() && ! request()->routeIs('login'))
    <div role="alert" class="mx-auto mb-4 max-w-6xl rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
        <p class="font-semibold">Ada isian yang perlu diperbaiki.</p>
        <ul class="mt-1 list-disc pl-5">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
