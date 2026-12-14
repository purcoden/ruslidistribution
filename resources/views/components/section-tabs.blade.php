@props(['group', 'active'])
@php
    $groups = [
        'analysis' => [['Target', 'targets.index', 'targets.view'], ['Win/Loss', 'analytics.win-loss', 'win_loss.view'], ['Retensi', 'retention.index', 'retention.view'], ['Laporan', 'reports.index', 'reports.view']],
        'access' => [['Karyawan', 'users.index', 'users.view'], ['Jabatan & izin', 'roles.index', 'users.view']],
        'audit' => [['Perubahan data', 'audit.index', 'audit_logs.view'], ['Aktivitas pengguna', 'activity.index', 'audit_logs.view'], ['Notifikasi', 'notifications.index', 'notifications.view']],
        'customers' => [['Customer', 'customers.index', 'customers.view'], ['Dokumen', 'documents.index', 'documents.view']],
        'settings' => [['Currency & kurs', 'settings.currencies', 'settings.view'], ['Satuan', 'settings.units', 'settings.view']],
        'recruitment' => [['Lowongan', 'recruitment.jobs.index', 'recruitment.view'], ['Pelamar', 'recruitment.applications.index', 'recruitment.view'], ['Impor', 'recruitment.import', 'recruitment.create'], ['Pengaturan', 'recruitment.settings', 'recruitment.view']],
        'whatsapp' => [['Inbox', 'wa-inbox.index', 'wa_inbox.view'], ['Nomor WhatsApp', 'wa-numbers.index', 'wa_numbers.view']],
    ];
    $items = collect($groups[$group] ?? [])->filter(fn ($i) => auth()->user()->can($i[2]));
@endphp
@if ($items->count() > 1)
    <nav class="flex flex-wrap gap-2" aria-label="Bagian">
        @foreach ($items as [$label, $route])
            <a href="{{ route($route) }}" @class(['flex min-h-11 items-center rounded-full border px-4 text-sm font-medium', 'border-brand-900 bg-brand-900 text-white' => $active === $route, 'border-line bg-white' => $active !== $route]) @if ($active === $route) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
@endif
