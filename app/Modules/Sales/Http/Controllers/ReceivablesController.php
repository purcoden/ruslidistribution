<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Support\Receivables;
use App\Support\CompanyContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReceivablesController extends Controller
{
    public const BUCKETS = ['current' => 'Not due', 'd30' => '1–30 days', 'd60' => '31–60 days', 'd90' => '61–90 days', 'd90p' => 'Over 90 days'];

    public function __construct(private readonly CompanyContext $context) {}

    /**
     * Who owes what, by how late it is.
     */
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('invoices.view'), 403);

        $rows = [];
        foreach (Invoice::query()->forCurrentCompany()->open()->get() as $invoice) {
            $late = $invoice->due_date->lt(today()) ? (int) $invoice->due_date->diffInDays(today()) : 0;
            $bucket = match (true) {
                $late === 0 => 'current', $late <= 30 => 'd30', $late <= 60 => 'd60', $late <= 90 => 'd90', default => 'd90p'
            };
            $key = $invoice->customer_id ?? 0;
            $rows[$key] ??= ['customer_id' => $key, 'name' => $invoice->customer_name ?? 'Walk-in', 'total' => 0.0] + array_fill_keys(array_keys(self::BUCKETS), 0.0);
            $rows[$key][$bucket] += $invoice->balance();
            $rows[$key]['total'] += $invoice->balance();
        }

        $rows = collect($rows)->sortByDesc('total')->values();
        $totals = array_fill_keys([...array_keys(self::BUCKETS), 'total'], 0.0);
        foreach ($rows as $row) {
            foreach ($totals as $k => $v) {
                $totals[$k] += $row[$k];
            }
        }

        return view('sales.receivables.index', ['rows' => $rows, 'totals' => $totals, 'buckets' => self::BUCKETS]);
    }

    public function statement(Request $request, Customer $customer)
    {
        abort_unless($request->user()->can('invoices.view'), 403);
        $profile = CustomerProfile::query()->where('company_id', $this->context->id())->where('customer_id', $customer->id)->firstOrFail();

        return Pdf::loadView('sales.receivables.statement', [
            'company' => $this->context->current(), 'customer' => $customer, 'profile' => $profile,
            'open' => Invoice::query()->forCurrentCompany()->where('customer_id', $customer->id)->open()->orderBy('due_date')->get(),
            'payments' => Payment::query()->forCurrentCompany()->where('customer_id', $customer->id)->whereDate('paid_on', '>=', today()->subDays(90))->orderBy('paid_on')->get(),
            'credit' => Receivables::unallocated($profile), 'owed' => Receivables::owed($profile),
        ])->setPaper('a4')->stream("Statement {$profile->code}.pdf");
    }
}
