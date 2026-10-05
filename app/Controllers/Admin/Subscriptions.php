<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Suscripciones de pago: estado, próxima renovación y cancelación por soporte.
 */
class Subscriptions extends AdminController
{
    public function index(): string
    {
        $status = $this->oneOf($this->query('estado'), ['pending', 'trialing', 'active', 'past_due', 'cancelled', 'expired']);
        $planId = (int) $this->query('plan');
        $q      = $this->query('q');

        $build = static function () use ($status, $planId, $q) {
            $b = db_connect()->table('subscriptions s')->join('users u', 'u.id = s.user_id')->join('plans p', 'p.id = s.plan_id');
            if ($status !== '') {
                $b->where('s.status', $status);
            }
            if ($planId > 0) {
                $b->where('s.plan_id', $planId);
            }
            if ($q !== '') {
                $b->groupStart()->like('u.email', $q)->orLike('u.first_name', $q)->orLike('u.last_name', $q)->groupEnd();
            }

            return $b;
        };

        $total = $build()->countAllResults();
        $rows  = $build()->select('s.*, p.name AS plan_name, u.email, u.first_name, u.last_name')->orderBy('s.id', 'DESC')->limit(static::PER_PAGE, $this->offset())->get()->getResultArray();
        $mrr   = (int) (db_connect()->table('subscriptions')->selectSum('price_at_signup', 'total')->whereIn('status', ['active', 'trialing', 'past_due'])->where('billing_cycle', 'monthly')->get()->getRow('total') ?? 0);
        $yearly = (int) (db_connect()->table('subscriptions')->selectSum('price_at_signup', 'total')->whereIn('status', ['active', 'trialing', 'past_due'])->where('billing_cycle', 'yearly')->get()->getRow('total') ?? 0);

        return $this->render('subscriptions', 'Suscripciones', [
            'rows' => $rows, 'total' => $total, 'page' => $this->pageNumber(), 'pages' => $this->pages($total), 'params' => $this->filters(['estado', 'plan', 'q']),
            'status' => $status, 'planId' => $planId, 'q' => $q, 'plans' => service('plans')->all(false), 'mrr' => $mrr + (int) round($yearly / 12),
            'active' => db_connect()->table('subscriptions')->whereIn('status', ['active', 'trialing', 'past_due'])->countAllResults(),
        ]);
    }

    public function cancel(int $id): RedirectResponse
    {
        $sub = model(\App\Models\SubscriptionModel::class)->find($id);
        if ($sub === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $immediate = (bool) $this->request->getPost('immediate');
        $ok        = service('plans')->cancel($sub->user_id, ! $immediate);
        service('audit')->log('subscription_cancelled_by_staff', 'subscription', $id, [], ['immediate' => $immediate], [], $this->requireUser()->id);

        return $ok ? $this->backWith('success', $immediate ? 'Suscripción cancelada de inmediato.' : 'La suscripción no se renovará.', site_url('admin/suscripciones'))
                   : $this->backWith('warning', 'El usuario no tiene una suscripción activa.', site_url('admin/suscripciones'));
    }
}
