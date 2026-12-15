<?php

namespace App\Http\Controllers;

use App\Models\ContentImage;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContentImageController extends Controller
{
    public function __invoke(ContentImage $contentImage): StreamedResponse
    {
        abort_unless((bool) auth()->user()?->is_admin, 403);

        if (! $contentImage->hasFile()) {
            abort(404);
        }

        $disk = $contentImage->disk ?: 'public';

        if (! Storage::disk($disk)->exists($contentImage->path)) {
            abort(404);
        }

        return Storage::disk($disk)->response(
            $contentImage->path,
            basename($contentImage->path),
            [
                'Content-Type' => $contentImage->mime_type ?: 'image/jpeg',
                'Cache-Control' => 'private, max-age=3600',
            ]
        );
    }
}
