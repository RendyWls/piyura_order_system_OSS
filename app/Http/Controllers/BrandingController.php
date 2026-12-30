<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class BrandingController extends Controller
{
    private const SIZES = [16, 32, 48, 96, 144, 152, 167, 180, 192, 512];

    public function manifest(string $slug): JsonResponse
    {
        $tenant = Tenant::query()->where('slug', $slug)->firstOrFail();
        $manifest = json_decode(file_get_contents(public_path('manifest.json')), true);
        $manifest['name'] = $tenant->name;
        $manifest['short_name'] = mb_substr($tenant->name, 0, 12);

        if ($tenant->logo_path) {
            $manifest['icons'] = [];
            foreach ([16, 32, 48, 96, 144, 192, 512] as $size) {
                $manifest['icons'][] = [
                    'src' => $this->iconUrl($tenant, $size),
                    'sizes' => "{$size}x{$size}",
                    'type' => 'image/png',
                    'purpose' => 'any',
                ];
            }
            $manifest['icons'][] = [
                'src' => $this->iconUrl($tenant, 512, 'maskable'),
                'sizes' => '512x512',
                'type' => 'image/png',
                'purpose' => 'maskable',
            ];
            foreach ($manifest['shortcuts'] ?? [] as $index => $shortcut) {
                $manifest['shortcuts'][$index]['icons'] = [[
                    'src' => $this->iconUrl($tenant, 96), 'sizes' => '96x96', 'type' => 'image/png',
                ]];
            }
        }

        return response()->json($manifest, 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'no-cache',
        ]);
    }

    public function icon(string $slug, int $size, string $variant): Response
    {
        abort_unless(in_array($size, self::SIZES, true), 404);
        $tenant = Tenant::query()->where('slug', $slug)->firstOrFail();
        $version = $tenant->iconVersion();
        $png = null;
        if ($version) {
            $disk = Storage::disk('local');
            $cachePath = "brand-icons/{$tenant->id}/{$version}/{$size}-{$variant}.png";
            $png = $disk->exists($cachePath) ? $disk->get($cachePath) : $this->renderIcon($tenant->logo_path, $size, $variant);
            if ($png !== null && ! $disk->exists($cachePath)) {
                $disk->put($cachePath, $png);
            }
        }

        if ($png !== null) {
            return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400']);
        }

        $fallback = $variant === 'maskable' ? 'icon-512-maskable.png' : (
            in_array($size, [152, 167, 180], true) ? "apple-touch-icon-{$size}.png" : "icon-{$size}.png"
        );
        return response()->file(public_path("icons/{$fallback}"), [
            'Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=60',
        ]);
    }

    private function iconUrl(Tenant $tenant, int $size, string $variant = 'any'): string
    {
        return route('branding.icon', [
            'slug' => $tenant->slug, 'size' => $size, 'variant' => $variant, 'v' => $tenant->iconVersion(),
        ], false);
    }

    private function renderIcon(string $path, int $size, string $variant): ?string
    {
        if (! extension_loaded('gd') || ! Storage::disk('public')->exists($path)) {
            return null;
        }
        $bytes = Storage::disk('public')->get($path);
        $dimensions = $bytes ? @getimagesizefromstring($bytes) : false;
        if (! $dimensions || $dimensions[0] * $dimensions[1] > 25000000) {
            return null;
        }
        $source = @imagecreatefromstring($bytes);
        if (! $source) {
            return null;
        }
        $canvas = imagecreatetruecolor($size, $size);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = ($size * ($variant === 'maskable' ? 0.72 : 0.88)) / max($width, $height);
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));
        imagecopyresampled($canvas, $source, (int) (($size - $w) / 2), (int) (($size - $h) / 2), 0, 0, $w, $h, $width, $height);
        ob_start();
        imagepng($canvas);
        return ob_get_clean() ?: null;
    }
}
