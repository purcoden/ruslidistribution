<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Modules\Notifications\Models\NotificationMute;
use App\Modules\Notifications\Support\NotificationTypes;
use App\Modules\Notifications\Support\Notifier;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class NotificationRulesTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private function user(): User
    {
        $this->seedTenants();

        return $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
    }

    private function notify(User $u, string $type): int
    {
        return $this->inCompany('BGT', fn () => app(Notifier::class)->send($u, $type, 'Judul', 'Isi', '/x'));
    }

    public function test_settings_page_lists_every_type_and_locks_required_ones(): void
    {
        $user = $this->user();

        $response = $this->actingAs($user)->get(route('notifications.settings'))->assertOk()->assertSee('Aturan notifikasi')->assertSee('Balasan WhatsApp')->assertSee('Wajib aktif');

        foreach (NotificationTypes::ALL as $type => $meta) {
            $response->assertSee('value="'.$type.'"', false);
        }
        $this->get(route('notifications.index'))->assertSee('Aturan notifikasi');
    }

    public function test_muted_types_are_not_delivered_but_others_are(): void
    {
        $user = $this->user();

        $this->actingAs($user)->put(route('notifications.settings.update'), ['enabled' => array_values(array_diff(array_keys(NotificationTypes::ALL), ['wa_reply', 'task_assigned']))])
            ->assertSessionHas('status', 'Aturan notifikasi disimpan.');

        $this->assertSame(0, $this->notify($user, 'wa_reply'));
        $this->assertSame(0, $this->notify($user, 'task_assigned'));
        $this->assertSame(1, $this->notify($user, 'lead_assigned'));
        $this->assertSame(1, $user->notifications()->count());
    }

    public function test_required_types_cannot_be_muted_even_if_unchecked_in_a_crafted_request(): void
    {
        $user = $this->user();

        $this->actingAs($user)->put(route('notifications.settings.update'), ['enabled' => []])->assertSessionHasNoErrors();

        $muted = NotificationMute::query()->where('user_id', $user->id)->pluck('type')->all();
        $this->assertNotContains('quotation_approval', $muted);
        $this->assertNotContains('visit_approval', $muted);
        $this->assertContains('wa_reply', $muted);
        $this->assertSame(1, $this->notify($user, 'quotation_approval'));
    }

    public function test_saving_again_replaces_previous_choices_and_muting_is_per_user(): void
    {
        $a = $this->user();
        $b = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);

        $this->actingAs($a)->put(route('notifications.settings.update'), ['enabled' => []]);
        $this->actingAs($a)->put(route('notifications.settings.update'), ['enabled' => array_keys(NotificationTypes::ALL)]);

        $this->assertSame(0, NotificationMute::query()->where('user_id', $a->id)->count());
        $this->assertSame(1, $this->notify($b, 'wa_reply'));

        $this->actingAs($b)->put(route('notifications.settings.update'), ['enabled' => []]);
        $this->assertSame(0, $this->notify($b, 'wa_reply'));
        $this->assertSame(1, $this->notify($a, 'wa_reply'));
    }

    public function test_guests_cannot_open_the_settings(): void
    {
        $this->get(route('notifications.settings'))->assertRedirect(route('login'));
    }

    public function test_every_type_the_app_sends_is_listed_in_the_rules(): void
    {
        $found = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Modules'))) as $file) {
            if (str_ends_with((string) $file, '.php') && preg_match_all("/->send\([^;]*?,\s*'([a-z_]+)',\s*'/s", (string) file_get_contents((string) $file), $m)) {
                $found = array_merge($found, $m[1]);
            }
        }

        $this->assertNotEmpty($found);
        $this->assertSame([], array_values(array_diff(array_unique($found), array_keys(NotificationTypes::ALL))), 'Jenis notifikasi belum terdaftar di NotificationTypes.');
    }

    public function test_inbox_can_be_filtered_by_category(): void
    {
        $user = $this->user();
        $this->notify($user, 'wa_reply');
        $this->notify($user, 'lead_assigned');

        $this->actingAs($user)->get(route('notifications.index'))->assertOk()->assertSee('Campaign &amp; WhatsApp', false)->assertSee('Lead &amp; task', false);
        $response = $this->get(route('notifications.index', ['cat' => 'Lead & task']))->assertOk();
        $this->assertSame(1, $response->viewData('notifications')->total());
        $this->assertSame('lead_assigned', $response->viewData('notifications')->first()->data['type']);

        $this->get(route('notifications.index', ['cat' => 'Dokumen']))->assertSee('Tidak ada notifikasi di kategori ini.');
        $this->get(route('notifications.index', ['cat' => 'Ngawur']))->assertSessionHasErrors('cat');
    }
}
