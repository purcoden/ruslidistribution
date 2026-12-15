<?php

namespace Tests\Feature\Inventory;

use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockBatch;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\DocumentNumber;
use App\Modules\Inventory\Support\StockEntry;
use App\Modules\Inventory\Support\StockLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class StockLedgerTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    private function doc(int $companyId): StockAdjustment
    {
        return StockAdjustment::query()->forceCreate(['company_id' => $companyId, 'number' => 'X-1', 'location_id' => $this->location('WH')->id, 'reason' => 'other', 'status' => 'posted']);
    }

    public function test_receipts_update_the_moving_average_and_issues_leave_at_average(): void
    {
        $rice = $this->sku('FOOD', 'RICE');
        $this->stockIn($rice, 'WH', 10, 2.00);
        $this->stockIn($rice, 'WH', 30, 3.00);

        $this->assertSame('2.7500', $rice->refresh()->average_cost);
        $this->assertSame(40.0, $this->onHand($rice, 'WH'));

        $movements = app(StockLedger::class)->post('adjustment', $this->doc($rice->company_id), 'X-1', [new StockEntry($rice, $this->location('WH')->id, -4)]);
        $this->assertSame('-11.00', $movements[0]->value);
        $this->assertSame('36.000', $movements[0]->balance_after);
        $this->assertSame('2.7500', $rice->refresh()->average_cost);
    }

    public function test_stock_never_goes_below_zero(): void
    {
        $rice = $this->sku('FOOD', 'RICE');
        $this->stockIn($rice, 'WH', 2, 1);

        $this->expectException(ValidationException::class);
        app(StockLedger::class)->post('adjustment', $this->doc($rice->company_id), 'X-1', [new StockEntry($rice, $this->location('WH')->id, -3)]);
    }

    public function test_failed_posts_roll_back_completely(): void
    {
        $a = $this->sku('FOOD', 'A');
        $b = $this->sku('FOOD', 'B');
        $this->stockIn($a, 'WH', 5, 1);

        try {
            app(StockLedger::class)->post('adjustment', $this->doc($a->company_id), 'X-1', [
                new StockEntry($a, $this->location('WH')->id, -5),
                new StockEntry($b, $this->location('WH')->id, -1),
            ]);
            $this->fail('Expected a shortage.');
        } catch (ValidationException) {
        }

        $this->assertSame(5.0, $this->onHand($a, 'WH'));
    }

    public function test_tracked_stock_leaves_first_expiry_first(): void
    {
        $milk = $this->sku('FOOD', 'MILK', ['track_expiry' => true]);
        $late = StockBatch::resolve($milk, 'B2', '2027-06-01');
        $early = StockBatch::resolve($milk, null, '2027-01-15');
        $this->stockIn($milk, 'WH', 5, 1, $late);
        $this->stockIn($milk, 'WH', 3, 1, $early);
        $this->assertSame('EXP-20270115', $early->batch_number);

        $movements = app(StockLedger::class)->post('adjustment', $this->doc($milk->company_id), 'X-1', [new StockEntry($milk, $this->location('WH')->id, -4)]);

        $this->assertSame([[$early->id, '-3.000'], [$late->id, '-1.000']], array_map(fn ($m) => [$m->batch_id, $m->quantity], $movements));
        $this->assertSame(4.0, $this->onHand($milk, 'WH'));
    }

    public function test_tracked_stock_needs_a_batch_to_come_in(): void
    {
        $milk = $this->sku('FOOD', 'MILK', ['track_expiry' => true]);

        $this->expectException(ValidationException::class);
        $this->stockIn($milk, 'WH', 5, 1);
    }

    public function test_movements_are_append_only(): void
    {
        $rice = $this->sku('FOOD', 'RICE');
        $this->stockIn($rice, 'WH', 1, 1);
        $movement = StockMovement::query()->firstOrFail();

        $this->expectException(LogicException::class);
        $movement->update(['quantity' => 5]);
    }

    public function test_document_numbers_are_sequential_per_company_and_type(): void
    {
        $food = $this->company('FOOD');
        $numbers = DB::transaction(fn () => [DocumentNumber::next($food, 'TR'), DocumentNumber::next($food, 'TR'), DocumentNumber::next($food, 'ADJ'), DocumentNumber::next($this->company('SHOP'), 'TR')]);
        $year = now()->year;

        $this->assertSame(["FOOD-TR-{$year}-00001", "FOOD-TR-{$year}-00002", "FOOD-ADJ-{$year}-00001", "SHOP-TR-{$year}-00001"], $numbers);

    }
}
