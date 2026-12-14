<?php

namespace Tests\Feature\Account;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private const GENERIC = 'Jika email terdaftar, tautan atur ulang kata sandi sudah dikirim. Periksa kotak masuk dan folder spam.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
        PasswordRule::defaults(fn () => PasswordRule::min(12)->mixedCase()->numbers());
    }

    private function user(array $attrs = []): User
    {
        return $this->userWith(['SHOP' => Role::Administrator], $attrs + ['email' => 'rina@contoh.test']);
    }

    private function token(User $user): string
    {
        return Password::broker()->createToken($user);
    }

    public function test_login_page_links_to_the_flow_and_forms_render(): void
    {
        $this->get('/login')->assertSee('Lupa kata sandi?')->assertSee(route('password.request'), false);
        $this->get(route('password.request'))->assertOk()->assertSee('Kirim tautan');
        $this->get(route('password.reset', ['token' => 'abc', 'email' => 'rina@contoh.test']))->assertOk()->assertSee('Buat kata sandi baru')->assertSee('rina@contoh.test');
    }

    public function test_link_is_sent_only_to_active_users_with_company_access_and_the_answer_never_differs(): void
    {
        Notification::fake();
        $active = $this->user();
        $inactive = $this->user(['email' => 'nonaktif@contoh.test', 'active' => false]);
        $orphan = User::factory()->create(['email' => 'tanpa-perusahaan@contoh.test']);

        foreach ([$active->email, strtoupper($inactive->email), $orphan->email, 'tidak-ada@contoh.test'] as $email) {
            $this->post(route('password.email'), ['email' => $email])->assertSessionHas('status', self::GENERIC)->assertSessionHasNoErrors();
        }

        Notification::assertSentTo($active, ResetPasswordNotification::class);
        Notification::assertNotSentTo($inactive, ResetPasswordNotification::class);
        Notification::assertNotSentTo($orphan, ResetPasswordNotification::class);
        Notification::assertCount(1);
    }

    public function test_request_validation_and_throttling(): void
    {
        $this->post(route('password.email'), ['email' => ''])->assertSessionHasErrors('email');
        $this->post(route('password.email'), ['email' => 'bukan-email'])->assertSessionHasErrors('email');

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('password.email'), ['email' => 'siapa@contoh.test']);
        }
        $this->post(route('password.email'), ['email' => 'siapa@contoh.test'])->assertStatus(429);
    }

    public function test_the_email_contains_a_working_one_time_link(): void
    {
        $user = $this->user();
        $mail = (new ResetPasswordNotification('tok123'))->toMail($user);

        $this->assertSame('Atur ulang kata sandi Rusli Distributions', $mail->subject);
        $this->assertSame(route('password.reset', ['token' => 'tok123', 'email' => $user->email]), $mail->actionUrl);
        $this->assertStringContainsString('60 menit', implode(' ', array_map('strval', $mail->outroLines)));
    }

    public function test_reset_sets_the_password_clears_the_forced_change_and_ends_old_sessions(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->user();
        $user->forceFill(['must_change_password' => true])->save();
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $user->id, 'ip_address' => '1.1.1.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);
        $token = $this->token($user);

        $this->post(route('password.update'), ['token' => $token, 'email' => $user->email, 'password' => 'Sandi-Baru-Kuat-2026', 'password_confirmation' => 'Sandi-Baru-Kuat-2026'])
            ->assertRedirect(route('login'))->assertSessionHas('status', 'Kata sandi diganti. Silakan masuk dengan kata sandi baru.');

        $fresh = $user->fresh();
        $this->assertTrue(Hash::check('Sandi-Baru-Kuat-2026', $fresh->password));
        $this->assertFalse($fresh->must_change_password);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());

        // Token sekali pakai, dan login dengan sandi baru berhasil.
        $this->post(route('password.update'), ['token' => $token, 'email' => $user->email, 'password' => 'Sandi-Lain-Kuat-2026', 'password_confirmation' => 'Sandi-Lain-Kuat-2026'])->assertSessionHasErrors('email');
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'Sandi-Baru-Kuat-2026'])->assertRedirect(route('dashboard'));
    }

    public function test_invalid_tokens_wrong_emails_inactive_accounts_and_weak_passwords_are_refused(): void
    {
        $user = $this->user();
        $other = $this->user(['email' => 'lain@contoh.test']);
        $strong = ['password' => 'Sandi-Baru-Kuat-2026', 'password_confirmation' => 'Sandi-Baru-Kuat-2026'];
        $before = $user->password;

        $this->post(route('password.update'), ['token' => 'salah', 'email' => $user->email] + $strong)->assertSessionHasErrors('email');
        $this->post(route('password.update'), ['token' => $this->token($user), 'email' => $other->email] + $strong)->assertSessionHasErrors('email');   // token milik orang lain
        $this->post(route('password.update'), ['token' => $this->token($user), 'email' => $user->email, 'password' => 'pendek', 'password_confirmation' => 'pendek'])->assertSessionHasErrors('password');
        $this->post(route('password.update'), ['token' => $this->token($user), 'email' => $user->email, 'password' => 'Sandi-Baru-Kuat-2026', 'password_confirmation' => 'beda'])->assertSessionHasErrors('password');

        $user->forceFill(['active' => false])->save();
        $this->post(route('password.update'), ['token' => $this->token($user), 'email' => $user->email] + $strong)->assertSessionHasErrors('email');

        $this->assertSame($before, $user->fresh()->password);
    }

    public function test_a_logged_in_user_is_redirected_away_from_the_guest_pages(): void
    {
        $this->actingAs($this->user())->get(route('password.request'))->assertRedirect();
    }
}
