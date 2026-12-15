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
        'users' => ['Users & Roles', 'vcud'],
        'companies' => ['Companies & settings', 'vu'],
        'activity' => ['Activity log', 've'],
    ],

    // built-in role => [module => action letters]. Administrator always holds every permission and is locked.
    'roles' => [
        'administrator' => ['dashboard' => 'v', 'products' => 'vcudk', 'stock' => 'vcua', 'purchasing' => 'vcuda', 'suppliers' => 'vcud', 'customers' => 'vcud', 'users' => 'vcud', 'companies' => 'vu', 'activity' => 've'],
        'purchasing' => ['dashboard' => 'v', 'products' => 'vk', 'stock' => 'v', 'purchasing' => 'vcud', 'suppliers' => 'vcu'],
        'warehouse' => ['dashboard' => 'v', 'products' => 'v', 'stock' => 'vcu', 'purchasing' => 'v'],
    ],
];
