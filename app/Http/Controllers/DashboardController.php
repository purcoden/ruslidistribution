<?php

namespace App\Http\Controllers;

use App\Modules\Activity\Models\ActivityLog;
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
                'Active users' => CompanyUser::query()->forActiveCompany()->where('active', true)->count(),
                'Inactive users' => CompanyUser::query()->forActiveCompany()->where('active', false)->count(),
                'Roles' => Role::query()->where('company_id', $context->id())->count(),
            ] : [],
            'recentActivity' => $user->can('activity.view')
                ? ActivityLog::query()->visibleTo($context->id())->latest('id')->limit(6)->get()
                : null,
        ]);
    }
}
