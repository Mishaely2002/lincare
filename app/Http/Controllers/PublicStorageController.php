<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves product, category and promotion pictures from the "public" disk
 * (storage/app/public) for hosts where `php artisan storage:link` cannot create
 * the public/storage symbolic link.
 *
 * When the link exists the web server delivers those files itself and this
 * controller is never reached. It only ever reads storage/app/public, only
 * returns real images, and refuses anything else, so nothing from the private
 * storage directory (storage/app/private, logs, sessions, imports) is exposed.
 */
class PublicStorageController extends Controller
{
    private const IMAGE_TYPES = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
        'webp' => 'image/webp', 'gif' => 'image/gif',
    ];

    public function __invoke(string $path): BinaryFileResponse
    {
        // Plain relative paths only: no "..", no hidden files, no odd characters.
        abort_unless(preg_match('#^[A-Za-z0-9_\-]+(/[A-Za-z0-9_\-][A-Za-z0-9_\-.]*)*$#', $path) === 1, 404);
        abort_if(str_contains($path, '..'), 404);

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        abort_unless(isset(self::IMAGE_TYPES[$ext]), 404);

        $root = realpath(Storage::disk('public')->path(''));
        $file = realpath(Storage::disk('public')->path($path));
        abort_unless($root && $file && is_file($file) && str_starts_with($file, $root.DIRECTORY_SEPARATOR), 404);

        // The bytes must really be an image of the type the name claims.
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file);
        abort_unless($mime === self::IMAGE_TYPES[$ext], 404);

        return response()->file($file, [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=604800',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
