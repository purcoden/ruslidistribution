<!DOCTYPE html>
<html lang="en-AU">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Email preferences · {{ $company }}</title>
    @vite('resources/css/app.css')
</head>
<body class="bg-canvas text-ink">
<main class="mx-auto flex min-h-dvh max-w-md flex-col justify-center gap-4 px-5 py-10">
    <p class="font-semibold">{{ $company }}</p>
    @if ($done)
        <h1 class="text-2xl font-bold tracking-tight">You’re unsubscribed</h1>
        <p class="text-muted">We won’t send news{{ $email ? " to {$email}" : '' }} any more. You still get emails about your orders and invoices.</p>
    @else
        <h1 class="text-2xl font-bold tracking-tight">Stop news by email?</h1>
        <p class="text-muted">{{ $email }} won’t hear about new products any more. You still get emails about your orders and invoices.</p>
        <form method="POST" action="{{ request()->getRequestUri() }}">
            <button class="min-h-11 rounded-lg bg-brand-600 px-5 font-semibold text-white hover:bg-brand-700">Unsubscribe</button>
        </form>
    @endif
</main>
</body>
</html>
