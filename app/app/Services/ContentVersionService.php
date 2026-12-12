<?php

namespace App\Services;

use App\Models\Content;
use App\Models\ContentVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContentVersionService
{
    public function create(Content $content, array $data): ContentVersion
    {
        $validated = validator($data, [
            "source" => ["required", "in:manual,ai"],
            "headline" => ["nullable", "string", "max:255"],
            "caption" => ["nullable", "string"],
            "script" => ["nullable", "string"],
            "visual_brief" => ["nullable", "string"],
            "call_to_action" => ["nullable", "string"],
            "hashtags" => ["nullable", "array"],
            "hashtags.*" => ["string", "max:100"],
            "platform_overrides" => ["nullable", "array"],
            "platform_overrides.*" => ["array"],
            "ai_metadata" => ["nullable", "array"],
            "language" => ["required", "in:id,en"],
            "created_by" => ["sometimes", "nullable", "integer", "exists:users,id"],
        ])->validate();

        if (
            blank($validated["caption"] ?? null) &&
            blank($validated["script"] ?? null) &&
            blank($validated["visual_brief"] ?? null)
        ) {
            throw ValidationException::withMessages([
                "caption" => "Isi minimal caption, script, atau visual brief.",
            ]);
        }

        return DB::transaction(function () use ($content, $validated) {
            $lockedContent = Content::query()
                ->whereKey($content->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($lockedContent->status, [
                "approved",
                "scheduled",
                "published",
            ], true)) {
                throw ValidationException::withMessages([
                    "content" => "Konten yang sudah approved atau dipublikasikan tidak dapat direvisi melalui editor ini.",
                ]);
            }

            $nextVersion = (int) $lockedContent->versions()
                ->max("version_number") + 1;

            $version = $lockedContent->versions()->create([
                ...$validated,
                "version_number" => $nextVersion,
                "created_by" => array_key_exists("created_by", $validated)
                    ? $validated["created_by"]
                    : auth()->id(),
            ]);

            $lockedContent->update([
                "status" => "in_review",
            ]);

            return $version;
        }, 3);
    }
}
