<?php

namespace App\Support;

use App\Models\StorefrontBrandingSetting;
use Illuminate\Support\Facades\Storage;

class StorefrontBranding
{
    private bool $loaded = false;

    private ?StorefrontBrandingSetting $settings = null;

    public function logo(): array
    {
        return $this->image($this->settings()?->logo_path);
    }

    public function hero(): array
    {
        return $this->image($this->settings()?->hero_path);
    }

    private function settings(): ?StorefrontBrandingSetting
    {
        if (! $this->loaded) {
            $this->settings = StorefrontBrandingSetting::query()->find(1);
            $this->loaded = true;
        }

        return $this->settings;
    }

    private function image(?string $path): array
    {
        $safePath = is_string($path)
            && str_starts_with($path, 'storefront/branding/')
            && ! str_contains($path, '..')
            && ! str_contains($path, '\\')
            ? $path
            : null;

        $disk = Storage::disk('public');
        $exists = $safePath !== null && $disk->exists($safePath);

        return [
            'custom' => $exists,
            'configured' => $safePath !== null,
            'missing' => $safePath !== null && ! $exists,
            'path' => $exists ? $safePath : null,
            'url' => $exists ? $disk->url($safePath) : null,
        ];
    }
}
