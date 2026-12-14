<?php

namespace App\Modules\Campaigns\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CampaignTemplateController extends Controller
{
    public function store(Request $request, Campaign $campaign): RedirectResponse
    {
        Gate::authorize('manage', $campaign);

        $data = $request->validate(['name' => ['required', 'string', 'max:120']], ['name.required' => 'Beri nama template.']);

        if (blank($campaign->blocks)) {
            return back()->withErrors(['name' => 'Template dibuat dari campaign yang isinya berupa blok.']);
        }

        CampaignTemplate::query()->create([
            'created_by' => $request->user()->getKey(), 'name' => $data['name'], 'preheader' => $campaign->preheader, 'blocks' => $campaign->blocks,
        ]);

        return back()->with('status', 'Template “'.$data['name'].'” disimpan.');
    }

    public function destroy(Request $request, CampaignTemplate $template): RedirectResponse
    {
        abort_unless((int) $template->created_by === (int) $request->user()->getKey(), 403);

        $template->delete();

        return back()->with('status', 'Template dihapus.');
    }
}
