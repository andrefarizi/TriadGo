<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToReadFile;

/**
 * Serves images from the private bucket. Only reached when public/uploads does not have the file.
 */
class UploadController extends Controller
{
    private const TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'];

    public function __invoke(string $folder, string $name)
    {
        try {
            $image = Storage::disk('uploads')->get("{$folder}/{$name}");
        } catch (UnableToReadFile) {
            $image = null;
        }
        abort_if($image === null, 404);

        // A new upload always gets a new name, so browsers may keep the image
        return response($image, 200, [
            'Content-Type' => self::TYPES[strtolower(pathinfo($name, PATHINFO_EXTENSION))],
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
