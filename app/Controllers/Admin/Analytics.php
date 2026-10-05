<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

/**
 * Analítica de negocio: embudo, búsquedas (incluidas las que no devuelven resultados), categorías,
 * ciudades e ingresos en el rango elegido. Solo datos agregados; no hay datos personales.
 */
class Analytics extends AdminController
{
    public function index(): string
    {
        $range = $this->oneOf($this->query('rango', '30'), ['7', '30', '90'], '30');
        $days  = (int) $range;
        $from  = date('Y-m-d 00:00:00', strtotime('-' . ($days - 1) . ' days'));
        $to    = now_db();
        $an    = service('analytics');

        $events = $an->eventTotals($from, $to);
        $ev     = static fn (string $k): int => (int) ($events[$k] ?? 0);
        $rate   = static fn (int $a, int $b): float => $b > 0 ? round($a / $b * 100, 1) : 0.0;

        $series = static function (array $rows) use ($days): array {
            $map = array_column($rows, 'total', 'day');
            $out = [];
            for ($i = $days - 1; $i >= 0; $i--) {
                $d     = date('Y-m-d', strtotime("-{$i} days"));
                $out[] = ['label' => date('d/m', strtotime($d)), 'value' => (float) ($map[$d] ?? 0)];
            }

            return $out;
        };

        $funnel = [
            ['Búsquedas', $ev('search')], ['Visitas a publicaciones', $ev('view_listing')], ['Contactos', $ev('contact_user')],
            ['Cotizaciones enviadas', $ev('send_quote')], ['Cotizaciones aceptadas', $ev('accept_quote')],
        ];

        $zero  = $an->zeroResultSearches($from, $to, 20);
        $total = (int) db_connect()->table('search_logs')->where('created_at >=', $from)->countAllResults();
        $none  = (int) db_connect()->table('search_logs')->where('created_at >=', $from)->where('results_count', 0)->countAllResults();
        $conv  = (int) db_connect()->table('search_logs')->where('created_at >=', $from)->where('converted_to_request', 1)->countAllResults();

        return $this->render('analytics', 'Analítica', [
            'range' => $range, 'funnel' => $funnel, 'events' => $events,
            'searchSeries' => $series($an->dailySeries('search', $from, $to)), 'viewSeries' => $series($an->dailySeries('view_listing', $from, $to)),
            'contactSeries' => $series($an->dailySeries('contact_user', $from, $to)), 'registerSeries' => $series($an->dailySeries('register', $from, $to)),
            'revenue' => $an->revenue($from, $to), 'revenueSeries' => $series($an->revenueSeries($from, $to)),
            'topSearches' => $an->topSearches($from, $to, 15), 'zero' => $zero, 'categories' => $an->topCategories($from, $to, 10), 'cities' => $an->topCities($from, $to, 10),
            'searchStats' => ['total' => $total, 'none' => $none, 'noneRate' => $rate($none, $total), 'converted' => $conv, 'convRate' => $rate($conv, $none)],
            'conversions' => ['view_to_contact' => $rate($ev('contact_user'), $ev('view_listing')), 'quote_accept' => $rate($ev('accept_quote'), $ev('send_quote'))],
        ]);
    }
}
