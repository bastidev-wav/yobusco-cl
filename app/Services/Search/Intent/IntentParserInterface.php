<?php

declare(strict_types=1);

namespace App\Services\Search\Intent;

/**
 * Parser de intención de búsqueda. La implementación inicial es por reglas
 * (RuleBasedIntentParser). Para conectar IA más adelante basta con implementar esta
 * interfaz (por ejemplo, llamando a un modelo que devuelva el JSON de SearchIntent::fromArray)
 * y registrarla en SearchIntentService. Ninguna otra parte del sistema cambia.
 */
interface IntentParserInterface
{
    public function name(): string;

    public function parse(string $text): SearchIntent;
}
