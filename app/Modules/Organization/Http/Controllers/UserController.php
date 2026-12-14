<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Modules\Organization\Models\CompanyUser;
use App\Modules\Organization\Support\AccessLevel;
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
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * Pengguna di perusahaan aktif: undang, ubah role/cabang, nonaktifkan, reset kata sandi.
 * Hanya yang punya users.create/update (Admin Group); Manager dan Direksi hanya melihat.
 */
class UserController extends Controller
{
    public function __construct(private readonly CompanyContext $context) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('users.view'), 403);

        $memberships = CompanyUser::query()->where('company_id', $this->context->id())
            ->with(['user' => fn ($q) => $q->with(['roles', 'companies:companies.id,code']), 'branch:id,name'])->get()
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
        abort_unless($request->user()->can('users.create'), 403);

        // Satu karyawan bisa langsung ditempatkan di beberapa perusahaan yang dikelola pembuatnya.
        if ($request->has('companies')) {
            return $this->storeMany($request);
        }

        $company = $this->targetCompany($request);

        return $this->context->using($company, fn () => $this->storeIn($request, $company));
    }

    private function storeIn(Request $request, Company $company): RedirectResponse
    {
        $request->user()->unsetRelation('roles')->unsetRelation('permissions');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            ...$this->membershipRules(),
        ], $this->messages());

        $branch = $this->branchFor($data);
        $existing = User::query()->where('email', mb_strtolower($data['email']))->first();

        if ($existing && CompanyUser::query()->where('company_id', $company->getKey())->where('user_id', $existing->getKey())->exists()) {
            return back()->withInput()->withErrors(['email' => 'Email ini sudah terdaftar di perusahaan ini.']);
        }

        $temp = null;

        DB::transaction(function () use ($data, $company, $branch, $existing, &$temp, &$user): void {
            if ($existing) {
                $user = $existing;
            } else {
                $temp = Str::password(16, symbols: false);
                $user = User::query()->create(['name' => $data['name'], 'email' => mb_strtolower($data['email']), 'phone' => $data['phone'] ?? null, 'password' => $temp, 'active' => true]);
                $user->forceFill(['must_change_password' => true])->save();
            }

            $company->addMember($user, $data['role'], $branch);
            $this->syncExtraPermissions($user, $data['extra_permissions'] ?? [], $data['role']);
        });

        $redirect = redirect()->route('users.index');

        return $temp !== null
            ? $redirect->with('status', "Karyawan {$user->email} ditambahkan ke {$company->name}.")->with('temp_password', ['email' => $user->email, 'password' => $temp])
            : $redirect->with('status', "{$user->email} sudah terdaftar dan kini ditambahkan ke {$company->name}.");
    }

    /**
     * Satu baris karyawan untuk beberapa perusahaan: jabatan sama, cabang dipilih per perusahaan.
     */
    private function storeMany(Request $request): RedirectResponse
    {
        $actor = $request->user();
        $request->validate(['companies' => ['required', 'array', 'min:1'], 'companies.*' => ['integer']], ['companies.required' => 'Pilih minimal satu perusahaan.', 'companies.min' => 'Pilih minimal satu perusahaan.']);
        $ids = collect($request->input('companies'))->map(fn ($id) => (int) $id)->unique()->values();
        $companies = $this->adminCompanies($actor)->whereIn('id', $ids->all())->values();
        abort_if($companies->count() !== $ids->count(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail): void {
                RoleCatalog::exists((string) $value) || $fail('Jabatan tidak dikenal.');
            }],
            'extra_permissions' => ['nullable', 'array'],
            'extra_permissions.*' => ['string', Rule::in(RbacDefaults::allPermissions())],
            'company_branches' => ['nullable', 'array'],
        ], $this->messages());

        $existing = User::query()->where('email', mb_strtolower($data['email']))->first();
        $already = $existing ? CompanyUser::query()->where('user_id', $existing->getKey())->whereIn('company_id', $ids)->pluck('company_id')->all() : [];
        $targets = $companies->reject(fn (Company $c) => in_array($c->getKey(), $already, true))->values();

        if ($targets->isEmpty()) {
            return back()->withInput()->withErrors(['email' => 'Email ini sudah terdaftar di perusahaan yang dipilih.']);
        }

        // Cabang tiap perusahaan diperiksa lebih dulu supaya tidak ada yang tersimpan setengah jalan.
        $branches = [];
        foreach ($targets as $company) {
            $branches[$company->getKey()] = $this->context->using($company, fn () => $this->branchIn($data['role'], $request->input('company_branches.'.$company->getKey()), $company));
        }

        $temp = null;

        DB::transaction(function () use ($data, $targets, $branches, $existing, $actor, &$temp, &$user): void {
            if ($existing) {
                $user = $existing;
            } else {
                $temp = Str::password(16, symbols: false);
                $user = User::query()->create(['name' => $data['name'], 'email' => mb_strtolower($data['email']), 'phone' => $data['phone'] ?? null, 'password' => $temp, 'active' => true]);
                $user->forceFill(['must_change_password' => true])->save();
            }

            foreach ($targets as $company) {
                $this->context->using($company, function () use ($company, $user, $data, $branches, $actor): void {
                    $actor->unsetRelation('roles')->unsetRelation('permissions');
                    $company->addMember($user, $data['role'], $branches[$company->getKey()]);
                    $this->syncExtraPermissions($user, $data['extra_permissions'] ?? [], $data['role']);
                });
            }
        });

        $actor->unsetRelation('roles')->unsetRelation('permissions');
        $names = $targets->pluck('name')->join(', ', ' dan ');
        $redirect = redirect()->route('users.index');

        return $temp !== null
            ? $redirect->with('status', "Karyawan {$user->email} ditambahkan ke {$names}.")->with('temp_password', ['email' => $user->email, 'password' => $temp])
            : $redirect->with('status', "{$user->email} sudah terdaftar dan kini ditambahkan ke {$names}.");
    }

    /** Perusahaan lain tempat karyawan yang sudah ada ditambahkan (form ubah). */
    private function addToCompanies(Request $request, User $user, string $role): void
    {
        $actor = $request->user();
        $ids = collect($request->input('add_companies', []))->map(fn ($id) => (int) $id)->unique()->values();

        if ($ids->isEmpty()) {
            return;
        }

        $companies = $this->adminCompanies($actor)->whereIn('id', $ids->all())->values();
        abort_if($companies->count() !== $ids->count(), 403);
        $already = CompanyUser::query()->where('user_id', $user->getKey())->whereIn('company_id', $ids)->pluck('company_id')->all();

        foreach ($companies->reject(fn (Company $c) => in_array($c->getKey(), $already, true)) as $company) {
            $branch = $this->context->using($company, fn () => $this->branchIn($role, $request->input('company_branches.'.$company->getKey()), $company));
            $this->context->using($company, function () use ($company, $user, $role, $branch, $actor): void {
                $actor->unsetRelation('roles')->unsetRelation('permissions');
                $company->addMember($user, $role, $branch);
            });
        }

        $actor->unsetRelation('roles')->unsetRelation('permissions');
    }

    /** Cabang untuk jabatan di perusahaan aktif konteks: wajib untuk jabatan yang membutuhkannya. */
    private function branchIn(string $role, mixed $branchId, Company $company): ?Branch
    {
        if (RoleCatalog::levelOf($role) === AccessLevel::All) {
            return null;
        }

        $branch = filled($branchId) ? Branch::query()->where('active', true)->find($branchId) : null;

        if (filled($branchId) && $branch === null) {
            throw ValidationException::withMessages(['company_branches.'.$company->getKey() => 'Cabang tidak ditemukan di '.$company->name.'.']);
        }

        if ($branch === null && RoleCatalog::requiresBranch($role)) {
            throw ValidationException::withMessages(['company_branches.'.$company->getKey() => 'Pilih cabang di '.$company->name.' untuk jabatan '.RoleCatalog::label($role).'.']);
        }

        return $branch;
    }

    /** Perusahaan tujuan: yang dipilih bila pembuat adalah admin aktif di sana, selain itu perusahaan aktif. */
    private function targetCompany(Request $request): Company
    {
        $active = $this->context->current();
        $id = $request->integer('company_id');

        if ($id === 0 || $id === (int) $active->getKey()) {
            return $active;
        }

        $company = $this->adminCompanies($request->user())->firstWhere('id', $id);
        abort_if($company === null, 403);

        return $company;
    }

    /** @return Collection<int, Company> perusahaan aktif tempat pengguna ini boleh menambah karyawan */
    private function adminCompanies(User $user): Collection
    {
        $active = $this->context->current();

        return Company::query()->where('active', true)->whereIn('id', $user->companies()->pluck('companies.id'))->orderBy('code')->get()
            ->filter(function (Company $c) use ($user, $active): bool {
                if ($c->is($active)) {
                    return true;
                }

                $allowed = $this->context->using($c, function () use ($user): bool {
                    $user->unsetRelation('roles')->unsetRelation('permissions');

                    return $user->can('users.create');
                });
                $user->unsetRelation('roles')->unsetRelation('permissions');

                return $allowed;
            })->values();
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
            'phone' => ['nullable', 'string', 'max:30'],
            ...$this->membershipRules(),
            'active' => ['nullable', 'boolean'],
        ], $this->messages());

        $user = $membership->user()->first();
        $isSelf = $user->is($actor);
        $active = $request->boolean('active');
        $newRole = $data['role'];
        $currentRole = $this->roleOf($user);

        if ($isSelf && (! $active || $newRole !== $currentRole)) {
            return back()->withInput()->withErrors(['role' => 'Anda tidak bisa menonaktifkan atau mengubah jabatan akun sendiri.']);
        }

        $losesAdmin = $currentRole === Role::AdminGroup->value && $membership->active && (! $active || $newRole !== Role::AdminGroup->value);

        if ($losesAdmin && ! $this->hasOtherActiveAdmin($user)) {
            return back()->withInput()->withErrors(['role' => 'Perusahaan ini harus punya minimal satu Admin Group aktif.']);
        }

        DB::transaction(function () use ($request, $user, $membership, $data, $newRole, $active): void {
            $user->forceFill(['name' => $data['name'], 'phone' => $data['phone'] ?? null])->save();
            $membership->forceFill(['branch_id' => $this->branchFor($data)?->getKey(), 'active' => $active])->save();
            $user->syncRoles([$newRole]);
            $this->syncExtraPermissions($user, $data['extra_permissions'] ?? [], $newRole);
            $this->addToCompanies($request, $user, $newRole);
        });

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
     * @return array<string, mixed>
     */
    private function membershipRules(): array
    {
        return [
            'role' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail): void {
                RoleCatalog::exists((string) $value) || $fail('Jabatan tidak dikenal.');
            }],
            'extra_permissions' => ['nullable', 'array'],
            'extra_permissions.*' => ['string', Rule::in(RbacDefaults::allPermissions())],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('company_id', $this->context->id())->where('active', true)],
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
            'role.required' => 'Pilih jabatan.', 'role' => 'Jabatan tidak dikenal.',
        ];
    }

    /**
     * Sales dan Supervisor wajib punya cabang; Admin Group dan Direksi selalu lintas cabang.
     *
     * @param  array<string, mixed>  $data
     */
    private function branchFor(array $data): ?Branch
    {
        $role = (string) $data['role'];

        if (RoleCatalog::levelOf($role) === AccessLevel::All) {
            return null;
        }

        $branch = filled($data['branch_id'] ?? null) ? Branch::query()->find($data['branch_id']) : null;

        if ($branch === null && RoleCatalog::requiresBranch($role)) {
            throw ValidationException::withMessages(['branch_id' => 'Pilih cabang untuk jabatan '.RoleCatalog::label($role).'.']);
        }

        return $branch;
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
        $roleModel = RoleModel::query()->where('name', $role)->where('company_id', $this->context->id())->first();
        $fromRole = $roleModel ? $roleModel->permissions()->pluck('name')->all() : [];

        $before = $user->getDirectPermissions()->pluck('name')->sort()->values()->all();

        // Izin yang tidak bisa diberikan penyetel (ia sendiri tidak punya) dibiarkan apa adanya.
        $locked = array_values(array_filter($before, fn (string $p) => ! $actor->can($p)));
        $wanted = array_values(array_unique(array_merge(
            array_diff(array_filter(array_unique($requested), fn (string $p) => $actor->can($p)), $fromRole),
            $locked,
        )));
        sort($wanted);

        if ($before === $wanted) {
            return;
        }

        $user->syncPermissions($wanted);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->context->unscoped(fn () => (new AuditLog)->forceFill([
            'company_id' => $this->context->id(), 'user_id' => $actor->getKey(), 'action' => 'extra_permissions_changed',
            'auditable_type' => $user->getMorphClass(), 'auditable_id' => $user->getKey(),
            'old_values' => ['permissions' => $before], 'new_values' => ['permissions' => $wanted], 'ip_address' => request()->ip(),
        ])->save());
    }

    private function roleOf(User $user): ?string
    {
        return $user->roles()->pluck('name')->first();
    }

    private function hasOtherActiveAdmin(User $except): bool
    {
        $companyId = $this->context->id();
        $roleId = RoleModel::query()->where('name', Role::AdminGroup->value)->where('company_id', $companyId)->value('id');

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
    private function formData(?CompanyUser $membership): array
    {
        return [
            'membership' => $membership,
            'roles' => RoleCatalog::options(),
            'modules' => config('rbac.modules'),
            'actions' => config('rbac.actions'),
            'roleAccess' => collect(RoleCatalog::options())->mapWithKeys(fn ($r) => [$r['value'] => RoleCatalog::levelOf($r['value']) === AccessLevel::All ? 'all' : (RoleCatalog::requiresBranch($r['value']) ? 'branch' : 'optional')])->all(),
            'rolePermissions' => RoleModel::query()->where('company_id', $this->context->id())->with('permissions:id,name')->get()->mapWithKeys(fn ($r) => [$r->name => $r->permissions->pluck('name')->all()])->all(),
            'extraPermissions' => $membership ? $membership->user->getDirectPermissions()->pluck('name')->all() : [],
            'canGrant' => auth()->user()->getAllPermissions()->pluck('name')->all(),
            'branches' => Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'currentRole' => $membership ? $this->roleOf($membership->user) : null,
            'companies' => $this->adminCompanies(auth()->user()),
            'joinedCompanyIds' => $membership ? CompanyUser::query()->where('user_id', $membership->user_id)->pluck('company_id')->map(fn ($id) => (int) $id)->all() : [],
            'branchesByCompany' => $this->context->unscoped(fn () => Branch::query()->where('active', true)->orderBy('name')->get(['id', 'company_id', 'name']))->groupBy('company_id')->map(fn ($b) => $b->map(fn ($x) => ['id' => $x->id, 'name' => $x->name])->values())->all(),
        ];
    }
}
