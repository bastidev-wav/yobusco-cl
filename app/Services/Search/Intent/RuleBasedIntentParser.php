<?php

declare(strict_types=1);

namespace App\Services\Search\Intent;

use App\Enums\ListingType;
use App\Libraries\Text;

/**
 * Interpreta consultas como «Busco casa de 3 dormitorios en Concepción hasta 600 mil»
 * mediante reglas: intención, categoría, ubicación, precio y atributos.
 * Funciona sin servicios externos y es determinista (ideal para pruebas).
 */
class RuleBasedIntentParser implements IntentParserInterface
{
    private const NUMBER_WORDS = ['un' => 1, 'uno' => 1, 'una' => 1, 'dos' => 2, 'tres' => 3, 'cuatro' => 4, 'cinco' => 5, 'seis' => 6, 'siete' => 7, 'ocho' => 8, 'nueve' => 9, 'diez' => 10];

    private const FIND_VERBS = '/\b(estoy buscando|se busca|se necesita|busco|buscando|necesito|necesitamos|quiero|quisiera|requiero|busca)\b/';

    /** Quien empieza con un verbo de oferta ("vendo…", "quiero vender…", "voy a publicar…") quiere publicar, no buscar. */
    private const OFFER_VERBS = '/^\s*(?:(?:quiero|quisiera|voy a|me gustaria|deseo|puedo|necesito)\s+)?(?:vendo|vender|vendemos|ofrezco|ofrecer|ofrecemos|permuto|permutar|regalo|regalar|arriendo mi|arrendar mi|publicar|publico)\b/';

