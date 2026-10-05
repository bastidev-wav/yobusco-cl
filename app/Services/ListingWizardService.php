<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Listing;
use App\Entities\User;
use App\Enums\ListingType;
use App\Libraries\AttributeSchema;
use App\Libraries\Geo;
use App\Libraries\MoneyInput;
use App\Models\ListingAttributeModel;
use App\Models\ListingModel;
use App\Models\ProductModel;
use App\Models\RequestModel;
use App\Models\ServiceModel;

/**
 * Asistente de publicación (wizard) con flujos distintos según el tipo:
 *
 *  general  (producto/empleo/negocio/otro): tipo → categoría → información → fotos → ubicación → precio → vista previa → publicar
 *  property (propiedades): tipo → operación → características → precio → ubicación → fotos → descripción → adicionales → contacto → vista previa → publicar
 *  service  (servicios): servicio → categoría → descripción → precio → ubicación → cobertura → disponibilidad → portafolio → contacto → vista previa
 *  request  (solicitudes): ¿qué buscas? → categoría → ubicación → presupuesto → fecha → urgencia → requisitos → descripción → publicar
 *
 * Cada paso guarda en el borrador (incluso parcialmente, "Guardar borrador"), valida en el
 * servidor y nunca confía en lo que mostró la interfaz.
 */
class ListingWizardService
{
    /**
     * Definición de pasos: [clave, título, icono, tipos excluidos].
     *
     * @var array<string, list<array{0: string, 1: string, 2: string, 3?: list<string>}>>
     */
    private const FLOWS = [
        'general' => [
            ['type', 'Tipo', 'fa-solid fa-shapes'],
            ['category', 'Categoría', 'fa-solid fa-folder-tree'],
            ['info', 'Información', 'fa-solid fa-pen-to-square'],
            ['photos', 'Fotos', 'fa-solid fa-images'],
            ['location', 'Ubicación', 'fa-solid fa-location-dot'],
            ['price', 'Precio', 'fa-solid fa-tag', ['JOB', 'BUSINESS']],
            ['preview', 'Vista previa', 'fa-solid fa-eye'],
            ['publish', 'Publicar', 'fa-solid fa-rocket'],
        ],
        'property' => [
            ['property_type', 'Tipo', 'fa-solid fa-house'],
            ['operation', 'Operación', 'fa-solid fa-right-left'],
            ['features', 'Características', 'fa-solid fa-ruler-combined'],
            ['price', 'Precio', 'fa-solid fa-tag'],
            ['location', 'Ubicación', 'fa-solid fa-location-dot'],
            ['photos', 'Fotos', 'fa-solid fa-images'],
            ['description', 'Descripción', 'fa-solid fa-align-left'],
            ['extras', 'Adicionales', 'fa-solid fa-sparkles'],
            ['contact', 'Contacto', 'fa-solid fa-address-book'],
            ['preview', 'Vista previa', 'fa-solid fa-eye'],
            ['publish', 'Publicar', 'fa-solid fa-rocket'],
        ],
        'service' => [
            ['service', 'Servicio', 'fa-solid fa-screwdriver-wrench'],
            ['category', 'Categoría', 'fa-solid fa-folder-tree'],
            ['description', 'Descripción', 'fa-solid fa-align-left'],
            ['price', 'Precio', 'fa-solid fa-tag'],
            ['location', 'Ubicación', 'fa-solid fa-location-dot'],
            ['coverage', 'Cobertura', 'fa-solid fa-map'],
            ['availability', 'Disponibilidad', 'fa-solid fa-calendar-check'],
            ['portfolio', 'Portafolio', 'fa-solid fa-images'],
            ['contact', 'Contacto', 'fa-solid fa-address-book'],
            ['preview', 'Vista previa', 'fa-solid fa-eye'],
        ],
        'request' => [
            ['what', '¿Qué buscas?', 'fa-solid fa-magnifying-glass'],
            ['category', 'Categoría', 'fa-solid fa-folder-tree'],
            ['location', 'Ubicación', 'fa-solid fa-location-dot'],
            ['budget', 'Presupuesto', 'fa-solid fa-wallet'],
            ['date', 'Fecha', 'fa-solid fa-calendar-day'],
            ['urgency', 'Urgencia', 'fa-solid fa-bolt'],
            ['requirements', 'Requisitos', 'fa-solid fa-list-check'],
            ['description', 'Descripción', 'fa-solid fa-align-left'],
            ['publish', 'Publicar', 'fa-solid fa-rocket'],
        ],
    ];

