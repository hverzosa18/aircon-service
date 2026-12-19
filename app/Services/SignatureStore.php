<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Saves signature-pad PNGs to the private disk. */
class SignatureStore
{
    public function store(string $dataUrl, string $prefix): string
    {
        if (! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            throw new InvalidArgumentException('Signature must be a PNG data URL.');
        }

        $png = base64_decode($m[1], true);

        if ($png === false || strlen($png) > 500_000 || ! str_starts_with($png, "\x89PNG")) {
            throw new InvalidArgumentException('Signature image is invalid.');
        }

        $path = "signatures/{$prefix}-".Str::random(16).'.png';
        Storage::disk('local')->put($path, $png);

        return $path;
    }

    /** Inline data URI for showing a stored signature (e.g. on the receipt). */
    public function dataUri(?string $path): ?string
    {
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode(Storage::disk('local')->get($path));
    }
}
