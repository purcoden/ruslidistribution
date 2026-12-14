<?php

namespace Tests\Feature\Messenger;

use App\Models\User;
use App\Modules\Messenger\Models\MessengerTask;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

abstract class MessengerTestCase extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
        Storage::fake('local');
    }

    /** @param list<string> $companies */
    protected function messenger(array $companies = ['BGT'], string $branch = 'JKT'): User
    {
        $user = User::factory()->create();

        foreach ($companies as $code) {
            $this->company($code)->addMember($user, 'custom_messenger', $this->branchOf($code, $branch));
        }

        return $user->refresh();
    }

    protected function staff(string $role, string $company = 'BGT'): User
    {
        $user = User::factory()->create();
        $this->company($company)->addMember($user, $role, $this->branchOf($company, 'JKT'));

        return $user->refresh();
    }

    protected function sales(string $company = 'BGT'): User
    {
        return $this->userWith([$company => [Role::Sales, 'JKT']]);
    }

    protected function supervisor(string $company = 'BGT'): User
    {
        return $this->userWith([$company => [Role::Supervisor, 'JKT']]);
    }

    protected function manager(string $company = 'BGT'): User
    {
        return $this->userWith([$company => [Role::Manager, 'JKT']]);
    }

    /** @return array<string, mixed> */
    protected function payload(array $override = []): array
    {
        return $override + [
            'title' => 'Antar DO PT Samudra', 'kind' => 'document', 'priority' => 'normal', 'due_date' => now()->format('Y-m-d'), 'due_time' => '23:00', 'notes' => 'Hubungi PIC dulu',
            'stops' => [['name' => 'PT Samudra Niaga', 'address' => 'Jl. Yos Sudarso 1', 'items' => 'DO No. 123'], ['name' => 'Bank Mandiri KCP Priok']],
            'proof' => ['photo' => '1', 'receiver' => '1'],
        ];
    }

    protected function createTask(User $by, array $override = [], string $company = 'BGT'): MessengerTask
    {
        $this->actingAs($by)->post(route('messenger.store'), $this->payload($override))->assertSessionHasNoErrors();

        return $this->inCompany($company, fn () => MessengerTask::query()->with('stops')->latest('id')->firstOrFail());
    }

    protected function assigned(User $messenger, array $override = [], string $company = 'BGT'): MessengerTask
    {
        $task = $this->createTask($this->supervisor($company), ['assignee_id' => $messenger->id] + $override, $company);

        return $task;
    }

    /** @return array<string, mixed> */
    protected function cp(string $type, array $extra = []): array
    {
        return $extra + ['type' => $type, 'uuid' => (string) Str::uuid(), 'lat' => -6.12, 'lng' => 106.88, 'accuracy_m' => 12];
    }

    protected function checkpoint(User $user, MessengerTask $task, string $type, array $extra = [])
    {
        return $this->actingAs($user)->post(route('messenger.checkpoint', $task->id), $this->cp($type, $extra), ['Accept' => 'application/json']);
    }
}
