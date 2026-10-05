<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AnalyticsEventModel;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Throwable;

/**
 * Registro de eventos de producto y consultas agregadas para el dashboard.
 * Privacidad: no se guarda la IP en claro (solo un hash truncado con sal de la app).
 */
class AnalyticsService
{
    public const EVENTS = [
        'search', 'view_listing', 'create_listing', 'publish_listing', 'contact_user', 'send_quote',
        'accept_quote', 'favorite', 'subscribe', 'purchase', 'report', 'login', 'register',
        'impression', 'ad_click', 'ad_impression', 'request_from_search',
    ];

    /** Eventos que son registros del negocio (no seguimiento de navegación). */
    public const TRANSACTIONAL = ['register', 'login', 'create_listing', 'publish_listing', 'send_quote', 'accept_quote', 'subscribe', 'purchase', 'report'];

    /**
     * @param array<string, mixed> $data user_id, listing_id, category_id, commune_id, value, meta
     */
    public function track(string $event, array $data = []): void
    {
        if (! in_array($event, self::EVENTS, true)) {
            log_message('warning', "Evento de analítica desconocido: {$event}");

            return;
        }

        // Consentimiento: los eventos de comportamiento (búsquedas, visitas, clics…) solo se registran si la persona
        // aceptó la analítica en el banner de cookies. Los eventos transaccionales (registro, pagos, cotizaciones…)
        // son registros del negocio y se guardan siempre, pero sin identificadores de sesión ni IP si no hay consentimiento.
        $consented = $this->consented();
        if (! $consented && ! in_array($event, self::TRANSACTIONAL, true)) {
            return;
        }

        try {
            $userId = $data['user_id'] ?? service('auth')->id();

            model(AnalyticsEventModel::class)->insert([
                'event'        => $event,
                'user_id'      => $userId,
                'session_hash' => $consented ? $this->sessionHash() : null,
                'listing_id'   => $data['listing_id'] ?? null,
                'category_id'  => $data['category_id'] ?? null,
                'commune_id'   => $data['commune_id'] ?? null,
                'value'        => $data['value'] ?? null,
                'meta'         => $data['meta'] ?? null,
                'ip_hash'      => $consented ? $this->hash(client_ip()) : null,
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Analytics failure [' . $event . ']: ' . $e->getMessage());
        }
    }

    // ------------------------------------------------------------------
    // Consultas del dashboard
    // ------------------------------------------------------------------

    /**
     * Totales de eventos en un rango.
     *
     * @return array<string, int>
     */
    public function eventTotals(string $from, string $to): array
    {
        $rows = $this->db()->table('analytics_events')
            ->select('event, COUNT(*) AS total')
            ->where('created_at >=', $from)->where('created_at <=', $to)
            ->groupBy('event')->get()->getResultArray();

        return array_map('intval', array_column($rows, 'total', 'event'));
    }

    /**
     * Serie diaria de un evento.
     *
     * @return list<array{day: string, total: int}>
     */
    public function dailySeries(string $event, string $from, string $to): array
    {
        $rows = $this->db()->table('analytics_events')
            ->select('DATE(created_at) AS day, COUNT(*) AS total')
            ->where('event', $event)->where('created_at >=', $from)->where('created_at <=', $to)
            ->groupBy('DATE(created_at)')->orderBy('day')->get()->getResultArray();

        return array_map(static fn (array $r): array => ['day' => $r['day'], 'total' => (int) $r['total']], $rows);
    }

    /**
     * @return list<array{query: string, total: int, avg_results: float}>
     */
    public function topSearches(string $from, string $to, int $limit = 10): array
    {
        return $this->db()->table('search_logs')
            ->select('normalized AS query, COUNT(*) AS total, AVG(results_count) AS avg_results')
            ->where('created_at >=', $from)->where('created_at <=', $to)->where('normalized !=', '')
            ->groupBy('normalized')->orderBy('total', 'DESC')->limit($limit)->get()->getResultArray();
    }

    /**
     * Búsquedas sin resultados: la oportunidad de negocio (publicar solicitud).
     *
     * @return list<array{query: string, total: int, converted: int}>
     */
    public function zeroResultSearches(string $from, string $to, int $limit = 15): array
    {
        return $this->db()->table('search_logs')
            ->select('normalized AS query, COUNT(*) AS total, SUM(converted_to_request) AS converted')
            ->where('results_count', 0)->where('normalized !=', '')
            ->where('created_at >=', $from)->where('created_at <=', $to)
            ->groupBy('normalized')->orderBy('total', 'DESC')->limit($limit)->get()->getResultArray();
    }

    /**
     * @return list<array{name: string, total: int}>
     */
    public function topCategories(string $from, string $to, int $limit = 8): array
    {
        return $this->db()->table('analytics_events e')
            ->select('c.name AS name, COUNT(*) AS total')
            ->join('categories c', 'c.id = e.category_id')
            ->whereIn('e.event', ['view_listing', 'search'])
            ->where('e.created_at >=', $from)->where('e.created_at <=', $to)
            ->groupBy('c.id, c.name')->orderBy('total', 'DESC')->limit($limit)->get()->getResultArray();
    }

    /**
     * @return list<array{name: string, total: int}>
     */
    public function topCities(string $from, string $to, int $limit = 8): array
    {
        return $this->db()->table('analytics_events e')
            ->select('m.name AS name, COUNT(*) AS total')
            ->join('communes m', 'm.id = e.commune_id')
            ->whereIn('e.event', ['view_listing', 'search', 'publish_listing'])
            ->where('e.created_at >=', $from)->where('e.created_at <=', $to)
            ->groupBy('m.id, m.name')->orderBy('total', 'DESC')->limit($limit)->get()->getResultArray();
    }

    /** Ingresos (CLP) de pagos confirmados en el rango. */
    public function revenue(string $from, string $to): float
    {
        $row = $this->db()->table('payments')->selectSum('amount', 'total')
            ->where('status', 'paid')->where('paid_at >=', $from)->where('paid_at <=', $to)
            ->get()->getRowArray();

        return (float) ($row['total'] ?? 0);
    }

    /**
     * @return list<array{day: string, total: float}>
     */
    public function revenueSeries(string $from, string $to): array
    {
        $rows = $this->db()->table('payments')
            ->select('DATE(paid_at) AS day, SUM(amount) AS total')
            ->where('status', 'paid')->where('paid_at >=', $from)->where('paid_at <=', $to)
            ->groupBy('DATE(paid_at)')->orderBy('day')->get()->getResultArray();

        return array_map(static fn (array $r): array => ['day' => $r['day'], 'total' => (float) $r['total']], $rows);
    }

    /**
     * Estadísticas de una publicación (visitas/contactos por día).
     *
     * @return array<string, int>
     */
    public function listingTotals(int $listingId): array
    {
        $rows = $this->db()->table('analytics_events')
            ->select('event, COUNT(*) AS total')->where('listing_id', $listingId)
            ->groupBy('event')->get()->getResultArray();

        return array_map('intval', array_column($rows, 'total', 'event'));
    }

    // ------------------------------------------------------------------

    private function sessionHash(): ?string
    {
        try {
            $id = session_id() ?: (string) session()->session_id;

            return $id === '' ? null : $this->hash($id);
        } catch (Throwable) {
            return null;
        }
    }

    private function hash(string $value): string
    {
        return substr(hash_hmac('sha256', $value, (string) config('Encryption')->key), 0, 16);
    }

    private function db(): BaseConnection
    {
        return Database::connect();
    }

    /**
     * ¿La persona aceptó la analítica? Lee la cookie `yb_consent` que escribe el banner. Fuera de una petición
     * web (comandos, colas, seeders) no hay navegador al que pedirle consentimiento: se considera concedido.
     */
    private function consented(): bool
    {
        try {
            $raw = service('request')->getCookie('yb_consent');
        } catch (Throwable) {
            return true;
        }

        if (! is_string($raw) || $raw === '') {
            // Sin elección todavía: en la web no se hace seguimiento de comportamiento; en CLI/colas/tests sí.
            return is_cli();
        }

        $data = json_decode($raw, true);

        return is_array($data) && ! empty($data['analytics']);
    }
}
