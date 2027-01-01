<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginQuickAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_quick_access_shows_placeholder_and_only_active_matching_roles(): void
    {
        config(['app.demo_mode' => true, 'app.expo_quick_login' => true]);

        User::create([
            'name' => 'Admin Penjualan',
            'email' => 'sales@paperbag.test',
            'role' => 'sales',
            'password' => 'PaperbagDemo!2026',
            'active' => true,
        ]);
        User::create([
            'name' => 'Petugas Gudang',
            'email' => 'clerk@paperbag.test',
            'role' => 'clerk',
            'password' => 'PaperbagDemo!2026',
            'active' => true,
        ]);
        User::create([
            'name' => 'Admin Nonaktif',
            'email' => 'admin@paperbag.test',
            'role' => 'admin',
            'password' => 'PaperbagDemo!2026',
            'active' => false,
        ]);
        User::create([
            'name' => 'Role Tidak Cocok',
            'email' => 'warehouse@paperbag.test',
            'role' => 'operator',
            'password' => 'PaperbagDemo!2026',
            'active' => true,
        ]);

        $response = $this->get('/login')->assertOk();
        $html = $response->getContent();

        $response->assertSee('Akses Cepat Peran');
        $response->assertSee('<option value="" selected disabled hidden>Pilih peran</option>', false);
        $response->assertSee('<option value="sales">'.Access::ROLES['sales'].'</option>', false);
        $response->assertSee('<option value="clerk">'.Access::ROLES['clerk'].'</option>', false);
        $response->assertDontSee('<option value="admin">', false);
        $response->assertDontSee('<option value="warehouse">', false);
        $response->assertDontSee('<option value="operator">', false);
        $response->assertDontSee('<option value="leader">', false);
        $response->assertDontSee('Pilih peran operasional');

        preg_match('/<select id="quick-role-select"[^>]*>(.*?)<\/select>/s', $html, $selectMatch);
        $this->assertNotEmpty($selectMatch[1] ?? '');
        preg_match_all('/<option\b[^>]*>/', $selectMatch[1], $optionMatches);
        $this->assertCount(3, $optionMatches[0]);
    }

    public function test_quick_access_hidden_when_disabled_or_no_matching_users(): void
    {
        User::create([
            'name' => 'Admin Penjualan',
            'email' => 'sales@paperbag.test',
            'role' => 'sales',
            'password' => 'PaperbagDemo!2026',
            'active' => true,
        ]);

        config(['app.demo_mode' => false, 'app.expo_quick_login' => false]);
        $this->get('/login')
            ->assertOk()
            ->assertDontSee('Akses Cepat Peran')
            ->assertDontSee('quick-role-select');

        User::query()->delete();
        config(['app.demo_mode' => true, 'app.expo_quick_login' => true]);
        $this->get('/login')
            ->assertOk()
            ->assertDontSee('Akses Cepat Peran')
            ->assertDontSee('quick-role-select');
    }

    public function test_standard_email_and_password_login_still_works_and_rejects_empty(): void
    {
        $user = User::create([
            'name' => 'Admin Penjualan',
            'email' => 'sales@paperbag.test',
            'role' => 'sales',
            'password' => 'Rahasia!2026',
            'active' => true,
        ]);

        $this->post('/login', ['email' => '', 'password' => ''])
            ->assertSessionHasErrors(['email', 'password']);
        $this->assertGuest();

        $this->post('/login', ['email' => 'sales@paperbag.test', 'password' => 'salah'])
            ->assertSessionHasErrors(['email']);
        $this->assertGuest();

        $this->post('/login', ['email' => 'sales@paperbag.test', 'password' => 'Rahasia!2026'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }
}
