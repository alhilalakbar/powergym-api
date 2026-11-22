<?php

namespace Tests\Feature;

use App\Models\FcmDeviceToken;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FcmDeviceTokenApiTest extends TestCase
{
    use DatabaseTransactions;

    public function test_user_can_register_update_and_revoke_only_own_token(): void
    {
        $roles = DB::table('role')->pluck('id_role', 'nama_role');
        $owner = Pengguna::create(['id_role' => $roles['Owner'], 'username' => 'fcm-owner-'.uniqid(), 'password' => Hash::make('password'), 'nama_lengkap' => 'FCM Owner']);
        $other = Pengguna::create(['id_role' => $roles['Owner'], 'username' => 'fcm-other-'.uniqid(), 'password' => Hash::make('password'), 'nama_lengkap' => 'FCM Other']);

        $this->actingAs($owner, 'sanctum')->postJson('/api/v1/notifications/device-token', [
            'token' => 'token-one', 'platform' => 'android', 'device_id' => 'device-one',
        ])->assertOk();
        $this->assertDatabaseHas('fcm_device_tokens', ['token' => 'token-one', 'id_pengguna' => $owner->id_pengguna, 'revoked_at' => null]);

        $this->actingAs($other, 'sanctum')->deleteJson('/api/v1/notifications/device-token', ['token' => 'token-one'])->assertOk();
        $this->assertDatabaseHas('fcm_device_tokens', ['token' => 'token-one', 'id_pengguna' => $owner->id_pengguna, 'revoked_at' => null]);

        $this->actingAs($owner, 'sanctum')->deleteJson('/api/v1/notifications/device-token', ['token' => 'token-one'])->assertOk();
        $this->assertDatabaseMissing('fcm_device_tokens', ['token' => 'token-one', 'revoked_at' => null]);
    }
}
