<?php

namespace App\Modules\Purchasing\Support;

use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Settings\Models\TaxCode;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Validates purchase order lines from a form and resolves them to models of the given company.
 */
final class OrderLineInput
{
    /**
     * @param  array<int, mixed>  $input
     * @return list<array{variant: ProductVariant, unit: ProductUnit, quantity: float, price: float, discount: float, tax: TaxCode, supplier_sku: ?string}>
     */
    public static function resolve(array $input, int $companyId, int $max = 300): array
    {
        $data = Validator::make(['lines' => array_values($input)], [
            'lines' => ['required', 'array', 'min:1', "max:{$max}"],
            'lines.*.variant_id' => ['required', 'integer'],
            'lines.*.unit_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:9999999'],
            'lines.*.price' => ['required', 'numeric', 'decimal:0,4', 'min:0', 'max:99999999'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
            'lines.*.tax_code_id' => ['required', 'integer'],
            'lines.*.supplier_sku' => ['nullable', 'string', 'max:64'],
        ], [
            'lines.required' => 'Add at least one item.',
            'lines.*.quantity.gt' => 'Line :position: enter a quantity above 0.',
            'lines.*.price.required' => 'Line :position: enter a price.',
        ])->validate()['lines'];

        $variants = ProductVariant::query()->where('company_id', $companyId)->whereIn('id', array_column($data, 'variant_id'))
            ->with(['product:id,name,type,track_expiry', 'product.units'])->get()->keyBy('id');
        $taxCodes = TaxCode::query()->where('company_id', $companyId)->whereIn('id', array_column($data, 'tax_code_id'))->get()->keyBy('id');
        $lines = [];

        foreach ($data as $i => $row) {
            $n = $i + 1;
            $variant = $variants->get($row['variant_id']);
            $unit = $variant?->product->units->firstWhere('id', (int) $row['unit_id']);
            $tax = $taxCodes->get($row['tax_code_id']);

            if (! $variant) {
                throw ValidationException::withMessages(["lines.{$i}.variant_id" => "Line {$n}: item not found in this company."]);
            }
            if ($variant->product->type !== 'stock') {
                throw ValidationException::withMessages(["lines.{$i}.variant_id" => "Line {$n}: {$variant->sku} is a service and can't be ordered as stock."]);
            }
            if (! $unit) {
                throw ValidationException::withMessages(["lines.{$i}.unit_id" => "Line {$n}: choose one of {$variant->sku}'s units."]);
            }
            if (! $tax) {
                throw ValidationException::withMessages(["lines.{$i}.tax_code_id" => "Line {$n}: choose a tax code."]);
            }

            $lines[] = [
                'variant' => $variant, 'unit' => $unit, 'quantity' => (float) $row['quantity'], 'price' => (float) $row['price'],
                'discount' => (float) ($row['discount_percent'] ?? 0), 'tax' => $tax, 'supplier_sku' => filled($row['supplier_sku'] ?? null) ? trim($row['supplier_sku']) : null,
            ];
        }

        return $lines;
    }
}
