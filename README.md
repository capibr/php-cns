<p align="center"><img src="https://raw.githubusercontent.com/capibr/.github/main/assets/brand/logo.svg" width="72" alt="Capibr"></p>

# capibr/cns

Validação, formatação e geração de CNS (Cartão Nacional de Saúde, o cartão do SUS) para PHP.
Funciona offline e segue a rotina de validação do Ministério da Saúde: o cartão definitivo
(começa com 1 ou 2) é montado a partir de um PIS, e o provisório (começa com 7, 8 ou 9) precisa
ter a soma ponderada divisível por 11. A mesma API existe em TypeScript, no pacote
[`@capibr/cns`](https://github.com/capibr/br/tree/main/packages/js/cns).

**Documentação completa: [capibr.github.io/bibliotecas/cns](https://capibr.github.io/bibliotecas/cns)**

## Instalação

```sh
composer require capibr/cns
```

PHP 8.3 ou mais recente. Sem dependências além de [`capibr/core`](../core).

## Uso

Atalhos estáticos, os mesmos helpers do pacote TypeScript com o sufixo `Value`:

```php
use Capibr\Cns\Cns;

Cns::isValidValue('700 0000 0000 0005'); // true
Cns::isValidValue('700 0000 0000 0004'); // false
Cns::formatValue('100000000060018');     // '100 0000 0006 0018'
Cns::stripValue('100 0000 0006 0018');   // '100000000060018'
Cns::generate();                         // um CNS provisório válido, sem máscara
Cns::generate(true);                     // um CNS provisório válido, com máscara

$result = Cns::validateValue('300 0000 0000 0000');
$result->valid;          // false
$result->reason?->value; // 'invalid_format'
$result->normalized;     // '300000000000000'

Cns::validateValue('100 0000 0006 0018')->meta?->type; // 'definitive'
Cns::validateValue('700 0000 0000 0005')->meta?->type; // 'provisional'
```

Com o objeto você tem listas de permissão e de bloqueio e a versão que lança exceção:

```php
use Capibr\Cns\Cns;
use Capibr\Core\Exceptions\ValidationException;

(new Cns('700 0000 0000 0005'))->denyList(['700000000000005'])->validate()->reason; // ReasonCode::Denied
(new Cns('300 0000 0000 0000'))->allowList(['300000000000000'])->isValid();         // true

try {
    (new Cns('700 0000 0000 0004'))->validateOrFail();
} catch (ValidationException $e) {
    $e->reason; // ReasonCode::BadCheckDigit
}
```

As listas comparam sem máscara: `'700 0000 0000 0005'` e `'700000000000005'` são o mesmo valor. A
lista de permissão vence tudo, inclusive o dígito verificador, e um valor aceito por ela não traz
`meta`.

## API

| PHP                                 | TypeScript    | O que faz                                                                                    |
| ----------------------------------- | ------------- | -------------------------------------------------------------------------------------------- |
| `Cns::isValidValue($v)`             | `isValid(v)`  | `true` quando é um CNS válido, com ou sem máscara                                            |
| `Cns::validateValue($v)`            | `validate(v)` | `ValidationResult` com `valid`, `reason`, `normalized` e `meta`                              |
| `Cns::formatValue($v)`              | `format(v)`   | Aplica a máscara `000 0000 0000 0000`; o que não cabe na máscara volta só sem os separadores |
| `Cns::stripValue($v)`               | `strip(v)`    | Tira tudo o que não é dígito                                                                 |
| `Cns::generate($formatted = false)` | `generate(f)` | Um CNS provisório (7, 8 ou 9) válido e aleatório, para dados de teste                        |
| `new Cns($v)`                       | `new Cns(v)`  | Mesmo comportamento, com `allowList()`, `denyList()`, `validateOrFail()` e `raw()`           |

Motivos de rejeição (`Capibr\Core\Contracts\ReasonCode`), na ordem em que são verificados (as listas vêm antes do cálculo):

| `reason`          | Quando                                                              |
| ----------------- | ------------------------------------------------------------------- |
| `denied`          | O valor está na lista de bloqueio                                   |
| `wrong_length`    | Não sobram 15 dígitos depois de tirar o resto                       |
| `invalid_format`  | O primeiro dígito não é 1, 2, 7, 8 nem 9                            |
| `bad_check_digit` | A soma ou os dígitos finais não batem com a regra do tipo de cartão |

`meta->type` traz o tipo do cartão pelo primeiro dígito:

| 1º dígito | `meta->type`  | Regra                                                                                     |
| --------- | ------------- | ----------------------------------------------------------------------------------------- |
| 1 ou 2    | `definitive`  | PIS nos 11 primeiros dígitos (pesos 15 a 5), depois `000` e o dígito, ou `001` e o dígito |
| 7, 8 ou 9 | `provisional` | A soma de cada dígito vezes o peso (15 a 1) é divisível por 11                            |

`generate()` gera só cartões provisórios e serve para dados de teste: os números passam na
validação, mas são aleatórios e podem coincidir com o cartão de uma pessoa real.

## Licença

[MIT](LICENSE)
