<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Finds, fetches and checks product images for a bulk import.
 *
 * Images can come from:
 *  - a ZIP uploaded with the spreadsheet: either listed by filename in the
 *    "images" column, or matched automatically by SKU (RICE-5.jpg, RICE-5_2.jpg …);
 *  - https:// links listed in the "images" column.
 *
 * Every image is verified to be a real JPEG/PNG/WebP no larger than config lincare.product_images.max_kb.
 * Files inside the ZIP are read in memory; the ZIP is never extracted to disk.
 */
class ImportImageResolver
{
    public const MAX_PER_PRODUCT = 8;
    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];
    private const MIME_EXT = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    private ?ZipArchive $zip = null;

    /** @var array<string, string> lower-case basename => entry name inside the ZIP */
    private array $index = [];

    /** Largest photo allowed, in kilobytes (config lincare.product_images.max_kb). */
    public static function maxKb(): int
    {
        return (int) config("lincare.product_images.max_kb", 4096);
    }

    public static function maxBytes(): int
    {
        return self::maxKb() * 1024;
    }

    /** e.g. "4 MB" or "500 KB". */
    public static function maxLabel(): string
    {
        $kb = self::maxKb();

        return $kb >= 1024 ? rtrim(rtrim(number_format($kb / 1024, 1), "0"), ".")." MB" : $kb." KB";
    }

    /**
     * Validation rule for admin photo uploads: the file's actual bytes must decode
     * as a JPEG, PNG or WebP picture. A script or program renamed to .jpg fails here
     * whatever name or type the browser claimed.
     */
    public static function realImageRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (! $value instanceof \Illuminate\Http\UploadedFile) {
                return;
            }
            $info = @getimagesize($value->getRealPath());
            if (! $info || ! isset(self::MIME_EXT[$info['mime'] ?? '']) || $info[0] < 1 || $info[1] < 1) {
                $fail('"'.$value->getClientOriginalName().'" is not a real JPG, PNG or WebP picture.');
            }
        };
    }

    public function __construct(?string $zipAbsolutePath = null)
    {
        if (! $zipAbsolutePath) {
            return;
        }

        $zip = new ZipArchive;
        if ($zip->open($zipAbsolutePath, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('The images ZIP file could not be opened. Re-create it and upload again.');
        }
        $this->zip = $zip;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            $base = basename(str_replace('\\', '/', $name));
            if ($base === '' || str_ends_with($name, '/') || str_starts_with($base, '.') || str_contains($name, '__MACOSX')) {
                continue;
            }
            if (in_array(Str::lower(pathinfo($base, PATHINFO_EXTENSION)), self::EXTENSIONS, true)) {
                $this->index[Str::lower($base)] ??= $name;
            }
        }
    }

    public function __destruct()
    {
        $this->zip?->close();
    }

    public function hasZip(): bool
    {
        return $this->zip !== null;
    }

    /** @return list<string> */
    public static function parse(?string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\s*[|;\n]\s*/', (string) $value))));
    }

    /**
     * ZIP filenames that belong to a SKU by naming convention:
     * SKU.jpg first, then SKU_2.jpg, SKU_3.jpg … (case-insensitive).
     *
     * @return list<string>
     */
    public function autoMatch(string $sku): array
    {
        $sku = Str::lower($sku);
        $found = [];
        foreach (array_keys($this->index) as $base) {
            $stem = pathinfo($base, PATHINFO_FILENAME);
            if ($stem === $sku) {
                $found[$base] = 1;
            } elseif (preg_match('/^'.preg_quote($sku, '/').'_(\d{1,2})$/', $stem, $m)) {
                $found[$base] = (int) $m[1];
            }
        }
        asort($found);

        // Return the filenames as they appear in the ZIP (original capitalisation).
        return array_map(
            fn ($base) => basename(str_replace('\\', '/', $this->index[$base])),
            array_slice(array_keys($found), 0, self::MAX_PER_PRODUCT)
        );
    }

    /** @return list<string> problems with the listed image references (no downloads yet) */
    public function check(array $tokens): array
    {
        $errors = [];
        if (count($tokens) > self::MAX_PER_PRODUCT) {
            $errors[] = 'At most '.self::MAX_PER_PRODUCT.' images per product.';
        }

        foreach ($tokens as $token) {
            if (self::isUrl($token)) {
                if (! filter_var($token, FILTER_VALIDATE_URL)) {
                    $errors[] = "Image link \"{$token}\" is not a valid web address.";
                }
                continue;
            }
            if (preg_match('#^[a-z]+://#i', $token)) {
                $errors[] = "Image \"{$token}\" must be an http(s) link or a filename from the ZIP.";
                continue;
            }
            if (! in_array(Str::lower(pathinfo($token, PATHINFO_EXTENSION)), self::EXTENSIONS, true)) {
                $errors[] = "Image \"{$token}\" must be a .jpg, .jpeg, .png or .webp file.";
                continue;
            }
            if (! $this->zip) {
                $errors[] = "Image \"{$token}\" is a filename, but no images ZIP was uploaded with this import.";
            } elseif (! isset($this->index[Str::lower(basename($token))])) {
                $errors[] = "Image \"{$token}\" was not found in the uploaded ZIP.";
            }
        }

        return $errors;
    }

    /**
     * Fetch and verify one image.
     *
     * @return array{bytes: string, ext: string}
     */
    public function fetch(string $token): array
    {
        $bytes = self::isUrl($token) ? $this->download($token) : $this->fromZip($token);

        if (strlen($bytes) > self::maxBytes()) {
            throw new RuntimeException("Image \"{$token}\" is larger than ".self::maxLabel().".");
        }
        $info = @getimagesizefromstring($bytes);
        $ext = $info ? (self::MIME_EXT[$info['mime']] ?? null) : null;
        if (! $ext) {
            throw new RuntimeException("\"{$token}\" is not a valid JPG, PNG or WebP image.");
        }

        return ['bytes' => $bytes, 'ext' => $ext];
    }

    /** Save verified image bytes to public storage and return the stored path. */
    public static function store(string $sku, array $image): string
    {
        $path = 'products/'.Str::slug($sku).'-'.Str::lower(Str::random(8)).'.'.$image['ext'];
        Storage::disk('public')->put($path, $image['bytes']);

        return $path;
    }

    public static function isUrl(string $token): bool
    {
        return (bool) preg_match('#^https?://#i', $token);
    }

    private function fromZip(string $token): string
    {
        $entry = $this->index[Str::lower(basename($token))] ?? null;
        if (! $this->zip || ! $entry) {
            throw new RuntimeException("Image \"{$token}\" was not found in the uploaded ZIP.");
        }
        $stat = $this->zip->statName($entry);
        if ($stat && $stat['size'] > self::maxBytes()) {
            throw new RuntimeException("Image \"{$token}\" is larger than ".self::maxLabel().".");
        }
        $bytes = $this->zip->getFromName($entry);
        if ($bytes === false) {
            throw new RuntimeException("Image \"{$token}\" could not be read from the ZIP.");
        }

        return $bytes;
    }

    private function download(string $url): string
    {
        self::assertPublicHost($url);

        $response = Http::timeout(20)->connectTimeout(8)
            ->withHeaders(['Accept' => 'image/*'])
            ->withOptions([
                'allow_redirects' => [
                    'max' => 3,
                    'protocols' => ['http', 'https'],
                    'on_redirect' => fn ($request, $response, $uri) => self::assertPublicHost((string) $uri),
                ],
            ])
            ->get($url);

        if (! $response->successful()) {
            throw new RuntimeException("Image link \"{$url}\" could not be downloaded (HTTP {$response->status()}).");
        }
        if ((int) $response->header('Content-Length') > self::maxBytes()) {
            throw new RuntimeException("Image link \"{$url}\" is larger than ".self::maxLabel().".");
        }

        return $response->body();
    }

    /** Refuse links to private / internal network addresses. */
    private static function assertPublicHost(string $url): void
    {
        $host = parse_url($url, PHP_URL_HOST);
        $ips = $host ? (filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: [])) : [];

        if ($ips === []) {
            throw new RuntimeException("Image link \"{$url}\": the website could not be found.");
        }
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException("Image link \"{$url}\" points to a private network address and was refused.");
            }
        }
    }
}