    /** sinónimo => [categoría, subcategoría|null, tipo(s) por defecto] */
    private const KEYWORDS = [
        // Propiedades (subcategorías)
        'casa' => ['propiedades', 'casas'], 'casas' => ['propiedades', 'casas'],
        'departamento' => ['propiedades', 'departamentos'], 'departamentos' => ['propiedades', 'departamentos'], 'depto' => ['propiedades', 'departamentos'],
        'deptos' => ['propiedades', 'departamentos'], 'dpto' => ['propiedades', 'departamentos'], 'dptos' => ['propiedades', 'departamentos'], 'depa' => ['propiedades', 'departamentos'],
        'parcela' => ['propiedades', 'parcelas'], 'parcelas' => ['propiedades', 'parcelas'], 'terreno' => ['propiedades', 'terrenos'], 'terrenos' => ['propiedades', 'terrenos'],
        'sitio' => ['propiedades', 'sitios'], 'sitios' => ['propiedades', 'sitios'], 'oficina' => ['propiedades', 'oficinas'], 'oficinas' => ['propiedades', 'oficinas'],
        'bodega' => ['propiedades', 'bodegas'], 'bodegas' => ['propiedades', 'bodegas'], 'estacionamiento' => ['propiedades', 'estacionamientos'], 'estacionamientos' => ['propiedades', 'estacionamientos'],
        'pieza' => ['propiedades', 'piezas'], 'habitacion' => ['propiedades', 'piezas'], 'propiedad' => ['propiedades', null], 'propiedades' => ['propiedades', null],
        // Servicios
        'fotografo' => ['servicios', 'fotografia'], 'fotografa' => ['servicios', 'fotografia'], 'fotografia' => ['servicios', 'fotografia'], 'fotografos' => ['servicios', 'fotografia'],
        'videografo' => ['servicios', 'video'], 'audiovisual' => ['servicios', 'video'], 'programador' => ['servicios', 'programacion'], 'desarrollador' => ['servicios', 'programacion'],
        'programadores' => ['servicios', 'programacion'], 'disenador' => ['servicios', 'diseno'], 'disenadora' => ['servicios', 'diseno'], 'diseno' => ['servicios', 'diseno'],
        'marketing' => ['servicios', 'marketing'], 'tecnico' => ['servicios', 'tecnicos'], 'tecnicos' => ['servicios', 'tecnicos'], 'electricista' => ['servicios', 'electricidad'],
        'electricistas' => ['servicios', 'electricidad'], 'gasfiter' => ['servicios', 'gasfiteria'], 'gasfiteria' => ['servicios', 'gasfiteria'], 'plomero' => ['servicios', 'gasfiteria'],
        'constructor' => ['servicios', 'construccion'], 'maestro' => ['servicios', 'construccion'], 'albanil' => ['servicios', 'construccion'], 'remodelacion' => ['servicios', 'construccion'],
        'sonido' => ['servicios', 'sonido-iluminacion'], 'iluminacion' => ['servicios', 'sonido-iluminacion'], 'banqueteria' => ['servicios', 'eventos'], 'catering' => ['servicios', 'eventos'],
        'flete' => ['servicios', 'transporte'], 'fletes' => ['servicios', 'transporte'], 'mudanza' => ['servicios', 'transporte'], 'profesor' => ['servicios', 'clases'], 'clases' => ['servicios', 'clases'],
        'tutor' => ['servicios', 'clases'], 'abogado' => ['servicios', 'legal'], 'abogada' => ['servicios', 'legal'], 'contador' => ['servicios', 'contabilidad'], 'contadora' => ['servicios', 'contabilidad'],
        'kinesiologo' => ['servicios', 'salud-bienestar'], 'psicologo' => ['servicios', 'salud-bienestar'], 'nutricionista' => ['servicios', 'salud-bienestar'], 'limpieza' => ['servicios', 'limpieza'],
        'jardinero' => ['servicios', 'jardineria'], 'jardineria' => ['servicios', 'jardineria'],
        // Productos
        'notebook' => ['productos', 'computacion'], 'laptop' => ['productos', 'computacion'], 'computador' => ['productos', 'computacion'], 'celular' => ['productos', 'celulares'],
        'iphone' => ['productos', 'celulares'], 'smartphone' => ['productos', 'celulares'], 'tablet' => ['productos', 'celulares'], 'camara' => ['productos', 'camaras'],
        'lente' => ['productos', 'camaras'], 'consola' => ['productos', 'videojuegos'], 'playstation' => ['productos', 'videojuegos'], 'xbox' => ['productos', 'videojuegos'],
        'sofa' => ['productos', 'hogar'], 'mueble' => ['productos', 'hogar'], 'refrigerador' => ['productos', 'electrodomesticos'], 'lavadora' => ['productos', 'electrodomesticos'],
        'zapatillas' => ['productos', 'ropa'], 'guitarra' => ['productos', 'musica'], 'piano' => ['productos', 'musica'], 'taladro' => ['productos', 'herramientas'],
        // Vehículos
        'auto' => ['vehiculos', 'autos'], 'autos' => ['vehiculos', 'autos'], 'automovil' => ['vehiculos', 'autos'], 'camioneta' => ['vehiculos', 'camionetas'],
        'suv' => ['vehiculos', 'camionetas'], 'moto' => ['vehiculos', 'motos'], 'motos' => ['vehiculos', 'motos'], 'camion' => ['vehiculos', 'camiones'],
        'bicicleta' => ['vehiculos', 'bicicletas'], 'repuestos' => ['vehiculos', 'repuestos'], 'repuesto' => ['vehiculos', 'repuestos'],
        // Trabajo
        'empleo' => ['trabajos', null], 'trabajo' => ['trabajos', null], 'vacante' => ['trabajos', null], 'practica' => ['trabajos', 'practicas'],
    ];

    public function name(): string
    {
        return 'rules';
    }