    /** Pasos que cierran el flujo (muestran el botón "Publicar"). */
    private const FINAL_STEP = ['general' => 'publish', 'property' => 'publish', 'service' => 'preview', 'request' => 'publish'];

    /** Campos de `properties` que escribe cada paso. */
    private const PROPERTY_FIELDS = [
        'features' => ['built_area', 'land_area', 'bedrooms', 'bathrooms', 'parking_spots', 'storage_units', 'floor_number', 'total_floors', 'year_built', 'topography', 'road_access', 'has_water', 'has_electricity', 'has_sewage', 'utilities_feasibility', 'rol_sii'],
        'price'    => ['common_expenses', 'property_tax', 'deposit_months', 'min_contract_months'],
        'extras'   => ['has_terrace', 'terrace_area', 'has_garden', 'has_pool', 'orientation', 'condition_state', 'furnished', 'pets_allowed', 'available_from'],
    ];

    public function __construct(
        private readonly ?ListingService $listings = null,
        private readonly ?ListingDetailService $details = null,
    ) {
    }

    // ------------------------------------------------------------------
    // Estructura del flujo
    // ------------------------------------------------------------------

    /**
     * Pasos del flujo del borrador, numerados desde 1.
     *
     * @return list<array{key: string, title: string, icon: string, number: int, final: bool}>
     */
    public function steps(Listing $listing): array
    {
        $type  = $listing->typeEnum();
        $flow  = $type->flow();
        $steps = [];
        $n     = 0;

        foreach (self::FLOWS[$flow] as $def) {
            if (in_array($type->value, $def[3] ?? [], true)) {
                continue;
            }
            $steps[] = ['key' => $def[0], 'title' => $def[1], 'icon' => $def[2], 'number' => ++$n, 'final' => $def[0] === self::FINAL_STEP[$flow]];
        }

        return $steps;
    }

    /** @return array{key: string, title: string, icon: string, number: int, final: bool}|null */
    public function step(Listing $listing, string $key): ?array
    {
        foreach ($this->steps($listing) as $step) {
            if ($step['key'] === $key) {
                return $step;
            }
        }

        return null;
    }

    public function nextKey(Listing $listing, string $key): ?string
    {
        $steps = $this->steps($listing);
        foreach ($steps as $i => $step) {
            if ($step['key'] === $key) {
                return $steps[$i + 1]['key'] ?? null;
            }
        }

        return null;
    }

    public function previousKey(Listing $listing, string $key): ?string
    {
        $steps = $this->steps($listing);
        foreach ($steps as $i => $step) {
            if ($step['key'] === $key) {
                return $i > 0 ? $steps[$i - 1]['key'] : null;
            }
        }

        return null;
    }

    /** Paso donde el usuario se quedó (borrador reanudable). */
    public function resumeKey(Listing $listing): string
    {
        $steps = $this->steps($listing);
        $index = min(max($listing->wizard_step, 1), count($steps)) - 1;

        // En publicaciones ya terminadas se abre la vista previa/primer paso editable.
        if ($listing->wizard_step >= 99) {
            return $steps[0]['key'];
        }

        return $steps[$index]['key'];
    }

