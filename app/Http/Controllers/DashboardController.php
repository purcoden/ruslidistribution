<?php

namespace App\Http\Controllers;

use App\Modules\Organization\Models\CompanyUser;
use App\Support\CompanyContext;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class DashboardController extends Controller
{
    public function __invoke(Request $request, CompanyContext $context): View
    {
        $user = $request->user();
        $canSeeUsers = $user->can('users.view');

        return view('dashboard', [
            'firstName' => strtok($user->name, ' '),
            'canView' => $user->can('dashboard.view'),
            'stats' => $canSeeUsers ? [
                'Pengguna aktif' => CompanyUser::query()->forActiveCompany()->where('active', true)->count(),
                'Pengguna nonaktif' => CompanyUser::query()->forActiveCompany()->where('active', false)->count(),
                'Role' => Role::query()->where('company_id', $context->id())->count(),
            ] : [],
        ]);
    }
}
