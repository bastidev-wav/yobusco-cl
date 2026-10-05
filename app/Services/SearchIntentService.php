<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Search\Intent\IntentParserInterface;
use App\Services\Search\Intent\RuleBasedIntentParser;
use App\Services\Search\Intent\SearchIntent;

/**
 * Interpreta consultas en lenguaje natural. Hoy usa reglas; la IA se conecta
 * implementando IntentParserInterface y pasándola al constructor (o registrándola en
 * Config\Services::searchIntent()). Si un parser falla, se cae al de reglas.
 */
class SearchIntentService
{
    public function __construct(
        private readonly ?IntentParserInterface $parser = null,
        private readonly ?IntentParserInterface $fallback = null,
    ) {
    }

    public function parse(string $query): SearchIntent
    {
        $query = trim($query);
        if ($query === '') {
            return new SearchIntent('');
        }

        $parser = $this->parser ?? new RuleBasedIntentParser();

        try {
            return $parser->parse($query);
        } catch (\Throwable $e) {
            log_message('error', 'Parser de intención «' . $parser->name() . '» falló: ' . $e->getMessage());

            return ($this->fallback ?? new RuleBasedIntentParser())->parse($query);
        }
    }

    /**
     * Intención + categoría/subcategoría resueltas a ids, lista para SearchCriteria.
     *
     * @return array<string, mixed> parámetros tipo querystring
     */
    public function toParams(SearchIntent $intent): array
    {
        $params = $intent->toCriteriaParams();

        if ($intent->categorySlug !== null) {
            $category = service('categories')->category($intent->categorySlug);
            if ($category !== null) {
                $params['categoria'] = (int) $category['id'];
                if ($intent->subcategorySlug !== null) {
                    $sub = service('categories')->subcategoryBySlug((int) $category['id'], $intent->subcategorySlug);
                    if ($sub !== null) {
                        $params['subcategoria'] = (int) $sub['id'];
                    }
                }
            }
        }

        return $params;
    }
}
