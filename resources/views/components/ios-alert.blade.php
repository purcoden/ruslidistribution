{{-- Global iOS-style alert, HUD and confirm. Driven by resources/js/ios-alert.js (window.showLoadingIos and friends). --}}
<div data-ios-alert x-data x-cloak x-show="$store.iosAlert.kind" class="ios-backdrop" :class="{ 'is-closing': $store.iosAlert.closing }">

    {{-- Confirm and alert: UIAlertController --}}
    <div x-show="$store.iosAlert.kind === 'confirm' || $store.iosAlert.kind === 'alert'" class="ios-alert" :class="{ 'is-closing': $store.iosAlert.closing }"
         role="alertdialog" aria-modal="true" aria-labelledby="ios-alert-title" aria-describedby="ios-alert-message">
        <div class="ios-alert__body">
            <template x-if="$store.iosAlert.icon === 'success'">
                <svg class="ios-alert__icon ios-alert__icon--success" viewBox="0 0 52 52" aria-hidden="true"><circle cx="26" cy="26" r="24"/><path d="M15 27l7.5 7.5L37.5 19"/></svg>
            </template>
            <template x-if="$store.iosAlert.icon === 'error'">
                <svg class="ios-alert__icon ios-alert__icon--error" viewBox="0 0 52 52" aria-hidden="true"><circle cx="26" cy="26" r="24"/><path d="M18 18l16 16M34 18L18 34"/></svg>
            </template>
            <template x-if="$store.iosAlert.icon === 'warning'">
                <svg class="ios-alert__icon ios-alert__icon--warning" viewBox="0 0 52 52" aria-hidden="true"><circle cx="26" cy="26" r="24"/><path d="M26 15v14M26 36.5v.5"/></svg>
            </template>
            <h2 id="ios-alert-title" class="ios-alert__title" x-text="$store.iosAlert.title"></h2>
            <p id="ios-alert-message" class="ios-alert__message" x-show="$store.iosAlert.message" x-text="$store.iosAlert.message"></p>
            <ul class="ios-alert__lines" x-show="$store.iosAlert.lines.length">
                <template x-for="line in $store.iosAlert.lines" :key="line"><li x-text="line"></li></template>
            </ul>
        </div>

        <div class="ios-alert__actions" :class="{ 'is-single': $store.iosAlert.kind === 'alert' }">
            <button type="button" data-ios-button class="ios-alert__button" x-show="$store.iosAlert.kind === 'confirm'"
                    @click="$store.iosAlert.answer(false)" x-text="$store.iosAlert.cancelText"></button>
            <button type="button" data-ios-button data-ios-primary class="ios-alert__button ios-alert__button--primary"
                    :class="{ 'is-destructive': $store.iosAlert.destructive }"
                    @click="$store.iosAlert.answer(true)" x-text="$store.iosAlert.confirmText"></button>
        </div>
    </div>

    {{-- Loading: activity indicator HUD --}}
    <div x-show="$store.iosAlert.kind === 'loading'" class="ios-hud" :class="{ 'is-closing': $store.iosAlert.closing }" role="status" aria-live="polite">
        <div class="ios-spinner" aria-hidden="true">
            @for ($i = 0; $i < 12; $i++)<span style="transform:rotate({{ $i * 30 }}deg);animation-delay:{{ round(-1 + $i / 12, 3) }}s"></span>@endfor
        </div>
        <p class="ios-hud__label" x-text="$store.iosAlert.title"></p>
    </div>
</div>
