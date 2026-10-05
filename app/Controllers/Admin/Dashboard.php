<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

/**
 * Resumen general: usuarios, publicaciones, moderación pendiente, ingresos y actividad.
 */
class Dashboard extends AdminController
{
    public function index(): string
    {
        $db   = db_connect();
        $now  = now_db();
        $from = date('Y-m-d 00:00:00', strtotime('-29 days'));
        $an   = service('analytics');

        $users = $db->table('users')->select("COUNT(*) AS total, SUM(created_at >= '" . date('Y-m-d H:i:s', strtotime('-7 days')) . "') AS week, SUM(created_at >= '" . date('Y-m-d H:i:s', strtotime('-30 days')) . "') AS month")
            ->where('deleted_at', null)->get()->getRowArray();

        $byStatus = array_map('intval', array_column($db->table('listings')->select('status, COUNT(*) AS total')->where('deleted_at', null)->groupBy('status')->get()->getResultArray(), 'total', 'status'));
        $byType   = array_column($db->table('listings')->select('type, COUNT(*) AS total')->where('deleted_at', null)->whereIn('status', ['published', 'pending'])->groupBy('type')->get()->getResultArray(), 'total', 'type');

        $subs = $db->table('subscriptions s')->select('p.name, COUNT(*) AS total')->join('plans p', 'p.id = s.plan_id')
            ->whereIn('s.status', ['active', 'trialing', 'past_due'])->groupBy('p.id, p.name')->orderBy('total', 'DESC')->get()->getResultArray();

        $events = $an->eventTotals($from, $now);

        return $this->render('dashboard', 'Panel de administración', [
            'users'      => ['total' => (int) $users['total'], 'week' => (int) $users['week'], 'month' => (int) $users['month']],
            'byStatus'   => $byStatus,
            'byType'     => array_map('intval', $byType),
            'moderation' => service('moderation')->stats(),
            'revenue'    => $an->revenue($from, $now), 'revenueSeries' => $this->fill($an->revenueSeries($from, $now), 30),
            'subs'       => $subs, 'events' => $events,
            'newUsers'   => $this->fill($this->usersSeries($from), 30),
            'published'  => $this->fill($an->dailySeries('publish_listing', $from, $now), 30),
            'zero'       => $an->zeroResultSearches($from, $now, 8), 'top' => $an->topSearches($from, $now, 8),
            'recent'     => $db->table('audit_logs')->orderBy('id', 'DESC')->limit(10)->get()->getResultArray(),
            'pendingPayments' => $db->table('payments')->where('status', 'pending')->where('created_at <', date('Y-m-d H:i:s', strtotime('-1 day')))->countAllResults(),
            'health'     => $this->health(),
        ]);
    }

    /** @return list<array{day: string, total: int}> */
    private function usersSeries(string $from): array
    {
        $rows = db_connect()->table('users')->select('DATE(created_at) AS day, COUNT(*) AS total')->where('created_at >=', $from)->groupBy('DATE(created_at)')->orderBy('day')->get()->getResultArray();

        return array_map(static fn (array $r): array => ['day' => $r['day'], 'total' => (int) $r['total']], $rows);
    }

    /**
     * Rellena con ceros los días sin datos.
     *
     * @param list<array{day: string, total: int|float}> $series
     *
     * @return list<array{label: string, value: float}>
     */
    private function fill(array $series, int $days): array
    {
        $map = array_column($series, 'total', 'day');
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day   = date('Y-m-d', strtotime("-{$i} days"));
            $out[] = ['label' => date('d/m', strtotime($day)), 'value' => (float) ($map[$day] ?? 0)];
        }

        return $out;
    }

    /** @return array<string, array{ok: bool, detail: string}> */
    private function health(): array
    {
        $cfg = config('Platform');
        $out = [
            'queue' => ['ok' => true, 'detail' => 'Driver: ' . $cfg->queueDriver],
            'mail'  => ['ok' => $cfg->mailDriver !== 'log' || ENVIRONMENT !== 'production', 'detail' => 'Driver: ' . $cfg->mailDriver],
            'sms'   => ['ok' => $cfg->smsDriver !== 'log' || ENVIRONMENT !== 'production', 'detail' => 'Driver: ' . $cfg->smsDriver],
            'pay'   => ['ok' => service('payments')->isAvailable(), 'detail' => service('payments')->isAvailable() ? 'Pasarelas: ' . implode(', ', array_column(service('payments')->providers(), 'code')) : 'Sin pasarela con credenciales'],
            'gd'    => ['ok' => function_exists('imagewebp'), 'detail' => function_exists('imagewebp') ? 'GD con soporte WebP' : 'GD sin WebP: se usará JPEG'],
        ];

        if ($cfg->queueDriver === 'database') {
            $db      = db_connect();
            $pending = $db->table('jobs')->where('status', 'pending')->countAllResults();
            $failed  = $db->table('jobs')->where('status', 'failed')->countAllResults();
            $out['queue'] = ['ok' => $pending < 500 && $failed === 0, 'detail' => "Driver: database · {$pending} pendientes, {$failed} fallidos"];
        }

        return $out;
    }
}
