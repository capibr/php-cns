<?php

declare(strict_types=1);

use Capibr\Cns\Cns;
use Capibr\Core\Contracts\ReasonCode;
use Capibr\Core\Exceptions\ValidationException;

describe(Cns::class, function () {

    it('validates CNS starting with 1/2 (definitive) and 7 (provisional)', function () {
        expect((new Cns('100000000060018'))->isValid())->toBeTrue();
        expect((new Cns('100000000000007'))->isValid())->toBeTrue();
        expect((new Cns('700000000000005'))->isValid())->toBeTrue();
        expect((new Cns(' 1000 0000 0060-018 '))->isValid())->toBeTrue();
        expect((new Cns('7000 0000 0000-005'))->isValid())->toBeTrue();
    });

    it('rejects wrong check logic or start digit', function () {
        expect((new Cns('100000000060019'))->isValid())->toBeFalse();
        expect((new Cns('700000000000004'))->isValid())->toBeFalse();
        expect((new Cns('300000000000000'))->isValid())->toBeFalse();
        expect((new Cns('10000000006001'))->isValid())->toBeFalse();
        expect((new Cns('1000000000600180'))->isValid())->toBeFalse();
    });

    it('allowList wins and denyList blocks even if domain logic disagrees', function () {
        expect((new Cns('300000000000000'))->allowList(['300000000000000'])->validateOrFail())->toBeNull();

        $bl = (new Cns('100000000000007'))->denyList(['100000000000007']);
        expect($bl->isValid())->toBeFalse();
        expect(fn () => $bl->validateOrFail())->toThrow(ValidationException::class, 'cns: denied');
    });

    it('covers the dv==10 branch for 1/2 starters explicitly', function () {
        expect((new Cns('100000000060018'))->isValid())->toBeTrue();
        expect((new Cns('298765432100018'))->isValid())->toBeTrue();
    });

    it('hits dv==11 branch (definitive CNS with "000" + dv=0)', function () {
        expect((new Cns('100000000080000'))->isValid())->toBeTrue();
        expect((new Cns('123456789010000'))->isValid())->toBeTrue();
    });

    it('validates CNS starting with 2 (definitive)', function () {
        expect((new Cns('200000000000003'))->isValid())->toBeTrue();
    });

    it('validates CNS starting with 8 (provisional)', function () {
        expect((new Cns('800000000000001'))->isValid())->toBeTrue();
        expect((new Cns('898765432101233'))->isValid())->toBeTrue();
    });

    it('validates CNS starting with 9 (provisional)', function () {
        expect((new Cns('900000000000008'))->isValid())->toBeTrue();
    });

    it('rejects CNS starting with 4, 5, or 6', function () {
        expect((new Cns('400000000000000'))->isValid())->toBeFalse();
        expect((new Cns('500000000000000'))->isValid())->toBeFalse();
        expect((new Cns('600000000000000'))->isValid())->toBeFalse();
    });

    it('rejects CNS starting with 3 even when sum%11==0 under provisional logic', function () {
        expect((new Cns('300000000000050'))->isValid())->toBeFalse();
    });

    it('validates provisional CNS that would fail definitive logic', function () {
        expect((new Cns('700000000012100'))->isValid())->toBeTrue();
        expect((new Cns('799999999999994'))->isValid())->toBeTrue();
    });

    it('rejects CNS with valid digits but extra length', function () {
        expect((new Cns('1000000000600180'))->isValid())->toBeFalse();
    });

    it('reports the reason of each rejection', function () {
        foreach (['0', '3', '4', '5', '6'] as $first) {
            expect((new Cns($first . '00000000000000'))->validate()->reason)->toBe(ReasonCode::InvalidFormat);
        }
        expect((new Cns('100000000060019'))->validate()->reason)->toBe(ReasonCode::BadCheckDigit);
        expect((new Cns('100000000000107'))->validate()->reason)->toBe(ReasonCode::BadCheckDigit); // sufixo 001 onde cabe 000
        expect((new Cns('100000000060008'))->validate()->reason)->toBe(ReasonCode::BadCheckDigit); // sufixo 000 onde cabe 001
        expect((new Cns('100000000080001'))->validate()->reason)->toBe(ReasonCode::BadCheckDigit);
        expect((new Cns('200000000000004'))->validate()->reason)->toBe(ReasonCode::BadCheckDigit);
        expect((new Cns('700000000000004'))->validate()->reason)->toBe(ReasonCode::BadCheckDigit);
        expect((new Cns('800000000000002'))->validate()->reason)->toBe(ReasonCode::BadCheckDigit);
        expect((new Cns('900000000000009'))->validate()->reason)->toBe(ReasonCode::BadCheckDigit);
        expect((new Cns('10000000006001'))->validate()->reason)->toBe(ReasonCode::WrongLength);
        expect((new Cns(''))->validate()->reason)->toBe(ReasonCode::WrongLength);
    });

    it('returns the card type in meta, with the full fixed shape', function () {
        $result = (new Cns('100 0000 0006 0018'))->validate();
        expect($result->valid)->toBeTrue()
            ->and($result->reason)->toBeNull()
            ->and($result->normalized)->toBe('100000000060018');

        $meta = $result->meta;
        expect($meta?->type)->toBe('definitive')
            ->and($meta?->uf)->toBeNull()
            ->and($meta?->brand)->toBeNull()
            ->and($meta?->keyType)->toBeNull()
            ->and($meta?->isHeadOffice)->toBeNull()
            ->and($meta?->isAlphanumeric)->toBeNull()
            ->and($meta?->pattern)->toBeNull();

        expect((new Cns('200000000000003'))->validate()->meta?->type)->toBe('definitive')
            ->and((new Cns('700000000000005'))->validate()->meta?->type)->toBe('provisional')
            ->and((new Cns('800000000000001'))->validate()->meta?->type)->toBe('provisional')
            ->and((new Cns('900000000000008'))->validate()->meta?->type)->toBe('provisional');
    });

    it('allow-listed values are valid but carry no metadata (meta is null)', function () {
        $result = (new Cns('123'))->allowList(['123'])->validate();
        expect($result->valid)->toBeTrue()
            ->and($result->meta)->toBeNull();
    });

    it('allowList()/denyList() match regardless of formatting (both sides sanitized)', function () {
        expect((new Cns('300000000000000'))->allowList(['300 0000 0000 0000'])->isValid())->toBeTrue();
        expect((new Cns('700 0000 0000 0005'))->denyList(['700000000000005'])->validate()->reason)->toBe(ReasonCode::Denied);
    });

    it('validateOrFail() returns void when valid', function () {
        expect((new Cns('700000000000005'))->validateOrFail())->toBeNull();
    });

    it('validateOrFail() throws ValidationException carrying structured context', function () {
        try {
            (new Cns('300 0000 0000 0000'))->validateOrFail();
            $this->fail('expected ValidationException');
        } catch (ValidationException $e) {
            expect($e->document)->toBe('cns');
            expect($e->reason)->toBe(ReasonCode::InvalidFormat);
            expect($e->normalized)->toBe('300000000000000');
            expect($e->getMessage())->toBe('cns: invalid_format');
        }
    });

    it('raw() returns the input as given', function () {
        expect((new Cns('700 0000 0000 0005'))->raw())->toBe('700 0000 0000 0005');
    });

    it('strip() returns the canonical unformatted value', function () {
        expect((new Cns('700 0000 0000 0005'))->strip())->toBe('700000000000005');
        expect((new Cns('700000000000005'))->strip())->toBe('700000000000005');
    });

    it('format() applies the canonical mask', function () {
        expect((new Cns('100000000060018'))->format())->toBe('100 0000 0006 0018');
        expect((new Cns('1000.0000.0060-018'))->format())->toBe('100 0000 0006 0018');
    });

    it('format() is best-effort: returns the stripped value when it does not fit the mask', function () {
        expect((new Cns('700'))->format())->toBe('700');
        expect((new Cns('70000000000000'))->format())->toBe('70000000000000');
        expect((new Cns('7000000000000050'))->format())->toBe('7000000000000050');
    });

    it('answers a 1 MB input in linear time, without backtracking', function () {
        // Protege contra uma expressão regular com backtracking: a execução levaria minutos
        // ou terminaria num erro de limite de backtracking do PCRE.
        $mb = 1024 * 1024;
        foreach ([str_repeat('1', $mb), str_repeat('a', $mb), str_repeat('1 ', $mb / 2), str_repeat("\xff", $mb)] as $value) {
            $cns = (new Cns($value))->denyList(['0'])->allowList(['1']);
            $result = $cns->validate();
            $digits = preg_replace('/\D/', '', $value);
            expect($result->reason)->toBe(ReasonCode::WrongLength)
                ->and($result->normalized)->toBe($digits)
                ->and($cns->format())->toBe($digits);
        }
    });
});

describe('Cns static shortcuts', function () {
    it('validateValue()', function () {
        $result = Cns::validateValue('700 0000 0000 0005');
        expect($result->valid)->toBeTrue()
            ->and($result->normalized)->toBe('700000000000005')
            ->and($result->meta?->type)->toBe('provisional')
            ->and(Cns::validateValue('300 0000 0000 0000')->reason)->toBe(ReasonCode::InvalidFormat);
    });

    it('isValidValue()', function () {
        expect(Cns::isValidValue('700 0000 0000 0005'))->toBeTrue()
            ->and(Cns::isValidValue('700 0000 0000 0004'))->toBeFalse();
    });

    it('formatValue()', function () {
        expect(Cns::formatValue('700000000000005'))->toBe('700 0000 0000 0005')
            ->and(Cns::formatValue('700'))->toBe('700');
    });

    it('stripValue()', function () {
        expect(Cns::stripValue('700 0000 0000 0005'))->toBe('700000000000005');
    });
});
