<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Sales\Models\PriceBreak;
use App\Support\Enums\ActivityEvent;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Quantity prices of one product ("5+ cartons $42"). Saving replaces the whole list.
 */
class PriceBreakController extends Controller
{
    public function __construct(private readonly ActivityLogger $logger) {}

    public function update(Request $request, Product $product): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $product->abortUnlessInCurrentCompany()->load(['units', 'variants']);

        $data = $request->validate([
            'breaks' => ['array', 'max:40'],
            'breaks.*.variant_id' => ['required', 'integer', Rule::in($product->variants->modelKeys())],
            'breaks.*.unit_id' => ['required', 'integer', Rule::in($product->units->modelKeys())],
            'breaks.*.min_quantity' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'breaks.*.price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:10000000'],
        ], [
        ], ['breaks.*.min_quantity' => 'from quantity', 'breaks.*.price' => 'price']);

        $rows = collect($data['breaks'] ?? []);
        $keys = $rows->map(fn ($r) => $r['variant_id'].':'.$r['unit_id'].':'.(float) $r['min_quantity']);
        if ($keys->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['breaks' => 'Each item and unit can have one price per quantity.']);
        }
        foreach ($rows as $i => $row) {
            $base = (float) $product->variants->find($row['variant_id'])->price * (int) $product->units->find($row['unit_id'])->factor;
            if ((float) $row['price'] >= $base) {
                throw ValidationException::withMessages(["breaks.{$i}.price" => 'Must be below the normal price of '.Money::format($base).'.']);
            }
        }

        DB::transaction(function () use ($product, $rows) {
            PriceBreak::query()->whereIn('variant_id', $product->variants->modelKeys())->delete();
            foreach ($rows as $row) {
                PriceBreak::query()->forceCreate($row + ['company_id' => $product->company_id]);
            }
        });

        $summary = $rows->isEmpty() ? 'none' : $rows->map(fn ($r) => StockLedger::qty((float) $r['min_quantity']).'+ '.$product->units->find($r['unit_id'])->name.' '.Money::format((float) $r['price']))->implode(', ');
        $this->logger->log(ActivityEvent::PriceBreaksSaved, "Set the quantity prices of {$product->name}: {$summary}.");

        return to_route('products.show', $product)->with('status', 'Quantity prices saved.');
    }
}
