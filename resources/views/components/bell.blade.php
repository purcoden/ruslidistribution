@props(['unread' => 0])
<div x-data="notificationBell" data-feed="{{ route('notifications.feed') }}" data-read-all="{{ route('notifications.read-all') }}" data-unread="{{ $unread }}"
     @keydown.escape.window="open = false" {{ $attributes->merge(['class' => 'relative']) }}>
    <button type="button" @click="toggle()" :aria-expanded="open" aria-haspopup="true" aria-label="Notifications"
            class="relative flex size-11 items-center justify-center rounded-full text-ink/80 transition-colors hover:bg-black/5 hover:text-ink">
        <svg class="size-[22px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 1112 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 003.4 0"/></svg>
        <span x-show="unread > 0" x-cloak x-text="badge"
              class="absolute right-1 top-1 h-[18px] min-w-[18px] rounded-full bg-red-600 px-1 text-center text-[10px] font-bold leading-[18px] text-white ring-2 ring-white"></span>
        <span class="sr-only" x-text="unread > 0 ? unread + ' unread' : ''"></span>
    </button>

    <div x-show="open" x-cloak @click.outside="open = false"
         x-transition:enter="transition duration-150 ease-out" x-transition:enter-start="opacity-0 -translate-y-1" x-transition:enter-end="opacity-100 translate-y-0"
         class="fixed inset-x-3 top-[calc(3.75rem+env(safe-area-inset-top))] z-50 flex max-h-[calc(100dvh-5rem)] flex-col overflow-hidden rounded-xl border border-line bg-white text-ink shadow-xl sm:absolute sm:inset-x-auto sm:right-0 sm:top-full sm:mt-2 sm:w-[24rem]"
         role="dialog" aria-label="Notifications">
        <div class="flex items-center justify-between gap-3 border-b border-line px-4 py-3">
            <div>
                <h2 class="text-sm font-semibold">Notifications</h2>
                <p class="text-xs text-muted" x-text="unread > 0 ? unread + ' unread' : 'No unread notifications'"></p>
            </div>
            <button type="button" x-show="unread > 0" @click="markAllRead()" class="rounded-md px-2 py-1 text-xs font-semibold text-brand-700 hover:bg-brand-50">Mark all as read</button>
        </div>

        <div class="min-h-0 flex-1 overflow-y-auto">
            <template x-if="loading">
                <ul class="divide-y divide-line" aria-hidden="true">
                    <template x-for="i in 3" :key="i"><li class="flex gap-3 px-4 py-3"><span class="size-9 shrink-0 animate-pulse rounded-full bg-canvas"></span><span class="flex flex-1 flex-col gap-2"><span class="h-3 w-2/3 animate-pulse rounded bg-canvas"></span><span class="h-3 w-full animate-pulse rounded bg-canvas"></span></span></li></template>
                </ul>
            </template>

            <template x-if="loaded && items.length === 0">
                <div class="flex flex-col items-center gap-1 px-6 py-10 text-center">
                    <svg class="mb-1 size-9 text-line" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 1112 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 003.4 0"/></svg>
                    <p class="text-sm font-semibold">You're all caught up</p>
                    <p class="text-xs text-muted">New notifications will show up here.</p>
                </div>
            </template>

            <ul class="divide-y divide-line" x-show="items.length > 0">
                <template x-for="item in items" :key="item.id">
                    <li>
                        <a :href="item.url" class="flex gap-3 px-4 py-3 hover:bg-canvas" :class="item.read ? '' : 'bg-brand-50/60'">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full"
                                  :class="{ 'bg-red-50 text-red-600': item.kind === 'security', 'bg-violet-50 text-violet-700': item.kind === 'role', 'bg-amber-50 text-amber-700': item.kind === 'company', 'bg-brand-50 text-brand-700': item.kind === 'user', 'bg-emerald-50 text-emerald-700': item.kind === 'stock', 'bg-sky-50 text-sky-700': ['purchasing', 'order'].includes(item.kind) }">
                                <svg x-show="item.kind === 'security'" class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 3v6c0 4.5-3.2 8-8 9-4.8-1-8-4.5-8-9V6zM12 9v4M12 16v.01"/></svg>
                                <svg x-show="item.kind === 'role'" class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="15" r="4"/><path d="M10.8 12.2L19 4M16 7l2 2M14 9l2 2"/></svg>
                                <svg x-show="item.kind === 'company'" class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18M5 21V5h8v16M13 9h6v12"/></svg>
                                <svg x-show="item.kind === 'stock'" class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8"/></svg>
                                <svg x-show="['purchasing', 'order'].includes(item.kind)" class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h9l4 4v14H6zM14 3v5h5M9 13h7M9 17h5"/></svg>
                                <svg x-show="item.kind === 'user'" class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0116 0"/></svg>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm leading-snug" :class="item.read ? 'font-medium' : 'font-semibold'" x-text="item.title"></span>
                                <span class="mt-0.5 line-clamp-2 block text-xs leading-relaxed text-muted" x-text="item.body"></span>
                                <span class="mt-1 block text-[11px] text-muted"><span x-text="item.time"></span><template x-if="item.company"><span x-text="' · ' + item.company"></span></template></span>
                            </span>
                            <span x-show="!item.read" class="mt-1.5 size-2 shrink-0 rounded-full bg-brand-600" aria-label="Unread"></span>
                        </a>
                    </li>
                </template>
            </ul>
        </div>

        <a href="{{ route('notifications.index') }}" class="border-t border-line px-4 py-3 text-center text-sm font-semibold text-brand-700 hover:bg-canvas">View all notifications</a>
    </div>
</div>
