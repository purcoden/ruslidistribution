<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => 'Sign in'])
</head>
<body class="min-h-screen bg-white">
<div class="flex min-h-screen flex-col lg:flex-row">

    <x-auth-brand />

    {{-- Form column. On small screens the brand header comes first so the identity stays visible. --}}
    <main class="flex flex-1 flex-col lg:w-2/5 lg:shrink-0 lg:items-center lg:justify-center lg:px-8 lg:py-10">
        <x-auth-brand-mobile />

        <div class="my-auto w-full max-w-sm self-center px-5 py-10 sm:px-0">
            <div class="mb-6">
                <h2 class="text-2xl font-bold tracking-tight">Sign in to your account</h2>
                <p class="mt-1.5 text-sm text-muted">Use the email address registered by your administrator.</p>
            </div>

            @if (session('status'))<div role="status" class="mb-4 rounded-lg border border-brand-100 bg-brand-50 px-4 py-3 text-sm font-medium text-brand-700">{{ session('status') }}</div>@endif

            <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-4">
                @csrf

                <div class="flex flex-col gap-1.5">
                    <label for="email" class="text-sm font-medium">Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                           placeholder="name@ruslidistributions.com.au"
                           class="h-11 rounded-lg border bg-white px-3 focus:border-brand-600 focus:ring-0 @error('email') border-red-500 @else border-line @enderror">
                    @error('email')
                        <p class="text-sm text-red-600" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex flex-col gap-1.5">
                    <div class="flex items-baseline justify-between gap-3">
                        <label for="password" class="text-sm font-medium">Password</label>
                        <a href="{{ route('password.request') }}" class="text-xs font-medium text-brand-700 hover:underline">Forgot password?</a>
                    </div>
                    <input id="password" name="password" type="password" required autocomplete="current-password"
                           class="h-11 rounded-lg border border-line bg-white px-3 focus:border-brand-600 focus:ring-0">
                    @error('password')
                        <p class="text-sm text-red-600" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <label class="flex min-h-11 items-center gap-3 text-sm">
                    <input type="checkbox" name="remember" class="size-5 rounded border-line text-brand-600">
                    Remember me on this device
                </label>

                <button type="submit" class="min-h-12 rounded-lg bg-brand-600 text-base font-semibold text-white transition-colors hover:bg-brand-700">
                    Sign in
                </button>
            </form>

            <x-copyright class="mt-10" />
        </div>
    </main>
</div>
</body>
</html>
