<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1\Concerns;

trait ApiResponse
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $meta
     */
    protected function ok(mixed $data = null, string $message = 'Permintaan berhasil.', array $meta = []): array
    {
        return ['data' => $data, 'message' => $message, 'meta' => $meta];
    }

    /**
     * @param  array<string, mixed>  $errors
     */
    protected function error(string $message, int $status = 400, array $errors = [], string $code = 'BAD_REQUEST'): array
    {
        return [
            'message' => $message,
            'code' => $code,
            'errors' => $errors,
        ];
    }
}