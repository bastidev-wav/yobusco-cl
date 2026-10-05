<?php

declare(strict_types=1);

namespace App\Controllers\Account;

use App\Controllers\BaseController;
use App\Enums\ListingStatus;

/**
 * Panel principal del usuario: resumen, progreso del perfil (solicitud progresiva de datos),
 * accesos rápidos y actividad reciente.
 */
class Dashboard extends BaseController
{
    public function index(): string
    {
        $user = $this->requireUser();
        service('seo')->set(['title' => 'Mi panel', 'noindex' => true]);

        $db     = db_connect();
        $counts = [];
        foreach ($db->table('listings')->select('status, COUNT(*) AS total')->where('user_id', $user->id)->where('deleted_at', null)->groupBy('status')->get()->getResultArray() as $r) {
            $counts[$r['status']] = (int) $r['total'];
        }

        $plans = service('plans');
        $plan  = $plans->planFor($user->id);
        $gate  = service('featureGate');

        return view('account/dashboard', [
            'user' => $user, 'completion' => service('users')->completion($user), 'counts' => $counts,
            'plan' => $plan, 'subscription' => $plans->activeSubscription($user->id), 'listingGate' => $gate->canCreateListing($user->id),
            'credits' => service('credits')->balance($user->id), 'unreadChat' => service('chat')->unreadTotal($user->id),
            'notifications' => service('notifications')->latest($user->id, 5), 'favorites' => $db->table('favorites')->where('user_id', $user->id)->countAllResults(),
            'openRequests' => $db->table('listings')->where(['user_id' => $user->id, 'type' => 'REQUEST'])->whereIn('status', ['published', 'pending'])->where('deleted_at', null)->countAllResults(),
            'pendingQuotes' => $db->table('quotes q')->join('listings l', 'l.id = q.request_id')->where('l.user_id', $user->id)->whereIn('q.status', ['sent', 'viewed', 'saved'])->countAllResults(),
            'drafts' => model(\App\Models\ListingModel::class, false)->where(['user_id' => $user->id, 'status' => ListingStatus::DRAFT->value])->orderBy('updated_at', 'DESC')->findAll(3),
            'stats' => service('profiles')->stats($user->id), 'hasPro' => service('permissions')->roleHas($user->role_id, 'professional.manage'),
            'welcome' => (bool) $this->request->getGet('bienvenida'),
        ]);
    }
}
