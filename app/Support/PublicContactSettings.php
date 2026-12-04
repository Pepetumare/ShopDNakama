<?php

namespace App\Support;

use App\Models\PublicContactSetting;

class PublicContactSettings
{
    public function values(): array
    {
        $saved = PublicContactSetting::query()->find(1);
        $legacyWhatsApp = config('services.whatsapp.number');
        $hasLegacyWhatsApp = is_string($legacyWhatsApp) && preg_match('/\A[1-9][0-9]{7,14}\z/', $legacyWhatsApp) === 1;
        $whatsappNumber = $saved ? $saved->whatsapp_number : ($hasLegacyWhatsApp ? $legacyWhatsApp : null);
        $whatsappIsValid = is_string($whatsappNumber) && preg_match('/\A[1-9][0-9]{7,14}\z/', $whatsappNumber) === 1;
        $directionsUrl = $saved?->directions_url ?? 'https://www.google.com/maps/dir/?api=1&destination=Shop%20D.%20Nakama%2C%20San%20Jos%C3%A9%20de%20la%20Mariquina';
        $directionsUrl = $this->isAllowedUrl($directionsUrl, ['www.google.com', 'maps.google.com'], '/maps') ? $directionsUrl : null;

        return [
            'address' => $saved?->address ?? 'Portal Mariquina, Local 8, San José de la Mariquina, Región de los Ríos.',
            'map_embed_url' => $saved?->map_embed_url ?? 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d192.30645447561514!2d-72.95970404201124!3d-39.53923604665744!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x9615bbfd808d9783%3A0xdda1b19da4182ce6!2sShop%20D.%20Nakama!5e0!3m2!1ses!2scl!4v1796416296931!5m2!1ses!2scl',
            'directions_url' => $directionsUrl,
            'social_links' => [
                'instagram' => ['url' => $this->allowedSocialUrl($saved?->instagram_url, 'instagram'), 'enabled' => $saved?->instagram_enabled ?? false, 'label' => 'Instagram'],
                'facebook' => ['url' => $this->allowedSocialUrl($saved?->facebook_url, 'facebook'), 'enabled' => $saved?->facebook_enabled ?? false, 'label' => 'Facebook'],
                'tiktok' => ['url' => $this->allowedSocialUrl($saved?->tiktok_url, 'tiktok'), 'enabled' => $saved?->tiktok_enabled ?? false, 'label' => 'TikTok'],
            ],
            'whatsapp_number' => $whatsappIsValid ? $whatsappNumber : null,
            'whatsapp_enabled' => ($saved ? $saved->whatsapp_enabled : $hasLegacyWhatsApp) && $whatsappIsValid,
        ];
    }

    private function allowedSocialUrl(?string $url, string $network): ?string
    {
        $hosts = match ($network) {
            'instagram' => ['instagram.com', 'www.instagram.com'],
            'facebook' => ['facebook.com', 'www.facebook.com', 'm.facebook.com', 'fb.com'],
            'tiktok' => ['tiktok.com', 'www.tiktok.com'],
        };

        return $this->isAllowedUrl($url, $hosts) ? $url : null;
    }

    private function isAllowedUrl(?string $url, array $hosts, ?string $pathPrefix = null): bool
    {
        $parts = is_string($url) ? parse_url($url) : false;
        $host = is_array($parts) ? strtolower($parts['host'] ?? '') : '';
        $path = is_array($parts) ? ($parts['path'] ?? '') : '';

        return is_array($parts)
            && strtolower($parts['scheme'] ?? '') === 'https'
            && in_array($host, $hosts, true)
            && ! isset($parts['user'])
            && ! isset($parts['pass'])
            && ! isset($parts['port'])
            && ($pathPrefix === null || $path === $pathPrefix || str_starts_with($path, rtrim($pathPrefix, '/').'/'));
    }
}
