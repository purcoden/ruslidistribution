<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use App\Support\Enums\Role;
use App\Support\RbacDefaults;
use App\Support\RoleCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission matrix per role for the current company. Administrator is fully locked so nobody can lock themselves out.
 */
class RoleController extends Controller
{
    private const LOCKED = Role::Administrator->value;

    public function __construct(
        private readonly CompanyContext $context,
        private readonly ActivityLogger $logger,
        private readonly Notifier $notifier,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('users.view'), 403);

        $roles = RoleModel::query()->where('company_id', $this->context->id())->with('permissions:id,name')->get()->keyBy('name');
        $order = array_merge(array_keys(config('rbac.roles')), $roles->filter(fn ($r) => $r->is_custom)->keys()->all());
        $members = DB::table(config('permission.table_names.model_has_roles'))->where('company_id', $this->context->id())
            ->selectRaw('role_id, count(*) as n')->groupBy('role_id')->pluck('n', 'role_id');

        return view('roles.index', [
            'roles' => collect($order)->filter(fn ($n) => isset($roles[$n]))->map(fn ($n) => [
                'name' => $n,
                'label' => RoleCatalog::label($n),
                'locked' => $n === self::LOCKED,
                'custom' => (bool) $roles[$n]->is_custom,
                'has' => $roles[$n]->permissions->pluck('name')->all(),
                'members' => (int) ($members[$roles[$n]->id] ?? 0),
            ])->values(),
            'copyable' => collect($order)->filter(fn ($n) => isset($roles[$n]) && $n !== self::LOCKED)->mapWithKeys(fn ($n) => [$n => RoleCatalog::label($n)])->all(),
            'modules' => config('rbac.modules'),
            'actions' => RbacDefaults::actionsInUse(),
            'canEdit' => $request->user()->can('users.update'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('users.update'), 403);

        $data = $request->validate([
            'label' => ['required', 'string', 'min:3', 'max:60'],
            'copy_from' => ['nullable', 'string'],
        ], ['label.required' => 'Please give the role a name.', 'label.min' => 'The role name must be at least 3 characters.']);

        $slug = Str::slug($data['label'], '_');
        $name = RoleCatalog::PREFIX.$slug;

        if ($slug === '' || strlen($name) > 80) {
            return back()->withInput()->withErrors(['label' => 'That role name isn\'t valid.']);
        }

        $taken = RoleModel::query()->where('company_id', $this->context->id())->where(fn ($q) => $q->where('name', $name)->orWhere('label', $data['label']))->exists()
            || collect(Role::cases())->contains(fn (Role $r) => mb_strtolower($r->label()) === mb_strtolower($data['label']));

        if ($taken) {
            return back()->withInput()->withErrors(['label' => 'That role name is already in use.']);
        }

        $copy = $data['copy_from'] ?? null;
        $source = $copy ? RoleModel::query()->where('company_id', $this->context->id())->where('name', $copy)->first() : null;

        if ($copy && ($source === null || $copy === self::LOCKED)) {
            return back()->withInput()->withErrors(['copy_from' => 'That role can\'t be copied.']);
        }

        $role = RoleModel::findOrCreate($name, 'web');
        $role->forceFill(['label' => $data['label'], 'is_custom' => true])->save();
        $copied = $source ? $source->permissions()->pluck('name')->all() : [];
        $this->sync($role, $copied);
        RoleCatalog::flush();

        $detail = $source ? ' with '.count($copied).' '.Str::plural('permission', count($copied)).' copied from “'.RoleCatalog::label($source->name).'”' : ' with no permissions';
        $this->logger->log(ActivityEvent::RoleCreated, "Created role “{$data['label']}”{$detail}.", ['role' => $name, 'copied_from' => $source?->name]);
        $this->notifier->administratorsOf($this->context->id(), 'New role created', "{$request->user()->name} created the role “{$data['label']}” in {$this->context->current()->name}.", 'role', route('roles.index'));

        return redirect()->route('roles.index')->with('status', 'Role “'.$data['label'].'” created. Set its permissions, then assign it to users.');
    }

    public function update(Request $request, string $role): RedirectResponse
    {
        abort_unless($request->user()->can('users.update'), 403);
        $model = $this->find($role);

        $data = $request->validate(['permissions' => ['nullable', 'array'], 'permissions.*' => ['string']]);
        $before = $model->permissions()->pluck('name')->all();
        $after = array_values(array_intersect(array_unique($data['permissions'] ?? []), RbacDefaults::allPermissions()));
        $this->sync($model, $after);

        $label = RoleCatalog::label($role);
        $change = RbacDefaults::describeChange(array_values(array_diff($after, $before)), array_values(array_diff($before, $after)));
        $this->logger->log(ActivityEvent::RoleUpdated, $change === '' ? "Saved permissions for “{$label}” with no changes." : "Updated permissions for “{$label}”: {$change}.", ['role' => $role]);

        if ($change !== '') {
            $this->notifier->administratorsOf($this->context->id(), 'Role permissions changed', "{$request->user()->name} updated “{$label}” in {$this->context->current()->name}: {$change}.", 'role', route('roles.index'));
        }

        return back()->with('status', 'Permissions for '.RoleCatalog::label($role).' saved.');
    }

    public function destroy(Request $request, string $role): RedirectResponse
    {
        abort_unless($request->user()->can('users.update'), 403);
        $model = $this->find($role);
        abort_unless($model->is_custom, 403, 'Built-in roles can\'t be deleted.');

        $inUse = DB::table(config('permission.table_names.model_has_roles'))->where('role_id', $model->getKey())->where('company_id', $this->context->id())->count();

        if ($inUse > 0) {
            return back()->withErrors(['role' => 'This role is still assigned to '.$inUse.' '.Str::plural('user', $inUse).'. Move them to another role first.']);
        }

        $label = $model->label;
        $model->delete();
        RoleCatalog::flush();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->logger->log(ActivityEvent::RoleDeleted, "Deleted role “{$label}”.", ['role' => $role]);
        $this->notifier->administratorsOf($this->context->id(), 'Role deleted', "{$request->user()->name} deleted the role “{$label}” in {$this->context->current()->name}.", 'role', route('roles.index'));

        return redirect()->route('roles.index')->with('status', 'Role “'.$label.'” deleted.');
    }

    private function find(string $role): RoleModel
    {
        abort_if($role === self::LOCKED || ! RoleCatalog::exists($role), 403, 'This role can\'t be changed.');

        return RoleModel::query()->where('name', $role)->where('company_id', $this->context->id())->firstOrFail();
    }

    /**
     * @param  list<string>  $names
     */
    private function sync(RoleModel $role, array $names): void
    {
        $role->syncPermissions($names);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
