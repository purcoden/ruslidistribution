<?php

namespace App\Console\Commands;

use Database\Seeders\OrderProgressSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('demo:orders {email* : Email of one or more web store accounts, each in its own shop}')]
#[Description('Add a demo order at every step of the order progress to your own web store account (local only)')]
class DemoOrders extends Command
{
    public function handle(OrderProgressSeeder $seeder): int
    {
        $seeder->setContainer($this->laravel)->setCommand($this)(['emails' => array_values(array_unique($this->argument('email')))]);

        return self::SUCCESS;
    }
}
