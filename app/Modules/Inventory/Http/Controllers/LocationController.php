<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Inventory\Models\Bin;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Organization\Models\Company;
use App\Support\Enums\ActivityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Locations are shared by the group. Settings → Locations; changing them needs "Companies & settings: update".
 */
class LocationController extends Controller
{
    public function __construct(private readonly ActivityLogger $logger) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('companies.view'), 403);

        return view('settings.locations.index', [
            'locations' => Location::query()->with('companies:id,name')->withCount('bins')->orderByDesc('active')->orderBy('name')->get(),
            'canUpdate' => $request->user()->can('companies.update'),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('companies.update'), 403);

        return view('settings.locations.form', ['location' => null, 'companies' => Company::query()->where('active', true)->orderBy('id')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('companies.update'), 403);
        [$data, $companyIds] = $this->validated($request);

        $location = DB::transaction(function () use ($data, $companyIds) {
            $location = Location::query()->create($data);
            $location->companies()->sync($companyIds);

            return $location;
        });

        $this->logger->log(ActivityEvent::LocationChanged, "Added location {$location->name} ({$location->code}).");

        return to_route('settings.locations.edit', $location)->with('status', "{$location->name} added.");
    }

    public function edit(Request $request, Location $location): View
    {
        abort_unless($request->user()->can('companies.view'), 403);

        return view('settings.locations.form', [
            'location' => $location->load(['companies', 'bins']),
            'companies' => Company::query()->where('active', true)->orderBy('id')->get(),
            'canUpdate' => $request->user()->can('companies.update'),
        ]);
    }

    public function update(Request $request, Location $location): RedirectResponse
    {
        abort_unless($request->user()->can('companies.update'), 403);
        [$data, $companyIds] = $this->validated($request, $location);

        $removed = $location->companies()->pluck('companies.id')->diff($companyIds);
        if ($removed->isNotEmpty() && StockLevel::query()->where('location_id', $location->id)->whereIn('company_id', $removed)->where('quantity', '!=', 0)->exists()) {
            throw ValidationException::withMessages(['companies' => 'A company still has stock here. Transfer it out first.']);
        }

        if (! ($data['active'] ?? true) && StockLevel::query()->where('location_id', $location->id)->where('quantity', '!=', 0)->exists()) {
            throw ValidationException::withMessages(['active' => 'This location still holds stock. Transfer it out before closing it.']);
        }

        DB::transaction(function () use ($location, $data, $companyIds) {
            $location->update($data);
            $location->companies()->sync($companyIds);
        });

        $this->logger->log(ActivityEvent::LocationChanged, "Updated location {$location->name} ({$location->code}).");

        return to_route('settings.locations.edit', $location)->with('status', "{$location->name} saved.");
    }

    /**
     * Adds bins from a list (one per line or separated by commas), skipping ones that exist.
     */
    public function storeBins(Request $request, Location $location): RedirectResponse
    {
        abort_unless($request->user()->can('companies.update'), 403);
        $data = $request->validate(['codes' => ['required', 'string', 'max:5000']], ['codes.required' => 'Enter at least one bin code.']);

        $codes = collect(preg_split('/[\s,;]+/', strtoupper($data['codes'])))->map(fn ($c) => trim($c))->filter()->unique()->values();
        $invalid = $codes->reject(fn ($c) => preg_match('/^[A-Z0-9][A-Z0-9.\/-]{0,29}$/', $c));

        if ($invalid->isNotEmpty() || $codes->count() > 500) {
            throw ValidationException::withMessages(['codes' => $invalid->isNotEmpty()
                ? 'Use letters, numbers, dots, dashes or slashes (max 30): '.$invalid->take(5)->join(', ')
                : 'Add at most 500 bins at a time.']);
        }

        $existing = $location->bins()->pluck('code');
        $new = $codes->diff($existing);
        $location->bins()->createMany($new->map(fn ($code) => ['code' => $code])->all());

        $this->logger->log(ActivityEvent::LocationChanged, "Added {$new->count()} ".str('bin')->plural($new->count())." to {$location->name}.");

        return to_route('settings.locations.edit', $location)->with('status', $new->isEmpty() ? 'Those bins already exist.' : "{$new->count()} ".str('bin')->plural($new->count()).' added.');
    }

    public function destroyBin(Request $request, Location $location, Bin $bin): RedirectResponse
    {
        abort_unless($request->user()->can('companies.update'), 403);
        abort_unless($bin->location_id === $location->id, 404);

        $bin->delete();
        $this->logger->log(ActivityEvent::LocationChanged, "Removed bin {$bin->code} from {$location->name}.");

        return to_route('settings.locations.edit', $location)->with('status', "Bin {$bin->code} removed.");
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<int>}
     */
    private function validated(Request $request, ?Location $location = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', Rule::unique('locations')->ignore($location)],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys(Location::TYPES))],
            'address' => ['nullable', 'string', 'max:190'],
            'active' => ['boolean'],
            'companies' => ['required', 'array', 'min:1'],
            'companies.*' => ['integer', Rule::exists('companies', 'id')],
        ], [
            'code.regex' => 'Use capital letters, numbers and dashes in the code.',
            'companies.required' => 'Choose at least one company that keeps stock here.',
        ]);

        $companyIds = array_map('intval', $data['companies']);
        unset($data['companies']);

        return [$data, $companyIds];
    }
}
