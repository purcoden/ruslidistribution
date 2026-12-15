<?php

/*
|--------------------------------------------------------------------------
| Default access matrix
|--------------------------------------------------------------------------
|
| Used by RolePermissionSeeder to create permissions and roles in every company.
| Once seeded, access is stored in the database and can be changed per company
| on the Roles & permissions screen. To add a module, add it to 'modules'.
|
| Permission names: "{module}.{action}". Actions: view, create, update, delete, approve, export, costs.
| Matrix letters: v c u d a e k. "costs" = may see purchase prices and average cost.
| Stock: create = draft transfers, adjustments and counts, and count; update = send and receive transfers;
| approve = approve adjustments and counts.
| Purchasing: create = draft purchase orders; update = send orders, landed costs, supplier returns;
| delete = cancel and close orders; approve = approve orders above the limit. Receiving goods needs
| purchasing.view + stock.update.
| Labels: view = print labels and clear the reprint list; update = manage label templates.
| Prices & credit: view = price levels, special prices and customer credit; update = change them and payment terms.
| Sales orders: create = take orders; update = change open orders; delete = cancel; approve = approve orders held
| for credit or a price below cost.
| Deliveries: create = pick and dispatch. Invoices: create = issue credit notes and record payments.
| POS: view = open the till; create = make sales.
| Data import: create = import products, suppliers or customers from a spreadsheet (also needs that module's
| create permission).
|
*/

return [
    'actions' => [
        'v' => 'view',
        'c' => 'create',
        'u' => 'update',
        'd' => 'delete',
        'a' => 'approve',
        'e' => 'export',
        'k' => 'costs',
    ],

    // module => [label, available actions]
    'modules' => [
        'dashboard' => ['Dashboard', 'v'],
        'products' => ['Products', 'vcudk'],
        'stock' => ['Stock', 'vcua'],
        'purchasing' => ['Purchasing', 'vcuda'],
        'suppliers' => ['Suppliers', 'vcud'],
        'customers' => ['Customers', 'vcud'],
        'pricing' => ['Prices & credit', 'vu'],
        'orders' => ['Sales orders', 'vcuda'],
        'deliveries' => ['Deliveries', 'vc'],
        'invoices' => ['Invoices & payments', 'vcd'],
        'pos' => ['POS', 'vc'],
        'labels' => ['Labels', 'vu'],
        'imports' => ['Data import', 'c'],
        'users' => ['Users & Roles', 'vcud'],
        'companies' => ['Companies & settings', 'vu'],
        'activity' => ['Activity log', 've'],
    ],

    // built-in role => [module => action letters]. Administrator always holds every permission and is locked.
    'roles' => [
        'administrator' => ['dashboard' => 'v', 'products' => 'vcudk', 'stock' => 'vcua', 'purchasing' => 'vcuda', 'suppliers' => 'vcud', 'customers' => 'vcud', 'pricing' => 'vu', 'orders' => 'vcuda', 'deliveries' => 'vc', 'invoices' => 'vcd', 'pos' => 'vc', 'labels' => 'vu', 'imports' => 'c', 'users' => 'vcud', 'companies' => 'vu', 'activity' => 've'],
        'purchasing' => ['dashboard' => 'v', 'products' => 'vk', 'stock' => 'v', 'purchasing' => 'vcud', 'suppliers' => 'vcu'],
        'warehouse' => ['dashboard' => 'v', 'products' => 'v', 'stock' => 'vcu', 'purchasing' => 'v', 'orders' => 'v', 'deliveries' => 'vc', 'labels' => 'v'],
        'sales' => ['dashboard' => 'v', 'products' => 'v', 'stock' => 'v', 'customers' => 'vcu', 'pricing' => 'v', 'orders' => 'vcu', 'invoices' => 'v'],
        'finance' => ['dashboard' => 'v', 'products' => 'v', 'customers' => 'v', 'pricing' => 'v', 'orders' => 'va', 'invoices' => 'vcd'],
        'cashier' => ['products' => 'v', 'stock' => 'v', 'customers' => 'v', 'pos' => 'vc'],
    ],
];
