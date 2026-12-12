<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentImage extends Model
{
    protected $fillable = [
        "content_version_id",
        "provider",
        "model",
        "prompt",
        "disk",
        "path",
        "width",
        "height",
        "mime_type",
        "file_size",
        "status",
        "is_selected",
        "metadata",
    ];

    protected function casts(): array
    {
        return [
            "is_selected" => "boolean",
            "metadata" => "array",
        ];
    }

    public function contentVersion(): BelongsTo
    {
        return $this->belongsTo(ContentVersion::class);
    }
}