    public function parse(string $text): SearchIntent
    {
        $intent = new SearchIntent($text);
        $work   = ' ' . Text::ascii($text) . ' ';
        $work   = preg_replace('/[¿?¡!,;:()"]/u', ' ', $work) ?? $work;

        if (preg_match(self::OFFER_VERBS, trim($work) . ' ')) {
            $intent->intent = 'offer';
        }
        $work = preg_replace(self::FIND_VERBS, ' ', $work) ?? $work;
        $work = preg_replace(self::OFFER_VERBS, ' ', $work) ?? $work;

        $work = $this->extractBedBath($work, $intent);
        $work = $this->extractOperation($work, $intent);
        $work = $this->extractPrice($work, $intent);
        $work = $this->extractLocation($work, $intent);
        $work = $this->extractCategory($work, $intent);

        $intent->residual   = $this->cleanResidual($work);
        $facets             = (int) ($intent->categorySlug !== null) + (int) ($intent->communeId !== null) + (int) ($intent->priceMax !== null || $intent->priceMin !== null) + (int) ($intent->bedrooms !== null) + (int) ($intent->operation !== null);
        $intent->confidence = min($facets / 3, 1.0);

        return $intent;
    }

    // ------------------------------------------------------------------

    private function extractBedBath(string $work, SearchIntent $intent): string
    {
        // "3d2b", "3d/2b", "3d 2b"
        if (preg_match('/\b(\d)\s*d\s*[\/\-y ]?\s*(\d)\s*b\b/', $work, $m)) {
            $intent->bedrooms = (int) $m[1];
            $intent->bathrooms = (int) $m[2];
            $intent->matches[] = ['key' => 'dormitorios', 'label' => $m[1] . ' dormitorios'];
            $intent->matches[] = ['key' => 'banos', 'label' => $m[2] . ($m[2] === '1' ? ' baño' : ' baños')];
            $work = str_replace($m[0], ' ', $work);
        }

        $words = implode('|', array_keys(self::NUMBER_WORDS));
        if ($intent->bedrooms === null && preg_match('/\b(\d{1,2}|' . $words . ')\s*(?:dormitorios?|dorms?|habitaciones?|piezas?|cuartos?|d)\b/', $work, $m)) {
            $n = ctype_digit($m[1]) ? (int) $m[1] : self::NUMBER_WORDS[$m[1]];
            if ($n >= 1 && $n <= 20) {
                $intent->bedrooms  = $n;
                $intent->matches[] = ['key' => 'dormitorios', 'label' => $n . ($n === 1 ? ' dormitorio' : ' dormitorios')];
                $work              = str_replace($m[0], ' ', $work);
            }
        }

        if ($intent->bathrooms === null && preg_match('/\b(\d{1,2}|' . $words . ')\s*(?:banos?|bano|b)\b/', $work, $m)) {
            $n = ctype_digit($m[1]) ? (int) $m[1] : self::NUMBER_WORDS[$m[1]];
            if ($n >= 1 && $n <= 20) {
                $intent->bathrooms = $n;
                $intent->matches[] = ['key' => 'banos', 'label' => $n . ($n === 1 ? ' baño' : ' baños')];
                $work              = str_replace($m[0], ' ', $work);
            }
        }

        return $work;
    }

    private function extractOperation(string $work, SearchIntent $intent): string
    {
        if (preg_match('/\b(?:en\s+)?(arriendo|arrendar|arrendamiento|alquiler|alquilar|se arrienda|arriendan)\b/', $work, $m)) {
            $intent->operation = 'rent';
            $intent->matches[] = ['key' => 'operacion', 'label' => 'Arriendo'];
            $work = str_replace($m[0], ' ', $work);
        } elseif (preg_match('/\b(?:en\s+)?(venta|vender|se vende|comprar|compra)\b/', $work, $m)) {
            $intent->operation = 'sale';
            $intent->matches[] = ['key' => 'operacion', 'label' => 'Venta'];
            $work = str_replace($m[0], ' ', $work);
        }

        return $work;
    }

