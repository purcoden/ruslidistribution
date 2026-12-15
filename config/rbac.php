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
        'suppliers' => ['Suppliers', 'vcud'],
        'customers' => ['Customers', 'vcud'],
        'users' => ['Users & Roles', 'vcud'],
        'companies' => ['Companies & settings', 'vu'],
        'activity' => ['Activity log', 've'],
    ],

    // built-in role => [module => action letters]. Administrator always holds every permission and is locked.
    'roles' => [
        'administrator' => ['dashboard' => 'v', 'products' => 'vcudk', 'suppliers' => 'vcud', 'customers' => 'vcud', 'users' => 'vcud', 'companies' => 'vu', 'activity' => 've'],
    ],
];
