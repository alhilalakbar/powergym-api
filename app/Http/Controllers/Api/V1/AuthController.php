<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ChangeOwnPasswordRequest;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\UpdateOwnProfileRequest;
use App\Http\Resources\PenggunaResource;
use App\Models\Pengguna;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function login(LoginRequest $request): Response|JsonResponse
    {
        $pengguna = Pengguna::query()
            ->with('role')
            ->where('username', $request->string('username')->toString())
            ->first();

        if ($pengguna === null || ! Hash::check($request->string('password')->toString(), $pengguna->password)) {
            return ApiResponse::error('Username atau password tidak valid', status: Response::HTTP_UNAUTHORIZED);
        }

        $token = $pengguna->createToken('power-gym-client')->plainTextToken;

        return ApiResponse::success('Login berhasil', [
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => new PenggunaResource($pengguna),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success('Data pengguna berhasil diambil', [
            'user' => new PenggunaResource($request->user()->load('role')),
        ]);
    }

    public function updateOwnProfile(UpdateOwnProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->update($request->validated());

        return ApiResponse::success('Profil berhasil diperbarui', [
            'user' => new PenggunaResource($user->fresh()->load('role')),
        ]);
    }

    public function changeOwnPassword(ChangeOwnPasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->wajib_ganti_password
            && ! Hash::check($request->string('current_password')->toString(), $user->password)) {
            return ApiResponse::error('Password lama tidak valid', status: Response::HTTP_UNPROCESSABLE_ENTITY, errors: [
                'current_password' => ['Password lama tidak valid.'],
            ]);
        }

        $user->update([
            'password' => $request->string('password')->toString(),
            'wajib_ganti_password' => false,
        ]);
        $user->tokens()->delete();

        return ApiResponse::success('Password berhasil diubah. Silakan login kembali.');
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->bearerToken();

        if ($token !== null) {
            PersonalAccessToken::findToken($token)?->delete();
        }

        return ApiResponse::success('Logout berhasil');
    }
}
