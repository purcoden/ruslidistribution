<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Organization\Models\CompanyUser;
use App\Modules\Organization\Support\AccessLevel;
use App\Support\CompanyContext;
use App\Support\Enums\Role;
use App\Support\RoleCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CompanyController extends Controller
{
    public function __construct(private readonly CompanyContext $context) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->can('companies.view'), 403);

        return view('organization.companies.index', [
            // Cabang sudah otomatis disaring ke perusahaan aktif.
            'branches' => Branch::query()->orderBy('code')->get(),
            'canCreate' => $user->can('companies.create'),
            'canUpdate' => $user->can('companies.update'),
            'access' => $this->accessMatrix($user),
            'scopes' => $this->scopes(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('companies.update'), 403);
        $company = $this->context->current();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'legal_name' => ['nullable', 'string', 'max:190'],
            'quote_prefix' => ['required', 'regex:/^[A-Z0-9][A-Z0-9\/.-]{1,15}$/', Rule::unique('companies', 'quote_prefix')->ignore($company->getKey())],
            'min_margin_pct' => ['required', 'numeric', 'min:0', 'max:100'],
        ], [
            'name.required' => 'Nama perusahaan wajib diisi.',
            'quote_prefix.regex' => 'Awalan nomor quotation hanya huruf besar, angka, serta / . - (2–16 karakter).',
            'quote_prefix.unique' => 'Awalan ini sudah dipakai perusahaan lain.',
            'min_margin_pct.required' => 'Isi batas margin minimum.',
            'min_margin_pct.numeric' => 'Batas margin harus berupa angka.',
            'min_margin_pct.max' => 'Batas margin maksimal 100%.',
        ]);

        $company->forceFill([
            'name' => $data['name'], 'legal_name' => filled($data['legal_name'] ?? null) ? $data['legal_name'] : null,
            'quote_prefix' => $data['quote_prefix'], 'min_margin_pct' => $data['min_margin_pct'],
        ])->save();

        return redirect()->route('companies.index')->with('status', 'Profil perusahaan disimpan.');
    }

    public function storeBranch(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('companies.create'), 403);

        $data = $request->validate([
            'code' => ['required', 'regex:/^[A-Z0-9]{2,8}$/', Rule::unique('branches', 'code')->where('company_id', $this->context->id())],
            'name' => ['required', 'string', 'max:120'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
        ], [
            'code.required' => 'Isi kode cabang.',
            'code.regex' => 'Kode cabang 2–8 karakter huruf besar atau angka.',
            'code.unique' => 'Kode cabang ini sudah dipakai.',
            'name.required' => 'Isi nama cabang.',
            'lat.required_with' => 'Isi lintang dan bujur sekaligus.',
            'lng.required_with' => 'Isi lintang dan bujur sekaligus.',
        ]);

        (new Branch(['code' => $data['code'], 'name' => $data['name'], 'lat' => $data['lat'] ?? null, 'lng' => $data['lng'] ?? null, 'active' => true]))->save();

        return back()->with('status', 'Cabang '.$data['name'].' ditambahkan.');
    }

    public function updateBranch(Request $request, Branch $branch): RedirectResponse
    {
        abort_unless($request->user()->can('companies.update'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'active' => ['nullable', 'boolean'],
        ], ['name.required' => 'Isi nama cabang.']);

        $active = $request->boolean('active');

        if (! $active && $branch->active && CompanyUser::query()->where('company_id', $this->context->id())->where('branch_id', $branch->getKey())->where('active', true)->exists()) {
            return back()->withErrors(['active' => 'Cabang masih punya pengguna aktif. Pindahkan penggunanya dulu.']);
        }

        $branch->forceFill(['name' => $data['name'], 'active' => $active])->save();

        return back()->with('status', 'Cabang diperbarui.');
    }

    /**
     * Role tiap pengguna per perusahaan, hanya untuk perusahaan yang pengguna ini boleh melihat daftar penggunanya.
     *
     * @return array{companies: Collection<int, Company>, rows: list<array{user: User, roles: array<int, ?string>}>}
     */
    private function accessMatrix(User $viewer): array
    {
        $companies = $viewer->companies()->get()->filter(function (Company $c) use ($viewer): bool {
            return $this->context->using($c, function () use ($viewer): bool {
                $viewer->unsetRelation('roles')->unsetRelation('permissions');

                return $viewer->can('users.view');
            });
        })->values();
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
                $isMember = $ms->contains('company_id', $c->getKey());
                $cells[$c->getKey()] = $isMember ? ($row ? (Role::tryFrom($row->name)?->label() ?? ($row->label ?: $row->name)) : 'Tanpa role') : null;
            }

            return ['user' => $ms->first()->user, 'roles' => $cells];
        })->sortBy(fn ($r) => mb_strtolower($r['user']->name))->values()->all();

        return ['companies' => $companies, 'rows' => $rows];
    }

    /**
     * Siapa melihat apa: cakupan data tiap role di perusahaan aktif.
     *
     * @return list<array{role: string, scope: string}>
     */
    private function scopes(): array
    {
        return collect(RoleCatalog::options())->map(fn (array $o) => [
            'role' => $o['label'],
            'scope' => match (RoleCatalog::levelOf($o['value'])) {
                AccessLevel::All => 'Seluruh data, semua cabang',
                AccessLevel::Branch => 'Lihat seluruh perusahaan, ubah data cabangnya',
                AccessLevel::Own => 'Hanya data milik sendiri',
            },
        ])->all();
    }
}
