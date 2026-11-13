<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): mixed
    {
        $user = $request->user();

        if ($user === null || ! $user->relationLoaded('role')) {
            $user?->load('role');
        }

        if ($user === null || $user->role === null || ! in_array($user->role->nama_role, $roles, true)) {
            return ApiResponse::error(
                'Tidak memiliki hak akses',
                status: Response::HTTP_FORBIDDEN,
            );
        }

        return $next($request);
    }
}
