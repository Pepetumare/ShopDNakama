<?php

namespace App\Http\Controllers\Housekeeping;

use App\Http\Controllers\HousekeepingController;
use App\Models\PublicContactSetting;
use App\Support\PublicContactSettings;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class ContactSettingsController
{
    public function edit(PublicContactSettings $settings): View
    {
        $values = $settings->values();
        $saved = PublicContactSetting::query()->find(1);

        return view('housekeeping.settings.contact', [
            'modules' => HousekeepingController::MODULES,
            'module' => 'configuracion',
            'title' => 'Configuración',
            'settings' => $values,
            'saved' => $saved,
            'whatsappNumber' => $saved ? $saved->whatsapp_number : $values['whatsapp_number'],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'address' => ['required', 'string', 'max:500'],
            'map_embed_url' => ['required', 'url', 'max:2048', $this->httpsHostPath(['www.google.com', 'maps.google.com'], '/maps/embed')],
            'directions_url' => ['required', 'url', 'max:2048', $this->httpsHostPath(['www.google.com', 'maps.google.com'], '/maps')],
            'instagram_url' => ['nullable', 'url', 'max:2048', $this->httpsHostPath(['instagram.com', 'www.instagram.com'])],
            'facebook_url' => ['nullable', 'url', 'max:2048', $this->httpsHostPath(['facebook.com', 'www.facebook.com', 'm.facebook.com', 'fb.com'])],
            'tiktok_url' => ['nullable', 'url', 'max:2048', $this->httpsHostPath(['tiktok.com', 'www.tiktok.com'])],
            'whatsapp_number' => ['nullable', 'regex:/\A[1-9][0-9]{7,14}\z/'],
            'instagram_enabled' => ['sometimes', 'boolean'],
            'facebook_enabled' => ['sometimes', 'boolean'],
            'tiktok_enabled' => ['sometimes', 'boolean'],
            'whatsapp_enabled' => ['sometimes', 'boolean'],
        ]);

        $validator->after(function ($validator) use ($request): void {
            foreach (['instagram', 'facebook', 'tiktok'] as $network) {
                if ($request->boolean($network.'_enabled') && ! filled($request->input($network.'_url'))) {
                    $validator->errors()->add($network.'_url', 'Indica una URL válida antes de activar este perfil.');
                }
            }
            if ($request->boolean('whatsapp_enabled') && ! filled($request->input('whatsapp_number'))) {
                $validator->errors()->add('whatsapp_number', 'Indica un número válido antes de activar WhatsApp.');
            }
        });

        $validated = $validator->validate();
        $saved = PublicContactSetting::query()->find(1);
        $legacyWhatsApp = config('services.whatsapp.number');
        $legacyWhatsApp = is_string($legacyWhatsApp) && preg_match('/\A[1-9][0-9]{7,14}\z/', $legacyWhatsApp) === 1
            ? $legacyWhatsApp
            : null;
        $whatsAppNumber = filled($validated['whatsapp_number'] ?? null)
            ? $validated['whatsapp_number']
            : ($saved ? $saved->whatsapp_number : $legacyWhatsApp);

        PublicContactSetting::query()->updateOrCreate(['id' => 1], [
            'address' => $validated['address'],
            'map_embed_url' => $validated['map_embed_url'],
            'directions_url' => $validated['directions_url'],
            'instagram_url' => $validated['instagram_url'] ?? null,
            'instagram_enabled' => (bool) ($validated['instagram_enabled'] ?? false),
            'facebook_url' => $validated['facebook_url'] ?? null,
            'facebook_enabled' => (bool) ($validated['facebook_enabled'] ?? false),
            'tiktok_url' => $validated['tiktok_url'] ?? null,
            'tiktok_enabled' => (bool) ($validated['tiktok_enabled'] ?? false),
            'whatsapp_number' => $whatsAppNumber,
            'whatsapp_enabled' => (bool) ($validated['whatsapp_enabled'] ?? false),
        ]);

        return to_route('housekeeping.module', 'configuracion')->with('status', 'La información pública de contacto se actualizó.');
    }

    private function httpsHostPath(array $hosts, ?string $requiredPathPrefix = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($hosts, $requiredPathPrefix): void {
            $parts = is_string($value) ? parse_url($value) : false;
            $host = is_array($parts) ? strtolower($parts['host'] ?? '') : '';
            $path = is_array($parts) ? ($parts['path'] ?? '') : '';

            if (! is_array($parts)
                || strtolower($parts['scheme'] ?? '') !== 'https'
                || ! in_array($host, $hosts, true)
                || isset($parts['user'])
                || isset($parts['pass'])
                || isset($parts['port'])
                || ($requiredPathPrefix !== null
                    && $path !== $requiredPathPrefix
                    && ! str_starts_with($path, rtrim($requiredPathPrefix, '/').'/'))) {
                $fail('La URL debe usar HTTPS y pertenecer al servicio permitido.');
            }
        };
    }
}
