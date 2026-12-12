<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Handles drawn signatures sent by the browser as a PNG data URL.
 * The image is checked, flattened onto white and saved in PRIVATE storage (never in /public).
 */
class SignatureStore
{
    private const MAX_BYTES = 600000;      // decoded image
    private const MAX_WIDTH = 2400;
    private const MAX_HEIGHT = 1200;

    /**
     * @return string PNG bytes (white background)
     *
     * @throws ValidationException
     */
    public static function normalise(?string $dataUrl, string $field = 'signature', string $message = 'Please sign in the signature box.'): string
    {
        $fail = fn (?string $m = null) => throw ValidationException::withMessages([$field => $m ?? $message]);

        if (! is_string($dataUrl) || ! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=\s]+)$#', $dataUrl, $m)) {
            $fail();
        }

        $bytes = base64_decode(preg_replace('/\s+/', '', $m[1]), true);
        if ($bytes === false || $bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            $fail('The signature is not valid. Please clear it and sign again.');
        }

        $info = @getimagesizefromstring($bytes);
        if (! $info || $info[2] !== IMAGETYPE_PNG || $info[0] > self::MAX_WIDTH || $info[1] > self::MAX_HEIGHT || $info[0] < 20 || $info[1] < 20) {
            $fail('The signature is not valid. Please clear it and sign again.');
        }

        // Without the GD extension the image cannot be inspected further; it is stored as received.
        if (! function_exists('imagecreatefromstring')) {
            return $bytes;
        }

        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            $fail('The signature is not valid. Please clear it and sign again.');
        }

        [$w, $h] = [imagesx($src), imagesy($src)];
        $out = imagecreatetruecolor($w, $h);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagealphablending($out, true);
        imagecopy($out, $src, 0, 0, 0, 0, $w, $h);
        imagedestroy($src);

        // Reject an empty (all white) board.
        $inked = false;
        for ($y = 0; $y < $h && ! $inked; $y += 2) {
            for ($x = 0; $x < $w; $x += 2) {
                if ((imagecolorat($out, $x, $y) & 0xFFFFFF) !== 0xFFFFFF) {
                    $inked = true;
                    break;
                }
            }
        }
        if (! $inked) {
            imagedestroy($out);
            $fail();
        }

        ob_start();
        imagepng($out, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($out);

        return $png;
    }

    public static function put(string $path, string $png): string
    {
        Storage::disk('local')->put($path, $png);

        return $path;
    }

    /** data: URI for embedding in the PDF, or null when there is no signature. */
    public static function dataUri(?string $path): ?string
    {
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode(Storage::disk('local')->get($path));
    }
}
