<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

abstract class Controller
{
    /**
     * 统一成功响应
     */
    protected function success($data = null, string $message = 'ok', int $code = 0): JsonResponse
    {
        return response()->json([
            'code' => $code,
            'message' => $message,
            'data' => $data,
        ]);
    }

    /**
     * 统一失败响应
     */
    protected function error(string $message = 'error', int $code = 1, int $httpStatus = 400): JsonResponse
    {
        return response()->json([
            'code' => $code,
            'message' => $message,
            'data' => null,
        ], $httpStatus);
    }
}
