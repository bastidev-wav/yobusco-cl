<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Libraries\Rut;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Usuarios: búsqueda, ficha, cambio de rol/estado, créditos y acceso auditado al RUT.
 * El RUT completo solo se muestra con el permiso `users.view_sensitive` y cada acceso queda registrado.
 */
class Users extends AdminController
{
    public function index(): string
    {
        $q      = $this->query('q');
        $role   = $this->query('rol');
        $status = $this->oneOf($this->query('estado'), ['active', 'suspended', 'banned', 'pending_deletion', 'deleted']);

        $build = function () use ($q, $role, $status) {
            $b = db_connect()->table('users u')->join('roles r', 'r.id = u.role_id');
            if ($q !== '') {
                $b->groupStart()->like('u.email', $q)->orLike('u.first_name', $q)->orLike('u.last_name', $q)->orLike('u.phone', $q)->orWhere('u.uuid', $q);
                if (ctype_digit($q)) {
                    $b->orWhere('u.id', (int) $q);
                }
                $b->groupEnd();
            }
            if ($role !== '') {
                $b->where('r.code', $role);
            }
            if ($status !== '') {
                $b->where('u.status', $status);
            }

            return $b;
        };

        $total = $build()->countAllResults();
        $rows  = $build()->select('u.id, u.uuid, u.email, u.first_name, u.last_name, u.phone, u.status, u.created_at, u.last_login_at, u.email_verified_at, u.phone_verified_at, u.identity_verified_at, r.code AS role_code, r.name AS role_name')
            ->orderBy('u.id', 'DESC')->limit(static::PER_PAGE, $this->offset())->get()->getResultArray();

        return $this->render('users', 'Usuarios', [
            'rows' => $rows, 'total' => $total, 'page' => $this->pageNumber(), 'pages' => $this->pages($total),
            'roles' => db_connect()->table('roles')->orderBy('level')->get()->getResultArray(), 'params' => $this->filters(['q', 'rol', 'estado']),
            'q' => $q, 'role' => $role, 'status' => $status,
        ]);
    }

