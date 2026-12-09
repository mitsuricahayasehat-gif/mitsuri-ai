<?php

namespace App\Support;

use App\Models\Campaign;
use App\Models\ContentPlan;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ContentValidation
{
    public static function validate(array $data): void
    {
        $validator = Validator::make($data, [
            'brand_id' => ['required', 'integer', 'exists:brands,id'],
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255'],
            'content_plan_id' => ['nullable', 'integer'],
            'campaign_id' => ['nullable', 'integer'],
            'content_type' => [
                'required', 'in:promotion,education,brand_awareness,engagement,testimonial',
            ],
            'format' => ['required', 'in:image,carousel,video,reels,story,text'],
            'target_platforms' => ['required', 'array', 'min:1'],
            'target_platforms.*' => [
                'required', 'in:instagram_feed,instagram_story,instagram_reels,threads',
            ],
            'planned_date' => ['nullable', 'date'],
        ]);

        $validator->after(function ($validator) use ($data) {
            $brandId = $data['brand_id'] ?? null;

            if (! $brandId) {
                return;
            }

            if (! empty($data['content_plan_id'])) {
                $valid = ContentPlan::query()
                    ->whereKey($data['content_plan_id'])
                    ->where('brand_id', $brandId)
                    ->exists();

                if (! $valid) {
                    $validator->errors()->add(
                        'content_plan_id',
                        'Content Plan tidak sesuai dengan Brand.'
                    );
                }
            }

            if (! empty($data['campaign_id'])) {
                $valid = Campaign::query()
                    ->whereKey($data['campaign_id'])
                    ->where('brand_id', $brandId)
                    ->exists();

                if (! $valid) {
                    $validator->errors()->add(
                        'campaign_id',
                        'Campaign tidak sesuai dengan Brand.'
                    );
                }
            }
        });

        $validator->validate();
    }
}
