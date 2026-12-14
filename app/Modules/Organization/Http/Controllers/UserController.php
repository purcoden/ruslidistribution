<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Organization\Models\Company;
use App\Modules\Organization\Models\CompanyUser;
use App\Support\CompanyContext;
use App\Support\Enums\Role;
use App\Support\RbacDefaults;
use App\Support\RoleCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * Pengguna di perusahaan aktif: tambah (ke satu atau beberapa perusahaan), ubah role, nonaktifkan, reset kata sandi.
 */
class UserController extends Controller
{
    public function __construct(private readonly CompanyContext $context) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('users.view'), 403);

        $memberships = CompanyUser::query()->forActiveCompany()
            ->with(['user' => fn ($q) => $q->with(['roles', 'companies:companies.id,code'])])->get()
            ->sortBy(fn ($m) => mb_strtolower($m->user->name))->values();

        return view('users.index', [
            'memberships' => $memberships,
            'canCreate' => $request->user()->can('users.create'),
            'canUpdate' => $request->user()->can('users.update'),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('users.create'), 403);

        return view('users.form', $this->formData(null));
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('users.create'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'companies' => ['required', 'array', 'min:1'],
            'companies.*' => ['integer'],
            ...$this->roleRules(),
        ], $this->messages());

        $ids = collect($data['companies'])->map(fn ($id) => (int) $id)->unique()->values();
        $companies = $this->manageableCompanies($actor)->whereIn('id', $ids->all())->values();
        abort_if($companies->count() !== $ids->count(), 403);

        $existing = User::query()->where('email', mb_strtolower($data['email']))->first();
        $already = $existing ? CompanyUser::query()->where('user_id', $existing->getKey())->whereIn('company_id', $ids)->pluck('company_id')->all() : [];
        $targets = $companies->reject(fn (Company $c) => in_array($c->getKey(), $already, true))->values();

        if ($targets->isEmpty()) {
            return back()->withInput()->withErrors(['email' => 'Email ini sudah terdaftar di perusahaan yang dipilih.']);
        }

        $temp = null;
        $user = $existing;

        DB::transaction(function () use ($data, $targets, $actor, &$temp, &$user): void {
            if ($user === null) {
                $temp = Str::password(16, symbols: false);
                $user = User::query()->create(['name' => $data['name'], 'email' => mb_strtolower($data['email']), 'phone' => $data['phone'] ?? null, 'password' => $temp, 'active' => true]);
                $user->forceFill(['must_change_password' => true])->save();
            }

            foreach ($targets as $company) {
                $this->context->using($company, function () use ($company, $user, $data, $actor): void {
                    $actor->unsetRelation('roles')->unsetRelation('permissions');
                    $company->addMember($user, $data['role']);
                    $this->syncExtraPermissions($user, $data['extra_permissions'] ?? [], $data['role']);
                });
            }
        });

        $actor->unsetRelation('roles')->unsetRelation('permissions');
        $names = $targets->pluck('name')->join(', ', ' dan ');
        $redirect = redirect()->route('users.index');

        return $temp !== null
            ? $redirect->with('status', "Pengguna {$user->email} ditambahkan ke {$names}.")->with('temp_password', ['email' => $user->email, 'password' => $temp])
            : $redirect->with('status', "{$user->email} sudah terdaftar dan kini ditambahkan ke {$names}.");
    }

    public function edit(Request $request, CompanyUser $membership): View
    {
        abort_unless($request->user()->can('users.update'), 403);
        $this->ensureInCompany($membership);

        return view('users.form', $this->formData($membership->load('user.roles')));
    }

    public function update(Request $request, CompanyUser $membership): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('users.update'), 403);
        $this->ensureInCompany($membership);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'active' => ['nullable', 'boolean'],
            'add_companies' => ['nullable', 'array'],
            'add_companies.*' => ['integer'],
            ...$this->roleRules(),
        ], $this->messages());

        $user = $membership->user()->first();
        $active = $request->boolean('active');
        $newRole = $data['role'];
        $currentRole = $user->roles()->pluck('name')->first();

        if ($user->is($actor) && (! $active || $newRole !== $currentRole)) {
            return back()->withInput()->withErrors(['role' => 'Anda tidak bisa menonaktifkan atau mengubah role akun sendiri.']);
        }

        $losesAdmin = $currentRole === Role::Administrator->value && $membership->active && (! $active || $newRole !== Role::Administrator->value);

        if ($losesAdmin && ! $this->hasOtherActiveAdmin($user)) {
            return back()->withInput()->withErrors(['role' => 'Perusahaan ini harus punya minimal satu Administrator aktif.']);
        }

        $addIds = collect($data['add_companies'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
        $addTo = $this->manageableCompanies($actor)->whereIn('id', $addIds->all())->values();
        abort_if($addTo->count() !== $addIds->count(), 403);
        $joined = CompanyUser::query()->where('user_id', $user->getKey())->pluck('company_id')->all();

        DB::transaction(function () use ($user, $membership, $data, $newRole, $active, $addTo, $joined, $actor): void {
            $user->forceFill(['name' => $data['name'], 'phone' => $data['phone'] ?? null])->save();
            $membership->forceFill(['active' => $active])->save();
            $user->syncRoles([$newRole]);
            $this->syncExtraPermissions($user, $data['extra_permissions'] ?? [], $newRole);

            foreach ($addTo->reject(fn (Company $c) => in_array($c->getKey(), $joined, true)) as $company) {
                $this->context->using($company, function () use ($company, $user, $newRole, $actor): void {
                    $actor->unsetRelation('roles')->unsetRelation('permissions');
                    $company->addMember($user, $newRole);
                });
            }
        });

        $actor->unsetRelation('roles')->unsetRelation('permissions');

        return redirect()->route('users.index')->with('status', 'Perubahan disimpan.');
    }

    public function resetPassword(Request $request, CompanyUser $membership): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('users.update'), 403);
        $this->ensureInCompany($membership);

        $user = $membership->user()->first();

        if ($user->is($actor)) {
            return back()->withErrors(['status' => 'Ganti kata sandi sendiri lewat menu Ganti kata sandi.']);
        }

        $temp = Str::password(16, symbols: false);
        $user->forceFill(['password' => $temp, 'must_change_password' => true, 'remember_token' => Str::random(60)])->save();

        // Sesi lama pengguna tidak boleh bertahan setelah kata sandinya direset.
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();
        }

        return redirect()->route('users.index')->with('status', "Kata sandi {$user->email} direset.")->with('temp_password', ['email' => $user->email, 'password' => $temp]);
    }

    /**
     * Perusahaan aktif tempat pengguna ini boleh menambah pengguna: perusahaan aktif, plus perusahaan lain
     * yang juga memberinya users.create.
     *
     * @return Collection<int, Company>
     */
    private function manageableCompanies(User $user): Collection
    {
        $active = $this->context->current();

        $companies = $user->companies()->get()->filter(fn (Company $c) => $c->is($active) || $this->context->using($c, function () use ($user): bool {
            $user->unsetRelation('roles')->unsetRelation('permissions');

            return $user->can('users.create');
        }))->values();

        $user->unsetRelation('roles')->unsetRelation('permissions');

        return $companies;
    }

    /**
     * Izin khusus: tambahan di luar role. Yang sudah ikut role tidak disimpan ganda, dan
     * penyetel tidak bisa memberi izin yang tidak ia miliki sendiri.
     *
     * @param  list<string>  $requested
     */
    private function syncExtraPermissions(User $user, array $requested, string $role): void
    {
        $actor = auth()->user();
        $fromRole = RoleModel::query()->where('name', $role)->where('company_id', $this->context->id())->first()?->permissions()->pluck('name')->all() ?? [];
        $before = $user->getDirectPermissions()->pluck('name')->sort()->values()->all();

        // Izin yang tidak bisa diberikan penyetel (ia sendiri tidak punya) dibiarkan apa adanya.
        $locked = array_values(array_filter($before, fn (string $p) => ! $actor->can($p)));
        $wanted = array_values(array_unique(array_merge(
            array_diff(array_filter(array_unique($requested), fn (string $p) => $actor->can($p)), $fromRole),
            $locked,
        )));
        sort($wanted);

        if ($before !== $wanted) {
            $user->syncPermissions($wanted);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    private function hasOtherActiveAdmin(User $except): bool
    {
        $companyId = $this->context->id();
        $roleId = RoleModel::query()->where('name', Role::Administrator->value)->where('company_id', $companyId)->value('id');

        if ($roleId === null) {
            return false;
        }

        $adminIds = DB::table(config('permission.table_names.model_has_roles'))
            ->where('role_id', $roleId)->where('company_id', $companyId)->where('model_type', User::class)->pluck('model_id');

        return CompanyUser::query()->where('company_id', $companyId)->where('active', true)
            ->whereIn('user_id', $adminIds)->where('user_id', '!=', $except->getKey())->exists();
    }

    private function ensureInCompany(CompanyUser $membership): void
    {
        abort_unless((int) $membership->company_id === $this->context->id(), 404);
    }

    /**
     * @return array<string, mixed>
     */
    private function roleRules(): array
    {
        return [
            'role' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail): void {
                RoleCatalog::exists((string) $value) || $fail('Role tidak dikenal.');
            }],
            'extra_permissions' => ['nullable', 'array'],
            'extra_permissions.*' => ['string', Rule::in(RbacDefaults::allPermissions())],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'name.required' => 'Nama wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'companies.required' => 'Pilih minimal satu perusahaan.',
            'companies.min' => 'Pilih minimal satu perusahaan.',
            'role.required' => 'Pilih role.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?CompanyUser $membership): array
    {
        return [
            'membership' => $membership,
            'roles' => RoleCatalog::options(),
            'currentRole' => $membership?->user->roles->pluck('name')->first(),
            'modules' => config('rbac.modules'),
            'actions' => RbacDefaults::actionsInUse(),
            'rolePermissions' => RoleModel::query()->where('company_id', $this->context->id())->with('permissions:id,name')->get()
                ->mapWithKeys(fn ($r) => [$r->name => $r->permissions->pluck('name')->all()])->all(),
            'extraPermissions' => $membership ? $membership->user->getDirectPermissions()->pluck('name')->all() : [],
            'canGrant' => auth()->user()->getAllPermissions()->pluck('name')->all(),
            'companies' => $this->manageableCompanies(auth()->user()),
            'joinedCompanyIds' => $membership ? CompanyUser::query()->where('user_id', $membership->user_id)->pluck('company_id')->map(fn ($id) => (int) $id)->all() : [],
        ];
    }
}
