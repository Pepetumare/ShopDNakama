<?php

namespace App\Services;

use App\Models\GiftCard;
use FPDF;
use RuntimeException;

class GiftCardPrintService
{
    private array $imageCache = [];

    private array $temporaryImages = [];

    /** @param iterable<GiftCard> $cards */
    public function pdf(iterable $cards): string
    {
        $cards = collect($cards)->values();
        if ($cards->isEmpty() || $cards->count() > 50) {
            throw new RuntimeException('El PDF debe contener entre 1 y 50 tarjetas.');
        }

        $pdf = new GiftCardPdfDocument('P', 'mm', 'A4');
        $pdf->SetAutoPageBreak(false);
        $pdf->SetTitle('Gift Cards Shop D. Nakama');
        $pdf->SetAuthor('Shop D. Nakama');
        $width = (float) config('gift_cards.card_width_mm', 85.6);
        $height = (float) config('gift_cards.card_height_mm', 54);
        $columns = 2;
        $rows = 5;
        $left = (210 - $columns * $width) / 2;
        $top = (297 - $rows * $height) / 2;

        try {
            foreach ($cards->chunk($columns * $rows) as $sheet) {
                $pdf->AddPage();
                foreach ($sheet->values() as $index => $card) {
                    $x = $left + ($index % $columns) * $width;
                    $y = $top + intdiv($index, $columns) * $height;
                    $this->drawCutGuides($pdf, $x, $y, $width, $height);
                    $this->placeImage($pdf, $this->artwork()->frontBytes($card), $x, $y, $width, $height);
                }
                $pdf->AddPage();
                foreach ($sheet->values() as $index => $card) {
                    $column = $columns - 1 - ($index % $columns);
                    $row = intdiv($index, $columns);
                    $x = $left + $column * $width;
                    $y = $top + $row * $height;
                    $this->drawCutGuides($pdf, $x, $y, $width, $height);
                    $back = $this->artwork()->backPng($card, app(GiftCardCodeService::class)->reveal($card));
                    $this->placeImage($pdf, $back, $x, $y, $width, $height);
                }
            }

            return $pdf->Output('S');
        } finally {
            foreach ($this->temporaryImages as $path) {
                @unlink($path);
            }
            $this->temporaryImages = [];
            $this->imageCache = [];
        }
    }

    private function drawCutGuides(FPDF $pdf, float $x, float $y, float $width, float $height): void
    {
        $pdf->SetDrawColor(110, 110, 110);
        $pdf->SetLineWidth(0.15);
        $pdf->Rect($x, $y, $width, $height);
    }

    private function placeImage(FPDF $pdf, string $bytes, float $x, float $y, float $width, float $height): void
    {
        $dimensions = getimagesizefromstring($bytes);
        if (! $dimensions || $dimensions[0] <= 0 || $dimensions[1] <= 0) {
            throw new RuntimeException('Una imagen de la tarjeta no es válida.');
        }
        $scale = min($width / $dimensions[0], $height / $dimensions[1]);
        $placedWidth = $dimensions[0] * $scale;
        $placedHeight = $dimensions[1] * $scale;
        $pdf->Image($this->temporaryPng($bytes), $x + ($width - $placedWidth) / 2, $y + ($height - $placedHeight) / 2, $placedWidth, $placedHeight, 'PNG');
    }

    private function temporaryPng(string $bytes): string
    {
        $hash = hash('sha256', $bytes);
        if (isset($this->imageCache[$hash])) {
            return $this->imageCache[$hash];
        }

        $directory = storage_path('app/private/gift-cards');
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('No se pudo preparar el área privada de impresión.');
        }
        $path = tempnam($directory, 'pdf-image-');
        if ($path === false || file_put_contents($path, $bytes, LOCK_EX) !== strlen($bytes)) {
            if ($path) {
                @unlink($path);
            }
            throw new RuntimeException('No se pudo preparar la imagen temporal del PDF.');
        }
        @chmod($path, 0600);
        $this->temporaryImages[] = $path;
        $this->imageCache[$hash] = $path;

        return $path;
    }

    private function artwork(): GiftCardArtwork
    {
        return app(GiftCardArtwork::class);
    }
}

/** FPDF 1.8 targets old PHP and probes a removed runtime setting. PHP 8 removed it. */
final class GiftCardPdfDocument extends FPDF
{
    protected function _dochecks()
    {
        // PHP 8 removed both magic-quotes settings and mbstring overloading.
    }
}
