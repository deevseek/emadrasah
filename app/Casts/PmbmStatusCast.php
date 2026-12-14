<?php

declare(strict_types=1);

namespace App\Casts;

use App\Enums\PmbmStatus;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

class PmbmStatusCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null) {
            return null;
        }

        return PmbmStatus::tryFrom((string) $value) ?? PmbmStatus::Legacy;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        return $value instanceof PmbmStatus ? $value->value : $value;
    }
}
