<?php

namespace App\Modules\Store\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Sales\Models\PromoCode;
use App\Modules\Sales\Models\Promotion;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Everything that lowers a price for a while: promotions that apply by themselves, promo codes and products on sale.
 */
class PromotionController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('pricing.view'), 403);
        $companyId = $this->context->id();

        return view('settings.promotions', [
            'company' => $this->context->current(),
            'promotions' => Promotion::query()->where('company_id', $companyId)->with(['products:id,name', 'categories:id,name'])->orderByDesc('active')->orderByDesc('id')->get(),
            'promos' => PromoCode::query()->where('company_id', $companyId)->orderByDesc('active')->orderByDesc('id')->get(),
            'sales' => Product::query()->where('company_id', $companyId)->whereNotNull('sale_percent')->orderBy('sale_ends_on')->orderBy('name')->get(),
            'saleProducts' => Product::query()->where('company_id', $companyId)->where('active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'canUpdate' => $request->user()->can('pricing.update'),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('pricing.update'), 403);

        return $this->form(new Promotion(['kind' => 'buy_get', 'buy_quantity' => 1, 'get_quantity' => 1, 'percent' => 100, 'same_product' => true, 'scope' => 'products', 'active' => true]));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);

        return $this->save($request, new Promotion);
    }

    public function edit(Request $request, Promotion $promotion): View
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        abort_unless($promotion->company_id === $this->context->id(), 404);

        return $this->form($promotion);
    }

    public function update(Request $request, Promotion $promotion): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        abort_unless($promotion->company_id === $this->context->id(), 404);

        return $this->save($request, $promotion);
    }

    public function destroy(Request $request, Promotion $promotion): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        abort_unless($promotion->company_id === $this->context->id(), 404);
        $promotion->delete();
        $this->logger->log(ActivityEvent::PromotionSaved, "Deleted the promotion {$promotion->name} ({$promotion->label()}).");

        return to_route('settings.promotions')->with('status', "{$promotion->name} deleted.");
    }

    private function form(Promotion $promotion): View
    {
        return view('settings.promotion', [
            'promotion' => $promotion,
            'company' => $this->context->current(),
            'products' => Product::query()->where('company_id', $this->context->id())->where('type', 'stock')
                ->where(fn ($q) => $q->where('active', true)->orWhereIn('id', $promotion->exists ? $promotion->products()->pluck('products.id') : []))->orderBy('name')->pluck('name', 'id'),
            'categories' => collect(ProductCategory::options()),
        ]);
    }

    private function save(Request $request, Promotion $promotion): RedirectResponse
    {
        $companyId = $this->context->id();
        $kind = $request->input('kind');
        $scope = $request->input('scope');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(array_keys(Promotion::KINDS))],
            'buy_quantity' => ['exclude_if:kind,percent', 'required', 'integer', $kind === 'bundle' ? 'min:2' : 'min:1', 'max:1000'],
            'get_quantity' => ['exclude_unless:kind,buy_get', 'required', 'integer', 'min:1', 'max:1000'],
            'percent' => ['exclude_if:kind,bundle', 'required', 'numeric', 'decimal:0,2', 'gt:0', $kind === 'percent' ? 'max:90' : 'max:100'],
            'bundle_price' => ['exclude_unless:kind,bundle', 'required', 'numeric', 'decimal:0,2', 'gt:0', 'max:1000000'],
            'same_product' => ['exclude_if:kind,percent', 'required', 'boolean'],
            'unit' => ['nullable', Rule::in(array_keys(Promotion::UNITS)), Rule::requiredIf($kind === 'bundle' && $this->context->current()->isWholesale())],
            'scope' => ['required', Rule::in(array_keys(Promotion::SCOPES))],
            'products' => ['exclude_unless:scope,products', 'required', 'array', 'max:500'],
            'products.*' => ['integer', Rule::exists('products', 'id')->where('company_id', $companyId)],
            'categories' => ['exclude_unless:scope,categories', 'required', 'array', 'max:200'],
            'categories.*' => ['integer', Rule::exists('product_categories', 'id')->where('company_id', $companyId)],
            'max_times' => ['exclude_if:kind,percent', 'nullable', 'integer', 'min:1', 'max:100000'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'active' => ['required', 'boolean'],
        ], [
            'products.required' => 'Choose at least one product.', 'categories.required' => 'Choose at least one category.',
            'unit.required' => 'Say whether the price is for cartons or for single packs.',
        ], ['buy_quantity' => 'quantity', 'get_quantity' => 'quantity', 'percent' => 'discount', 'bundle_price' => 'price', 'starts_on' => 'start', 'ends_on' => 'last day', 'max_times' => 'limit']);

        $isNew = ! $promotion->exists;
        DB::transaction(function () use ($promotion, $data, $scope, $companyId) {
            // Fields the chosen kind doesn't use are emptied.
            $promotion->fill(collect($data)->except(['products', 'categories'])->all() + ['buy_quantity' => null, 'get_quantity' => null, 'percent' => null, 'bundle_price' => null, 'max_times' => null, 'unit' => null, 'same_product' => true]);
            $promotion->company_id = $companyId;
            $promotion->save();
            $promotion->products()->sync($scope === 'products' ? $data['products'] : []);
            $promotion->categories()->sync($scope === 'categories' ? $data['categories'] : []);
        });
        $this->logger->log(ActivityEvent::PromotionSaved, ($isNew ? 'Added' : 'Changed')." the promotion {$promotion->name}: {$promotion->label()}, ".mb_strtolower(Promotion::SCOPES[$promotion->scope])
            .($promotion->ends_on ? ', until '.$promotion->ends_on->format('j M Y') : '').($promotion->active ? '' : ' (off)').'.');

        return to_route('settings.promotions')->with('status', "{$promotion->name} saved.");
    }
}
