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
    public function pdf(iterable $cards, array $options = []): string
    {
        $cards = $this->validatedCards($cards);
        $settings = $this->settings($options);
        $pages = [];

        foreach (array_chunk($cards, (int) config('gift_cards.cards_per_sheet', 2)) as $sheet) {
            $pages[] = ['side' => 'front', 'placements' => $this->placements($sheet, 'front', $settings)];
            $pages[] = ['side' => 'back', 'placements' => $this->placements($sheet, 'back', $settings)];
        }

        return $this->render($pages, $settings);
    }

    /** @param iterable<GiftCard> $cards */
    public function frontsPdf(iterable $cards, array $options = []): string
    {
        $cards = $this->validatedCards($cards);
        $settings = $this->settings($options);
        $cardsPerSheet = (int) config('gift_cards.cards_per_sheet', 2);
        $pages = array_map(fn (array $sheet) => ['side' => 'front', 'placements' => $this->placements($sheet, 'front', $settings)], array_chunk($cards, $cardsPerSheet));

        return $this->render($pages, $settings);
    }

    /** @param iterable<GiftCard> $cards */
    public function backsPdf(iterable $cards, array $options = []): string
    {
        $cards = $this->validatedCards($cards);
        $settings = $this->settings($options);
        $cardsPerSheet = (int) config('gift_cards.cards_per_sheet', 2);
        $sheets = array_chunk($cards, $cardsPerSheet);
        if ($settings['reverse_page_order']) {
            $sheets = array_reverse($sheets);
        }
        $pages = array_map(fn (array $sheet) => ['side' => 'back', 'placements' => $this->placements($sheet, 'back', $settings)], $sheets);

        return $this->render($pages, $settings);
    }

    /** @param 'front'|'back' $side */
    public function calibrationPdf(string $side, array $options = []): string
    {
        if (! in_array($side, ['front', 'back'], true)) {
            throw new RuntimeException('La cara de calibración no es válida.');
        }

        $settings = $this->settings($options);
        $pdf = $this->newDocument($settings);
        $geometry = $this->geometry($settings);
        $pdf->AddPage('P', [$geometry['paper_width_mm'], $geometry['paper_height_mm']]);
        $pdf->SetTextColor(20, 35, 26);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->SetXY(5, 5);
        $pdf->Cell($geometry['paper_width_mm'] - 10, 6, 'CALIBRACION - '.($side === 'front' ? 'FRENTE' : 'REVERSO'), 0, 0, 'C');

        foreach ($geometry[$side.'_slots'] as $index => $slot) {
            $this->drawCutGuides($pdf, $slot['x_mm'], $slot['y_mm'], $geometry['card_width_mm'], $geometry['card_height_mm']);
            $pdf->rotateRegion($settings['rotate_180'] && $side === 'back', $slot['x_mm'], $slot['y_mm'], $geometry['card_width_mm'], $geometry['card_height_mm'], function () use ($pdf, $slot, $index, $side, $geometry): void {
                $x = $slot['x_mm'];
                $y = $slot['y_mm'];
                $width = $geometry['card_width_mm'];
                $height = $geometry['card_height_mm'];
                $pdf->SetDrawColor(4, 89, 35);
                $pdf->SetLineWidth(0.3);
                $pdf->Rect($x, $y, $width, $height);
                $centerX = $x + $width / 2;
                $centerY = $y + $height / 2;
                $pdf->Line($centerX - 5, $centerY, $centerX + 5, $centerY);
                $pdf->Line($centerX, $centerY - 5, $centerX, $centerY + 5);
                $pdf->SetFont('Helvetica', 'B', 12);
                $pdf->SetXY($x + 5, $y + 5);
                $pdf->Cell($width - 10, 6, ($side === 'front' ? 'FRENTE ' : 'REVERSO ').chr(65 + $index), 0, 0, 'C');
                $pdf->SetFont('Helvetica', '', 8);
                $pdf->SetXY($x + 5, $centerY + 7);
                $pdf->Cell($width - 10, 5, 'BORDE SUPERIOR', 0, 0, 'C');
                $pdf->SetDrawColor(4, 89, 35);
                $pdf->Line($centerX, $centerY + 5, $centerX, $centerY + 1);
                $pdf->Line($centerX, $centerY + 1, $centerX - 1.5, $centerY + 3);
                $pdf->Line($centerX, $centerY + 1, $centerX + 1.5, $centerY + 3);
            });
        }

        $pdf->SetFont('Helvetica', '', 7);
        $pdf->SetXY(5, $geometry['paper_height_mm'] - 10);
        $pdf->Cell($geometry['paper_width_mm'] - 10, 5, 'Hoja de prueba - sin codigos de Gift Card', 0, 0, 'C');

        return $pdf->Output('S');
    }

    public function pageCountFor(int $cardCount): int
    {
        if ($cardCount < 1 || $cardCount > (int) config('gift_cards.batch_limit', 50)) {
            throw new RuntimeException('El PDF debe contener entre 1 y 50 tarjetas.');
        }

        return (int) ceil($cardCount / (int) config('gift_cards.cards_per_sheet', 2));
    }

    /** Geometry is public so the physical positions can be independently tested. */
    public function geometry(array $options = []): array
    {
        $settings = $this->settings($options);
        $paper = config('gift_cards.print.paper_profiles.'.$settings['paper_profile']);
        $cardWidth = (float) config('gift_cards.card_width_mm', 85.6);
        $cardHeight = (float) config('gift_cards.card_height_mm', 54);
        $frontSlots = [];
        $backSlots = [];

        foreach ($paper['slot_y_mm'] as $slot => $y) {
            $x = (float) $paper['slot_x_mm'];
            $y = (float) $y;
            $frontSlots[] = ['x_mm' => round($x, 2), 'y_mm' => round($y, 2)];

            if ($settings['flip_mode'] === 'left_right') {
                $x = (float) $paper['width_mm'] - $x - $cardWidth;
            } else {
                $y = (float) $paper['height_mm'] - $y - $cardHeight;
            }
            $x += $settings['offset_x_mm'];
            $y += $settings['offset_y_mm'];
            if ($x < 0 || $y < 0 || $x + $cardWidth > (float) $paper['width_mm'] || $y + $cardHeight > (float) $paper['height_mm']) {
                throw new RuntimeException('El ajuste del reverso coloca una tarjeta fuera del papel.');
            }
            $backSlots[] = ['x_mm' => round($x, 2), 'y_mm' => round($y, 2)];
        }

        return [
            'paper_profile' => $settings['paper_profile'],
            'paper_width_mm' => (float) $paper['width_mm'],
            'paper_height_mm' => (float) $paper['height_mm'],
            'card_width_mm' => $cardWidth,
            'card_height_mm' => $cardHeight,
            'card_gap_mm' => (float) $paper['slot_y_mm'][1] - ((float) $paper['slot_y_mm'][0] + $cardHeight),
            'front_slots' => $frontSlots,
            'back_slots' => $backSlots,
        ];
    }

    /** @param iterable<GiftCard> $cards */
    public function placements(iterable $cards, string $side, array $options = []): array
    {
        $settings = $this->settings($options);
        if (! in_array($side, ['front', 'back'], true)) {
            throw new RuntimeException('La cara de impresión no es válida.');
        }
        $geometry = $this->geometry($settings);
        $slots = $geometry[$side.'_slots'];
        $placements = [];

        foreach (array_values(is_array($cards) ? $cards : iterator_to_array($cards)) as $index => $card) {
            if (! $card instanceof GiftCard) {
                throw new RuntimeException('El documento contiene una tarjeta inválida.');
            }
            $slot = $index % count($slots);
            $placements[] = [
                'card' => $card,
                'card_uuid' => $card->uuid,
                'slot' => $slot,
                'x_mm' => $slots[$slot]['x_mm'],
                'y_mm' => $slots[$slot]['y_mm'],
                'rotate_180' => $side === 'back' && $settings['rotate_180'],
            ];
        }

        return $placements;
    }

    /** @param iterable<GiftCard> $cards */
    private function validatedCards(iterable $cards): array
    {
        $cards = is_array($cards) ? array_values($cards) : array_values(iterator_to_array($cards));
        if ($cards === [] || count($cards) > (int) config('gift_cards.batch_limit', 50)) {
            throw new RuntimeException('El PDF debe contener entre 1 y 50 tarjetas.');
        }
        foreach ($cards as $card) {
            if (! $card instanceof GiftCard) {
                throw new RuntimeException('El documento contiene una tarjeta inválida.');
            }
        }

        return $cards;
    }

    private function settings(array $options): array
    {
        $defaults = config('gift_cards.print.default_profile', []);
        $settings = array_merge($defaults, $options);
        $profiles = config('gift_cards.print.paper_profiles', []);
        $settings['paper_profile'] = isset($profiles[$settings['paper_profile'] ?? '']) ? $settings['paper_profile'] : $defaults['paper_profile'];
        $settings['flip_mode'] = in_array($settings['flip_mode'] ?? null, ['left_right', 'top_bottom'], true) ? $settings['flip_mode'] : $defaults['flip_mode'];
        $settings['offset_x_mm'] = (float) ($settings['offset_x_mm'] ?? 0);
        $settings['offset_y_mm'] = (float) ($settings['offset_y_mm'] ?? 0);

        return $settings;
    }

    private function render(array $pages, array $settings): string
    {
        $geometry = $this->geometry($settings);
        $pdf = $this->newDocument($settings);
        try {
            foreach ($pages as $page) {
                $pdf->AddPage('P', [$geometry['paper_width_mm'], $geometry['paper_height_mm']]);
                foreach ($page['placements'] as $placement) {
                    $x = $placement['x_mm'];
                    $y = $placement['y_mm'];
                    $width = $geometry['card_width_mm'];
                    $height = $geometry['card_height_mm'];
                    if ($settings['cut_guides']) {
                        $this->drawCutGuides($pdf, $x, $y, $width, $height);
                    }
                    $bytes = $page['side'] === 'front'
                        ? $this->artwork()->frontBytes($placement['card'])
                        : $this->artwork()->backPng($placement['card'], app(GiftCardCodeService::class)->reveal($placement['card']));
                    $pdf->rotateRegion($placement['rotate_180'], $x, $y, $width, $height, fn () => $this->placeImage($pdf, $bytes, $x, $y, $width, $height));
                }
            }

            return $pdf->Output('S');
        } finally {
            $this->cleanTemporaryImages();
        }
    }

    private function newDocument(array $settings): GiftCardPdfDocument
    {
        $geometry = $this->geometry($settings);
        $pdf = new GiftCardPdfDocument('P', 'mm', [$geometry['paper_width_mm'], $geometry['paper_height_mm']]);
        $pdf->SetAutoPageBreak(false);
        $pdf->SetTitle('Gift Cards Shop D. Nakama');
        $pdf->SetAuthor('Shop D. Nakama');
        $pdf->SetDisplayMode('real');

        return $pdf;
    }

    private function drawCutGuides(FPDF $pdf, float $x, float $y, float $width, float $height): void
    {
        $pdf->SetDrawColor(90, 100, 93);
        $pdf->SetLineWidth(0.15);
        $length = 3.0;
        $gap = 0.5;
        $left = $x - $gap - $length;
        $right = $x + $width + $gap;
        $top = $y - $gap - $length;
        $bottom = $y + $height + $gap;

        foreach ([[$left, $x - $gap], [$right, $right + $length]] as [$start, $end]) {
            $pdf->Line($start, $y, $end, $y);
            $pdf->Line($start, $y + $height, $end, $y + $height);
        }
        foreach ([[$top, $y - $gap], [$bottom, $bottom + $length]] as [$start, $end]) {
            $pdf->Line($x, $start, $x, $end);
            $pdf->Line($x + $width, $start, $x + $width, $end);
        }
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

    private function cleanTemporaryImages(): void
    {
        foreach ($this->temporaryImages as $path) {
            @unlink($path);
        }
        $this->temporaryImages = [];
        $this->imageCache = [];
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

    public function rotateRegion(bool $rotate, float $x, float $y, float $width, float $height, callable $draw): void
    {
        if (! $rotate) {
            $draw();

            return;
        }

        $centerX = ($x + $width / 2) * $this->k;
        $centerY = ($this->h - ($y + $height / 2)) * $this->k;
        $this->_out(sprintf('q -1 0 0 -1 %.5F %.5F cm', 2 * $centerX, 2 * $centerY));
        $draw();
        $this->_out('Q');
    }
}
