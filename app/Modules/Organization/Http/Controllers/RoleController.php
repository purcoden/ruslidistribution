<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\CompanyContext;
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
 * Matriks izin per role untuk perusahaan aktif. Administrator terkunci penuh agar tidak ada yang bisa mengunci diri.
 */
class RoleController extends Controller
{
    private const LOCKED = Role::Administrator->value;

    public function __construct(private readonly CompanyContext $context) {}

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
        ], ['label.required' => 'Beri nama role.', 'label.min' => 'Nama role minimal 3 karakter.']);

        $slug = Str::slug($data['label'], '_');
        $name = RoleCatalog::PREFIX.$slug;

        if ($slug === '' || strlen($name) > 80) {
            return back()->withInput()->withErrors(['label' => 'Nama role tidak valid.']);
        }

        $taken = RoleModel::query()->where('company_id', $this->context->id())->where(fn ($q) => $q->where('name', $name)->orWhere('label', $data['label']))->exists()
            || collect(Role::cases())->contains(fn (Role $r) => mb_strtolower($r->label()) === mb_strtolower($data['label']));

        if ($taken) {
            return back()->withInput()->withErrors(['label' => 'Nama role ini sudah dipakai.']);
        }

        $copy = $data['copy_from'] ?? null;
        $source = $copy ? RoleModel::query()->where('company_id', $this->context->id())->where('name', $copy)->first() : null;

        if ($copy && ($source === null || $copy === self::LOCKED)) {
            return back()->withInput()->withErrors(['copy_from' => 'Role sumber tidak bisa disalin.']);
        }

        $role = RoleModel::findOrCreate($name, 'web');
        $role->forceFill(['label' => $data['label'], 'is_custom' => true])->save();
        $this->sync($role, $source ? $source->permissions()->pluck('name')->all() : []);
        RoleCatalog::flush();

        return redirect()->route('roles.index')->with('status', 'Role “'.$data['label'].'” dibuat. Atur izinnya lalu pasang ke pengguna.');
    }

    public function update(Request $request, string $role): RedirectResponse
    {
        abort_unless($request->user()->can('users.update'), 403);
        $model = $this->find($role);

        $data = $request->validate(['permissions' => ['nullable', 'array'], 'permissions.*' => ['string']]);
        $this->sync($model, array_values(array_intersect(array_unique($data['permissions'] ?? []), RbacDefaults::allPermissions())));

        return back()->with('status', 'Izin role '.RoleCatalog::label($role).' disimpan.');
    }

    public function destroy(Request $request, string $role): RedirectResponse
    {
        abort_unless($request->user()->can('users.update'), 403);
        $model = $this->find($role);
        abort_unless($model->is_custom, 403, 'Role bawaan tidak bisa dihapus.');

        $inUse = DB::table(config('permission.table_names.model_has_roles'))->where('role_id', $model->getKey())->where('company_id', $this->context->id())->count();

        if ($inUse > 0) {
            return back()->withErrors(['role' => 'Role masih dipakai '.$inUse.' pengguna. Pindahkan dulu penggunanya.']);
        }

        $label = $model->label;
        $model->delete();
        RoleCatalog::flush();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return redirect()->route('roles.index')->with('status', 'Role “'.$label.'” dihapus.');
    }

    private function find(string $role): RoleModel
    {
        abort_if($role === self::LOCKED || ! RoleCatalog::exists($role), 403, 'Role ini tidak bisa diubah.');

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
