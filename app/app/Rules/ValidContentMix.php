<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidContentMix implements ValidationRule
{
    public function validate(
        string $attribute,
        mixed $value,
        Closure $fail
    ): void {
        $categories = [
            'promotion',
            'education',
            'brand_awareness',
            'engagement',
            'testimonial',
        ];

        if (!is_array($value)) {
            $fail('Content Mix harus berupa data persentase.');
            return;
        }

        if (
            count($value) !== count($categories) ||
            array_diff(array_keys($value), $categories) ||
            array_diff($categories, array_keys($value))
        ) {
            $fail('Content Mix harus memiliki lima kategori yang valid.');
            return;
        }

        $total = 0;

        foreach ($categories as $category) {
            $percentage = $value[$category];

            if (
                !is_numeric($percentage) ||
                filter_var(
                    (string) $percentage,
                    FILTER_VALIDATE_INT
                ) === false ||
                (int) $percentage < 0 ||
                (int) $percentage > 100
            ) {
                $fail("Persentase {$category} harus bilangan bulat 0–100.");
                return;
            }

            $total += (int) $percentage;
        }

        if ($total !== 100) {
            $fail("Total Content Mix harus 100%. Saat ini {$total}%.");
        }
    }
}
