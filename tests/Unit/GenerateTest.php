<?php

declare(strict_types=1);

use Capibr\Cns\Cns;
use Capibr\Core\Support\Random;

/**
 * Faz Random::randomInt() devolver os dígitos de $digits em ordem (o primeiro responde
 * a randomInt(7, 9) e os demais a randomInt(0, 9)) e depois voltar a random_int().
 * Devolve a lista dos intervalos [min, max] pedidos.
 *
 * @return ArrayObject<int, array{int, int}>
 */
function cnsDraw(string $digits): ArrayObject
{
    /** @var ArrayObject<int, array{int, int}> $calls */
    $calls = new ArrayObject();
    Random::useSource(function (int $min, int $max) use ($digits, $calls): int {
        $i = count($calls);
        $calls->append([$min, $max]);

        return isset($digits[$i]) ? intval($digits[$i]) : random_int($min, $max);
    });

    return $calls;
}

afterEach(function () {
    Random::useSource(null);
});

describe('Cns::generate()', function () {
    it('generates valid numbers (500 samples)', function () {
        for ($i = 0; $i < 500; $i++) {
            $value = Cns::generate();
            expect($value)->toMatch('/^[789]\d{14}$/')
                ->and(Cns::isValidValue($value))->toBeTrue();
        }
    });

    it('honors the formatted flag', function () {
        for ($i = 0; $i < 50; $i++) {
            $value = Cns::generate(true);
            expect($value)->toMatch('/^\d{3} \d{4} \d{4} \d{4}$/')
                ->and(Cns::isValidValue($value))->toBeTrue();
        }
    });

    it('draws the leading digit from 7-9 and the rest from 0-9', function () {
        $calls = cnsDraw('70000000000000');

        Cns::generate();
        expect($calls->getArrayCopy())->toBe([[7, 9], ...array_fill(0, 13, [0, 9])]);
    });

    it('solves the last digit from the random head', function () {
        cnsDraw('70000000000000');
        expect(Cns::generate())->toBe('700000000000005');
        cnsDraw('80000000000000');
        expect(Cns::generate())->toBe('800000000000001');
        cnsDraw('90000000000000');
        expect(Cns::generate())->toBe('900000000000008');
        cnsDraw('89876543210123');
        expect(Cns::generate())->toBe('898765432101233');
        cnsDraw('70000000000009');
        expect(Cns::generate())->toBe('700000000000099');
    });

    it('closes with 0 when the head sum is already divisible by 11', function () {
        cnsDraw('70000000000008');

        expect(Cns::generate())->toBe('700000000000080');
    });

    it('formats the generated number when asked', function () {
        cnsDraw('70000000000000');

        expect(Cns::generate(true))->toBe('700 0000 0000 0005');
    });

    it('draws again when no single digit closes the sum', function () {
        // 70000000000003 pede um último dígito 10, então uma segunda cabeça é sorteada.
        $calls = cnsDraw('70000000000003' . '70000000000000');

        expect(Cns::generate())->toBe('700000000000005')
            ->and(count($calls))->toBe(28);
    });
});