    private function extractPrice(string $work, SearchIntent $intent): string
    {
        $amount = '(?:(?:\$|uf|us\$|usd)\s*)?(\d{1,3}(?:[.,]\d{3})+|\d+(?:[.,]\d+)?)\s*(millones?|millon|mm|mil|lucas?|palos?|k|uf|pesos|clp|usd|dolares?)?';

        // entre X y Y
        if (preg_match('/\bentre\s+' . $amount . '\s+y\s+' . $amount . '/', $work, $m)) {
            $a = $this->amount($m[1], $m[2] ?? '', $m[0]);
            $b = $this->amount($m[3], $m[4] ?? ($m[2] ?? ''), $m[0]);
            if ($a !== null && $b !== null) {
                $intent->priceMin = min($a, $b);
                $intent->priceMax = max($a, $b);
                $intent->matches[] = ['key' => 'precio', 'label' => 'Entre ' . money($intent->priceMin) . ' y ' . money($intent->priceMax)];
                return str_replace($m[0], ' ', $work);
            }
        }

        if (preg_match('/\b(hasta|maximo|max|menos de|no mas de|bajo|presupuesto de|presupuesto|a lo mas|tope)\s+' . $amount . '/', $work, $m)) {
            $v = $this->amount($m[2], $m[3] ?? '', $m[0]);
            if ($v !== null) {
                $intent->priceMax  = $v;
                $intent->matches[] = ['key' => 'precio_max', 'label' => 'Hasta ' . money($v)];

                return str_replace($m[0], ' ', $work);
            }
        }

        if (preg_match('/\b(desde|minimo|min|mas de|sobre|a partir de)\s+' . $amount . '/', $work, $m)) {
            $v = $this->amount($m[2], $m[3] ?? '', $m[0]);
            if ($v !== null) {
                $intent->priceMin  = $v;
                $intent->matches[] = ['key' => 'precio_min', 'label' => 'Desde ' . money($v)];

                return str_replace($m[0], ' ', $work);
            }
        }

        // Monto suelto con unidad explícita ("600 mil", "$600.000", "3500 uf"): se asume presupuesto máximo.
        if (preg_match('/(?:\$|uf|us\$|usd)\s*(\d{1,3}(?:[.,]\d{3})+|\d+(?:[.,]\d+)?)\s*(millones?|millon|mm|mil|lucas?|palos?|k|uf)?|(\d{1,3}(?:[.,]\d{3})+|\d+(?:[.,]\d+)?)\s*(millones?|millon|mm|mil|lucas?|palos?|k|uf|clp|usd)/', $work, $m)) {
            $num  = $m[1] !== '' ? $m[1] : ($m[3] ?? '');
            $unit = $m[1] !== '' ? ($m[2] ?? '') : ($m[4] ?? '');
            $v    = $this->amount($num, $unit, $m[0]);
            if ($v !== null && $v > 0) {
                $intent->priceMax  = $v;
                $intent->matches[] = ['key' => 'precio_max', 'label' => 'Hasta ' . money($v)];

                return str_replace($m[0], ' ', $work);
            }
        }

        return $work;
    }

    private function extractLocation(string $work, SearchIntent $intent): string
    {
        $commune = service('geo')->detectInText($work);
        if ($commune === null) {
            return $work;
        }

        $intent->communeId   = (int) $commune['id'];
        $intent->communeName = $commune['name'];
        $intent->matches[]   = ['key' => 'comuna', 'label' => $commune['name']];

        $name = Text::normalize($commune['name']);

        return preg_replace('/\b(?:en|de|del|cerca de|por)?\s*' . preg_quote($name, '/') . '\b/', ' ', $work) ?? $work;
    }

