<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1\Concerns;

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

trait Paginates
{
    /**
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @param  class-string  $resourceClass
     * @return array<string, mixed>
     */
    protected function paginated($query, Request $request, string $resourceClass, int $defaultPerPage = 15): array
    {
        $perPage = (int) $request->integer('per_page', $defaultPerPage);
        $perPage = max(1, min($perPage, 100));
        $page = max(1, (int) $request->integer('page', 1));

        /** @var LengthAwarePaginator $result */
        $result = $query->paginate($perPage, ['*'], 'page', $page);

        $items = $result->getCollection()->map(fn ($model): object => new $resourceClass($model))->values();

        return [
            'data' => $items,
            'meta' => ['pagination' => $this->paginationMeta($result)],
        ];
    }

    protected function paginationMeta(LengthAwarePaginator $result): array
    {
        $to = $result->currentPage() * $result->perPage();

        return [
            'current_page' => $result->currentPage(),
            'per_page' => $result->perPage(),
            'total' => $result->total(),
            'last_page' => $result->lastPage(),
            'from' => max(0, $to - $result->perPage() + 1),
            'to' => min($to, $result->total()),
        ];
    }
}