    public function show(int $id): string
    {
        $target = service('users')->find($id);
        if ($target === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $db      = db_connect();
        $actor   = $this->requireUser();
        $perms   = service('permissions');
        $revealed = session()->getFlashdata('revealed_rut');

        $rut = service('rutVault')->decrypt($target->rut_enc);

        return $this->render('user_show', 'Usuario #' . $id, [
            'target' => $target, 'profile' => service('users')->profile($id) ?? [], 'plan' => service('plans')->planFor($id), 'subscription' => service('plans')->activeSubscription($id),
            'credits' => service('credits')->balance($id), 'rutMasked' => $rut ? Rut::mask($rut) : null, 'rutRevealed' => is_string($revealed) ? $revealed : null,
            'counts' => [
                'listings' => $db->table('listings')->where('user_id', $id)->where('deleted_at', null)->countAllResults(),
                'quotes' => $db->table('quotes')->where('professional_id', $id)->countAllResults(),
                'reports_against' => $db->table('reports')->where('target_type', 'user')->where('target_id', $id)->countAllResults(),
                'reports_made' => $db->table('reports')->where('reporter_id', $id)->countAllResults(),
                'deals' => $db->table('deals')->groupStart()->where('seller_id', $id)->orWhere('buyer_id', $id)->groupEnd()->countAllResults(),
            ],
            'recentListings' => $db->table('listings')->select('id, title, type, status, created_at, slug')->where('user_id', $id)->where('deleted_at', null)->orderBy('id', 'DESC')->limit(8)->get()->getResultArray(),
            'audit' => $db->table('audit_logs')->groupStart()->where('actor_id', $id)->orGroupStart()->where('entity_type', 'user')->where('entity_id', $id)->groupEnd()->groupEnd()->orderBy('id', 'DESC')->limit(15)->get()->getResultArray(),
            'roles' => array_values(array_filter($db->table('roles')->orderBy('level')->get()->getResultArray(), static fn (array $r): bool => $perms->roleLevel((int) $r['id']) < $perms->roleLevel($actor->role_id) || $actor->roleCode() === 'SUPER_ADMIN')),
            'canSensitive' => service('auth')->can('users.view_sensitive'), 'mfaEnabled' => service('mfa')->isEnabled($id),
        ]);
    }

    public function role(int $id): RedirectResponse
    {
        $target = $this->targetOr404($id);
        $role   = (string) $this->request->getPost('role');

        // Asignar roles administrativos requiere un permiso adicional.
        if (in_array($role, ['ADMIN', 'SUPER_ADMIN'], true) && ! service('auth')->can('roles.assign_admin')) {
            return $this->backWith('error', 'No tienes permiso para asignar roles de administrador.', site_url('admin/usuarios/' . $id));
        }

        return service('users')->changeRole($target, $role, $this->requireUser())
            ? $this->backWith('success', 'Rol actualizado.', site_url('admin/usuarios/' . $id))
            : $this->backWith('error', 'No puedes asignar ese rol o modificar a este usuario.', site_url('admin/usuarios/' . $id));
    }

    public function resetMfa(int $id): RedirectResponse
    {
        $this->targetOr404($id);

        return service('mfa')->adminReset($id, $this->requireUser()->id)
            ? $this->backWith('success', 'Restablecimos la verificación en dos pasos de este usuario.', site_url('admin/usuarios/' . $id))
            : $this->backWith('error', 'No pudimos restablecerla (sin permiso o no estaba activa).', site_url('admin/usuarios/' . $id));
    }

    public function status(int $id): RedirectResponse
    {
        $target = $this->targetOr404($id);
        $status = (string) $this->request->getPost('status');
        $reason = mb_substr(trim(strip_tags((string) $this->request->getPost('reason'))), 0, 250);

        if ($status !== 'active' && $reason === '') {
            return $this->backWith('error', 'Indica el motivo de la suspensión o bloqueo.', site_url('admin/usuarios/' . $id));
        }

        return service('users')->setStatus($target, $status, $this->requireUser(), $reason ?: null)
            ? $this->backWith('success', 'Estado de la cuenta actualizado.', site_url('admin/usuarios/' . $id))
            : $this->backWith('error', 'No se pudo cambiar el estado (no puedes actuar sobre ti ni sobre un rol igual o superior).', site_url('admin/usuarios/' . $id));
    }

    /** Muestra el RUT completo una sola vez (flash) y deja el acceso en la auditoría. */
    public function revealRut(int $id): RedirectResponse
    {
        $target = $this->targetOr404($id);
        $reason = mb_substr(trim(strip_tags((string) $this->request->getPost('reason'))), 0, 200);

        if (mb_strlen($reason) < 8) {
            return $this->backWith('error', 'Indica el motivo del acceso al dato sensible (mínimo 8 caracteres).', site_url('admin/usuarios/' . $id));
        }

        $rut = service('rutVault')->decrypt($target->rut_enc);
        service('audit')->log('sensitive_rut_viewed', 'user', $id, [], [], ['reason' => $reason], $this->requireUser()->id);

        return redirect()->to(site_url('admin/usuarios/' . $id))->with('revealed_rut', $rut ? Rut::format($rut) : null)->with('info', $rut ? 'Acceso registrado en la auditoría.' : 'El usuario no tiene RUT.');
    }

    public function credits(int $id): RedirectResponse
    {
        $this->targetOr404($id);
        $amount = (int) $this->request->getPost('amount');
        $reason = mb_substr(trim(strip_tags((string) $this->request->getPost('reason'))), 0, 200);

        if ($amount === 0 || abs($amount) > 100000 || mb_strlen($reason) < 5) {
            return $this->backWith('error', 'Indica un monto distinto de cero (máx. 100.000) y un motivo.', site_url('admin/usuarios/' . $id));
        }

        $balance = service('credits')->adjust($id, $amount, $reason, $this->requireUser()->id);

        return $this->backWith('success', 'Saldo actualizado: ' . number_es($balance) . ' créditos.', site_url('admin/usuarios/' . $id));
    }

    private function targetOr404(int $id): \App\Entities\User
    {
        $target = service('users')->find($id);
        if ($target === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $target;
    }
}