    private function extractCategory(string $work, SearchIntent $intent): string
    {
        $tokens    = array_values(array_filter(explode(' ', Text::normalize($work))));
        $category  = null;
        $sub       = null;
        $consumed  = [];

        foreach ($tokens as $token) {
            $entry = self::KEYWORDS[$token] ?? null;
            if ($entry === null) {
                continue;
            }
            // Se prefiere la primera palabra con subcategoría concreta; propiedades pisa genéricos.
            if ($category === null || ($entry[1] !== null && $sub === null)) {
                [$category, $sub] = $entry;
            }
            $consumed[] = $token;
        }

        // Una operación de venta/arriendo sin otro contexto implica propiedades.
        if ($category === null && $intent->operation === 'rent') {
            $category = 'propiedades';
        }

        if ($category === null) {
            return $work;
        }

        $catData = service('categories')->category($category);
        if ($catData === null) {
            return $work;
        }

        $intent->categorySlug = $category;
        $intent->matches[]    = ['key' => 'categoria', 'label' => $catData['name']];

        if ($sub !== null) {
            $subData = service('categories')->subcategoryBySlug((int) $catData['id'], $sub);
            if ($subData !== null) {
                $intent->subcategorySlug = $sub;
                $intent->matches[]       = ['key' => 'subcategoria', 'label' => $subData['name']];
            }
        }

        $intent->types = $this->typesFor($category, $sub, $intent);

        foreach (array_unique($consumed) as $token) {
            $work = preg_replace('/\b' . preg_quote($token, '/') . '\b/', ' ', $work) ?? $work;
        }

        return $work;
    }

    /** @return list<string> */
    private function typesFor(string $category, ?string $sub, SearchIntent $intent): array
    {
        return match ($category) {
            'propiedades' => $intent->operation === 'rent' ? [ListingType::PROPERTY_RENT->value] : ($intent->operation === 'sale' ? [ListingType::PROPERTY_SALE->value] : [ListingType::PROPERTY_SALE->value, ListingType::PROPERTY_RENT->value]),
            'servicios'   => [ListingType::SERVICE->value],
            'trabajos'    => [ListingType::JOB->value],
            'productos', 'vehiculos' => [ListingType::PRODUCT->value],
            default       => [],
        };
    }

    private function cleanResidual(string $work): string
    {
        $stop   = ['de', 'del', 'la', 'las', 'el', 'los', 'en', 'un', 'una', 'unos', 'unas', 'y', 'o', 'a', 'con', 'sin', 'para', 'por', 'que', 'se', 'su', 'mi', 'hasta', 'desde', 'cerca', 'al', 'me', 'quiero', 'ver', 'buscar', 'algo', 'mas', 'menos'];
        $tokens = array_filter(explode(' ', Text::normalize($work)), static fn (string $t): bool => $t !== '' && ! in_array($t, $stop, true));

        return trim(implode(' ', $tokens));
    }

    /**
     * Convierte "600", "mil" => 600.000 CLP; "3500 uf" => CLP equivalentes.
     */
    private function amount(string $number, string $unit, string $context): ?int
    {
        $n = trim($number);
        if (preg_match('/^\d{1,3}(\.\d{3})+$/', $n)) {
            $value = (float) str_replace('.', '', $n);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+$/', $n)) {
            $value = (float) str_replace(',', '', $n);
        } else {
            $value = (float) str_replace(',', '.', $n);
        }

        $unit = trim($unit);
        $isUf = $unit === 'uf' || (bool) preg_match('/\buf\s*' . preg_quote($number, '/') . '/', $context);
        $isUsd = in_array($unit, ['usd', 'dolar', 'dolares'], true) || str_contains($context, 'us$');

        $multiplier = match (true) {
            in_array($unit, ['millon', 'millones', 'mm', 'palo', 'palos'], true) => 1_000_000,
            in_array($unit, ['mil', 'luca', 'lucas', 'k'], true)                 => 1_000,
            default                                                              => 1,
        };

        $value *= $multiplier;
        if ($value <= 0) {
            return null;
        }

        if ($isUf) {
            return service('currency')->toClp($value, 'UF');
        }
        if ($isUsd) {
            return service('currency')->toClp($value, 'USD');
        }

        return (int) round($value);
    }
}
