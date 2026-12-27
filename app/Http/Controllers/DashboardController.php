<?php

namespace App\Http\Controllers;

use App\Modules\Activity\Models\ActivityLog;
use App\Modules\Inventory\Models\BatchLevel;
use App\Modules\Labels\Models\LabelReprint;
use App\Modules\Organization\Models\CompanyUser;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Support\CompanyContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
            'work' => $user->can('dashboard.view') ? $this->work($request, $context->id()) : [],
            'recentActivity' => $user->can('activity.view')
                ? ActivityLog::query()->visibleTo($context->id())->latest('id')->limit(6)->get()
                : null,
        ]);
    }

    /**
     * Things waiting for someone in the active company: [label, count, url, tone].
     *
     * @return list<array{0: string, 1: int, 2: string, 3: string}>
     */
    private function work(Request $request, int $companyId): array
    {
        $user = $request->user();
        $items = [];

        if ($user->can('purchasing.view')) {
            $items[] = ['Orders awaiting approval', PurchaseOrder::query()->where('company_id', $companyId)->where('status', 'awaiting_approval')->count(),
                route('purchasing.orders.index', ['status' => 'awaiting_approval']), 'warning'];
            $items[] = ['Deliveries due today', PurchaseOrder::query()->where('company_id', $companyId)->whereIn('status', PurchaseOrder::RECEIVABLE)->whereDate('expected_date', today())->count(),
                route('purchasing.receipts.index'), 'info'];
        }

        if ($user->can('stock.view')) {
            $items[] = ['Items below minimum', DB::table('variant_locations as vl')
                ->leftJoin('stock_levels as s', fn ($j) => $j->on('s.variant_id', '=', 'vl.variant_id')->on('s.location_id', '=', 'vl.location_id'))
                ->where('vl.company_id', $companyId)->where('vl.min_quantity', '>', 0)->whereRaw('COALESCE(s.quantity, 0) < vl.min_quantity')->count(),
                route($user->can('purchasing.view') ? 'purchasing.suggestions.index' : 'stock.index', $user->can('purchasing.view') ? [] : ['status' => 'low']), 'danger'];
            $items[] = ['Items above maximum', DB::table('variant_locations as vl')
                ->join('stock_levels as s', fn ($j) => $j->on('s.variant_id', '=', 'vl.variant_id')->on('s.location_id', '=', 'vl.location_id'))
                ->where('vl.company_id', $companyId)->whereNotNull('vl.max_quantity')->whereColumn('s.quantity', '>', 'vl.max_quantity')->count(),
                route('stock.index', ['status' => 'over']), 'warning'];
            $items[] = ['Batches expiring in 30 days', BatchLevel::query()->where('quantity', '>', 0)
                ->whereHas('batch', fn ($q) => $q->where('company_id', $companyId)->whereNotNull('expiry_date')->whereDate('expiry_date', '<=', today()->addDays(30)))->count(),
                route('stock.expiry', ['days' => 30]), 'warning'];
        }

        if ($user->can('labels.view')) {
            $items[] = ['Labels to reprint', LabelReprint::query()->where('company_id', $companyId)->whereNull('printed_at')->count(),
                route('labels.reprints'), 'info'];
        }

        return $items;
    }
}
