<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Modules\Organization\Models\Company;
use App\Modules\Organization\Models\CompanyUser;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use App\Support\RoleCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CompanyController extends Controller
{
    public function __construct(private readonly CompanyContext $context) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->can('companies.view'), 403);

        return view('organization.companies.index', [
            'canUpdate' => $user->can('companies.update'),
            'access' => $this->accessMatrix($user),
        ]);
    }

    public function update(Request $request, ActivityLogger $logger, Notifier $notifier): RedirectResponse
    {
        abort_unless($request->user()->can('companies.update'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'legal_name' => ['nullable', 'string', 'max:190'],
        ], ['name.required' => 'Please enter the company name.']);

        $company = $this->context->current();
        $company->forceFill([
            'name' => $data['name'],
            'legal_name' => filled($data['legal_name'] ?? null) ? $data['legal_name'] : null,
        ]);

        $labels = ['name' => 'name', 'legal_name' => 'legal entity name'];
        $changes = collect($company->getDirty())->map(fn ($new, $field) => $labels[$field].' ‘'.($company->getOriginal($field) ?: '—').'’ → ‘'.($new ?: '—').'’')->values()->all();
        $company->save();

        $logger->log(ActivityEvent::CompanyUpdated, $changes === [] ? "Saved the {$company->name} profile with no changes." : 'Updated the company profile: '.implode('; ', $changes).'.');

        if ($changes !== []) {
            $notifier->administratorsOf($company->getKey(), 'Company profile updated', "{$request->user()->name} updated {$company->name}: ".implode('; ', $changes).'.', 'company', route('companies.index'));
        }

        return redirect()->route('companies.index')->with('status', 'Company profile saved.');
    }

    /**
     * Each user's role per company, limited to companies whose user list this user may view.
     *
     * @return array{companies: Collection<int, Company>, rows: list<array{user: User, roles: array<int, ?string>}>}
     */
    private function accessMatrix(User $viewer): array
    {
        $companies = $viewer->companies()->get()->filter(fn (Company $c) => $this->context->using($c, function () use ($viewer): bool {
            $viewer->unsetRelation('roles')->unsetRelation('permissions');

            return $viewer->can('users.view');
        }))->values();
        $viewer->unsetRelation('roles')->unsetRelation('permissions');

        if ($companies->isEmpty()) {
            return ['companies' => $companies, 'rows' => []];
        }

        $memberships = CompanyUser::query()->whereIn('company_id', $companies->pluck('id'))->where('active', true)->with('user:id,name,email')->get();
        $roles = DB::table(config('permission.table_names.model_has_roles').' as mr')
            ->join(config('permission.table_names.roles').' as r', 'r.id', '=', 'mr.role_id')
            ->whereIn('mr.company_id', $companies->pluck('id'))->where('mr.model_type', User::class)
            ->get(['mr.model_id', 'mr.company_id', 'r.name', 'r.label'])
            ->groupBy(fn ($row) => $row->model_id.':'.$row->company_id);

        $rows = $memberships->groupBy('user_id')->map(function ($ms) use ($roles, $companies): array {
            $cells = [];

            foreach ($companies as $c) {
                $row = $roles->get($ms->first()->user_id.':'.$c->getKey())?->first();
                $cells[$c->getKey()] = $ms->contains('company_id', $c->getKey())
                    ? ($row ? ($row->label ?: RoleCatalog::label($row->name)) : 'No role')
                    : null;
            }

            return ['user' => $ms->first()->user, 'roles' => $cells];
        })->sortBy(fn ($r) => mb_strtolower($r['user']->name))->values()->all();

        return ['companies' => $companies, 'rows' => $rows];
    }
}
