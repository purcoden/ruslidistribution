<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Organization\Models\Company;
use App\Modules\Organization\Models\CompanyUser;
use App\Support\CompanyContext;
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

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('companies.update'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'legal_name' => ['nullable', 'string', 'max:190'],
        ], ['name.required' => 'Nama perusahaan wajib diisi.']);

        $this->context->current()->forceFill([
            'name' => $data['name'],
            'legal_name' => filled($data['legal_name'] ?? null) ? $data['legal_name'] : null,
        ])->save();

        return redirect()->route('companies.index')->with('status', 'Profil perusahaan disimpan.');
    }

    /**
     * Role tiap pengguna per perusahaan, hanya untuk perusahaan yang pengguna ini boleh melihat daftar penggunanya.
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
                    ? ($row ? ($row->label ?: RoleCatalog::label($row->name)) : 'Tanpa role')
                    : null;
            }

            return ['user' => $ms->first()->user, 'roles' => $cells];
        })->sortBy(fn ($r) => mb_strtolower($r['user']->name))->values()->all();

        return ['companies' => $companies, 'rows' => $rows];
    }
}
