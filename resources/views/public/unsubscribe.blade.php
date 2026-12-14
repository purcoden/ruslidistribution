<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Berhenti berlangganan</title>
    @vite(['resources/css/app.css'])
</head>
<body class="grid min-h-dvh place-items-center px-4">
<main class="w-full max-w-md rounded-xl border border-line bg-white p-6 text-center">
    @if ($done)
        <h1 class="text-xl font-bold">Anda sudah berhenti berlangganan</h1>
        <p class="mt-2 text-muted"><span class="font-mono">{{ $address }}</span> tidak akan menerima email promosi lagi dari kami.</p>
    @else
        <h1 class="text-xl font-bold">Berhenti berlangganan?</h1>
        <p class="mt-2 text-muted">Kami akan berhenti mengirim email promosi ke <span class="font-mono">{{ $address }}</span>.</p>
        <form method="POST" action="{{ route('unsubscribe.store', $token) }}" class="mt-5">
            @csrf
            <button class="min-h-12 w-full rounded-lg bg-brand-600 font-semibold text-white hover:bg-brand-700">Ya, berhenti berlangganan</button>
        </form>
    @endif
</main>
</body>
</html>
