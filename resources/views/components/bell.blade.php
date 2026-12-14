@can('notifications.view')
<div x-data="notifications('{{ route('notifications.summary') }}')" @keydown.escape.window="open = false" class="relative">
    <button type="button" @click="open = !open; if (open) load()" :aria-expanded="open" aria-label="Notifikasi"
            class="relative flex size-11 items-center justify-center rounded-lg text-ink hover:bg-canvas {{ $attributes->get('class') }}">
        <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9a6 6 0 1 1 12 0c0 6 2 7 2 7H4s2-1 2-7zM10 20a2 2 0 0 0 4 0"/></svg>
        <span x-show="unread > 0" x-cloak x-text="unread > 99 ? '99+' : unread" data-testid="bell-count"
              class="absolute right-1 top-1 min-w-5 rounded-full bg-red-600 px-1 text-center text-[11px] font-bold leading-5 text-white"></span>
    </button>

    <div x-show="open" x-cloak @click.outside="open = false"
         class="absolute right-0 top-full z-50 mt-1 w-80 max-w-[calc(100vw-2rem)] rounded-xl border border-line bg-white shadow-lg">
        <div class="flex items-center justify-between border-b border-line px-4 py-3">
            <span class="text-sm font-semibold">Notifikasi</span>
            <a href="{{ route('notifications.index') }}" class="text-xs underline">Lihat semua</a>
        </div>
        <ul class="max-h-96 overflow-y-auto">
            <template x-for="n in items" :key="n.id">
                <li class="border-b border-line last:border-0">
                    <a :href="'{{ url('/notifications') }}/' + n.id + '/open'" class="block px-4 py-3 text-sm hover:bg-canvas" :class="n.read ? 'text-muted' : ''">
                        <div class="flex items-start gap-2"><span x-show="!n.read" class="mt-1.5 size-2 shrink-0 rounded-full bg-brand-600"></span>
                            <div class="min-w-0"><div class="font-medium" :class="n.read ? '' : 'text-ink'" x-text="n.title"></div>
                                <div class="truncate text-xs text-muted" x-show="n.body" x-text="n.body"></div>
                                <div class="mt-0.5 text-xs text-muted" x-text="n.time"></div></div></div>
                    </a>
                </li>
            </template>
            <li x-show="items.length === 0" class="px-4 py-8 text-center text-sm text-muted">Belum ada notifikasi.</li>
        </ul>
    </div>
</div>
@endcan
