<?php

namespace Tests\Feature\Tickets;

use App\Models\User;
use App\Modules\Tickets\Models\Ticket;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\Concerns\ReadsXlsx;
use Tests\TestCase;

abstract class TicketTestCase extends TestCase
{
    use BuildsTenants, ReadsXlsx, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    protected function staff(string $role, string $company = 'BGT'): User
    {
        $user = User::factory()->create();
        $this->company($company)->addMember($user, $role, $this->branchOf($company, 'JKT'));

        return $user->refresh();
    }

    protected function employee(string $company = 'BGT'): User
    {
        return $this->userWith([$company => [Role::Sales, 'JKT']]);
    }

    protected function it(): User
    {
        return $this->staff('custom_it_staff');
    }

    /** @return array<string, mixed> */
    protected function payload(array $override = []): array
    {
        return $override + ['title' => 'Laptop tidak bisa menyala', 'category' => 'pc', 'priority' => 'high', 'description' => 'Layar hitam sejak pagi.', 'location' => 'Lantai 2', 'contact_phone' => '081234567890'];
    }

    protected function createTicket(User $by, array $override = [], string $company = 'BGT'): Ticket
    {
        $this->actingAs($by)->post(route('tickets.store'), $this->payload($override))->assertSessionHasNoErrors();

        return $this->inCompany($company, fn () => Ticket::query()->latest('id')->firstOrFail());
    }

    protected function fresh(Ticket $ticket, string $company = 'BGT'): Ticket
    {
        return $this->inCompany($company, fn () => Ticket::query()->with('events')->findOrFail($ticket->id));
    }
}
