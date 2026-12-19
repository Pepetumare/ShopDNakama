<?php

namespace App\Services;

use App\Models\GiftCard;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use RuntimeException;

class GiftCardArtwork
{
    public function frontBytes(GiftCard $card): string
    {
        $base = realpath(public_path('giftcards'));
        $path = realpath(public_path($card->template->front_image_path));
        abort_unless($base && $path && str_starts_with($path, $base.DIRECTORY_SEPARATOR), 404);
        abort_unless(strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'png', 404);

        return file_get_contents($path) ?: throw new RuntimeException('No se pudo leer la imagen oficial.');
    }

    public function backPng(GiftCard $card, string $code): string
    {
        $width = 1200;
        $height = 757;
        $image = imagecreatetruecolor($width, $height);
        if (! $image) {
            throw new RuntimeException('No se pudo preparar el reverso de la Gift Card.');
        }

        $green = imagecolorallocate($image, 16, 41, 28);
        $darkGreen = imagecolorallocate($image, 4, 89, 35);
        $yellow = imagecolorallocate($image, 244, 180, 0);
        $white = imagecolorallocate($image, 255, 255, 255);
        $ink = imagecolorallocate($image, 17, 17, 17);
        $muted = imagecolorallocate($image, 75, 86, 78);
        imagefill($image, 0, 0, $green);
        imagefilledrectangle($image, 22, 22, $width - 23, $height - 23, $white);
        imagefilledrectangle($image, 22, 22, $width - 23, 150, $darkGreen);
        imagefilledrectangle($image, 22, 143, $width - 23, 153, $yellow);

        $this->drawText($image, 38, 72, 104, $white, 'SHOP D. NAKAMA');
        $this->drawText($image, 25, 74, 210, $ink, 'Gift Card · '.number_format($card->face_value, 0, ',', '.'));
        $this->drawText($image, 23, 74, 282, $muted, 'CODIGO DE CANJE');
        $this->drawText($image, 30, 74, 330, $ink, $code);

        $instruction = $card->modality === 'physical_single_use'
            ? 'Un uso. Se activa al registrar una venta o entrega autorizada.'
            : 'Saldo reutilizable. Requiere activacion y vinculacion segura a una cuenta.';
        $this->drawText($image, 19, 74, 405, $darkGreen, $instruction);
        $this->drawText($image, 17, 74, 448, $muted, 'Canje presencial u online cuando el sistema este habilitado.');
        if ($card->modality === 'digital_account_balance') {
            $this->drawText($image, 17, 74, 485, $muted, 'El saldo no se convierte en dinero retirable.');
        }
        $this->drawText($image, 19, 74, 690, $darkGreen, 'shopdnakama.cl');

        $qr = QrCode::create('SDN-GC:'.$code)->setSize(330)->setMargin(4);
        $qrBytes = (new PngWriter)->write($qr)->getString();
        $qrImage = imagecreatefromstring($qrBytes);
        if (! $qrImage) {
            imagedestroy($image);
            throw new RuntimeException('No se pudo generar el QR de la Gift Card.');
        }
        imagefilledrectangle($image, 818, 194, 1155, 535, $yellow);
        imagecopyresampled($image, $qrImage, 830, 206, 0, 0, 313, 313, imagesx($qrImage), imagesy($qrImage));
        imagedestroy($qrImage);

        ob_start();
        imagepng($image, null, 7);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }

    private function drawText(\GdImage $image, int $size, int $x, int $y, int $color, string $text): void
    {
        $font = $this->fontPath();
        if ($font !== null && function_exists('imagettftext')) {
            imagettftext($image, $size, 0, $x, $y, $color, $font, $text);

            return;
        }

        imagestring($image, 5, $x, max(0, $y - 18), $text, $color);
    }

    private function fontPath(): ?string
    {
        $configured = config('gift_cards.font_path');
        $candidates = array_filter([
            is_string($configured) ? $configured : null,
            'C:\\Windows\\Fonts\\arial.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/truetype/liberation2/LiberationSans-Regular.ttf',
        ]);

        foreach ($candidates as $candidate) {
            if (is_file($candidate) && is_readable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
