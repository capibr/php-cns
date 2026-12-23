<?php

declare(strict_types=1);

namespace Capibr\Cns;

use Capibr\Core\Contracts\AbstractValidatableDocument;
use Capibr\Core\Contracts\DocumentMeta;
use Capibr\Core\Contracts\ReasonCode;
use Capibr\Core\Contracts\ValidationResult;
use Capibr\Core\Support\Random;

/**
 * Validates Brazilian CNS (Cartão Nacional de Saúde) numbers.
 *
 * Follows the Ministry of Health routine: a card starting with 1 or 2 is
 * definitive and derived from a PIS number; a card starting with 7, 8 or 9 is
 * provisional and only needs its weighted sum to be divisible by 11.
 *
 * Use it as an object (`(new Cns($value))->validate()`, with allow and deny lists)
 * or through the static shortcuts, which mirror the TypeScript helpers:
 *
 * | PHP                         | TypeScript        |
 * | --------------------------- | ----------------- |
 * | `Cns::validateValue($v)`    | `validate(v)`     |
 * | `Cns::isValidValue($v)`     | `isValid(v)`      |
 * | `Cns::formatValue($v)`      | `format(v)`       |
 * | `Cns::stripValue($v)`       | `strip(v)`        |
 * | `Cns::generate($formatted)` | `generate(f)`     |
 *
 * @api
 */
final class Cns extends AbstractValidatableDocument
{
    /** Validates $value and returns the rich result (valid, reason, normalized, meta). */
    public static function validateValue(string $value): ValidationResult
    {
        return (new self($value))->validate();
    }

    /** True when $value is a valid CNS, masked or not. */
    public static function isValidValue(string $value): bool
    {
        return (new self($value))->isValid();
    }

    /** Applies the mask 000 0000 0000 0000 (best-effort: a value that does not fit is returned stripped). */
    public static function formatValue(string $value): string
    {
        return (new self($value))->format();
    }

    /** Removes every character that is not a digit. */
    public static function stripValue(string $value): string
    {
        return (new self($value))->strip();
    }

    /**
     * Generates a valid CNS (provisional type, leading 7, 8 or 9).
     *
     * Provisional cards only require the weighted sum (15..1) to be divisible by
     * 11, so the first 14 digits are drawn at random and the last one is solved;
     * when no single digit closes the sum, it draws again. This avoids
     * reproducing the definitive-card (type 1 and 2) suffix rules.
     *
     * @param bool $formatted When true, returns the masked form (000 0000 0000 0000).
     * @return string A number that always passes {@see validate()}.
     */
    public static function generate(bool $formatted = false): string
    {
        while (true) {
            $head = Random::randomDigits(14, (string) Random::randomInt(7, 9));

            // Weighted sum (weights 15..2) of the first 14 digits; the 15th weight
            // is 1, so the last digit must make the total divisible by 11.
            $last = (11 - (self::weightedSum($head) % 11)) % 11;

            if ($last < 10) {
                $value = $head . $last;

                return $formatted ? (new self($value))->format() : $value;
            }
            // A last digit of 10 does not exist: draw again.
        }
    }

    protected function documentName(): string
    {
        return 'cns';
    }

    protected function doValidate(): ?ReasonCode
    {
        $digits = $this->sanitize($this->raw());

        // CNS must have exactly 15 digits.
        if (strlen($digits) !== 15) {
            return ReasonCode::WrongLength;
        }

        $first = $digits[0];

        // Definitive (1 or 2): built from the PIS in the first 11 digits (weights 15 down
        // to 5). DV = 11 - remainder, with the Ministry of Health rules:
        //   - DV 11 becomes 0, suffix '000';
        //   - DV 10: add 2 to the sum, DV = 11 - new remainder, suffix '001';
        //   - otherwise suffix '000'.
        if ($first === '1' || $first === '2') {
            $pis = substr($digits, 0, 11);
            $sum = self::weightedSum($pis);
            $dv = 11 - ($sum % 11);

            if ($dv === 11) {
                $expected = $pis . '0000';
            } elseif ($dv === 10) {
                $sum += 2;
                $dv = 11 - ($sum % 11);
                $expected = $pis . '001' . $dv;
            } else {
                $expected = $pis . '000' . $dv;
            }

            return $digits === $expected ? null : ReasonCode::BadCheckDigit;
        }

        // Provisional (7, 8 or 9): the weighted sum (15 down to 1) must be divisible by 11.
        if ($first === '7' || $first === '8' || $first === '9') {
            return self::weightedSum($digits) % 11 === 0 ? null : ReasonCode::BadCheckDigit;
        }

        // Any other leading digit is not a CNS range.
        return ReasonCode::InvalidFormat;
    }

    /** CNS type from the leading digit: 1 and 2 definitive, 7, 8 and 9 provisional. */
    protected function extractMeta(string $normalized): DocumentMeta
    {
        $first = $normalized[0];

        return new DocumentMeta(type: $first === '1' || $first === '2' ? 'definitive' : 'provisional');
    }

    /** Canonical CNS mask: 000 0000 0000 0000. */
    protected function mask(string $stripped): string
    {
        return preg_replace('/^(\d{3})(\d{4})(\d{4})(\d{4})$/', '$1 $2 $3 $4', $stripped) ?? $stripped;
    }

    /** Sum of each digit of $digits times its weight, from 15 down. */
    private static function weightedSum(string $digits): int
    {
        $sum = 0;
        foreach (str_split($digits) as $i => $digit) {
            $sum += intval($digit) * (15 - $i);
        }

        return $sum;
    }
}
