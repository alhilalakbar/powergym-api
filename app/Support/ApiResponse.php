<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

final class ApiResponse
{
    /**
     * @param mixed $data
     * @param mixed $errors
     * @param mixed $meta
     */
    public static function success(
        string $message,
        mixed $data = null,
        mixed $meta = null,
        int $status = 200,
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
            'errors' => null,
            'meta' => $meta,
        ], $status);
    }

    /**
     * @param mixed $errors
     * @param mixed $data
     * @param mixed $meta
     */
    public static function error(
        string $message,
        mixed $errors = null,
        int $status = 400,
        mixed $data = null,
        mixed $meta = null,
    ): JsonResponse {
        return response()->json([
            'success' => false,
            'message' => $message,
            'data' => $data,
            'errors' => $errors,
            'meta' => $meta,
        ], $status);
    }
}
