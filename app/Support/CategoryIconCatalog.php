<?php

namespace App\Support;

class CategoryIconCatalog
{
    private const LABELS = [
        'mangas' => 'Mangas',
        'figuras' => 'Figuras',
        'posters' => 'Pósteres',
        'videojuegos' => 'Videojuegos',
        'ropa' => 'Ropa',
        'accesorios' => 'Accesorios',
        'peluches' => 'Peluches',
        'tazas' => 'Tazas',
        'llaveros' => 'Llaveros',
        'cartas-tcg' => 'Cartas TCG',
        'papeleria' => 'Papelería',
        'coleccionables' => 'Coleccionables',
        'poleras' => 'Poleras',
        'gorras' => 'Gorras',
        'mochilas' => 'Mochilas',
        'bolsos' => 'Bolsos',
        'pines' => 'Pines',
        'stickers' => 'Stickers',
        'stands-acrilicos' => 'Stands acrílicos',
        'mousepads' => 'Mousepads',
        'rompecabezas' => 'Rompecabezas',
        'juegos-de-mesa' => 'Juegos de mesa',
        'consolas' => 'Consolas',
        'audifonos' => 'Audífonos',
        'lamparas' => 'Lámparas LED',
        'model-kits' => 'Model kits',
        'cosplay' => 'Cosplay',
        'snacks' => 'Snacks japoneses',
        'botellas' => 'Botellas y termos',
        'comics' => 'Cómics',
        'novelas-ligeras' => 'Novelas ligeras',
        'artbooks' => 'Artbooks',
        'box-sets' => 'Box sets',
        'vinilos' => 'Vinilos y bandas sonoras',
        'mantas' => 'Mantas y cojines',
        'calendarios' => 'Calendarios',
    ];

    public static function all(): array
    {
        return collect(self::LABELS)->map(function (string $label, string $key) {
            $path = self::path($key);

            return ['key' => $key, 'label' => $label, 'path' => $path,
                'url' => $path ? asset($path) : null, 'available' => $path !== null];
        })->values()->all();
    }

    public static function choices(?string $includeCurrent = null): array
    {
        return array_values(array_filter(self::all(), fn (array $icon) => $icon['available'] || $icon['key'] === $includeCurrent));
    }

    public static function availableKeys(): array
    {
        return array_column(array_filter(self::all(), fn (array $icon) => $icon['available']), 'key');
    }

    public static function path(?string $key, ?callable $exists = null): ?string
    {
        if (! is_string($key) || ! array_key_exists($key, self::LABELS)) {
            return null;
        }

        $exists ??= fn (string $path) => is_file(public_path($path));
        $webp = "images/iconos/webp/{$key}.webp";
        $png = "images/iconos/png/{$key}.png";

        return $exists($webp) ? $webp : ($exists($png) ? $png : null);
    }

    public static function url(?string $key): ?string
    {
        $path = self::path($key);

        return $path ? asset($path) : null;
    }

    public static function label(?string $key): ?string
    {
        return is_string($key) ? (self::LABELS[$key] ?? null) : null;
    }
}
