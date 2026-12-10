<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;

/**
 * Site icon at fixed root URLs (/favicon.ico, /favicon-96x96.png, ...), made from the
 * favicon uploaded under Pengaturan Situs (or the logo). Google Search only shows a
 * favicon it can crawl at a stable URL, square and a multiple of 48px, so every size is
 * resized onto a square canvas here and cached on disk per uploaded file.
 */
class FaviconController extends Controller
{
    public const SIZES = ['favicon.ico' => 48, 'favicon-96x96.png' => 96, 'favicon-192x192.png' => 192, 'apple-touch-icon.png' => 180];

    public function __invoke(string $file)
    {
        $size = self::SIZES[$file] ?? abort(404);
        $source = static::source();

        // Nothing uploaded and no logo: the bundled SVG icon.
        if (! $source) {
            return response()->file(public_path('favicon.svg'), ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=86400']);
        }

        $disk = Storage::disk('public');
        $path = 'favicons/'.md5($source.'|'.$disk->lastModified($source)).'-'.$size.'.png';
        if (! $disk->exists($path)) {
            $png = $this->resize($disk->get($source), $size);
            if ($png === null) {
                return redirect(storage_url($source));
            }
            $disk->put($path, $png);
        }

        return response($disk->get($path), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /** Uploaded favicon, else the logo; null when neither exists on disk. */
    public static function source(): ?string
    {
        foreach (['favicon', 'logo'] as $key) {
            $path = setting($key);
            if (filled($path) && Storage::disk('public')->exists($path)) {
                return $path;
            }
        }

        return null;
    }

    /** Short token that changes when the icon is replaced, so browsers fetch the new one. */
    public static function version(): string
    {
        $source = static::source();

        return $source ? substr(md5($source), 0, 8) : 'svg';
    }

    private function resize(string $bytes, int $size): ?string
    {
        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = $size / max($w, $h);
        $tw = max(1, (int) round($w * $scale));
        $th = max(1, (int) round($h * $scale));

        // Transparent square canvas; a non-square image is centred rather than stretched.
        $dst = imagecreatetruecolor($size, $size);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        imagealphablending($dst, true);
        imagecopyresampled($dst, $src, intdiv($size - $tw, 2), intdiv($size - $th, 2), 0, 0, $tw, $th, $w, $h);

        ob_start();
        imagepng($dst, null, 9);
        $png = ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);

        return $png;
    }
}
