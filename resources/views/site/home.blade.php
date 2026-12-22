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
                <img src="{{ asset(config('group.logo')) }}" alt="" class="size-10 shrink-0 object-contain sm:size-11">
                <img src="{{ asset('images/brand/rusli-wordmark.png') }}" alt="" class="h-7 w-auto min-w-0 sm:h-9">
            </a>
            <nav class="hidden items-center gap-1 text-sm font-medium text-muted lg:flex" aria-label="Sections">
                <a href="#businesses" class="rounded-lg px-3 py-2 hover:bg-canvas hover:text-ink">Our businesses</a>
                <a href="#about" class="rounded-lg px-3 py-2 hover:bg-canvas hover:text-ink">What we do</a>
                <a href="#trade" class="rounded-lg px-3 py-2 hover:bg-canvas hover:text-ink">Trade customers</a>
                <a href="#contact" class="rounded-lg px-3 py-2 hover:bg-canvas hover:text-ink">Contact</a>
            </nav>
            <div class="flex shrink-0 items-center gap-1">
                <a href="{{ route('login') }}" class="hidden min-h-11 items-center rounded-lg px-3 text-sm font-medium text-muted hover:bg-canvas hover:text-ink sm:flex">Staff sign in</a>
                @if ($storeName)
                    <a href="{{ $shopUrl }}" class="flex min-h-10 items-center rounded-full bg-brand-900 px-4 text-sm font-semibold text-white hover:bg-brand-800">Shop online</a>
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
                    <p class="inline-flex items-center gap-2 rounded-full border border-brand-100 bg-white px-3 py-1 text-xs font-semibold uppercase tracking-[0.14em] text-brand-700">
                        <span class="size-1.5 rounded-full bg-brand-500" aria-hidden="true"></span>{{ config('group.tagline') }}
                    </p>
                    <h1 class="mt-5 text-[2.1rem] font-bold leading-[1.12] tracking-tight text-ink sm:text-5xl lg:text-[3.4rem]">
                        Food, groceries and furniture, <span class="text-brand-700">sourced and delivered.</span>
                    </h1>
                    <p class="mt-5 max-w-xl text-lg leading-relaxed text-muted">
                        {{ config('group.name') }} is the parent company of {{ $names }}. We import, distribute and sell, to households in store and online, and to trade customers by the carton.
                    </p>
                    <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                        @if ($storeName)
                            <a href="{{ $shopUrl }}" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-full bg-brand-900 px-6 text-[15px] font-semibold text-white shadow-sm hover:bg-brand-800">
                                Shop {{ $storeName }}
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                            </a>
                        @endif
                        <a href="#businesses" class="inline-flex min-h-12 items-center justify-center rounded-full border border-line bg-white px-6 text-[15px] font-semibold text-ink hover:border-brand-600 hover:text-brand-700">Explore our businesses</a>
                    </div>

                    <dl class="mt-10 grid max-w-lg grid-cols-3 divide-x divide-line rounded-2xl border border-line bg-white/80">
                        <div class="px-4 py-3.5">
                            <dt class="text-xs text-muted">Businesses</dt>
                            <dd class="mt-0.5 text-2xl font-bold tabular-nums text-ink">{{ $companies->count() }}</dd>
                        </div>
                        @if ($productCount > 0)
                            <div class="px-4 py-3.5">
                                <dt class="text-xs text-muted">Products online</dt>
                                <dd class="mt-0.5 text-2xl font-bold tabular-nums text-ink">{{ $productCount }}</dd>
                            </div>
                        @endif
                        @if (count($ranges) > 0)
                            <div class="px-4 py-3.5">
                                <dt class="text-xs text-muted">Product ranges</dt>
                                <dd class="mt-0.5 text-2xl font-bold tabular-nums text-ink">{{ count($ranges) }}</dd>
                            </div>
                        @endif
                    </dl>
                </div>

                {{-- The group mark with its businesses around it --}}
                <div class="relative mx-auto w-full max-w-md lg:max-w-none" aria-hidden="true">
                    <div class="relative aspect-[5/4] rounded-[2rem] bg-gradient-to-br from-brand-50 to-white ring-1 ring-brand-100">
                        <img src="{{ asset(config('group.logo')) }}" alt="" class="absolute left-1/2 top-[7%] w-[40%] -translate-x-1/2 drop-shadow-[0_18px_30px_rgba(16,71,159,0.18)]">
                        <ul class="absolute inset-x-[6%] bottom-[-8%] grid grid-cols-3 gap-3 sm:gap-4">
                            @foreach ($companies->take(3) as $company)
                                <li class="rounded-2xl bg-white p-1.5 shadow-[0_12px_30px_-12px_rgba(11,37,89,0.35)] ring-1 ring-black/5 {{ $loop->odd ? '' : '-translate-y-3' }}">
                                    <img src="{{ asset($company->logo_path) }}" alt="" class="aspect-[3/4] w-full rounded-xl object-contain">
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
                <div class="max-w-2xl">
                    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-brand-700">Our businesses</p>
                    <h2 id="businesses-title" class="mt-2 text-3xl font-bold tracking-tight text-ink sm:text-4xl">{{ $companies->count() }} businesses, one team behind them</h2>
                    <p class="mt-3 text-[17px] leading-relaxed text-muted">Each business has its own customers and range. They share the same sourcing, warehouse and people.</p>
                </div>

                <ul class="mt-10 grid gap-5 md:grid-cols-3">
                    @foreach ($companies as $company)
                        @php
                            $copy = $businesses[$company->code] ?? [];
                            $isShop = $company->code === $storeCompany;
                        @endphp
                        <li @class([
                            'group relative flex flex-col overflow-hidden rounded-3xl bg-white ring-1 ring-line',
                            'transition hover:-translate-y-0.5 hover:shadow-[0_20px_40px_-24px_rgba(11,37,89,0.45)] hover:ring-brand-500 focus-within:ring-2 focus-within:ring-brand-600' => $isShop,
                        ])>
                            <div class="flex h-48 items-center justify-center" style="background-color: {{ $copy['tint'] ?? '#f4f6f8' }}">
                                <img src="{{ asset($company->logo_path) }}" alt="" class="h-36 w-auto rounded-2xl object-contain shadow-[0_10px_24px_-14px_rgba(0,0,0,0.35)]">
                            </div>
                            <div class="flex flex-1 flex-col p-6">
                                <h3 class="text-xl font-bold tracking-tight text-ink">
                                    @if ($isShop)
                                        {{-- The whole card opens the shop. --}}
                                        <a href="{{ $shopUrl }}" class="after:absolute after:inset-0 after:rounded-3xl focus:outline-none">{{ $company->name }}</a>
                                    @else
                                        {{ $company->name }}
                                    @endif
                                </h3>
                                @if (! empty($copy['summary']))
                                    <p class="mt-2 leading-relaxed text-muted">{{ $copy['summary'] }}</p>
                                @endif
                                @if ($isShop && count($ranges) > 0)
                                    <ul class="mt-4 flex flex-wrap gap-1.5" aria-label="Ranges">
                                        @foreach (array_slice($ranges, 0, 4) as $range)
                                            <li class="rounded-full border border-line px-2.5 py-1 text-xs font-medium text-ink">{{ $range }}</li>
                                        @endforeach
                                        @if (count($ranges) > 4)
                                            <li class="rounded-full px-1 py-1 text-xs text-muted">+{{ count($ranges) - 4 }} more</li>
                                        @endif
                                    </ul>
                                @endif
                                <div class="mt-auto pt-6">
                                    @if ($isShop)
                                        <span class="inline-flex items-center gap-1.5 text-sm font-semibold" style="color: {{ $copy['accent'] ?? '#10479f' }}">
                                            Shop online
                                            <svg class="size-4 transition group-hover:translate-x-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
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

        {{-- A few products from the web store --}}
        @if ($featured->isNotEmpty())
            <section class="py-16 sm:py-20" aria-labelledby="range-title">
                <div class="mx-auto max-w-6xl px-5 sm:px-8">
                    <div class="flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-brand-700">From the {{ $storeName }} range</p>
                            <h2 id="range-title" class="mt-2 text-3xl font-bold tracking-tight text-ink">Featured products</h2>
                        </div>
                        <a href="{{ $shopUrl }}#categories" class="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-brand-700 hover:text-brand-900">
                            See all {{ $productCount }} products
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                        </a>
                    </div>
                    <ul class="mt-8 grid grid-cols-2 gap-4 sm:gap-5 lg:grid-cols-4">
                        @foreach ($featured as $variant)
                            @php($product = $variant->product)
                            <li class="group relative flex flex-col overflow-hidden rounded-2xl bg-white ring-1 ring-line transition hover:ring-brand-500">
                                <div class="aspect-square overflow-hidden bg-canvas">
                                    @if ($photo = \App\Modules\Store\Support\StorefrontPresenter::localUrl($product->photoUrl()))
                                        <img src="{{ $photo }}" alt="" loading="lazy" class="size-full object-cover transition duration-300 group-hover:scale-[1.03]">
                                    @else
                                        <div class="flex size-full items-center justify-center"><img src="{{ asset($companies->firstWhere('code', $storeCompany)?->logo_path) }}" alt="" class="h-1/2 w-auto opacity-80"></div>
                                    @endif
                                </div>
                                <div class="flex flex-1 flex-col p-3.5 sm:p-4">
                                    @if ($product->category)
                                        <p class="text-[11px] font-semibold uppercase tracking-wider text-muted">{{ $product->category->name }}</p>
                                    @endif
                                    <h3 class="mt-1 line-clamp-2 text-sm font-semibold leading-snug text-ink sm:text-[15px]">
                                        <a href="{{ $shopUrl }}#product/{{ $variant->id }}" class="after:absolute after:inset-0">{{ $product->name }}</a>
                                    </h3>
                                    @if ($product->origin)
                                        <p class="mt-1 text-xs text-muted">Product of {{ $product->origin }}</p>
                                    @endif
                                    <p class="mt-auto pt-3 text-xs font-semibold text-brand-700">Sign in for trade prices</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>
        @endif

        {{-- What we do --}}
        <section id="about" class="scroll-mt-20 border-y border-line bg-white py-16 sm:py-20" aria-labelledby="about-title">
            <div class="mx-auto max-w-6xl px-5 sm:px-8">
                <div class="max-w-2xl">
                    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-brand-700">What we do</p>
                    <h2 id="about-title" class="mt-2 text-3xl font-bold tracking-tight text-ink sm:text-4xl">From the supplier to the shelf</h2>
                </div>
                <ul class="mt-10 grid gap-8 sm:grid-cols-3 sm:gap-6">
                    <li>
                        <span class="flex size-12 items-center justify-center rounded-2xl bg-brand-50 text-brand-700">
                            <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></svg>
                        </span>
                        <h3 class="mt-4 text-lg font-bold text-ink">Import and export</h3>
                        <p class="mt-1.5 leading-relaxed text-muted">We source products from overseas suppliers and handle the import, so our shops and trade customers have reliable stock.</p>
                    </li>
                    <li>
                        <span class="flex size-12 items-center justify-center rounded-2xl bg-brand-50 text-brand-700">
                            <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 7l9-4 9 4-9 4-9-4z"/><path d="M3 7v10l9 4 9-4V7M12 11v10"/></svg>
                        </span>
                        <h3 class="mt-4 text-lg font-bold text-ink">Wholesale distribution</h3>
                        <p class="mt-1.5 leading-relaxed text-muted">Shops, cafés and restaurants order by the carton at trade prices{{ $storeName ? ' through the '.$storeName.' trade shop' : '' }}.</p>
                    </li>
                    <li>
                        <span class="flex size-12 items-center justify-center rounded-2xl bg-brand-50 text-brand-700">
                            <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 9l1.5-5h13L20 9"/><path d="M4 9h16v11H4zM9 20v-6h6v6"/></svg>
                        </span>
                        <h3 class="mt-4 text-lg font-bold text-ink">Retail, in store and online</h3>
                        <p class="mt-1.5 leading-relaxed text-muted">Groceries, everyday essentials and furniture for households, in our stores and online.</p>
                    </li>
                </ul>
            </div>
        </section>

        {{-- Trade accounts --}}
        @if ($storeName)
            <section id="trade" class="scroll-mt-20 py-16 sm:py-20" aria-labelledby="trade-title">
                <div class="mx-auto max-w-6xl px-5 sm:px-8">
                    <div class="grid gap-10 overflow-hidden rounded-[2rem] bg-brand-900 p-7 text-white sm:p-10 lg:grid-cols-2 lg:gap-14 lg:p-14">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-brand-mute">Trade customers</p>
                            <h2 id="trade-title" class="mt-2 text-3xl font-bold tracking-tight sm:text-4xl">Buying for a shop, café or restaurant?</h2>
                            <p class="mt-4 text-[17px] leading-relaxed text-brand-text">Open a {{ $storeName }} trade account to see your trade prices, order by the carton and keep track of your orders.</p>
                            <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                                <a href="{{ $shopUrl }}#account" class="inline-flex min-h-12 items-center justify-center rounded-full bg-white px-6 text-[15px] font-semibold text-brand-900 hover:bg-brand-50">Open a trade account</a>
                                <a href="{{ $shopUrl }}#account" class="inline-flex min-h-12 items-center justify-center rounded-full px-6 text-[15px] font-semibold text-white ring-1 ring-white/30 hover:bg-white/10">I already have one</a>
                            </div>
                        </div>
                        <ol class="grid gap-3 self-center">
                            @foreach ([
                                ['Register your business', 'Tell us your store name, contact details and delivery address.'],
                                ['We approve your account', 'Our team checks the details and turns on your trade pricing.'],
                                ['Order online', 'Browse the range, order by the carton and follow each order from your account.'],
                            ] as [$title, $text])
                                <li class="flex gap-4 rounded-2xl bg-white/[0.06] p-4 ring-1 ring-white/10 sm:p-5">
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
                <div class="mx-auto grid max-w-6xl gap-10 px-5 sm:px-8 lg:grid-cols-[1fr_1.2fr] lg:items-center">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.18em] text-brand-700">Contact</p>
                        <h2 id="contact-title" class="mt-2 text-3xl font-bold tracking-tight text-ink sm:text-4xl">Talk to us</h2>
                        <p class="mt-3 text-[17px] leading-relaxed text-muted">Questions about a product, a trade account or working with us? Call or email and we'll get back to you.</p>
                    </div>
                    <ul class="grid gap-3">
                        @if (! empty($contact['phone']))
                            <li>
                                <a href="tel:{{ preg_replace('/[^\d+]/', '', $contact['phone']) }}" class="flex h-full items-start gap-4 rounded-2xl bg-white p-5 ring-1 ring-line hover:ring-brand-500">
                                    <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/></svg></span>
                                    <span class="min-w-0"><span class="block text-xs text-muted">Phone</span><span class="mt-0.5 block font-semibold tabular-nums text-ink">{{ $contact['phone'] }}</span></span>
                                </a>
                            </li>
                        @endif
                        @if (! empty($contact['email']))
                            <li>
                                <a href="mailto:{{ $contact['email'] }}" class="flex h-full items-start gap-4 rounded-2xl bg-white p-5 ring-1 ring-line hover:ring-brand-500">
                                    <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg></span>
                                    <span class="min-w-0"><span class="block text-xs text-muted">Email</span><span class="mt-0.5 block font-semibold text-ink [overflow-wrap:anywhere]">{{ $contact['email'] }}</span></span>
                                </a>
                            </li>
                        @endif
                        @if (! empty($contact['address']))
                            <li>
                                <a href="https://www.google.com/maps/search/?api=1&amp;query={{ urlencode($contact['address']) }}" target="_blank" rel="noopener" class="flex items-start gap-4 rounded-2xl bg-white p-5 ring-1 ring-line hover:ring-brand-500">
                                    <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg></span>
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
                    <img src="{{ asset('images/brand/rusli-wordmark-white.png') }}" alt="{{ config('group.name') }}" class="h-10 w-auto">
                    <p class="mt-4 max-w-sm text-sm leading-relaxed text-brand-mute">The parent company of {{ $names }}.</p>
                </div>
                <div>
                    <h2 class="text-sm font-semibold text-white">Our businesses</h2>
                    <ul class="mt-3 space-y-2 text-sm">
                        @foreach ($companies as $company)
                            <li>
                                @if ($company->code === $storeCompany)
                                    <a href="{{ $shopUrl }}" class="hover:text-white">{{ $company->name }} <span class="text-brand-mute">· shop online</span></a>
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
                        @if ($storeName)<li><a href="{{ $shopUrl }}#account" class="hover:text-white">Trade account</a></li>@endif
                        @if ($contact)<li><a href="#contact" class="hover:text-white">Contact</a></li>@endif
                        <li><a href="{{ route('login') }}" class="hover:text-white">Staff sign in</a></li>
                    </ul>
                </div>
            </div>
            <x-copyright class="mt-10 border-t border-white/10 pt-6 !text-left !text-brand-mute" />
        </div>
    </footer>
</body>
</html>
