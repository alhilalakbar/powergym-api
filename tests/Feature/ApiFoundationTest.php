<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiFoundationTest extends TestCase
{
    public function test_api_health_endpoint_uses_versioned_response_envelope(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'API siap digunakan',
                'data' => ['version' => 'v1'],
                'errors' => null,
                'meta' => null,
            ]);
    }

    public function test_protected_profile_endpoint_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJson([
                'success' => false,
                'message' => 'Belum terautentikasi',
                'data' => null,
                'errors' => null,
                'meta' => null,
            ]);
    }
}
