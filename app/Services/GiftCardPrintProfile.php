<?php

namespace App\Services;

use RuntimeException;

class GiftCardPrintProfile
{
    public function current(): array
    {
        $defaults = config('gift_cards.print.default_profile', []);
        $path = $this->path();

        if (! is_file($path)) {
            return $defaults;
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return $defaults;
        }

        try {
            if (! flock($handle, LOCK_SH)) {
                return $defaults;
            }
            $stored = json_decode(stream_get_contents($handle) ?: '', true);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        if (! is_array($stored)) {
            return $defaults;
        }

        return $this->normalize(array_merge($defaults, $stored));
    }

    public function save(array $profile): array
    {
        $normalized = $this->normalize($profile);
        if ($normalized !== $profile) {
            throw new RuntimeException('El perfil de impresión contiene valores no válidos.');
        }

        $path = $this->path();
        $directory = dirname($path);
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('No se pudo preparar el almacenamiento privado del perfil.');
        }

        $handle = fopen($path, 'c+b');
        if ($handle === false) {
            throw new RuntimeException('No se pudo guardar el perfil de impresión.');
        }

        try {
            if (! flock($handle, LOCK_EX)) {
                throw new RuntimeException('No se pudo bloquear el perfil de impresión.');
            }
            ftruncate($handle, 0);
            rewind($handle);
            $bytes = json_encode($normalized, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
            if (fwrite($handle, $bytes) !== strlen($bytes)) {
                throw new RuntimeException('No se pudo escribir el perfil de impresión completo.');
            }
            fflush($handle);
            @chmod($path, 0600);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        return $normalized;
    }

    private function normalize(array $profile): array
    {
        $defaults = config('gift_cards.print.default_profile', []);
        $paperProfiles = config('gift_cards.print.paper_profiles', []);
        $paper = $profile['paper_profile'] ?? null;
        $flip = $profile['flip_mode'] ?? null;
        $offsetLimit = (float) config('gift_cards.print.offset_limit_mm', 5);

        return [
            'paper_profile' => is_string($paper) && array_key_exists($paper, $paperProfiles) ? $paper : $defaults['paper_profile'],
            'flip_mode' => in_array($flip, ['left_right', 'top_bottom'], true) ? $flip : $defaults['flip_mode'],
            'rotate_180' => filter_var($profile['rotate_180'] ?? null, FILTER_VALIDATE_BOOLEAN),
            'offset_x_mm' => $this->safeOffset($profile['offset_x_mm'] ?? null, $offsetLimit, $defaults['offset_x_mm']),
            'offset_y_mm' => $this->safeOffset($profile['offset_y_mm'] ?? null, $offsetLimit, $defaults['offset_y_mm']),
            'reverse_page_order' => filter_var($profile['reverse_page_order'] ?? null, FILTER_VALIDATE_BOOLEAN),
            'cut_guides' => filter_var($profile['cut_guides'] ?? null, FILTER_VALIDATE_BOOLEAN),
        ];
    }

    private function safeOffset(mixed $value, float $limit, float $fallback): float
    {
        if (! is_numeric($value)) {
            return $fallback;
        }

        $offset = (float) $value;
        $steps = $offset / (float) config('gift_cards.print.offset_step_mm', 0.25);
        if (abs($offset) > $limit || abs($steps - round($steps)) > 0.00001) {
            return $fallback;
        }

        return $offset;
    }

    private function path(): string
    {
        return (string) config('gift_cards.print.profile_path', storage_path('app/private/gift-cards/print-profile.json'));
    }
}
