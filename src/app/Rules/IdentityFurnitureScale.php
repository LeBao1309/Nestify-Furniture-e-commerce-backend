<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class IdentityFurnitureScale implements ValidationRule
{
    private const EPSILON = 0.000001;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_numeric($value) || abs((float) $value - 1.0) > self::EPSILON) {
            $fail('Khách hàng không được thay đổi tỉ lệ của nội thất trong Room Planner.');
        }
    }
}
