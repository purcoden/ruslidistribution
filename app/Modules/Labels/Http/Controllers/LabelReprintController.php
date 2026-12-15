<?php

namespace App\Modules\Labels\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Labels\Models\LabelReprint;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LabelReprintController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('labels.view'), 403);

        return view('labels.reprints', [
            'reprints' => LabelReprint::query()->forCurrentCompany()->whereNull('printed_at')
                ->with(['variant.product', 'changer'])->latest('updated_at')->get(),
        ]);
    }

    public function destroy(Request $request, LabelReprint $reprint): RedirectResponse
    {
        abort_unless($request->user()->can('labels.view'), 403);
        $reprint->abortUnlessInCurrentCompany();
        $reprint->load('variant');
        $reprint->update(['printed_at' => now()]);
        $this->logger->log(ActivityEvent::LabelReprintsCleared, "Removed {$reprint->variant->sku} from labels to reprint.");

        return back()->with('status', "{$reprint->variant->sku} removed from the list.");
    }

    public function clear(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('labels.view'), 403);
        $count = LabelReprint::query()->forCurrentCompany()->whereNull('printed_at')->update(['printed_at' => now()]);
        $this->logger->log(ActivityEvent::LabelReprintsCleared, "Cleared {$count} ".Str::plural('item', $count).' from labels to reprint.');

        return back()->with('status', 'List cleared.');
    }
}
