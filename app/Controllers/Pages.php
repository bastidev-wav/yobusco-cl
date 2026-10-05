<?php

declare(strict_types=1);

namespace App\Controllers;

/**
 * Páginas legales y de confianza: términos, privacidad, cookies y políticas de
 * publicación y moderación. Los textos son plantillas operativas que DEBEN ser revisadas
 * por un abogado y adaptadas a la normativa chilena vigente antes de producción.
 */
class Pages extends BaseController
{
    public function terms(): string
    {
        return $this->legal('terms', 'Términos y condiciones', 'Reglas de uso de la plataforma.');
    }

    public function privacy(): string
    {
        return $this->legal('privacy', 'Política de privacidad', 'Cómo tratamos y protegemos tus datos personales.');
    }

    public function cookies(): string
    {
        return $this->legal('cookies', 'Política de cookies', 'Qué almacenamos en tu navegador y por qué.');
    }

    public function publishingPolicy(): string
    {
        return $this->legal('publishing', 'Políticas de publicación', 'Qué puedes publicar y cómo hacerlo bien.');
    }

    public function moderationPolicy(): string
    {
        return $this->legal('moderation', 'Políticas de moderación', 'Cómo revisamos el contenido y cómo apelar una decisión.');
    }

    private function legal(string $view, string $title, string $description): string
    {
        service('seo')->set(['title' => $title, 'description' => $description]);

        return view('pages/' . $view, ['siteName' => (string) setting('site.name', 'YoBusco'), 'contactEmail' => (string) setting('site.contact_email')]);
    }
}
