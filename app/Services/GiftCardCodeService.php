<?php

namespace App\Services;

use App\Models\GiftCard;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

class GiftCardCodeService
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function issue(): array
    {
        $raw = random_bytes(16);
        $bits = 0;
        $buffer = 0;
        $encoded = '';
        foreach (unpack('C*', $raw) as $byte) {
            $buffer = ($buffer << 8) | $byte;
            $bits += 8;
            while ($bits >= 5) {
                $bits -= 5;
                $encoded .= self::ALPHABET[($buffer >> $bits) & 31];
                $buffer &= (1 << $bits) - 1;
            }
        }
        if ($bits > 0) {
            $encoded .= self::ALPHABET[($buffer << (5 - $bits)) & 31];
        }

        $groups = str_split($encoded, 5);
        $code = 'SDN-'.implode('-', $groups);
        $normalized = $this->normalize($code);

        return [
            'display' => $code,
            'ciphertext' => Crypt::encryptString($code),
            'digest' => $this->digest($normalized),
            'last_four' => substr($normalized, -4),
        ];
    }

    public function reveal(GiftCard $card): string
    {
        return Crypt::decryptString($card->code_ciphertext);
    }

    public function normalize(string $code): string
    {
        $normalized = strtoupper((string) preg_replace('/[\s-]+/u', '', trim($code)));

        return preg_match('/\ASDN[A-HJ-NP-Z2-9]{26}\z/', $normalized) ? $normalized : '';
    }

    public function digest(string $normalized): string
    {
        $key = (string) (config('gift_cards.digest_key') ?: config('app.key'));
        if ($key === '') {
            throw new RuntimeException('APP_KEY debe estar configurada para emitir Gift Cards.');
        }

        return hash_hmac('sha256', $normalized, $key);
    }
}
