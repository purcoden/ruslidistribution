<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\StockBatch;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Validates document lines posted as lines[i][variant_id|quantity|batch_id|batch_number|expiry_date]
 * and resolves them to SKUs and batches of one company. Quantities are in base units.
 */
final class StockLineInput
{
    /**
     * @param  array<int, mixed>  $input
     * @param  bool  $signed  quantities may be negative (adjustments); otherwise they must be positive
     * @return list<array{variant: ProductVariant, quantity: float, batch: ?StockBatch}>
     */
    public static function resolve(array $input, int $companyId, bool $signed = false, int $max = 300): array
    {
        $data = Validator::make(['lines' => $input], [
            'lines' => ['required', 'array', 'min:1', "max:{$max}"],
            'lines.*.variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id')->where('company_id', $companyId)],
            'lines.*.quantity' => ['required', 'numeric', 'decimal:0,3', $signed ? 'not_in:0' : 'gt:0', 'min:-999999', 'max:999999'],
            'lines.*.batch_id' => ['nullable', 'integer', Rule::exists('stock_batches', 'id')->where('company_id', $companyId)],
            'lines.*.batch_number' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9._\/-]+$/'],
            'lines.*.expiry_date' => ['nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'],
        ], [
            'lines.required' => 'Add at least one item.',
            'lines.*.quantity.gt' => 'Line :position: enter a quantity above 0.',
            'lines.*.quantity.not_in' => 'Line :position: the quantity can\'t be 0.',
            'lines.*.batch_number.regex' => 'Line :position: use letters, numbers, dots, dashes or slashes in the batch.',
        ])->validate();

        $variants = ProductVariant::query()->whereIn('id', array_column($data['lines'], 'variant_id'))->with('product:id,name,type,track_expiry')->get()->keyBy('id');
        $resolved = [];
        $errors = [];

        foreach (array_values($data['lines']) as $i => $line) {
            $variant = $variants[$line['variant_id']];
            $quantity = round((float) $line['quantity'], 3);
            $position = $i + 1;
            $batch = null;

            if ($variant->product->type !== 'stock') {
                $errors["lines.{$i}.variant_id"] = "Line {$position}: {$variant->sku} is a service and has no stock.";

                continue;
            }

            if ($variant->product->track_expiry) {
                if (! empty($line['batch_id'])) {
                    $batch = StockBatch::query()->whereKey($line['batch_id'])->where('variant_id', $variant->id)->first();
                    $batch ?? $errors["lines.{$i}.batch_id"] = "Line {$position}: that batch belongs to another item.";
                } elseif (! empty($line['batch_number']) || ! empty($line['expiry_date'])) {
                    if ($quantity > 0 && empty($line['expiry_date'])) {
                        $errors["lines.{$i}.expiry_date"] = "Line {$position}: enter the expiry date of {$variant->sku}.";

                        continue;
                    }
                    $batch = StockBatch::resolve($variant, $line['batch_number'] ?? null, $line['expiry_date'] ?? null);

                    if (! empty($line['expiry_date']) && $batch->expiry_date?->format('Y-m-d') !== $line['expiry_date']) {
                        $errors["lines.{$i}.expiry_date"] = "Line {$position}: batch {$batch->batch_number} already exists with another expiry date.";

                        continue;
                    }
                } elseif ($quantity > 0) {
                    $errors["lines.{$i}.expiry_date"] = "Line {$position}: {$variant->sku} tracks expiry. Enter the expiry date.";

                    continue;
                }
            }

            $resolved[] = ['variant' => $variant, 'quantity' => $quantity, 'batch' => $batch];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $resolved;
    }
}
