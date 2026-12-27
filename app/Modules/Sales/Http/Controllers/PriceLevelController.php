<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Sales\Models\PriceLevel;
use App\Modules\Sales\Models\PriceLevelPrice;
use App\Modules\Sales\Support\PriceLines;
use App\Modules\Sales\Support\PriceRule;
use App\Modules\Sales\Support\Tiers;
use App\Support\ChangeSummary;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PriceLevelController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('pricing.view'), 403);
        $companyId = $this->context->id();
        $company = $this->context->current();
        $canUpdate = $request->user()->can('pricing.update');

        return view('pricing.levels.index', [
            'company' => $company,
            'tiers' => Tiers::enabled($company),
            'waiting' => $canUpdate && Tiers::enabled($company) ? Tiers::waiting($company) : collect(),
            'levels' => PriceLevel::query()->where('company_id', $companyId)->withCount('prices')->orderBy('sort')->orderBy('id')->get(),
            'customers' => CustomerProfile::query()->where('company_id', $companyId)->whereNotNull('price_level_id')
                ->selectRaw('price_level_id, count(*) as total')->groupBy('price_level_id')->pluck('total', 'price_level_id'),
            'canUpdate' => $canUpdate,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $companyId = $this->context->id();
        $count = PriceLevel::query()->where('company_id', $companyId)->count();
        abort_if($count >= PriceLevel::MAX, 422, 'You can have up to '.PriceLevel::MAX.' price levels.');

        $name = $this->uniqueName($companyId, 'Level '.($count + 1));
        $level = PriceLevel::query()->forceCreate(['company_id' => $companyId, 'name' => $name, 'discount_percent' => 0, 'sort' => $count, 'active' => true]);
        $this->logger->log(ActivityEvent::PriceLevelSaved, "Added price level {$level->name}.");

        return to_route('settings.price-levels.edit', $level)->with('status', "{$level->name} added. Give it a name and its prices.");
    }

    public function edit(Request $request, PriceLevel $priceLevel): View
    {
        abort_unless($request->user()->can('pricing.view'), 403);
        $priceLevel->abortUnlessInCurrentCompany();

        $prices = $priceLevel->prices()->with('variant.product.units')->get()
            ->sortBy(fn ($p) => [$p->variant->product->name, $p->variant->sku]);

        return view('pricing.levels.edit', [
            'level' => $priceLevel,
            'lines' => PriceLines::forEditor($prices),
            'customers' => CustomerProfile::query()->where('price_level_id', $priceLevel->id)->count(),
            'canUpdate' => $request->user()->can('pricing.update'),
        ]);
    }

    public function update(Request $request, PriceLevel $priceLevel): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $priceLevel->abortUnlessInCurrentCompany();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', Rule::unique('price_levels')->where('company_id', $priceLevel->company_id)->ignore($priceLevel)],
            'discount_percent' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
            'active' => ['required', 'boolean'],
        ], [
            'name.unique' => 'Another level already has this name.',
            'discount_percent.between' => 'The discount must be between 0 and 100%.',
        ]);
        $lines = PriceLines::validated($request, $priceLevel->company_id, false);

        $priceLevel->fill(['name' => $data['name'], 'discount_percent' => $data['discount_percent'] ?? 0, 'active' => (bool) $data['active']]);
        $changes = ChangeSummary::of($priceLevel, ['name' => 'name', 'discount_percent' => 'general discount', 'active' => 'active'], [
            'discount_percent' => PriceRule::percent(...),
            'active' => ChangeSummary::yesNo(...),
        ]);
        $before = $priceLevel->prices()->count();

        DB::transaction(function () use ($priceLevel, $lines) {
            $priceLevel->save();
            $priceLevel->prices()->delete();
            foreach ($lines as $line) {
                $priceLevel->prices()->save(new PriceLevelPrice($line));
            }
        });

        if (count($lines) !== $before) {
            $changes[] = 'item prices '.$before.' → '.count($lines);
        }
        $summary = $changes ? ': '.implode('; ', $changes) : ' (item prices checked)';
        $this->logger->log(ActivityEvent::PriceLevelSaved, "Saved price level {$priceLevel->name}{$summary}.");

        return to_route('settings.price-levels.edit', $priceLevel)->with('status', "{$priceLevel->name} saved.");
    }

    /** Where new customers start, and what takes them up a level. */
    public function updateTiers(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $company = $this->context->current();
        abort_unless(Tiers::enabled($company), 404);

        $orders = $request->input('level_up_by') === 'orders';
        $data = $request->validate([
            'starting_level_id' => ['nullable', 'integer', Rule::exists('price_levels', 'id')->where('company_id', $company->id)->where('active', true)],
            'level_up_by' => ['required', Rule::in(array_keys(Tiers::BY))],
            'reach_at' => ['nullable', 'array'],
            'reach_at.*' => ['nullable', 'numeric', $orders ? 'integer' : 'decimal:0,2', 'gt:0', 'max:99999999'],
        ], ['reach_at.*.integer' => 'Enter a whole number of orders.', 'reach_at.*.gt' => 'Enter more than 0, or leave it empty.'],
            ['starting_level_id' => 'starting level', 'reach_at.*' => 'amount']);

        $levels = Tiers::levels($company);
        $highest = null;
        foreach ($levels->where('active', true) as $level) {
            $level->reach_at = $data['reach_at'][$level->id] ?? null;
            if ($level->reach_at === null) {
                continue;
            }
            if ($highest && (float) $level->reach_at <= (float) $highest->reach_at) {
                throw ValidationException::withMessages(["reach_at.{$level->id}" => "{$level->name} must need more than {$highest->name}."]);
            }
            $highest = $level;
        }

        $company->forceFill(['starting_level_id' => $data['starting_level_id'] ?? null, 'level_up_by' => $data['level_up_by']]);
        $changes = ChangeSummary::of($company, ['starting_level_id' => 'new customers start on', 'level_up_by' => 'moving up counts'], [
            'starting_level_id' => fn ($v) => $levels->firstWhere('id', (int) $v)?->name ?? 'base prices',
            'level_up_by' => fn ($v) => Tiers::BY[$v] ?? (string) $v,
        ]);
        foreach ($levels as $level) {
            array_push($changes, ...ChangeSummary::of($level, ['reach_at' => "{$level->name} reached at"], ['reach_at' => fn ($v) => $v === null ? 'by hand' : (string) (float) $v]));
        }
        DB::transaction(function () use ($company, $levels) {
            $company->save();
            $levels->each->save();
        });
        if ($changes) {
            $this->logger->log(ActivityEvent::PriceLevelSaved, 'Changed the customer tiers: '.implode('; ', $changes).'.');
        }

        return to_route('settings.price-levels.index')->with('status', 'Customer tiers saved.');
    }

    /** Moves up everyone who already reached a higher level, instead of waiting for their next payment. */
    public function moveUp(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $company = $this->context->current();
        abort_unless(Tiers::enabled($company), 404);

        $waiting = Tiers::waiting($company);
        DB::transaction(fn () => $waiting->each(fn (array $row) => Tiers::move($company, $row['profile'], $row['level'])));

        return to_route('settings.price-levels.index')->with('status', $waiting->count().' '.Str::plural('customer', $waiting->count()).' moved up.');
    }

    private function uniqueName(int $companyId, string $name): string
    {
        $candidate = $name;
        for ($i = 2; PriceLevel::query()->where('company_id', $companyId)->where('name', $candidate)->exists(); $i++) {
            $candidate = "{$name} ({$i})";
        }

        return $candidate;
    }
}
