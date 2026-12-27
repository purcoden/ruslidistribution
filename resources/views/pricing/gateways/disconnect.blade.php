@if ($account && $canUpdate)
    <form method="POST" action="{{ route('settings.gateways.destroy', $provider) }}" class="border-t border-line px-5 py-3" data-confirm-title="Disconnect {{ $label }}?" data-confirm-message="Customers can’t choose it any more, and payments made with it can’t be refunded from here until you connect it again." data-confirm-ok="Disconnect" data-danger>
        @csrf @method('DELETE')
        <button class="flex min-h-11 items-center text-sm font-medium text-red-700 hover:underline">Disconnect {{ $label }}</button>
    </form>
@endif
