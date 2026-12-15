<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Catalog\Models\ProductCategory;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Categories, two levels deep. Managed by anyone who may update products.
 */
class CategoryController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('products.view'), 403);

        return view('products.categories', [
            'categories' => ProductCategory::query()->forCurrentCompany()->whereNull('parent_id')
                ->with(['children' => fn ($q) => $q->withCount('products')])->withCount('products')->orderBy('name')->get(),
            'editing' => $request->filled('edit') ? ProductCategory::query()->forCurrentCompany()->find($request->integer('edit')) : null,
            'canUpdate' => $request->user()->can('products.update'),
            'canDelete' => $request->user()->can('products.delete'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('products.update'), 403);
        $category = new ProductCategory($this->validated($request));
        $category->company_id = $this->context->id();
        $category->save();
        $this->logger->log(ActivityEvent::CategoryChanged, 'Added category '.$category->load('parent')->fullName().'.');

        return to_route('categories.index')->with('status', "Category {$category->name} added.");
    }

    public function update(Request $request, ProductCategory $category): RedirectResponse
    {
        abort_unless($request->user()->can('products.update'), 403);
        $category->abortUnlessInCurrentCompany();
        $before = $category->load('parent')->fullName();
        $category->fill($this->validated($request, $category))->save();
        $after = $category->load('parent')->fullName();
        $this->logger->log(ActivityEvent::CategoryChanged, $before === $after ? "Saved category {$after} with no changes." : "Changed category ‘{$before}’ → ‘{$after}’.");

        return to_route('categories.index')->with('status', "Category {$category->name} saved.");
    }

    public function destroy(Request $request, ProductCategory $category): RedirectResponse
    {
        abort_unless($request->user()->can('products.delete'), 403);
        $category->abortUnlessInCurrentCompany();

        if ($category->products()->exists() || $category->children()->exists()) {
            throw ValidationException::withMessages(['category' => "{$category->name} still has products or subcategories. Move them first."]);
        }

        $name = $category->load('parent')->fullName();
        $category->delete();
        $this->logger->log(ActivityEvent::CategoryChanged, "Deleted category {$name}.");

        return to_route('categories.index')->with('status', "Category {$name} deleted.");
    }

    /**
     * @return array{name: string, parent_id: int|null}
     */
    private function validated(Request $request, ?ProductCategory $category = null): array
    {
        $companyId = $this->context->id();
        $parentId = $request->integer('parent_id') ?: null;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('product_categories')->where('company_id', $companyId)
                ->where(fn ($q) => $parentId ? $q->where('parent_id', $parentId) : $q->whereNull('parent_id'))->ignore($category)],
            // Only top-level categories can be parents (two levels at most).
            'parent_id' => ['nullable', 'integer', Rule::exists('product_categories', 'id')->where('company_id', $companyId)->whereNull('parent_id')],
        ], [
            'name.required' => 'Please enter a category name.',
            'name.unique' => 'There is already a category with this name here.',
            'parent_id.exists' => 'Choose a top-level category as the parent.',
        ]);

        if ($category && $parentId && ($parentId === $category->getKey() || $category->children()->exists())) {
            throw ValidationException::withMessages(['parent_id' => 'A category with subcategories stays at the top level.']);
        }

        return ['name' => trim($data['name']), 'parent_id' => $parentId];
    }
}
