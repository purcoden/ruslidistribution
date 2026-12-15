<?php

namespace Tests\Unit;

use App\Support\RbacDefaults;
use Tests\TestCase;

class RbacDefaultsTest extends TestCase
{
    public function test_permissions_are_built_from_the_module_matrix(): void
    {
        $this->assertSame([
            'dashboard.view',
            'products.view', 'products.create', 'products.update', 'products.delete', 'products.costs',
            'stock.view', 'stock.create', 'stock.update', 'stock.approve',
            'purchasing.view', 'purchasing.create', 'purchasing.update', 'purchasing.delete', 'purchasing.approve',
            'suppliers.view', 'suppliers.create', 'suppliers.update', 'suppliers.delete',
            'customers.view', 'customers.create', 'customers.update', 'customers.delete',
            'pricing.view', 'pricing.update',
            'orders.view', 'orders.create', 'orders.update', 'orders.delete', 'orders.approve',
            'deliveries.view', 'deliveries.create',
            'invoices.view', 'invoices.create', 'invoices.delete',
            'pos.view', 'pos.create',
            'labels.view', 'labels.update',
            'imports.create',
            'users.view', 'users.create', 'users.update', 'users.delete',
            'companies.view', 'companies.update',
            'activity.view', 'activity.export',
        ], RbacDefaults::allPermissions());
    }

    public function test_administrator_defaults_cover_every_permission(): void
    {
        $this->assertEqualsCanonicalizing(RbacDefaults::allPermissions(), RbacDefaults::forRole('administrator'));
        $this->assertSame([], RbacDefaults::forRole('unknown'));
    }

    public function test_only_actions_used_by_a_module_become_matrix_columns(): void
    {
        $this->assertSame(['v' => 'view', 'c' => 'create', 'u' => 'update', 'd' => 'delete', 'a' => 'approve', 'e' => 'export', 'k' => 'costs'], RbacDefaults::actionsInUse());
    }
}
