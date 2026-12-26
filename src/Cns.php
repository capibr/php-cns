<?php

declare(strict_types=1);

namespace Capibr\Cns;

use Capibr\Core\Contracts\AbstractValidatableDocument;
use Capibr\Core\Contracts\DocumentMeta;
use Capibr\Core\Contracts\ReasonCode;
use Capibr\Core\Contracts\ValidationResult;
use Capibr\Core\Support\Random;

/**
 * Valida números do CNS (Cartão Nacional de Saúde).
 *
 * Segue a rotina do Ministério da Saúde: um cartão que começa com 1 ou 2 é
 * definitivo e derivado de um número de PIS; um cartão que começa com 7, 8 ou 9 é
 * provisório e só precisa ter a soma ponderada divisível por 11.
 *
 * Use como objeto (`(new Cns($value))->validate()`, com listas de permissão e de bloqueio)
 * ou pelos atalhos estáticos, que espelham os auxiliares do TypeScript:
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
    /** Valida $value e devolve o resultado completo (valid, reason, normalized, meta). */
    public static function validateValue(string $value): ValidationResult
    {
        return (new self($value))->validate();
    }

    /** True quando $value é um CNS válido, com ou sem máscara. */
    public static function isValidValue(string $value): bool
    {
        return (new self($value))->isValid();
    }

    /** Aplica a máscara 000 0000 0000 0000 (melhor esforço: um valor que não cabe nela volta limpo). */
    public static function formatValue(string $value): string
    {
        return (new self($value))->format();
    }

    /** Remove todo caractere que não é dígito. */
    public static function stripValue(string $value): string
    {
        return (new self($value))->strip();
    }

    /**
     * Gera um CNS válido (tipo provisório, começando com 7, 8 ou 9).
     *
     * Os cartões provisórios só exigem que a soma ponderada (15..1) seja divisível por
     * 11, então os 14 primeiros dígitos são sorteados e o último é calculado; quando
     * nenhum dígito sozinho fecha a soma, sorteia de novo. Isso evita reproduzir as
     * regras de sufixo do cartão definitivo (tipos 1 e 2).
     *
     * @param bool $formatted Quando true, devolve a forma com máscara (000 0000 0000 0000).
     * @return string Um número que sempre passa em {@see validate()}.
     */
    public static function generate(bool $formatted = false): string
    {
        while (true) {
            $head = Random::randomDigits(14, (string) Random::randomInt(7, 9));

            // Soma ponderada (pesos 15..2) dos 14 primeiros dígitos; o 15º peso é 1,
            // então o último dígito precisa tornar o total divisível por 11.
            $last = (11 - (self::weightedSum($head) % 11)) % 11;

            if ($last < 10) {
                $value = $head . $last;

                return $formatted ? (new self($value))->format() : $value;
            }
            // Não existe último dígito 10: sorteia de novo.
        }
    }

    protected function documentName(): string
    {
        return 'cns';
    }

    protected function doValidate(): ?ReasonCode
    {
        $digits = $this->sanitize($this->raw());

        if (strlen($digits) !== 15) {
            return ReasonCode::WrongLength;
        }

        $first = $digits[0];

        // Definitivo (1 ou 2): montado a partir do PIS nos 11 primeiros dígitos (pesos de 15
        // a 5). DV = 11 - resto, com as regras do Ministério da Saúde:
        //   - DV 11 vira 0, sufixo '000';
        //   - DV 10: soma 2 à soma, DV = 11 - novo resto, sufixo '001';
        //   - nos demais casos, sufixo '000'.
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

        // Provisório (7, 8 ou 9): a soma ponderada (pesos de 15 a 1) precisa ser divisível por 11.
        if ($first === '7' || $first === '8' || $first === '9') {
            return self::weightedSum($digits) % 11 === 0 ? null : ReasonCode::BadCheckDigit;
        }

        // Nenhum outro dígito inicial é faixa de CNS.
        return ReasonCode::InvalidFormat;
    }

    /** Tipo do CNS pelo dígito inicial: 1 e 2 definitivo; 7, 8 e 9 provisório. */
    protected function extractMeta(string $normalized): DocumentMeta
    {
        $first = $normalized[0];

        return new DocumentMeta(type: $first === '1' || $first === '2' ? 'definitive' : 'provisional');
    }

    /** Máscara canônica do CNS: 000 0000 0000 0000. */
    protected function mask(string $stripped): string
    {
        return preg_replace('/^(\d{3})(\d{4})(\d{4})(\d{4})$/', '$1 $2 $3 $4', $stripped) ?? $stripped;
    }

    /** Soma de cada dígito de $digits vezes seu peso, a partir de 15 e decrescendo. */
    private static function weightedSum(string $digits): int
    {
        $sum = 0;
        foreach (str_split($digits) as $i => $digit) {
            $sum += intval($digit) * (15 - $i);
        }

        return $sum;
    }
}
