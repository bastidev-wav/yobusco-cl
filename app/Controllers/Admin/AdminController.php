<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\BaseController;

/**
 * Base de los controladores de administración. La autorización por permiso se aplica en las
 * rutas (filtro `permission:`); aquí solo hay utilidades de vista y paginación.
 */
abstract class AdminController extends BaseController
{
    protected const PER_PAGE = 25;

    /**
     * @param array<string, mixed> $data
     */
    protected function render(string $view, string $title, array $data = []): string
    {
        service('seo')->set(['title' => $title . ' · Administración', 'noindex' => true]);

        return view('admin/' . $view, $data + ['pageTitle' => $title]);
    }

    protected function pageNumber(): int
    {
        return max((int) $this->request->getGet('page'), 1);
    }

    protected function offset(): int
    {
        return ($this->pageNumber() - 1) * static::PER_PAGE;
    }

    protected function pages(int $total): int
    {
        return max((int) ceil($total / static::PER_PAGE), 1);
    }

    /** Parámetro GET limpio (sin espacios ni etiquetas). */
    protected function query(string $key, string $default = ''): string
    {
        $value = $this->request->getGet($key);

        return is_string($value) ? trim(strip_tags($value)) : $default;
    }

    /**
     * Querystring de los filtros actuales (para la paginación).
     *
     * @param list<string> $keys
     *
     * @return array<string, string>
     */
    protected function filters(array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $value = $this->query($key);
            if ($value !== '') {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /** Limita una entrada a un conjunto de valores permitidos. */
    protected function oneOf(string $value, array $allowed, string $default = ''): string
    {
        return in_array($value, $allowed, true) ? $value : $default;
    }
}