    // ------------------------------------------------------------------
    // Guardado por paso
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, errors: array<string, string>, listing: Listing}
     */
    public function save(Listing $listing, string $stepKey, array $input, User $user, bool $strict = true): array
    {
        $step = $this->step($listing, $stepKey);
        if ($step === null) {
            return ['ok' => false, 'errors' => ['_' => 'Paso desconocido.'], 'listing' => $listing];
        }

        $errors = match ($stepKey) {
            'type'          => $this->saveType($listing, $input),
            'property_type' => $this->savePropertyType($listing, $input, $strict),
            'operation'     => $this->saveOperation($listing, $input, $strict),
            'category'      => $this->saveCategory($listing, $input, $strict),
            'info'          => $this->saveInfo($listing, $input, $strict),
            'what'          => $this->saveWhat($listing, $input, $strict),
            'service'       => $this->saveServiceHeader($listing, $input, $strict),
            'description'   => $this->saveDescription($listing, $input, $strict),
            'features', 'extras' => $this->saveProperty($listing, $stepKey, $input),
            'price'         => $this->savePrice($listing, $input, $strict),
            'location'      => $this->saveLocation($listing, $input, $strict),
            'coverage', 'availability' => $this->saveServicePart($listing, $input),
            'budget', 'date', 'urgency' => $this->saveRequestPart($listing, $input),
            'requirements'  => $this->saveRequestPart($listing, $input) + $this->saveRequestAttributes($listing, $input),
            'photos', 'portfolio' => $this->checkPhotos($listing, $strict),
            'contact'       => $this->saveContact($listing, $input, $user, $strict),
            'publish', 'preview' => $step['final'] ? $this->saveContact($listing, $input + ['_final' => true], $user, $strict) : [],
            default         => [],
        };

        if ($errors === []) {
            $fresh = $this->listings()->find($listing->id);
            $next  = $step['number'] + 1;
            if ($fresh->wizard_step < 99 && $next > $fresh->wizard_step) {
                model(ListingModel::class)->update($listing->id, ['wizard_step' => $next]);
            }
            if (in_array($stepKey, ['category', 'location', 'price', 'info', 'description', 'what', 'service', 'property_type', 'operation', 'budget'], true)) {
                $this->listings()->refreshDerived($listing);
            }
        }

        return ['ok' => $errors === [], 'errors' => $errors, 'listing' => $this->listings()->find($listing->id)];
    }

    // ------------------------------------------------------------------
    // Datos para la vista de cada paso
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    public function viewData(Listing $listing, string $stepKey): array
    {
        $type      = $listing->typeEnum();
        $details   = $this->details()->load($listing);
        $category  = $listing->category_id !== null ? service('categories')->category($listing->category_id) : null;
        $subSlug   = $listing->subcategory_id !== null ? (service('categories')->subcategory($listing->subcategory_id)['slug'] ?? null) : null;
        $data      = [
            'listing' => $listing, 'details' => $details, 'type' => $type, 'category' => $category, 'subSlug' => $subSlug,
            'productForm' => $this->details()->productForm($details['product']),
            'serviceForm' => $this->details()->serviceForm($details['service']),
            'requestForm' => $this->details()->requestForm($details['request']),
            'schema' => AttributeSchema::for($type, $category['slug'] ?? null),
            'attributes' => $details['attributes'],
        ];

        switch ($stepKey) {
            case 'type':
                $data['typeOptions'] = [ListingType::PRODUCT, ListingType::JOB, ListingType::BUSINESS, ListingType::OTHER];
                break;
            case 'category':
            case 'property_type':
            case 'info':
            case 'service':
                $categories = $type === ListingType::REQUEST ? service('categories')->tree() : service('categories')->forType($type);
                if ($type->isProperty()) {
                    $categories = array_values(array_filter($categories, static fn (array $c): bool => $c['slug'] === 'propiedades'));
                }
                $data['categories'] = $categories;
                $data['subsByCategory'] = [];
                foreach ($categories as $c) {
                    $data['subsByCategory'][$c['id']] = array_map(
                        static fn (array $s): array => ['id' => (int) $s['id'], 'name' => $s['name']],
                        service('categories')->subsFor((int) $c['id'], $type === ListingType::REQUEST ? null : $type),
                    );
                }
                break;
            case 'operation':
                $data['subcategory'] = $listing->subcategory_id !== null ? service('categories')->subcategory($listing->subcategory_id) : null;
                break;
            case 'features':
            case 'extras':
            case 'price':
                $data['propertyKind'] = service('properties')->kind($subSlug);
                $data['hasRooms'] = service('properties')->hasRooms($subSlug);
                $data['featureGroups'] = service('properties')->featureGroups($subSlug);
                $data['selectedFeatures'] = $details['features'];
                $data['property'] = $details['property'] ?? [];
                break;
            case 'location':
            case 'coverage':
                $data['regions'] = service('geo')->regions();
                $data['communes'] = array_map(static fn (array $c): array => ['id' => (int) $c['id'], 'name' => $c['name'], 'region_id' => (int) $c['region_id'], 'lat' => (float) $c['lat'], 'lng' => (float) $c['lng']], array_values(service('geo')->communes()));
                $data['exact'] = ['lat' => $listing->exact_lat, 'lng' => $listing->exact_lng];
                break;
            case 'photos':
            case 'portfolio':
                $data['images'] = service('images')->listingImages($listing->id);
                $data['maxImages'] = service('featureGate')->maxImages($listing->user_id);
                break;
            case 'preview':
            case 'publish':
                $data['images'] = service('images')->listingImages($listing->id);
                $data['errors'] = $this->listings()->completenessErrors($listing);
                $data['gate'] = service('featureGate')->canCreateListing($listing->user_id, $type, $listing->id);
                $data['preview'] = $this->listings()->findCard($listing->id);
                break;
        }

        return $data;
    }

    // ------------------------------------------------------------------
    // Manejadores de pasos
    // ------------------------------------------------------------------

    /** @return array<string, string> */
    private function saveType(Listing $listing, array $in): array
    {
        $type = ListingType::tryFromInsensitive($in['type'] ?? null);
        if ($type === null || $type->flow() !== 'general') {
            return ['type' => 'Selecciona qué quieres publicar.'];
        }

        model(ListingModel::class)->update($listing->id, ['type' => $type->value]);

        // Si la categoría elegida ya no aplica al nuevo tipo, se limpia.
        if ($listing->category_id !== null && ! service('categories')->isValidPair($listing->category_id, $listing->subcategory_id, $type)) {
            model(ListingModel::class)->update($listing->id, ['category_id' => null, 'subcategory_id' => null]);
        }

        return [];
    }

    /** @return array<string, string> */
    private function savePropertyType(Listing $listing, array $in, bool $strict): array
    {
        $category = service('categories')->category('propiedades');
        $subId    = (int) ($in['subcategory_id'] ?? 0);

        if ($category === null) {
            return ['subcategory_id' => 'La categoría Propiedades no está disponible.'];
        }
        if ($subId === 0) {
            return $strict ? ['subcategory_id' => 'Selecciona el tipo de propiedad.'] : [];
        }
        if (service('categories')->subcategoryBySlug((int) $category['id'], service('categories')->subcategory($subId)['slug'] ?? '') === null) {
            return ['subcategory_id' => 'Tipo de propiedad no válido.'];
        }

        model(ListingModel::class)->update($listing->id, ['category_id' => (int) $category['id'], 'subcategory_id' => $subId]);

        return [];
    }

    /** @return array<string, string> */
    private function saveOperation(Listing $listing, array $in, bool $strict): array
    {
        $op = $in['operation'] ?? '';
        if (! in_array($op, ['sale', 'rent'], true)) {
            return $strict ? ['operation' => 'Indica si la propiedad es en venta o en arriendo.'] : [];
        }

        $type = $op === 'rent' ? ListingType::PROPERTY_RENT : ListingType::PROPERTY_SALE;
        if ($listing->subcategory_id !== null && ! service('categories')->isValidPair($listing->category_id, $listing->subcategory_id, $type)) {
            return ['operation' => 'Este tipo de propiedad no está disponible para esa operación. Elige otro tipo en el paso anterior.'];
        }

        model(ListingModel::class)->update($listing->id, ['type' => $type->value]);
        $slug = $listing->subcategory_id !== null ? (service('categories')->subcategory($listing->subcategory_id)['slug'] ?? null) : null;
        service('properties')->save($listing->id, $op, []);

        // La moneda por defecto en venta suele ser UF; en arriendo CLP (se puede cambiar en Precio).
        if ($listing->price === null) {
            model(ListingModel::class)->update($listing->id, ['currency' => $op === 'sale' ? 'UF' : 'CLP']);
        }
        unset($slug);

        return [];
    }

    /** @return array<string, string> */
    private function saveCategory(Listing $listing, array $in, bool $strict): array
    {
        $type  = $listing->typeEnum();
        $catId = ((int) ($in['category_id'] ?? 0)) ?: null;
        $subId = ((int) ($in['subcategory_id'] ?? 0)) ?: null;

        if ($catId === null) {
            return $strict ? ['category_id' => 'Selecciona una categoría.'] : [];
        }

        $category = service('categories')->category($catId);
        if ($category === null || ($type !== ListingType::REQUEST && ! service('categories')->isValidPair($catId, $subId, $type))) {
            return ['category_id' => 'La categoría seleccionada no es válida para este tipo de publicación.'];
        }

        $subs = service('categories')->subsFor($catId, $type === ListingType::REQUEST ? null : $type);
        if ($subs !== [] && $subId === null && $strict) {
            return ['subcategory_id' => 'Selecciona una subcategoría.'];
        }
        if ($subId !== null && ! in_array($subId, array_map(static fn (array $s): int => (int) $s['id'], $subs), true)) {
            return ['subcategory_id' => 'La subcategoría no corresponde a la categoría.'];
        }

        model(ListingModel::class)->update($listing->id, ['category_id' => $catId, 'subcategory_id' => $subId]);

        if ($type === ListingType::REQUEST) {
            $op = $in['property_operation'] ?? '';
            $form = $this->details()->requestForm(model(RequestModel::class)->find($listing->id));
            $form['property_operation'] = $category['slug'] === 'propiedades' && in_array($op, ['buy', 'rent'], true) ? $op : '';
            $form['target_kind'] = match ($category['slug']) { 'propiedades' => 'property', 'productos', 'vehiculos' => 'product', 'trabajos' => 'job', 'servicios' => 'service', default => $form['target_kind'] };
            $this->details()->saveRequest($listing->id, $form);
        }

        return [];
    }

    /** @return array<string, string> */
    private function saveInfo(Listing $listing, array $in, bool $strict): array
    {
        $errors = $this->saveTitleDescription($listing, $in, $strict);
        $type   = $listing->typeEnum();

        if ($type === ListingType::PRODUCT && isset($in['item_condition'])) {
            $errors += $this->details()->saveProduct($listing->id, $in);
        } elseif ($type === ListingType::PRODUCT && $strict) {
            $errors += $this->details()->saveProduct($listing->id, $this->details()->productForm(model(ProductModel::class)->find($listing->id)));
        }

        $slug   = $listing->category_id !== null ? (service('categories')->category($listing->category_id)['slug'] ?? null) : null;
        $schema = AttributeSchema::for($type, $slug);
        if ($schema !== []) {
            $errors += $this->details()->saveAttributes($listing->id, $schema, $in['attr'] ?? []);
        }

        if (array_key_exists('tags', $in)) {
            model(ListingModel::class)->update($listing->id, ['tags' => $this->parseTags((string) $in['tags'])]);
        }

        return $errors;
    }

    /** @return array<string, string> */
    private function saveWhat(Listing $listing, array $in, bool $strict): array
    {
        $errors = $this->saveTitleDescription($listing, $in, $strict, false);

        return $errors;
    }

    /** @return array<string, string> */
    private function saveServiceHeader(Listing $listing, array $in, bool $strict): array
    {
        $errors = $this->saveTitleDescription($listing, $in, $strict, false);

        // Categoría/subcategoría se eligen en el siguiente paso; aquí solo la modalidad.
        $form = $this->details()->serviceForm(model(ServiceModel::class)->find($listing->id));
        if (isset($in['modality'])) {
            $form['modality'] = $in['modality'];
        }
        $errors += $this->details()->saveService($listing->id, $form);

        return $errors;
    }

    /** @return array<string, string> */
    private function saveDescription(Listing $listing, array $in, bool $strict): array
    {
        $type = $listing->typeEnum();

        // En solicitudes el título ya se ingresó en "¿Qué buscas?": aquí solo la descripción.
        $errors = $this->saveTitleDescription($listing, $in, $strict, true);

        if ($type === ListingType::SERVICE) {
            $form = $this->details()->serviceForm(model(ServiceModel::class)->find($listing->id));
            foreach (['includes', 'experience_years', 'certifications', 'response_time'] as $k) {
                if (array_key_exists($k, $in)) {
                    $form[$k] = $in[$k];
                }
            }
            $errors += $this->details()->saveService($listing->id, $form);
        }

        if (array_key_exists('tags', $in)) {
            model(ListingModel::class)->update($listing->id, ['tags' => $this->parseTags((string) $in['tags'])]);
        }

        return $errors;
    }

    /**
     * Título + descripción comunes a todos los flujos.
     *
     * @return array<string, string>
     */
    private function saveTitleDescription(Listing $listing, array $in, bool $strict, bool $withDescription = true): array
    {
        $config = platform();
        $errors = [];
        $update = [];

        if (array_key_exists('title', $in)) {
            $title = $this->cleanLine((string) $in['title']);
            if ($title === '') {
                $strict && $errors['title'] = 'Escribe un título.';
            } elseif (mb_strlen($title) < $config->titleMinLength) {
                $errors['title'] = "El título debe tener al menos {$config->titleMinLength} caracteres.";
            } elseif (mb_strlen($title) > $config->titleMaxLength) {
                $errors['title'] = "El título no puede superar los {$config->titleMaxLength} caracteres.";
            } else {
                $update['title'] = $title;
            }
        }

        if ($withDescription && array_key_exists('description', $in)) {
            $desc = $this->cleanText((string) $in['description']);
            if ($desc === '') {
                $strict && $errors['description'] = 'Escribe una descripción.';
            } elseif (mb_strlen($desc) < $config->descriptionMinLength) {
                $errors['description'] = "La descripción debe tener al menos {$config->descriptionMinLength} caracteres.";
            } elseif (mb_strlen($desc) > $config->descriptionMaxLength) {
                $errors['description'] = "La descripción no puede superar los {$config->descriptionMaxLength} caracteres.";
            } else {
                $update['description'] = $desc;
            }
        }

        if ($errors === [] && $update !== []) {
            model(ListingModel::class)->update($listing->id, $update);
        }

        return $errors;
    }

    /** @return array<string, string> */
    private function saveProperty(Listing $listing, string $stepKey, array $in): array
    {
        $propSlug = $listing->subcategory_id !== null ? (service('categories')->subcategory($listing->subcategory_id)['slug'] ?? null) : null;
        $op       = $listing->type === 'PROPERTY_RENT' ? 'rent' : 'sale';

        [$data, $errors] = service('properties')->sanitize($in, $propSlug, $op);
        $data            = array_intersect_key($data, array_flip(self::PROPERTY_FIELDS[$stepKey]));
        $errors          = array_intersect_key($errors, array_flip(self::PROPERTY_FIELDS[$stepKey]));

        if ($errors !== []) {
            return $errors;
        }

        service('properties')->save($listing->id, $op, $data);

        if ($stepKey === 'extras') {
            service('properties')->saveFeatures($listing->id, (array) ($in['features'] ?? []));
        }

        return [];
    }

    /** @return array<string, string> */
    private function savePrice(Listing $listing, array $in, bool $strict): array
    {
        $type     = $listing->typeEnum();
        $errors   = [];
        $mode     = (string) ($in['price_mode'] ?? $listing->price_mode);
        $currency = (string) ($in['currency'] ?? $listing->currency);
        $allowed  = ($type->isProperty() || $type === ListingType::PRODUCT) ? ['CLP', 'UF', 'USD'] : ['CLP'];

        if (! in_array($mode, ['fixed', 'from', 'negotiable', 'on_request', 'free'], true)) {
            $errors['price_mode'] = 'Selecciona cómo quieres mostrar el precio.';
        }
        if (! in_array($currency, $allowed, true)) {
            $errors['currency'] = 'Moneda no disponible para este tipo de publicación.';
        }

        $price = MoneyInput::parse($in['price'] ?? null);
        if ($price === false) {
            $errors['price'] = 'El precio no es válido.';
        } elseif ($mode === 'free') {
            $price = 0.0;
        } elseif (in_array($mode, ['fixed', 'from'], true) && ($price === null || $price <= 0)) {
            $strict && $errors['price'] = 'Indica el precio.';
        }

        if ($errors !== []) {
            return $errors;
        }

        model(ListingModel::class)->update($listing->id, ['price' => $price, 'currency' => $currency, 'price_mode' => $mode]);

        if ($type->isProperty()) {
            $errors += $this->saveProperty($listing, 'price', $in);
        }

        if ($type === ListingType::SERVICE && isset($in['price_unit'])) {
            $form = $this->details()->serviceForm(model(ServiceModel::class)->find($listing->id));
            $form['price_unit'] = $in['price_unit'];
            $errors += $this->details()->saveService($listing->id, $form);
        }

        return $errors;
    }

    /** @return array<string, string> */
    private function saveLocation(Listing $listing, array $in, bool $strict): array
    {
        $type      = $listing->typeEnum();
        $communeId = ((int) ($in['commune_id'] ?? 0)) ?: null;
        $errors    = [];

        if ($communeId === null) {
            return $strict ? ['commune_id' => 'Selecciona la comuna.'] : [];
        }

        $commune = service('geo')->commune($communeId);
        if ($commune === null) {
            return ['commune_id' => 'La comuna seleccionada no existe.'];
        }

        $precision = (string) ($in['location_precision'] ?? ($type->isRequest() ? 'commune' : 'approximate'));
        if (! in_array($precision, ['exact', 'approximate', 'commune'], true) || ($type->isRequest() && $precision !== 'commune')) {
            $precision = $type->isRequest() ? 'commune' : 'approximate';
        }

        $lat = $in['exact_lat'] ?? null;
        $lng = $in['exact_lng'] ?? null;
        $exactLat = $exactLng = null;

        if (! $type->isRequest() && $lat !== null && $lat !== '' && $lng !== null && $lng !== '') {
            if (! is_numeric($lat) || ! is_numeric($lng) || ! Geo::isInChile((float) $lat, (float) $lng)) {
                $errors['exact_lat'] = 'El punto del mapa no es válido.';
            } elseif (Geo::distanceKm((float) $lat, (float) $lng, (float) $commune['lat'], (float) $commune['lng']) > 60) {
                $errors['exact_lat'] = 'El punto del mapa está muy lejos de la comuna elegida.';
            } else {
                $exactLat = round((float) $lat, 7);
                $exactLng = round((float) $lng, 7);
            }
        }

        if ($errors !== []) {
            return $errors;
        }

        $address = $this->cleanLine((string) ($in['address_private'] ?? ''));

        model(ListingModel::class)->update($listing->id, [
            'commune_id' => $communeId, 'region_id' => (int) $commune['region_id'], 'city' => $commune['city'],
            'address_private' => $type->isRequest() ? null : ($address !== '' ? mb_substr($address, 0, 255) : null),
            'exact_lat' => $exactLat, 'exact_lng' => $exactLng, 'location_precision' => $precision,
        ]);

        return [];
    }

    /** @return array<string, string> */
    private function saveServicePart(Listing $listing, array $in): array
    {
        $form = $this->details()->serviceForm(model(ServiceModel::class)->find($listing->id));
        foreach ($in as $key => $value) {
            if (array_key_exists($key, $form)) {
                $form[$key] = $value;
            }
        }
        // Los checkboxes sin marcar no llegan en el POST: se normalizan según el paso.
        if (array_key_exists('availability_days', $in) === false && isset($in['_step_availability'])) {
            $form['availability_days'] = [];
        }

        return $this->details()->saveService($listing->id, $form);
    }

    /** @return array<string, string> */
    private function saveRequestPart(Listing $listing, array $in): array
    {
        $form = $this->details()->requestForm(model(RequestModel::class)->find($listing->id));
        foreach ($in as $key => $value) {
            if (array_key_exists($key, $form)) {
                $form[$key] = $value;
            }
        }
        if (isset($in['_step_date']) && ! isset($in['date_flexible'])) {
            $form['date_flexible'] = 0;
        }

        $errors = $this->details()->saveRequest($listing->id, $form);
        if ($errors === []) {
            model(RequestModel::class)->update($listing->id, ['target_kind' => $form['target_kind']]);
        }

        return $errors;
    }

    /**
     * Requisitos numéricos de solicitudes de propiedad (dormitorios, baños, estacionamientos, m²).
     *
     * @return array<string, string>
     */
    private function saveRequestAttributes(Listing $listing, array $in): array
    {
        $errors = [];
        $model  = model(ListingAttributeModel::class);

        foreach (['req_bedrooms' => [0, 20], 'req_bathrooms' => [0, 20], 'req_parking' => [0, 10], 'req_area_min' => [0, 1_000_000]] as $key => [$min, $max]) {
            if (! array_key_exists($key, $in)) {
                continue;
            }

            $raw = trim((string) $in[$key]);
            $model->where(['listing_id' => $listing->id, 'attr_key' => $key])->delete();

            if ($raw === '') {
                continue;
            }
            if (! ctype_digit($raw) || (int) $raw < $min || (int) $raw > $max) {
                $errors[$key] = 'Ingresa un número válido entre ' . $min . ' y ' . $max . '.';

                continue;
            }
            if ((int) $raw > 0) {
                $model->insert(['listing_id' => $listing->id, 'attr_key' => $key, 'attr_value' => $raw, 'value_num' => (float) $raw]);
            }
        }

        return $errors;
    }

    /** @return array<string, string> */
    private function checkPhotos(Listing $listing, bool $strict): array
    {
        if (! $strict) {
            return [];
        }

        $needs = in_array($listing->typeEnum(), [ListingType::PRODUCT, ListingType::PROPERTY_SALE, ListingType::PROPERTY_RENT], true);
        $count = count(service('images')->listingImages($listing->id));

        return ($needs && $count === 0) ? ['photos' => 'Agrega al menos una foto para continuar.'] : [];
    }

    /** @return array<string, string> */
    private function saveContact(Listing $listing, array $in, User $user, bool $strict): array
    {
        // Los pasos que no incluyen el selector de teléfono no deben pisar la elección previa.
        if (isset($in['_contact'])) {
            $showPhone = ! empty($in['show_phone']);

            if ($showPhone && empty($user->phone)) {
                return ['show_phone' => 'Agrega un teléfono en tu cuenta para poder mostrarlo.'];
            }
            if ($showPhone && ! $user->isPhoneVerified()) {
                return ['show_phone' => 'Verifica tu teléfono para mostrarlo en la publicación.'];
            }

            model(ListingModel::class)->update($listing->id, ['show_phone' => $showPhone ? 1 : 0, 'contact_phone' => $showPhone ? $user->phone : null]);
        }

        if ($listing->isProperty() && array_key_exists('visit_availability', $in)) {
            $value = mb_substr($this->cleanLine((string) $in['visit_availability']), 0, 200);
            $attrs = model(ListingAttributeModel::class);
            $attrs->where(['listing_id' => $listing->id, 'attr_key' => 'visit_availability'])->delete();
            if ($value !== '') {
                $attrs->insert(['listing_id' => $listing->id, 'attr_key' => 'visit_availability', 'attr_value' => $value]);
            }
        }

        if ($strict && ($in['_final'] ?? false) && empty($in['accept_policies'])) {
            return ['accept_policies' => 'Debes aceptar las políticas de publicación para continuar.'];
        }

        return [];
    }

    // ------------------------------------------------------------------

    private function cleanLine(string $text): string
    {
        return trim(preg_replace('/\s+/', ' ', strip_tags($text)) ?? '');
    }

    private function cleanText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", strip_tags($text));
        $text = preg_replace("/[ \t]+/", ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    /** @return list<string> */
    private function parseTags(string $raw): array
    {
        $tags = [];
        foreach (explode(',', $raw) as $tag) {
            $tag = mb_strtolower(trim(preg_replace('/[^\p{L}\p{N}\s\-]/u', '', $tag) ?? ''));
            if (mb_strlen($tag) >= 2 && mb_strlen($tag) <= 30) {
                $tags[] = $tag;
            }
        }

        return array_slice(array_values(array_unique($tags)), 0, platform()->maxTags);
    }

    private function listings(): ListingService
    {
        return $this->listings ?? service('listings');
    }

    private function details(): ListingDetailService
    {
        return $this->details ?? service('listingDetails');
    }
}
