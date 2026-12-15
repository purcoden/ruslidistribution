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
 * Users of the current company: add (to one or more companies), change role, deactivate, reset password.
 */
class UserController extends Controller
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ActivityLogger $logger,
        private readonly Notifier $notifier,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('users.view'), 403);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'string', 'max:80'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $all = CompanyUser::query()->forActiveCompany()
            ->with(['user' => fn ($q) => $q->with(['roles', 'companies:companies.id,code,name,logo_path'])])->get()
            ->sortBy(fn ($m) => mb_strtolower($m->user->name))->values();

        $term = mb_strtolower(trim($filters['q'] ?? ''));
        $memberships = $all
            ->when($term !== '', fn ($c) => $c->filter(fn (CompanyUser $m) => str_contains(mb_strtolower($m->user->name.' '.$m->user->email.' '.$m->user->phone), $term)))
            ->when($filters['role'] ?? null, fn ($c, $role) => $c->filter(fn (CompanyUser $m) => $m->user->roles->contains('name', $role)))
            ->when($filters['status'] ?? null, fn ($c, $status) => $c->filter(fn (CompanyUser $m) => $m->active === ($status === 'active')))
            ->values();

        return view('users.index', [
            'memberships' => $memberships,
            'filters' => ['q' => $filters['q'] ?? null, 'role' => $filters['role'] ?? null, 'status' => $filters['status'] ?? null],
            'roleOptions' => collect(RoleCatalog::options())->mapWithKeys(fn ($r) => [$r['value'] => $r['label']])->all(),
            'stats' => [
                ['Total users', $all->count(), null],
                ['Active', $all->where('active', true)->count(), 'success'],
                ['Inactive', $all->where('active', false)->count(), 'muted'],
                ['Signed in, last 30 days', $all->filter(fn ($m) => $m->user->last_login_at?->gte(now()->subDays(30)))->count(), null],
            ],
            'canCreate' => $request->user()->can('users.create'),
            'canUpdate' => $request->user()->can('users.update'),
            'canSeeActivity' => $request->user()->can('activity.view'),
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
            return back()->withInput()->withErrors(['email' => 'This email is already registered with the selected company.']);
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
        $names = $targets->pluck('name')->join(', ', ' and ');
        $redirect = redirect()->route('users.index');

        foreach ($targets as $company) {
            $this->context->using($company, function () use ($company, $user, $actor, $data, $temp): void {
                $role = RoleCatalog::label($data['role']);
                $this->logger->log(ActivityEvent::UserCreated, ($temp !== null ? 'Created an account for ' : 'Gave existing user ')."{$user->name} ({$user->email}) ".($temp !== null ? 'in ' : 'access to ')."{$company->name} as {$role}.", [
                    'subject_user_id' => $user->getKey(), 'role' => $data['role'], 'new_account' => $temp !== null, 'extra_permissions' => array_values($data['extra_permissions'] ?? []),
                ], companyId: $company->getKey());
                $this->notifier->administratorsOf($company->getKey(), 'New user added', "{$actor->name} added {$user->name} ({$user->email}) to {$company->name} as {$role}.", 'user', route('users.index'), $user);
            });
        }

        $this->notifier->user($user, 'Welcome to '.$names, "{$actor->name} gave you access to {$names}. Use the company switcher in the sidebar to move between companies.", 'user', route('dashboard'), $targets->first()->getKey());

        return $temp !== null
            ? $redirect->with('status', "{$user->email} added to {$names}.")->with('temp_password', ['email' => $user->email, 'password' => $temp])
            : $redirect->with('status', "{$user->email} was already registered and has now been added to {$names}.");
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
        $before = ['name' => $user->name, 'phone' => $user->phone, 'active' => (bool) $membership->active, 'permissions' => $user->permissions()->pluck('name')->sort()->values()->all()];

        if ($user->is($actor) && (! $active || $newRole !== $currentRole)) {
            return back()->withInput()->withErrors(['role' => 'You can\'t deactivate your own account or change your own role.']);
        }

        $losesAdmin = $currentRole === Role::Administrator->value && $membership->active && (! $active || $newRole !== Role::Administrator->value);

        if ($losesAdmin && ! $this->hasOtherActiveAdmin($user)) {
            return back()->withInput()->withErrors(['role' => 'This company must keep at least one active Administrator.']);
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

        $added = $addTo->reject(fn (Company $c) => in_array($c->getKey(), $joined, true))->values();
        $this->recordUpdate($user, $actor, $before, $currentRole, $newRole, $active, $data, $added);

        return redirect()->route('users.index')->with('status', "Changes to {$user->name} saved.");
    }

    public function resetPassword(Request $request, CompanyUser $membership): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('users.update'), 403);
        $this->ensureInCompany($membership);

        $user = $membership->user()->first();

        if ($user->is($actor)) {
            return back()->withErrors(['status' => 'To change your own password, use Change password.']);
        }

        $temp = Str::password(16, symbols: false);
        $user->forceFill(['password' => $temp, 'must_change_password' => true, 'remember_token' => Str::random(60)])->save();

        // The user's existing sessions must not survive a password reset.
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();
        }

        $this->logger->log(ActivityEvent::UserPasswordReset, "Reset the password for {$user->name} ({$user->email}); a temporary password was issued and their sessions were signed out.", ['subject_user_id' => $user->getKey()]);
        $this->notifier->administratorsOf($this->context->id(), 'Password reset', "{$actor->name} reset the password for {$user->name} ({$user->email}).", 'security', route('users.index'), $user);

        return redirect()->route('users.index')->with('status', "Password reset for {$user->email}.")->with('temp_password', ['email' => $user->email, 'password' => $temp]);
    }

    /**
     * For a user who has lost their phone and recovery codes: they sign in with their password
     * and can set up two-factor again.
     */
    public function resetTwoFactor(Request $request, CompanyUser $membership): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('users.update'), 403);
        $this->ensureInCompany($membership);

        $user = $membership->user()->first();

        if ($user->is($actor)) {
            return back()->withErrors(['status' => 'To change your own two-factor settings, use Account security.']);
        }

        if (! $user->hasTwoFactor()) {
            return back()->withErrors(['status' => "{$user->name} doesn't use two-factor authentication."]);
        }

        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();

        $this->logger->log(ActivityEvent::UserTwoFactorReset, "Turned off two-factor authentication for {$user->name} ({$user->email}).", ['subject_user_id' => $user->getKey()]);
        $this->notifier->user($user, 'Two-factor authentication was reset', "{$actor->name} turned off two-factor authentication on your account. Turn it on again in Account security.", 'security', route('account.security'));
        $this->notifier->administratorsOf($this->context->id(), 'Two-factor reset', "{$actor->name} turned off two-factor authentication for {$user->name} ({$user->email}).", 'security', route('users.index'), $user);

        return redirect()->route('users.edit', $membership)->with('status', "{$user->name} can now sign in with their password and set up two-factor again.")->with('status_title', 'Two-factor reset');
    }

    /**
     * Log a user update with a readable list of what changed, and tell the people affected.
     *
     * @param  array{name: string, phone: ?string, active: bool, permissions: list<string>}  $before
     * @param  array<string, mixed>  $data
     * @param  Collection<int, Company>  $addedTo
     */
    private function recordUpdate(User $user, User $actor, array $before, ?string $oldRole, string $newRole, bool $active, array $data, Collection $addedTo): void
    {
        $company = $this->context->current();
        $after = $user->permissions()->pluck('name')->sort()->values()->all();
        $changes = [];
        $quote = fn (?string $v) => filled($v) ? "‘{$v}’" : '(blank)';

        if ($before['name'] !== $data['name']) {
            $changes['name'] = 'name '.$quote($before['name']).' → '.$quote($data['name']);
        }

        if (($before['phone'] ?? '') !== ($data['phone'] ?? '')) {
            $changes['phone'] = 'phone '.$quote($before['phone']).' → '.$quote($data['phone'] ?? null);
        }

        if ($oldRole !== $newRole) {
            $changes['role'] = 'role '.($oldRole ? RoleCatalog::label($oldRole) : 'none').' → '.RoleCatalog::label($newRole);
        }

        if ($before['active'] !== $active) {
            $changes['active'] = $active ? "reactivated in {$company->name}" : "deactivated in {$company->name}";
        }

        if ($perms = RbacDefaults::describeChange(array_values(array_diff($after, $before['permissions'])), array_values(array_diff($before['permissions'], $after)))) {
            $changes['permissions'] = 'extra permissions: '.$perms;
        }

        if ($addedTo->isNotEmpty()) {
            $changes['companies'] = 'added to '.$addedTo->pluck('name')->join(', ', ' and ');
        }

        $who = "{$user->name} ({$user->email})";
        $this->logger->log(ActivityEvent::UserUpdated, $changes === [] ? "Saved {$who} with no changes." : "Updated {$who}: ".implode('; ', $changes).'.', [
            'subject_user_id' => $user->getKey(), 'changes' => array_keys($changes),
        ]);

        foreach ($addedTo as $other) {
            $this->logger->log(ActivityEvent::UserCreated, "Gave existing user {$who} access to {$other->name} as ".RoleCatalog::label($newRole).'.', ['subject_user_id' => $user->getKey(), 'role' => $newRole], companyId: $other->getKey());
            $this->notifier->administratorsOf($other->getKey(), 'New user added', "{$actor->name} added {$who} to {$other->name}.", 'user', route('users.index'), $user);
        }

        if ($changes === []) {
            return;
        }

        $this->notifier->administratorsOf($company->getKey(), 'User updated', "{$actor->name} updated {$who}: ".implode('; ', $changes).'.', 'user', route('users.index'), $user);

        if (isset($changes['role']) && $active) {
            $this->notifier->user($user, 'Your role has changed', "{$actor->name} changed your role in {$company->name} to ".RoleCatalog::label($newRole).'.', 'role', route('dashboard'), $company->getKey());
        }

        if ($addedTo->isNotEmpty()) {
            $this->notifier->user($user, 'New company access', "{$actor->name} gave you access to ".$addedTo->pluck('name')->join(', ', ' and ').'.', 'company', route('dashboard'), $addedTo->first()->getKey());
        }
    }

    /**
     * Companies this user may add users to: the current company, plus any other company
     * that also grants them users.create.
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
     * Extra permissions on top of the role. Those already granted by the role aren't stored twice, and
     * the actor can't grant permissions they don't hold themselves.
     *
     * @param  list<string>  $requested
     */
    private function syncExtraPermissions(User $user, array $requested, string $role): void
    {
        $actor = auth()->user();
        $fromRole = RoleModel::query()->where('name', $role)->where('company_id', $this->context->id())->first()?->permissions()->pluck('name')->all() ?? [];
        $before = $user->getDirectPermissions()->pluck('name')->sort()->values()->all();

        // Permissions the actor can't grant (because they lack them) are left untouched.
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
                RoleCatalog::exists((string) $value) || $fail('Unknown role.');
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
            'name.required' => 'Please enter a name.',
            'email.required' => 'Please enter an email address.',
            'email.email' => 'Please enter a valid email address.',
            'companies.required' => 'Select at least one company.',
            'companies.min' => 'Select at least one company.',
            'role.required' => 'Select a role.',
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
