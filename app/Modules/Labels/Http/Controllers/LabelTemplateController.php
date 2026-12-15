<?php

namespace App\Modules\Labels\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Labels\Models\LabelTemplate;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LabelTemplateController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('labels.update'), 403);
        LabelTemplate::ensureDefaults($this->context->id());

        return view('labels.templates.index', [
            'templates' => LabelTemplate::query()->forCurrentCompany()->orderBy('kind')->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('labels.update'), 403);
        $template = new LabelTemplate(['kind' => 'item', 'active' => true]);
        $template->applySheet('a4-65');

        return view('labels.templates.form', ['template' => $template, 'editing' => false]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('labels.update'), 403);
        $template = new LabelTemplate($this->validated($request));
        $template->company_id = $this->context->id();
        $this->ensureFits($template);
        $template->save();
        $this->logger->log(ActivityEvent::LabelTemplateSaved, "Added label template {$template->name} ({$template->sizeLabel()}).");

        return to_route('labels.templates.index')->with('status', "{$template->name} added.");
    }

    public function edit(Request $request, LabelTemplate $template): View
    {
        abort_unless($request->user()->can('labels.update'), 403);
        $template->abortUnlessInCurrentCompany();

        return view('labels.templates.form', ['template' => $template, 'editing' => true]);
    }

    public function update(Request $request, LabelTemplate $template): RedirectResponse
    {
        abort_unless($request->user()->can('labels.update'), 403);
        $template->abortUnlessInCurrentCompany();
        $template->fill($this->validated($request));
        $this->ensureFits($template);
        $template->save();
        $this->logger->log(ActivityEvent::LabelTemplateSaved, "Updated label template {$template->name} ({$template->sizeLabel()}).");

        return to_route('labels.templates.index')->with('status', "{$template->name} saved.");
    }

    public function destroy(Request $request, LabelTemplate $template): RedirectResponse
    {
        abort_unless($request->user()->can('labels.update'), 403);
        $template->abortUnlessInCurrentCompany();
        $template->delete();
        $this->logger->log(ActivityEvent::LabelTemplateDeleted, "Deleted label template {$template->name}.");

        return to_route('labels.templates.index')->with('status', "{$template->name} deleted.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $roll = $request->input('paper') === 'roll';
        $size = ['required', 'numeric', 'min:10', 'max:'.($roll ? 300 : 297)];
        $offset = ['required', 'numeric', 'min:0', 'max:100'];

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'kind' => ['required', Rule::in(array_keys(LabelTemplate::KINDS))],
            'paper' => ['required', Rule::in(array_keys(LabelTemplate::PAPERS))],
            'columns' => $roll ? ['nullable'] : ['required', 'integer', 'min:1', 'max:12'],
            'rows' => $roll ? ['nullable'] : ['required', 'integer', 'min:1', 'max:30'],
            'label_width' => $size,
            'label_height' => $size,
            'margin_top' => $roll ? ['nullable'] : $offset,
            'margin_left' => $roll ? ['nullable'] : $offset,
            'gap_x' => $roll ? ['nullable'] : ['required', 'numeric', 'min:0', 'max:20'],
            'gap_y' => $roll ? ['nullable'] : ['required', 'numeric', 'min:0', 'max:20'],
            'show_price' => ['boolean'],
            'show_unit_price' => ['boolean'],
            'show_batch' => ['boolean'],
            'active' => ['boolean'],
        ], ['label_width.min' => 'A label is at least 10 mm wide.', 'label_height.min' => 'A label is at least 10 mm high.']);

        $flags = ['show_price' => false, 'show_unit_price' => false, 'show_batch' => false, 'active' => false];
        foreach ($flags as $key => $default) {
            $flags[$key] = (bool) ($data[$key] ?? $default);
        }

        if ($roll) {
            return ['name' => $data['name'], 'kind' => $data['kind'], 'paper' => 'roll', 'page_width' => $data['label_width'], 'page_height' => $data['label_height'],
                'columns' => 1, 'rows' => 1, 'label_width' => $data['label_width'], 'label_height' => $data['label_height'],
                'margin_top' => 0, 'margin_left' => 0, 'gap_x' => 0, 'gap_y' => 0] + $flags;
        }

        return ['page_width' => 210, 'page_height' => 297] + array_intersect_key($data, array_flip([
            'name', 'kind', 'paper', 'columns', 'rows', 'label_width', 'label_height', 'margin_top', 'margin_left', 'gap_x', 'gap_y',
        ])) + $flags;
    }

    private function ensureFits(LabelTemplate $template): void
    {
        if (! $template->fitsPage()) {
            throw ValidationException::withMessages(['label_width' => 'These labels don’t fit on an A4 page (210 × 297 mm). Check the sizes, margins and gaps.']);
        }
    }
}
