<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    public function test_user_can_login_with_valid_credentials(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'username' => 'owner',
            'password' => 'powergym-owner-dev',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.username', 'owner')
            ->assertJsonPath('data.user.role.nama_role', 'Owner')
            ->assertJsonMissingPath('data.user.password');

        $this->assertNotEmpty($response->json('data.token'));
    }

    public function test_login_rejects_invalid_credentials_without_revealing_which_value_is_wrong(): void
    {
        $this->postJson('/api/v1/auth/login', [
            'username' => 'owner',
            'password' => 'incorrect-password',
        ])->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Username atau password tidak valid')
            ->assertJsonPath('data', null)
            ->assertJsonPath('errors', null);

        $this->postJson('/api/v1/auth/login', [
            'username' => 'unknown-user',
            'password' => 'incorrect-password',
        ])->assertUnauthorized()
            ->assertJsonPath('message', 'Username atau password tidak valid');
    }

    public function test_login_requires_username_and_password(): void
    {
        $this->postJson('/api/v1/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['errors' => ['username', 'password']]);
    }

    public function test_authenticated_user_can_view_profile(): void
    {
        $token = $this->loginAs('admin1', 'powergym-admin-dev');

        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.username', 'admin1')
            ->assertJsonPath('data.user.role.nama_role', 'Admin')
            ->assertJsonMissingPath('data.user.password');
    }

    public function test_profile_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('success', false);
    }

    public function test_authenticated_user_can_update_only_their_own_profile(): void
    {
        $admin = Pengguna::where('username', 'admin1')->firstOrFail();

        $this->actingAs($admin, 'sanctum')->putJson('/api/v1/auth/me', [
            'nama_lengkap' => 'Admin Updated',
            'username' => 'admin-updated',
            'email' => 'admin-updated@example.test',
            'id_role' => 1,
        ])->assertOk()->assertJsonPath('data.user.username', 'admin-updated')->assertJsonMissingPath('data.user.password');

        $this->assertSame('Admin', $admin->fresh()->load('role')->role->nama_role);
        $admin->update(['username' => 'admin1', 'nama_lengkap' => 'Administrator', 'email' => null]);
    }

    public function test_change_password_requires_current_password_and_revokes_all_tokens(): void
    {
        $kasir = Pengguna::where('username', 'kasir1')->firstOrFail();
        $firstToken = $this->loginAs('kasir1', 'powergym-kasir-dev');
        $secondToken = $this->loginAs('kasir1', 'powergym-kasir-dev');

        $this->withToken($firstToken)->postJson('/api/v1/auth/change-password', [
            'current_password' => 'wrong-password', 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123',
        ])->assertUnprocessable();

        $this->withToken($firstToken)->postJson('/api/v1/auth/change-password', [
            'current_password' => 'powergym-kasir-dev', 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123',
        ])->assertOk()->assertJsonMissingPath('data.password')->assertJsonMissingPath('data.token');

        $this->assertTrue(Hash::check('new-password-123', $kasir->fresh()->password));
        $this->assertNull(PersonalAccessToken::findToken($firstToken));
        $this->assertNull(PersonalAccessToken::findToken($secondToken));
        $kasir->update(['password' => 'powergym-kasir-dev']);
    }

    public function test_password_change_clears_required_password_change_flag(): void
    {
        $kasir = Pengguna::where('username', 'kasir1')->firstOrFail();
        $kasir->update(['wajib_ganti_password' => true]);
        $token = $this->loginAs('kasir1', 'powergym-kasir-dev');

        $this->withToken($token)->postJson('/api/v1/auth/change-password', [
            'current_password' => 'powergym-kasir-dev',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertOk();

        $this->assertFalse((bool) $kasir->fresh()->wajib_ganti_password);
        $kasir->update(['password' => 'powergym-kasir-dev', 'wajib_ganti_password' => false]);
    }

    public function test_required_password_change_does_not_require_current_password(): void
    {
        $kasir = Pengguna::where('username', 'kasir1')->firstOrFail();
        $kasir->update(['wajib_ganti_password' => true]);
        $token = $this->loginAs('kasir1', 'powergym-kasir-dev');

        $this->withToken($token)->postJson('/api/v1/auth/change-password', [
            'password' => 'new-password-456',
            'password_confirmation' => 'new-password-456',
        ])->assertOk();

        $this->assertFalse((bool) $kasir->fresh()->wajib_ganti_password);
        $this->assertNull(PersonalAccessToken::findToken($token));
        $kasir->update(['password' => 'powergym-kasir-dev', 'wajib_ganti_password' => false]);
    }

    public function test_normal_password_change_still_requires_current_password(): void
    {
        $kasir = Pengguna::where('username', 'kasir1')->firstOrFail();
        $kasir->update(['wajib_ganti_password' => false]);
        $token = $this->loginAs('kasir1', 'powergym-kasir-dev');

        $this->withToken($token)->postJson('/api/v1/auth/change-password', [
            'password' => 'new-password-456',
            'password_confirmation' => 'new-password-456',
        ])->assertUnprocessable()->assertJsonStructure(['errors' => ['current_password']]);
    }

    public function test_self_service_password_validation_requires_confirmation_and_minimum_length(): void
    {
        $this->actingAs(Pengguna::where('username', 'owner')->firstOrFail(), 'sanctum')->postJson('/api/v1/auth/change-password', [
            'current_password' => 'powergym-owner-dev', 'password' => 'short', 'password_confirmation' => 'different',
        ])->assertUnprocessable()->assertJsonStructure(['errors' => ['password']]);
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $firstToken = $this->loginAs('kasir1', 'powergym-kasir-dev');
        $secondToken = $this->loginAs('kasir1', 'powergym-kasir-dev');
        $this->assertNotSame($firstToken, $secondToken);

        $this->postJson('/api/v1/auth/logout', [], ['Authorization' => 'Bearer '.$firstToken])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertNull(PersonalAccessToken::findToken($firstToken));

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer '.$firstToken])->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/auth/me', ['HTTP_AUTHORIZATION' => 'Bearer '.$secondToken])
            ->assertOk();
    }

    public function test_owner_admin_and_kasir_roles_are_authorized_by_role_middleware(): void
    {
        Route::middleware(['auth:sanctum', 'role:Owner'])->get('/api/v1/test/owner-only', fn () => response()->json([
            'success' => true,
        ]));

        $this->actingAs(Pengguna::where('username', 'owner')->firstOrFail(), 'sanctum')
            ->getJson('/api/v1/test/owner-only')
            ->assertOk();

        $this->actingAs(Pengguna::where('username', 'admin1')->firstOrFail(), 'sanctum')
            ->getJson('/api/v1/test/owner-only')
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Tidak memiliki hak akses');

        Route::middleware(['auth:sanctum', 'role:Admin,Kasir'])->get('/api/v1/test/admin-or-kasir', fn () => response()->json([
            'success' => true,
        ]));

        foreach ([['admin1', 'powergym-admin-dev'], ['kasir1', 'powergym-kasir-dev']] as [$username, $password]) {
            $this->actingAs(Pengguna::where('username', $username)->firstOrFail(), 'sanctum')
                ->getJson('/api/v1/test/admin-or-kasir')
                ->assertOk();
        }
    }

    private function loginAs(string $username, string $password): string
    {
        return (string) $this->postJson('/api/v1/auth/login', compact('username', 'password'))
            ->assertOk()
            ->json('data.token');
    }
}
