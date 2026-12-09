<?php

namespace App\Support;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ContentPlanValidation
{
    public static function validate(array $data): array
    {
        $categories = [
            'promotion',
            'education',
            'brand_awareness',
            'engagement',
            'testimonial',
        ];

        $platforms = [
            'instagram_feed',
            'instagram_story',
            'instagram_reels',
            'threads',
        ];

        $rules = [
            'brand_id' => ['required', 'integer', 'exists:brands,id'],
            'name' => ['required', 'string', 'max:255'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'platforms' => ['required', 'array', 'min:1'],
            'platforms.*' => ['required', 'string', 'in:' . implode(',', $platforms)],
            'content_mix' => ['required', 'array', 'size:5'],
            'posting_frequency' => ['required', 'array', 'size:4'],
        ];

        foreach ($categories as $category) {
            $rules["content_mix.$category"] = [
                'required', 'integer', 'between:0,100',
            ];
        }

        foreach ($platforms as $platform) {
            $rules["posting_frequency.$platform"] = [
                'required', 'integer', 'min:0',
            ];
        }

        $validator = Validator::make($data, $rules);

        $validator->after(function ($validator) use ($data, $categories, $platforms) {
            $mix = $data['content_mix'] ?? null;

            if (is_array($mix)) {
                $keys = array_keys($mix);
                sort($keys);

                $expected = $categories;
                sort($expected);

                if ($keys !== $expected) {
                    $validator->errors()->add(
                        'content_mix',
                        'Content Mix harus memiliki tepat lima kategori.'
                    );
                } elseif (collect($mix)->every(
                    fn ($value) => filter_var(
                        (string) $value,
                        FILTER_VALIDATE_INT
                    ) !== false && (int) $value >= 0 && (int) $value <= 100
                )) {
                    $total = array_sum(array_map('intval', $mix));

                    if ($total !== 100) {
                        $validator->errors()->add(
                            'content_mix',
                            "Total Content Mix harus 100%. Saat ini {$total}%."
                        );
                    }
                }
            }

            $frequency = $data['posting_frequency'] ?? null;

            if (is_array($frequency)) {
                $keys = array_keys($frequency);
                sort($keys);

                $expected = $platforms;
                sort($expected);

                if ($keys !== $expected) {
                    $validator->errors()->add(
                        'posting_frequency',
                        'Frekuensi posting harus memiliki empat platform.'
                    );
                }
            }
        });

        return $validator->validate();
    }
}
