<?php

namespace Tests\Feature\Auth;

use App\Domain\Identity\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_page_renders_for_guest(): void
    {
        $response = $this->get(route('password.request'));

        $response->assertOk();
        $response->assertSeeText('Lupa Kata Sandi');
    }

    public function test_reset_link_can_be_requested_for_existing_user(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'hrd@workrate.test',
        ]);

        $response = $this->from(route('password.request'))->post(route('password.email'), [
            'email' => 'hrd@workrate.test',
        ]);

        $response->assertRedirect(route('password.request'));
        $response->assertSessionHas('status', 'Tautan atur ulang kata sandi telah dikirim ke email Anda jika akun terdaftar.');
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'hrd@workrate.test',
            'password' => 'sandilama123',
        ]);

        $this->post(route('password.email'), ['email' => 'hrd@workrate.test']);

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });

        $this->assertNotNull($token);

        $response = $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'hrd@workrate.test',
            'password' => 'sandibaru123',
            'password_confirmation' => 'sandibaru123',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('success', 'Kata sandi Anda berhasil diatur ulang. Silakan masuk dengan kata sandi baru.');
        $this->assertTrue(Hash::check('sandibaru123', $user->fresh()->password));
    }
}
