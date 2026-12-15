@php($businesses = config('group.businesses'))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.site-head', [
        'title' => config('group.name'),
        'description' => config('group.name').' is the parent company of '.$companies->pluck('name')->join(', ', ' and ').'.',
    ])
</head>
<body class="flex min-h-screen flex-col bg-white">
    <header class="border-b border-line">
        <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-5 sm:px-8">
            <a href="{{ route('home') }}" class="flex items-center gap-3">
                <img src="{{ asset(config('group.logo')) }}" alt="" class="size-10 rounded-[10px] object-contain">
                <img src="{{ asset('images/brand/rusli-wordmark.png') }}" alt="{{ config('group.short_name') }}" class="h-8 w-auto">
            </a>
            <div class="flex items-center gap-1"><a href="/store/login" class="flex min-h-11 items-center rounded-lg px-3 text-sm font-medium text-brand-700 hover:bg-canvas">Trade customers</a>
            <a href="{{ route('login') }}" class="flex min-h-11 items-center rounded-lg px-3 text-sm font-medium text-muted hover:bg-canvas hover:text-ink">Staff sign in</a></div>
        </div>
    </header>

    <main class="flex-1">
        <section class="mx-auto max-w-6xl px-5 pb-10 pt-14 sm:px-8 sm:pt-20">
            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-brand-700">{{ config('group.tagline') }}</p>
            <h1 class="mt-3 max-w-3xl text-3xl font-bold leading-tight tracking-tight text-ink sm:text-5xl">Food distribution, groceries and furniture, in store and online.</h1>
            <p class="mt-4 max-w-2xl text-lg leading-relaxed text-muted">{{ config('group.name') }} is the parent company of {{ $companies->pluck('name')->join(', ', ' and ') }}.</p>
        </section>

        <section class="mx-auto max-w-6xl px-5 pb-20 sm:px-8" aria-labelledby="businesses-title">
            <h2 id="businesses-title" class="sr-only">Our businesses</h2>
            <ul class="grid gap-4 md:grid-cols-3">
                @foreach ($companies as $company)
                    @php($copy = $businesses[$company->code] ?? null)
                    <li class="flex flex-col rounded-2xl border border-line p-6">
                        <img src="{{ asset($company->logo_path) }}" alt="" class="h-24 w-auto self-start object-contain">
                        <h3 class="mt-5 text-xl font-bold tracking-tight">{{ $company->name }}</h3>
                        @if ($copy)
                            <p class="mt-1.5 flex-1 leading-relaxed text-muted">{{ $copy['summary'] }}</p>
                            <p class="mt-5 inline-flex items-center gap-2 self-start rounded-full bg-canvas px-3 py-1 text-xs font-semibold text-muted">
                                <span class="size-1.5 rounded-full bg-accent" aria-hidden="true"></span>{{ $copy['channel'] }}
                            </p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    </main>

    <footer class="border-t border-line">
        <x-copyright class="mx-auto max-w-6xl px-5 py-6 sm:px-8 sm:text-left" />
    </footer>
</body>
</html>
