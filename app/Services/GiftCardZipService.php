<?php

namespace App\Services;

use App\Models\GiftCardBatch;
use RuntimeException;
use ZipArchive;

class GiftCardZipService
{
    public function create(GiftCardBatch $batch): string
    {
        abort_unless(class_exists(ZipArchive::class), 503, 'La extensión ZIP de PHP no está disponible.');
        $cards = $batch->cards()->with('template')->orderBy('id')->limit(51)->get();
        abort_if($cards->count() > (int) config('gift_cards.batch_limit', 50), 413, 'El lote supera el límite de descarga configurado.');
        $directory = storage_path('app/private/gift-cards');
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('No se pudo preparar el área privada temporal.');
        }
        $path = tempnam($directory, 'batch-');
        if ($path === false) {
            throw new RuntimeException('No se pudo crear el archivo ZIP temporal.');
        }
        @chmod($path, 0600);

        try {
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('No se pudo crear el archivo ZIP.');
            }
            $artwork = app(GiftCardArtwork::class);
            $codes = app(GiftCardCodeService::class);
            foreach ($cards as $card) {
                $base = 'GiftCards/'.$card->uuid;
                if (! $zip->addFromString($base.'-frente.png', $artwork->frontBytes($card))
                    || ! $zip->addFromString($base.'-reverso.png', $artwork->backPng($card, $codes->reveal($card)))) {
                    throw new RuntimeException('No se pudieron agregar todas las imágenes al ZIP.');
                }
            }
            if (! $zip->close()) {
                throw new RuntimeException('No se pudo finalizar el archivo ZIP.');
            }

            return $path;
        } catch (\Throwable $exception) {
            @unlink($path);
            throw $exception;
        }
    }
}
