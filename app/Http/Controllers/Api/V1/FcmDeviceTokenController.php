<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RegisterFcmTokenRequest;
use App\Models\FcmDeviceToken;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class FcmDeviceTokenController extends Controller
{
    public function register(RegisterFcmTokenRequest $request): mixed
    {
        $data = $request->validated();
        $token = FcmDeviceToken::where('token', $data['token'])->first();
        if ($token === null) {
            $token = new FcmDeviceToken(['token' => $data['token']]);
        }
        $token->fill([
            'id_pengguna' => $request->user()->id_pengguna,
            'platform' => $data['platform'],
            'device_id' => $data['device_id'] ?? null,
            'last_seen_at' => now(),
            'revoked_at' => null,
        ])->save();

        return ApiResponse::success('Token FCM berhasil didaftarkan', null);
    }

    public function revoke(Request $request): mixed
    {
        $request->validate(['token' => ['required', 'string', 'max:512']]);
        FcmDeviceToken::where('id_pengguna', $request->user()->id_pengguna)
            ->where('token', $request->string('token')->toString())
            ->update(['revoked_at' => now()]);

        return ApiResponse::success('Token FCM berhasil dicabut', null);
    }
}
