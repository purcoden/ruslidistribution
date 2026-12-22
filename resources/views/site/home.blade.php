@php
    $businesses = config('group.businesses');
    $contact = array_filter(config('group.contact', []));
    $names = $companies->pluck('name')->join(', ', ' and ');
    $shopUrl = route('store.app');
    $storeName = $companies->firstWhere('code', $storeCompany)?->name;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    @include('partials.site-head', [
        'title' => config('group.name').' · '.config('group.tagline'),
        'description' => config('group.name').' is the parent company of '.$names.'.',
    ])
</head>
<body class="flex min-h-screen flex-col bg-white">
    <header class="sticky top-0 z-30 border-b border-line/80 bg-white/90 backdrop-blur">
        <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-5 sm:h-[72px] sm:px-8">
            <a href="{{ route('home') }}" class="flex min-w-0 items-center gap-2.5" aria-label="{{ config('group.name') }}, home">
                <img src="{{ \App\Support\BrandAsset::url(config('group.logo')) }}" alt="" class="size-10 shrink-0 object-contain sm:size-11">
                <img src="{{ \App\Support\BrandAsset::url('images/brand/rusli-wordmark.png') }}" alt="" class="h-7 w-auto min-w-0 sm:h-9">
            </a>
            <nav class="hidden items-center gap-1 text-sm font-medium text-muted lg:flex" aria-label="Sections">
                <a href="#businesses" class="site-link rounded-lg px-3 py-2 hover:text-ink">Our businesses</a>
                <a href="#about" class="site-link rounded-lg px-3 py-2 hover:text-ink">What we do</a>
                <a href="#trade" class="site-link rounded-lg px-3 py-2 hover:text-ink">Trade customers</a>
                <a href="#contact" class="site-link rounded-lg px-3 py-2 hover:text-ink">Contact</a>
            </nav>
            <div class="flex shrink-0 items-center gap-1">
                @if ($contact)
                    <a href="#contact" class="flex min-h-10 items-center rounded-full bg-brand-900 px-4 text-sm font-semibold text-white transition hover:-translate-y-px hover:bg-brand-800 hover:shadow-md">Contact us</a>
                @endif
            </div>
        </div>
    </header>

    <main class="flex-1">
        {{-- Hero --}}
        <section class="relative overflow-hidden">
            <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(#d6e4fb_1px,transparent_1px)] [background-size:22px_22px] [mask-image:linear-gradient(to_bottom,black,transparent_85%)]" aria-hidden="true"></div>
            <div class="relative mx-auto grid max-w-6xl items-center gap-12 px-5 pb-16 pt-12 sm:px-8 sm:pt-16 lg:grid-cols-[1.1fr_1fr] lg:gap-16 lg:pb-24 lg:pt-20">
                <div>
                    <p class="site-rise inline-flex items-center gap-2 rounded-full border border-brand-100 bg-white px-3 py-1 text-xs font-semibold uppercase tracking-[0.14em] text-brand-700">
                        <span class="size-1.5 rounded-full bg-brand-500" aria-hidden="true"></span>{{ config('group.tagline') }}
                    </p>
                    <h1 class="site-rise mt-5 text-[2.1rem] font-bold leading-[1.12] tracking-tight text-ink sm:text-5xl lg:text-[3.4rem]" style="--d:80ms">
                        Food, groceries and furniture, <span class="text-brand-700">sourced and delivered.</span>
                    </h1>
                    <p class="site-rise mt-5 max-w-xl text-lg leading-relaxed text-muted" style="--d:160ms">
                        {{ config('group.name') }} is the parent company of {{ $names }}. We distribute food to shops and wholesalers, and sell groceries and furniture to households in store and online.
                    </p>
                    <div class="site-rise mt-8 flex flex-col gap-3 sm:flex-row" style="--d:240ms">
                        <a href="#businesses" class="group inline-flex min-h-12 items-center justify-center gap-2 rounded-full bg-brand-900 px-6 text-[15px] font-semibold text-white shadow-sm transition hover:-translate-y-0.5 hover:bg-brand-800 hover:shadow-[0_12px_24px_-12px_rgba(11,37,89,0.6)]">
                            Explore our businesses
                            <svg class="size-4 transition group-hover:translate-y-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M6 13l6 6 6-6"/></svg>
                        </a>
                        @if ($storeName)
                            <a href="{{ $shopUrl }}" class="group inline-flex min-h-12 items-center justify-center gap-2 rounded-full border border-line bg-white px-6 text-[15px] font-semibold text-ink transition hover:-translate-y-0.5 hover:border-brand-600 hover:text-brand-700">
                                {{ $storeName }} trade shop
                                <svg class="size-4 transition group-hover:translate-x-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                            </a>
                        @endif
                    </div>
                </div>

                {{-- The group mark with its businesses around it --}}
                <div class="site-rise relative mx-auto w-full max-w-md lg:max-w-none" style="--d:200ms" aria-hidden="true">
                    <div class="relative aspect-[5/4] rounded-[2rem] bg-gradient-to-br from-brand-50 to-white ring-1 ring-brand-100">
                        <img src="{{ \App\Support\BrandAsset::url(config('group.logo')) }}" alt="" class="absolute left-[30%] top-[7%] w-[40%] drop-shadow-[0_18px_30px_rgba(16,71,159,0.18)] site-float" style="--d:-1.5s">
                        <ul class="absolute inset-x-[6%] bottom-[-8%] grid grid-cols-3 gap-3 sm:gap-4">
                            @foreach ($companies->take(3) as $company)
                                <li class="site-float rounded-2xl bg-white p-1.5 shadow-[0_12px_30px_-12px_rgba(11,37,89,0.35)] ring-1 ring-black/5" style="--d:-{{ $loop->index * 1.6 }}s">
                                    <img src="{{ \App\Support\BrandAsset::url($company->logo_path) }}" alt="" class="aspect-[3/4] w-full rounded-xl object-contain">
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        {{-- Businesses --}}
        <section id="businesses" class="scroll-mt-20 bg-canvas py-16 sm:py-20" aria-labelledby="businesses-title">
            <div class="mx-auto max-w-6xl px-5 sm:px-8">
                <div class="site-reveal max-w-2xl">
                    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-brand-700">Our businesses</p>
                    <h2 id="businesses-title" class="mt-2 text-3xl font-bold tracking-tight text-ink sm:text-4xl">{{ $companies->count() }} businesses, one team behind them</h2>
                    <p class="mt-3 text-[17px] leading-relaxed text-muted">One distributor for the trade, two shops for households. Each has its own customers and range, backed by the same team.</p>
                </div>

                <ul class="mt-10 grid gap-5 md:grid-cols-3">
                    @foreach ($companies as $company)
                        @php
                            $copy = $businesses[$company->code] ?? [];
                            $isTrade = $company->code === $storeCompany;
                            // ANA Food's trade shop is this app; the other shops get their address from config once they open.
                            $url = $isTrade ? $shopUrl : ($shopLinks[$company->code] ?? $copy['url'] ?? null);
                        @endphp
                        <li class="site-reveal group relative flex flex-col overflow-hidden rounded-3xl bg-white ring-1 ring-line transition duration-300 hover:-translate-y-1 hover:shadow-[0_24px_48px_-28px_rgba(11,37,89,0.5)] {{ $url ? 'hover:ring-brand-500 focus-within:ring-2 focus-within:ring-brand-600' : '' }}">
                            <div class="flex h-48 items-center justify-center overflow-hidden" style="background-color: {{ $copy['tint'] ?? '#f4f6f8' }}">
                                <img src="{{ \App\Support\BrandAsset::url($company->logo_path) }}" alt="" class="h-36 w-auto rounded-2xl object-contain shadow-[0_10px_24px_-14px_rgba(0,0,0,0.35)] transition duration-500 group-hover:-rotate-2 group-hover:scale-105">
                            </div>
                            <div class="flex flex-1 flex-col p-6">
                                <h3 class="text-xl font-bold tracking-tight text-ink">
                                    @if ($url)
                                        {{-- The whole card opens the shop. --}}
                                        <a href="{{ $url }}" class="after:absolute after:inset-0 after:rounded-3xl focus:outline-none">{{ $company->name }}</a>
                                    @else
                                        {{ $company->name }}
                                    @endif
                                </h3>
                                @if (! empty($copy['summary']))
                                    <p class="mt-2 leading-relaxed text-muted">{{ $copy['summary'] }}</p>
                                @endif
                                <div class="mt-auto pt-6">
                                    @if ($url)
                                        <span class="inline-flex items-center gap-1.5 text-sm font-semibold" style="color: {{ $copy['accent'] ?? '#10479f' }}">
                                            {{ $isTrade ? 'Trade shop online' : 'Shop online' }}
                                            <svg class="size-4 transition group-hover:translate-x-1" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                                        </span>
                                    @elseif (! empty($copy['channel']))
                                        <span class="inline-flex items-center gap-2 rounded-full bg-canvas px-3 py-1 text-xs font-semibold text-muted">
                                            <span class="size-1.5 rounded-full bg-accent" aria-hidden="true"></span>{{ $copy['channel'] }}
                                        </span>
                                    @endif
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>

        {{-- What we do --}}
        <section id="about" class="scroll-mt-20 border-y border-line bg-white py-16 sm:py-20" aria-labelledby="about-title">
            <div class="mx-auto max-w-6xl px-5 sm:px-8">
                <div class="site-reveal max-w-2xl">
                    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-brand-700">What we do</p>
                    <h2 id="about-title" class="mt-2 text-3xl font-bold tracking-tight text-ink sm:text-4xl">From the supplier to the shelf</h2>
                </div>
                <ul class="mt-10 grid gap-8 sm:grid-cols-3 sm:gap-6">
                    <li class="site-reveal group">
                        <span class="flex size-12 items-center justify-center rounded-2xl bg-brand-50 text-brand-700 transition duration-300 group-hover:-translate-y-1 group-hover:bg-brand-700 group-hover:text-white">
                            <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></svg>
                        </span>
                        <h3 class="mt-4 text-lg font-bold text-ink">Import and export</h3>
                        <p class="mt-1.5 leading-relaxed text-muted">We source products from overseas suppliers and handle the import, so our shops and trade customers have reliable stock.</p>
                    </li>
                    <li class="site-reveal group">
                        <span class="flex size-12 items-center justify-center rounded-2xl bg-brand-50 text-brand-700 transition duration-300 group-hover:-translate-y-1 group-hover:bg-brand-700 group-hover:text-white">
                            <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 7l9-4 9 4-9 4-9-4z"/><path d="M3 7v10l9 4 9-4V7M12 11v10"/></svg>
                        </span>
                        <h3 class="mt-4 text-lg font-bold text-ink">Wholesale distribution</h3>
                        <p class="mt-1.5 leading-relaxed text-muted">{{ $storeName ?? 'Our distribution business' }} supplies shops and wholesalers at trade prices, ordered by the carton{{ $storeName ? ' through its trade shop' : '' }}.</p>
                    </li>
                    <li class="site-reveal group">
                        <span class="flex size-12 items-center justify-center rounded-2xl bg-brand-50 text-brand-700 transition duration-300 group-hover:-translate-y-1 group-hover:bg-brand-700 group-hover:text-white">
                            <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 9l1.5-5h13L20 9"/><path d="M4 9h16v11H4zM9 20v-6h6v6"/></svg>
                        </span>
                        <h3 class="mt-4 text-lg font-bold text-ink">Retail, in store and online</h3>
                        <p class="mt-1.5 leading-relaxed text-muted">Groceries and everyday essentials at ANA Shop, and furniture at ANA Furniture, each in store and through its online shop.</p>
                    </li>
                </ul>
            </div>
        </section>

        {{-- Trade accounts --}}
        @if ($storeName)
            <section id="trade" class="scroll-mt-20 py-16 sm:py-20" aria-labelledby="trade-title">
                <div class="mx-auto max-w-6xl px-5 sm:px-8">
                    <div class="site-reveal grid gap-10 overflow-hidden rounded-[2rem] bg-brand-900 p-7 text-white sm:p-10 lg:grid-cols-2 lg:gap-14 lg:p-14">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-brand-mute">{{ $storeName }} · Trade customers</p>
                            <h2 id="trade-title" class="mt-2 text-3xl font-bold tracking-tight sm:text-4xl">Buying for a shop or wholesale business?</h2>
                            <p class="mt-4 text-[17px] leading-relaxed text-brand-text">Trade accounts are with {{ $storeName }}, our distribution business. Open one to see your trade prices, order by the carton and keep track of your orders.</p>
                            <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                                <a href="{{ $shopUrl }}#account" class="inline-flex min-h-12 items-center justify-center rounded-full bg-white px-6 text-[15px] font-semibold text-brand-900 transition hover:-translate-y-0.5 hover:bg-brand-50">Open a trade account</a>
                                <a href="{{ $shopUrl }}#account" class="inline-flex min-h-12 items-center justify-center rounded-full px-6 text-[15px] font-semibold text-white ring-1 ring-white/30 hover:bg-white/10">I already have one</a>
                            </div>
                        </div>
                        <ol class="grid gap-3 self-center">
                            @foreach ([
                                ['Register your business', 'Tell us your store name, contact details and delivery address.'],
                                ['We approve your account', 'Our team checks the details and turns on your trade pricing.'],
                                ['Order online', 'Browse the range, order by the carton and follow each order from your account.'],
                            ] as [$title, $text])
                                <li class="flex gap-4 rounded-2xl bg-white/[0.06] p-4 ring-1 ring-white/10 transition duration-300 hover:translate-x-1 hover:bg-white/[0.1] sm:p-5">
                                    <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-white text-sm font-bold text-brand-900">{{ $loop->iteration }}</span>
                                    <span>
                                        <span class="block font-semibold">{{ $title }}</span>
                                        <span class="mt-0.5 block text-sm leading-relaxed text-brand-text">{{ $text }}</span>
                                    </span>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                </div>
            </section>
        @endif

        {{-- Contact --}}
        @if ($contact)
            <section id="contact" class="scroll-mt-20 bg-canvas py-16 sm:py-20" aria-labelledby="contact-title">
                <div class="site-reveal mx-auto grid max-w-6xl gap-10 px-5 sm:px-8 lg:grid-cols-[1fr_1.2fr] lg:items-center">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.18em] text-brand-700">Contact</p>
                        <h2 id="contact-title" class="mt-2 text-3xl font-bold tracking-tight text-ink sm:text-4xl">Talk to us</h2>
                        <p class="mt-3 text-[17px] leading-relaxed text-muted">Questions about a product, a trade account or working with us? Call or email and we'll get back to you.</p>
                    </div>
                    <ul class="grid gap-3">
                        @if (! empty($contact['phone']))
                            <li>
                                <a href="tel:{{ preg_replace('/[^\d+]/', '', $contact['phone']) }}" class="group flex h-full items-start gap-4 rounded-2xl bg-white p-5 ring-1 ring-line transition duration-300 hover:-translate-y-0.5 hover:shadow-[0_16px_32px_-24px_rgba(11,37,89,0.5)] hover:ring-brand-500">
                                    <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700 transition group-hover:bg-brand-700 group-hover:text-white"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/></svg></span>
                                    <span class="min-w-0"><span class="block text-xs text-muted">Phone</span><span class="mt-0.5 block font-semibold tabular-nums text-ink">{{ $contact['phone'] }}</span></span>
                                </a>
                            </li>
                        @endif
                        @if (! empty($contact['email']))
                            <li>
                                <a href="mailto:{{ $contact['email'] }}" class="group flex h-full items-start gap-4 rounded-2xl bg-white p-5 ring-1 ring-line transition duration-300 hover:-translate-y-0.5 hover:shadow-[0_16px_32px_-24px_rgba(11,37,89,0.5)] hover:ring-brand-500">
                                    <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700 transition group-hover:bg-brand-700 group-hover:text-white"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg></span>
                                    <span class="min-w-0"><span class="block text-xs text-muted">Email</span><span class="mt-0.5 block font-semibold text-ink [overflow-wrap:anywhere]">{{ $contact['email'] }}</span></span>
                                </a>
                            </li>
                        @endif
                        @if (! empty($contact['address']))
                            <li>
                                <a href="https://www.google.com/maps/search/?api=1&amp;query={{ urlencode($contact['address']) }}" target="_blank" rel="noopener" class="group flex items-start gap-4 rounded-2xl bg-white p-5 ring-1 ring-line transition duration-300 hover:-translate-y-0.5 hover:shadow-[0_16px_32px_-24px_rgba(11,37,89,0.5)] hover:ring-brand-500">
                                    <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700 transition group-hover:bg-brand-700 group-hover:text-white"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg></span>
                                    <span class="min-w-0 flex-1"><span class="block text-xs text-muted">Address</span><span class="mt-0.5 block font-semibold text-ink">{{ $contact['address'] }}</span></span>
                                    <span class="hidden shrink-0 self-center text-sm font-semibold text-brand-700 sm:block">Get directions</span>
                                </a>
                            </li>
                        @endif
                    </ul>
                </div>
            </section>
        @endif
    </main>

    <footer class="bg-brand-950 text-brand-text">
        <div class="mx-auto max-w-6xl px-5 py-12 sm:px-8">
            <div class="grid gap-10 md:grid-cols-[1.4fr_1fr_1fr]">
                <div>
                    <img src="{{ \App\Support\BrandAsset::url('images/brand/rusli-wordmark-white.png') }}" alt="{{ config('group.name') }}" class="h-10 w-auto">
                    <p class="mt-4 max-w-sm text-sm leading-relaxed text-brand-mute">The parent company of {{ $names }}.</p>
                </div>
                <div>
                    <h2 class="text-sm font-semibold text-white">Our businesses</h2>
                    <ul class="mt-3 space-y-2 text-sm">
                        @foreach ($companies as $company)
                            <li>
                                @php($url = $company->code === $storeCompany ? $shopUrl : ($shopLinks[$company->code] ?? $businesses[$company->code]['url'] ?? null))
                                @if ($url)
                                    <a href="{{ $url }}" class="hover:text-white">{{ $company->name }} <span class="text-brand-mute">· {{ $company->code === $storeCompany ? 'trade shop' : 'shop online' }}</span></a>
                                @else
                                    {{ $company->name }}
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
                <div>
                    <h2 class="text-sm font-semibold text-white">Company</h2>
                    <ul class="mt-3 space-y-2 text-sm">
                        <li><a href="#about" class="hover:text-white">What we do</a></li>
                        @if ($storeName)<li><a href="{{ $shopUrl }}#account" class="hover:text-white">{{ $storeName }} trade account</a></li>@endif
                        @if ($contact)<li><a href="#contact" class="hover:text-white">Contact</a></li>@endif
                    </ul>
                </div>
            </div>
            <x-copyright class="mt-10 border-t border-white/10 pt-6 !text-left !text-brand-mute" />
        </div>
    </footer>
</body>
</html>
