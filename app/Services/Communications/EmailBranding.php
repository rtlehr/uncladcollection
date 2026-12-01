<?php

namespace App\Services\Communications;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class EmailBranding
{
    public function values(): array
    {
        $settings = Schema::hasTable('site_settings');
        $get = fn (string $key, mixed $default = null) => $settings ? site_setting($key, $default) : $default;
        $color = static fn ($value, $fallback) => is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/D', $value) ? $value : $fallback;
        $name = marketplace_site_name();
        $logo = null;
        if ($get('email.show_logo', true)) {
            foreach (['branding.email_logo', 'branding.logo_horizontal'] as $key) {
                $candidate = $get($key);
                if (! is_string($candidate) || trim($candidate) === '') continue;
                if (str_starts_with($candidate, '/') && ! str_starts_with($candidate, '//')) {
                    $candidate = rtrim((string) config('app.url'), '/').$candidate;
                }
                if (filter_var($candidate, FILTER_VALIDATE_URL) && in_array(parse_url($candidate, PHP_URL_SCHEME), ['https', 'http'], true)) {
                    $logo = $candidate;
                    break;
                }
            }
        }
        return [
            'name' => $name,
            'logo' => $logo,
            'header' => $color($get('email.header_color'), $color($get('branding.primary_color'), '#171717')),
            'header_text' => $color($get('email.header_text_color'), '#ffffff'),
            'background' => $color($get('email.background_color'), '#f5f5f5'),
            'footer' => trim((string) $get('email.footer_text', '')) ?: 'This message was sent by '.$name.'.',
        ];
    }
    /** Resolve only uploaded branding files; never fetch arbitrary URLs. */
    public function inlineLogo(): ?array
    {
        if (! Schema::hasTable('site_settings') || ! site_setting('email.show_logo', true)) {
            return null;
        }

        $disk = Storage::disk('public');
        $prefix = rtrim((string) parse_url($disk->url(''), PHP_URL_PATH), '/').'/';

        foreach (['branding.email_logo', 'branding.logo_horizontal'] as $key) {
            $url = site_setting($key);
            if (! is_string($url) || $url === '') {
                continue;
            }
            $path = parse_url($url, PHP_URL_PATH);
            if (! is_string($path) || ! str_starts_with($path, $prefix)) {
                continue;
            }
            $relative = substr($path, strlen($prefix));
            if (! preg_match('~^site/branding/[a-zA-Z0-9_-]+\\.(?:png|jpe?g|webp)$~iD', $relative)) {
                continue;
            }

            try {
                if (! $disk->exists($relative) || $disk->size($relative) > 4 * 1024 * 1024) {
                    continue;
                }
                $bytes = $disk->get($relative);
                $info = is_string($bytes) ? @getimagesizefromstring($bytes) : false;
                if (! $info || $info[0] * $info[1] > 16000000) {
                    continue;
                }
                $mime = $info['mime'];
                if ($mime === 'image/webp' && function_exists('imagecreatefromstring') && function_exists('imagepng')) {
                    $image = @imagecreatefromstring($bytes);
                    if (! $image) {
                        continue;
                    }
                    imagealphablending($image, false);
                    imagesavealpha($image, true);
                    ob_start();
                    try {
                        $converted = imagepng($image);
                        $png = ob_get_contents();
                    } finally {
                        ob_end_clean();
                    }
                    if (! $converted || ! is_string($png) || strlen($png) > 4 * 1024 * 1024) {
                        continue;
                    }
                    $bytes = $png;
                    $mime = 'image/png';
                }
                if (! in_array($mime, ['image/png', 'image/jpeg'], true)) {
                    continue;
                }

                return ['bytes' => $bytes, 'mime' => $mime, 'name' => 'branding-logo.'.($mime === 'image/png' ? 'png' : 'jpg')];
            } catch (\Exception $exception) {
                report($exception);
            }
        }

        return null;
    }
}
