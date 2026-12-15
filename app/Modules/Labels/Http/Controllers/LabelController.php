<?php

namespace App\Modules\Labels\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Catalog\Models\ProductBarcode;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\Bin;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\StockBatch;
use App\Modules\Labels\Models\LabelReprint;
use App\Modules\Labels\Models\LabelTemplate;
use App\Modules\Labels\Support\LabelSheet;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class LabelController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger) {}

    /**
     * Print screen, optionally filled from a product (?variant=), a goods receipt (?receipt=), the reprint list
     * (?reprint=1) or a location's bins (?location=).
     */
    public function create(Request $request): View
    {
        abort_unless($request->user()->can('labels.view'), 403);
        $companyId = $this->context->id();
        LabelTemplate::ensureDefaults($companyId);

        $kind = 'item';
        $lines = collect();
        $reprints = collect();
        $receipt = null;

        if ($request->filled('receipt')) {
            $receipt = GoodsReceipt::query()->with(['lines.variant.product.units', 'lines.variant.barcodes', 'lines.batch', 'lines.orderLine'])
                ->where('company_id', $companyId)->findOrFail($request->integer('receipt'));
            $lines = $receipt->lines->map(fn ($line) => $this->lineJson($line->variant, $line->orderLine->unit_id, $line->batch_id, max(1, (int) ceil((float) $line->quantity))));
        } elseif ($request->boolean('reprint')) {
            $kind = 'shelf';
            $reprints = LabelReprint::query()->where('company_id', $companyId)->whereNull('printed_at')
                ->with(['variant.product.units', 'variant.barcodes'])->get();
            $lines = $reprints->map(fn (LabelReprint $r) => $this->lineJson($r->variant, null, null, 1) + ['reprint_id' => $r->id]);
        } elseif ($request->filled('variant')) {
            $variants = ProductVariant::query()->where('company_id', $companyId)->whereIn('id', array_map('intval', (array) $request->input('variant')))
                ->with(['product.units', 'barcodes'])->get();
            $lines = $variants->map(fn ($v) => $this->lineJson($v, null, null, 1));
            $kind = 'shelf';
        } elseif ($request->filled('location')) {
            $kind = 'bin';
        }

        $templates = LabelTemplate::query()->forCurrentCompany()->active()->orderBy('kind')->orderBy('name')->get();
        $default = $templates->firstWhere('kind', $request->input('kind', $kind)) ?? $templates->first();

        return view('labels.print', [
            'templates' => $templates,
            'templateId' => $default?->id,
            'lines' => $lines->values(),
            'receipt' => $receipt,
            'locations' => Location::query()->forCompany($companyId)->with(['bins' => fn ($q) => $q->where('active', true)])->orderBy('name')->get()
                ->map(fn (Location $l) => ['id' => $l->id, 'name' => $l->name, 'bins' => $l->bins->map(fn (Bin $b) => ['id' => $b->id, 'code' => $b->code])->values()]),
            'locationId' => $request->integer('location') ?: null,
            'canManage' => $request->user()->can('labels.update'),
        ]);
    }

    public function items(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('labels.view'), 403);
        $data = $request->validate(['q' => ['required', 'string', 'max:100']]);
        $companyId = $this->context->id();
        $term = trim($data['q']);

        $barcode = ProductBarcode::query()->where('company_id', $companyId)->where('code', $term)->first();
        $variants = ProductVariant::query()->where('company_id', $companyId)
            ->whereHas('product', fn ($q) => $q->where('active', true))
            ->when($barcode, fn ($q) => $q->whereKey($barcode->variant_id), fn ($q) => $q->where(fn ($q) => $q
                ->where('sku', 'like', addcslashes($term, '%_\\').'%')
                ->orWhereHas('product', fn ($p) => $p->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))))
            ->with(['product.units', 'barcodes'])->limit(12)->get();

        $skuMatch = $barcode ? null : $variants->first(fn ($v) => strcasecmp($v->sku, $term) === 0);
        if ($skuMatch) {
            $variants = collect([$skuMatch]);
        }

        return response()->json([
            'exact' => $barcode !== null || $skuMatch !== null,
            'items' => $variants->map(fn ($v) => $this->lineJson($v, $barcode?->variant_id === $v->id ? $barcode->unit_id : null, null, 1))->values(),
        ]);
    }

    public function print(Request $request): Response
    {
        abort_unless($request->user()->can('labels.view'), 403);
        $companyId = $this->context->id();

        $data = $request->validate([
            'template_id' => ['required', 'integer', Rule::exists('label_templates', 'id')->where('company_id', $companyId)->where('active', true)],
            'start' => ['nullable', 'integer', 'min:1', 'max:255'],
            'outline' => ['nullable', 'boolean'],
            'lines' => ['nullable', 'array', 'max:500'],
            'lines.*.variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id')->where('company_id', $companyId)],
            'lines.*.unit_id' => ['nullable', 'integer'],
            'lines.*.batch_id' => ['nullable', 'integer', Rule::exists('stock_batches', 'id')->where('company_id', $companyId)],
            'lines.*.copies' => ['required', 'integer', 'min:0', 'max:'.LabelSheet::MAX_LABELS],
            'lines.*.reprint_id' => ['nullable', 'integer'],
            'bins' => ['nullable', 'array', 'max:'.LabelSheet::MAX_LABELS],
            'bins.*' => ['integer'],
        ], ['lines.*.copies.max' => 'At most :max labels at a time.']);

        $template = LabelTemplate::query()->findOrFail($data['template_id']);
        $sheet = new LabelSheet($template, $this->context->current());
        $printedReprints = [];

        if ($template->kind === 'bin') {
            $locations = Location::query()->forCompany($companyId)->pluck('id');
            $bins = Bin::query()->whereIn('id', $data['bins'] ?? [])->whereIn('location_id', $locations)->with('location')->orderBy('code')->get();
            $bins->each(fn (Bin $bin) => $sheet->addBin($bin));
        } else {
            $lines = collect($data['lines'] ?? [])->filter(fn ($l) => $l['copies'] > 0);
            $variants = ProductVariant::query()->whereIn('id', $lines->pluck('variant_id'))->with(['product.units', 'product.taxCode', 'barcodes'])->get()->keyBy('id');
            $batches = StockBatch::query()->whereIn('id', $lines->pluck('batch_id')->filter())->get()->keyBy('id');

            foreach ($lines as $line) {
                $variant = $variants[$line['variant_id']];
                $unit = $variant->product->units->firstWhere('id', $line['unit_id'] ?? null);
                $batch = isset($line['batch_id']) ? $batches->get($line['batch_id']) : null;
                $sheet->addItem($variant, $unit, $batch?->variant_id === $variant->id ? $batch : null, (int) $line['copies']);
                $printedReprints[] = $line['reprint_id'] ?? null;
            }
        }

        if ($sheet->count() === 0) {
            throw ValidationException::withMessages(['lines' => $template->kind === 'bin' ? 'Choose at least one bin.' : 'Add at least one item with 1 or more labels.']);
        }

        LabelReprint::query()->where('company_id', $companyId)->whereNull('printed_at')->whereIn('id', array_filter($printedReprints))->update(['printed_at' => now()]);
        $this->logger->log(ActivityEvent::LabelsPrinted, "Printed {$sheet->count()} ".Str::plural('label', $sheet->count())." on {$template->name}.");

        return $sheet->pdf((int) ($data['start'] ?? 1), (bool) ($data['outline'] ?? false))
            ->stream('labels-'.now()->format('Ymd-His').'.pdf');
    }

    /**
     * @return array<string, mixed>
     */
    private function lineJson(ProductVariant $variant, ?int $unitId, ?int $batchId, int $copies): array
    {
        $units = $variant->product->units;

        return [
            'variant_id' => $variant->id,
            'sku' => $variant->sku,
            'name' => $variant->product->name.($variant->options ? ' · '.implode(' / ', $variant->options) : ''),
            'units' => $units->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'factor' => (int) $u->factor])->values(),
            'unit_id' => $unitId ?? $units->firstWhere('factor', 1)?->id,
            'tracked' => (bool) $variant->product->track_expiry,
            'batches' => $this->batches($variant),
            'batch_id' => $batchId,
            'copies' => $copies,
            'reprint_id' => null,
        ];
    }

    /**
     * @return Collection<int, array{id: int, label: string}>
     */
    private function batches(ProductVariant $variant): Collection
    {
        if (! $variant->product->track_expiry) {
            return collect();
        }

        return StockBatch::query()->where('variant_id', $variant->id)->orderByDesc('expiry_date')->limit(20)->get()
            ->map(fn (StockBatch $b) => ['id' => $b->id, 'label' => $b->label()])->values();
    }
}
