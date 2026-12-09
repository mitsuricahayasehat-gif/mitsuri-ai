<?php

namespace App\Services\AI;

use App\Models\Content;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AIContentOutputValidator
{
    public function validate(
        Content $content,
        array $result
    ): array {
        $platforms = array_values(
            array_unique($content->target_platforms ?? [])
        );

        $supportedPlatforms = [
            'instagram_feed',
            'instagram_story',
            'instagram_reels',
            'threads',
        ];

        if (
            empty($platforms) ||
            array_diff($platforms, $supportedPlatforms)
        ) {
            throw ValidationException::withMessages([
                'target_platforms' =>
                    'Target platform kosong atau tidak didukung.',
            ]);
        }

        $rules = [
            'headline' => [
                'required', 'string', 'max:255',
            ],

            'caption' => [
                'required', 'string',
            ],

            'script' => [
                'nullable', 'string',
            ],

            'visual_brief' => [
                'required', 'string',
            ],

            'call_to_action' => [
                'required', 'string',
            ],

            'hashtags' => [
                'required', 'array', 'min:1',
            ],

            'hashtags.*' => [
                'required', 'string', 'max:100',
            ],

            'platform_overrides' => [
                'required',
                'array:' . implode(',', $platforms),
            ],

            'language' => [
                'required', 'in:id',
            ],
        ];

        foreach ($platforms as $platform) {
            $key = "platform_overrides.$platform";

            $rules[$key] = [
                'required',
                'array:headline,caption,script,visual_brief,call_to_action,hashtags',
            ];

            $rules["$key.headline"] = [
                'required', 'string', 'max:255',
            ];

            $rules["$key.caption"] = [
                'required', 'string',
            ];

            $rules["$key.script"] = [
                'nullable', 'string',
            ];

            $rules["$key.visual_brief"] = [
                'required', 'string',
            ];

            $rules["$key.call_to_action"] = [
                'required', 'string',
            ];

            $rules["$key.hashtags"] = [
                'present', 'array',
            ];

            $rules["$key.hashtags.*"] = [
                'required', 'string', 'max:100',
            ];

            if ($platform === 'instagram_reels') {
                $rules["$key.script"] = [
                    'required', 'string',
                ];

                $rules['script'] = [
                    'required', 'string',
                ];
            }

            if (in_array($platform, [
                'instagram_feed',
                'instagram_reels',
            ], true)) {
                $rules["$key.hashtags"] = [
                    'required', 'array', 'min:1',
                ];
            }
        }

        $validated = Validator::make(
            $result,
            $rules
        )->validate();

        $validated['hashtags'] =
            $this->normalizeHashtags(
                $validated['hashtags']
            );

        foreach ($platforms as $platform) {
            $validated['platform_overrides'][$platform]['hashtags'] =
                $this->normalizeHashtags(
                    $validated['platform_overrides'][$platform]['hashtags']
                );

            if (
                in_array($platform, [
                    'instagram_feed',
                    'instagram_reels',
                ], true) &&
                empty($validated['platform_overrides'][$platform]['hashtags'])
            ) {
                throw ValidationException::withMessages([
                    "platform_overrides.$platform.hashtags" =>
                        'Hashtag valid wajib tersedia.',
                ]);
            }
        }

        if (empty($validated['hashtags'])) {
            throw ValidationException::withMessages([
                'hashtags' => 'Hashtag valid wajib tersedia.',
            ]);
        }

        return $validated;
    }

    private function normalizeHashtags(
        array $hashtags
    ): array {
        $normalized = [];

        foreach ($hashtags as $tag) {
            $tag = ltrim(trim($tag), '#');
            $tag = preg_replace('/\s+/u', '', $tag);

            if (
                $tag !== '' &&
                preg_match('/^[\p{L}\p{N}_]+$/u', $tag)
            ) {
                $normalized[] = '#' . $tag;
            }
        }

        return array_values(
            array_unique($normalized)
        );
    }
}
