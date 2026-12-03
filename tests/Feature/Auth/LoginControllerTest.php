<?php

namespace Tests\Feature\Auth;

use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_renders_for_guest(): void
    {
        $response = $this->get(route('login'));

        $response->assertOk();
        $response->assertSeeText('Masuk ke Akun');
    }

    public function test_active_user_can_login_and_redirects_to_dashboard(): void
    {
        $user = User::factory()->create([
            'email' => 'pegawai@workrate.test',
            'password' => 'rahasia123',
            'is_active' => true,
        ]);

        $response = $this->post(route('login.store'), [
            'email' => 'pegawai@workrate.test',
            'password' => 'rahasia123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_rejects_wrong_password(): void
    {
        User::factory()->create([
            'email' => 'pegawai@workrate.test',
            'password' => 'rahasia123',
            'is_active' => true,
        ]);

        $response = $this->from(route('login'))->post(route('login.store'), [
            'email' => 'pegawai@workrate.test',
            'password' => 'salah-total',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors([
            'email' => 'Email atau kata sandi tidak sesuai.',
        ]);
        $this->assertGuest();
    }

    public function test_login_rejects_inactive_user_even_with_valid_password(): void
    {
        User::factory()->inactive()->create([
            'email' => 'nonaktif@workrate.test',
            'password' => 'rahasia123',
        ]);

        $response = $this->from(route('login'))->post(route('login.store'), [
            'email' => 'nonaktif@workrate.test',
            'password' => 'rahasia123',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors([
            'email' => 'Akun Anda berstatus nonaktif. Hubungi administrator untuk mengaktifkan kembali.',
        ]);
        $this->assertGuest();
    }

    public function test_login_requires_email_and_password_in_indonesian(): void
    {
        $response = $this->from(route('login'))->post(route('login.store'), []);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors([
            'email' => 'alamat email wajib diisi.',
            'password' => 'kata sandi wajib diisi.',
        ]);
        $this->assertGuest();
    }

    public function test_authenticated_user_can_logout(): void
    {
        $user = User::factory()->create([
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)->post(route('logout'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('success', 'Anda telah keluar dari sistem.');
        $this->assertGuest();
    }

    public function test_public_registration_routes_are_not_available(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', [])->assertNotFound();
    }
}
