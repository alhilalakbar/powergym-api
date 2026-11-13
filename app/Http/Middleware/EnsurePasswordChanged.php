<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $allowed = ($request->isMethod('GET') && $request->path() === 'api/v1/auth/me')
            || $request->path() === 'api/v1/auth/change-password'
            || $request->path() === 'api/v1/auth/logout';

        if ($user?->wajib_ganti_password && ! $allowed) {
            return response()->json([
                'success' => false,
                'message' => 'Anda wajib mengganti password sebelum melanjutkan.',
                'data' => null,
                'errors' => ['code' => ['password_change_required']],
                'meta' => null,
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
