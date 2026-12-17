<?php

namespace App\Http\Controllers\Housekeeping;

use App\Http\Controllers\HousekeepingController;
use App\Models\StorefrontBrandingSetting;
use App\Support\StorefrontBranding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class StorefrontBrandingController
{
    public function edit(StorefrontBranding $branding): View
    {
        return view('housekeeping.settings.branding', [
            'modules' => HousekeepingController::MODULES,
            'module' => 'configuracion',
            'title' => 'Configuración',
            'logo' => $branding->logo(),
            'hero' => $branding->hero(),
        ]);
    }

    public function updateLogo(Request $request): RedirectResponse
    {
        return $this->replaceImage($request, 'logo', 'logos', 'logo_path', [
            'required', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'extensions:png,jpg,jpeg,webp', 'max:5120',
            'dimensions:min_width=64,min_height=64,max_width=4000,max_height=4000,min_ratio=4,max_ratio=1/4',
        ], 'El logo de la tienda se actualizó.');
    }

    public function updateHero(Request $request): RedirectResponse
    {
        return $this->replaceImage($request, 'hero', 'heroes', 'hero_path', [
            'required', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'extensions:png,jpg,jpeg,webp', 'max:8192',
            'dimensions:min_width=800,min_height=450,max_width=6000,max_height=4000,min_ratio=2.2,max_ratio=1.2',
        ], 'La imagen principal del inicio se actualizó.');
    }

    public function restoreLogo(): RedirectResponse
    {
        $this->restore('logo_path');

        return to_route('housekeeping.settings.branding.edit')->with('status', 'Se restauró el logo original.');
    }

    public function restoreHero(): RedirectResponse
    {
        $this->restore('hero_path');

        return to_route('housekeeping.settings.branding.edit')->with('status', 'Se restauró la imagen original del inicio.');
    }

    private function replaceImage(Request $request, string $field, string $folder, string $column, array $rules, string $message): RedirectResponse
    {
        $validated = $request->validate([$field => $rules]);
        $path = $validated[$field]->store('storefront/branding/'.$folder, 'public');

        if (! is_string($path) || ! str_starts_with($path, 'storefront/branding/'.$folder.'/')) {
            throw ValidationException::withMessages([$field => 'No se pudo guardar la imagen. Inténtalo de nuevo.']);
        }

        try {
            DB::transaction(function () use ($column, $path): void {
                $settings = StorefrontBrandingSetting::query()->whereKey(1)->lockForUpdate()->firstOrFail();
                $settings->{$column} = $path;
                $settings->saveOrFail();
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($path);

            throw $exception;
        }

        // Keep the previous file: an already rendered page may still request it.
        return to_route('housekeeping.settings.branding.edit')->with('status', $message);
    }

    private function restore(string $column): void
    {
        DB::transaction(function () use ($column): void {
            $settings = StorefrontBrandingSetting::query()->whereKey(1)->lockForUpdate()->firstOrFail();
            $settings->{$column} = null;
            $settings->saveOrFail();
        });
    }
}
