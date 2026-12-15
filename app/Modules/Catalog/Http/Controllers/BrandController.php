<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Catalog\Models\Brand;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BrandController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('products.view'), 403);

        return view('products.brands', [
            'brands' => Brand::query()->forCurrentCompany()->withCount('products')->orderBy('name')->get(),
            'editing' => $request->filled('edit') ? Brand::query()->forCurrentCompany()->find($request->integer('edit')) : null,
            'canUpdate' => $request->user()->can('products.update'),
            'canDelete' => $request->user()->can('products.delete'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('products.update'), 403);
        $brand = new Brand($this->validated($request));
        $brand->company_id = $this->context->id();
        $brand->save();
        $this->logger->log(ActivityEvent::BrandChanged, "Added brand {$brand->name}.");

        return to_route('brands.index')->with('status', "Brand {$brand->name} added.");
    }

    public function update(Request $request, Brand $brand): RedirectResponse
    {
        abort_unless($request->user()->can('products.update'), 403);
        $brand->abortUnlessInCurrentCompany();
        $before = $brand->name;
        $brand->fill($this->validated($request, $brand))->save();
        $this->logger->log(ActivityEvent::BrandChanged, $before === $brand->name ? "Saved brand {$brand->name} with no changes." : "Renamed brand ‘{$before}’ → ‘{$brand->name}’.");

        return to_route('brands.index')->with('status', "Brand {$brand->name} saved.");
    }

    public function destroy(Request $request, Brand $brand): RedirectResponse
    {
        abort_unless($request->user()->can('products.delete'), 403);
        $brand->abortUnlessInCurrentCompany();

        if ($brand->products()->exists()) {
            throw ValidationException::withMessages(['brand' => "{$brand->name} is used by products. Change their brand first."]);
        }

        $brand->delete();
        $this->logger->log(ActivityEvent::BrandChanged, "Deleted brand {$brand->name}.");

        return to_route('brands.index')->with('status', "Brand {$brand->name} deleted.");
    }

    /**
     * @return array{name: string}
     */
    private function validated(Request $request, ?Brand $brand = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('brands')->where('company_id', $this->context->id())->ignore($brand)],
        ], ['name.required' => 'Please enter a brand name.', 'name.unique' => 'This brand already exists.']);

        return ['name' => trim($data['name'])];
    }
}
