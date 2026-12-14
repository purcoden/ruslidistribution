@if (session('duplicates'))
    <div role="alert" class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm">
        <p class="font-semibold text-amber-900">Customer ini mirip dengan yang sudah ada.</p>
        <ul class="mt-2 flex flex-col gap-1 text-amber-900">
            @foreach (session('duplicates') as $match)
                <li>
                    <a href="{{ route('customers.show', $match['id']) }}" class="font-medium underline" target="_blank" rel="noopener">{{ $match['name'] }}</a>
                    <span class="text-amber-800">· {{ $match['reasons'] }}@if ($match['owner']) · milik {{ $match['owner'] }}@endif</span>
                </li>
            @endforeach
        </ul>
        <label class="mt-3 flex min-h-11 items-center gap-3 font-medium text-amber-900">
            <input type="checkbox" name="confirm_duplicate" value="1" class="size-5 rounded border-amber-400 text-brand-600">
            Tetap simpan sebagai customer baru
        </label>
    </div>
@endif
