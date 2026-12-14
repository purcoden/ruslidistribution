<?php

namespace Tests\Feature\Tenancy;

use App\Modules\Organization\Models\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class CompanyScopeTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    public function test_queries_only_see_the_active_company(): void
    {
        $bgt = $this->context()->using($this->company('BGT'), fn () => Branch::query()->pluck('code', 'name'));
        $bnx = $this->context()->using($this->company('BNX'), fn () => Branch::query()->pluck('code', 'name'));

        $this->assertEqualsCanonicalizing(['Jakarta', 'Surabaya', 'Semarang', 'Medan'], $bgt->keys()->all());
        $this->assertEqualsCanonicalizing(['Jakarta', 'Surabaya'], $bnx->keys()->all());
    }

    public function test_without_a_company_context_nothing_is_readable(): void
    {
        $this->assertSame(0, Branch::query()->count());
        $this->assertNull(Branch::query()->first());
    }

    public function test_unscoped_block_sees_every_company(): void
    {
        $count = $this->context()->unscoped(fn () => Branch::query()->count());

        $this->assertSame(8, $count);
    }

    public function test_company_id_is_filled_from_the_active_company(): void
    {
        $branch = $this->context()->using($this->company('TTL'), fn () => Branch::query()->create([
            'code' => 'BDG',
            'name' => 'Bandung',
        ]));

        $this->assertSame($this->company('TTL')->id, $branch->company_id);
    }

    public function test_creating_for_another_company_is_rejected(): void
    {
        $this->expectException(LogicException::class);

        $this->context()->using($this->company('BGT'), function () {
            $branch = new Branch(['code' => 'XXX', 'name' => 'Salah perusahaan']);
            $branch->company_id = $this->company('BNX')->id;
            $branch->save();
        });
    }

    public function test_creating_without_a_company_context_is_rejected(): void
    {
        $this->expectException(LogicException::class);

        Branch::query()->create(['code' => 'XXX', 'name' => 'Tanpa konteks']);
    }

    public function test_moving_a_row_to_another_company_is_rejected(): void
    {
        $this->expectException(LogicException::class);

        $this->context()->using($this->company('BGT'), function () {
            $branch = Branch::query()->firstOrFail();
            $branch->company_id = $this->company('BNX')->id;
            $branch->save();
        });
    }

    public function test_context_is_restored_after_using(): void
    {
        $this->context()->set($this->company('BGT'));

        $this->context()->using($this->company('BNX'), function () {
            $this->assertSame($this->company('BNX')->id, $this->context()->id());
        });

        $this->assertSame($this->company('BGT')->id, $this->context()->id());
    }
}
