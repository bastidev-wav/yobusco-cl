<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\Support\AppTestCase;

/**
 * Roles y permisos: quién puede qué, jerarquía de roles y efectos de suspender cuentas.
 */
final class PermissionsTest extends AppTestCase
{
    public function testRoleGrantsMatchTheSecurityModel(): void
    {
        $p = service('permissions');

        // Usuario común: puede publicar y chatear, nada administrativo.
        $user = $p->roleId('USER');
        $this->assertTrue($p->roleHas($user, 'listings.create'));
        $this->assertTrue($p->roleHas($user, 'chat.use'));
        $this->assertFalse($p->roleHas($user, 'admin.access'));
        $this->assertFalse($p->roleHas($user, 'users.view_sensitive'));
        $this->assertFalse($p->roleHas($user, 'quotes.send'), 'Cotizar requiere perfil profesional.');

        // Profesional / empresa.
        $this->assertTrue($p->roleHas($p->roleId('PROFESSIONAL'), 'quotes.send'));
        $this->assertFalse($p->roleHas($p->roleId('PROFESSIONAL'), 'business.manage'));
        $this->assertTrue($p->roleHas($p->roleId('BUSINESS'), 'business.manage'));
        $this->assertTrue($p->roleHas($p->roleId('REAL_ESTATE'), 'business.manage'));

        // Moderador: modera contenido pero no toca dinero, planes ni datos sensibles.
        $mod = $p->roleId('MODERATOR');
        foreach (['admin.access', 'listings.moderate', 'images.moderate', 'reports.handle', 'appeals.handle', 'users.view'] as $perm) {
            $this->assertTrue($p->roleHas($mod, $perm), $perm);
        }
        foreach (['plans.manage', 'payments.view', 'settings.manage', 'users.view_sensitive', 'users.suspend', 'categories.manage'] as $perm) {
            $this->assertFalse($p->roleHas($mod, $perm), $perm);
        }

        // Administrador: todo salvo asignar administradores; super administrador: todo.
        $this->assertTrue($p->roleHas($p->roleId('ADMIN'), 'plans.manage'));
        $this->assertFalse($p->roleHas($p->roleId('ADMIN'), 'roles.assign_admin'));
        $this->assertTrue($p->roleHas($p->roleId('SUPER_ADMIN'), 'roles.assign_admin'));
    }

    public function testRoleLevelsAreStrictlyOrdered(): void
    {
        $p      = service('permissions');
        $levels = array_map(static fn (string $c): int => $p->roleLevel($p->roleId($c)), ['USER', 'PROFESSIONAL', 'MODERATOR', 'ADMIN', 'SUPER_ADMIN']);
        $sorted = $levels;
        sort($sorted);

        $this->assertSame($sorted, $levels);
        $this->assertSame(count($levels), count(array_unique($levels)));
    }

    public function testUserPermissionIsEvaluatedFromTheDatabaseRole(): void
    {
        $this->actingAs($this->makeUser([], 'MODERATOR'));
        $this->assertTrue(service('auth')->can('listings.moderate'));
        $this->assertFalse(service('auth')->can('plans.manage'));

        $this->actingAs($this->makeUser());
        $this->assertFalse(service('auth')->can('listings.moderate'));
    }

    public function testAnonymousVisitorHasNoPermissions(): void
    {
        $this->assertFalse(service('auth')->can('listings.create'));
        $this->assertFalse(service('auth')->can('admin.access'));
    }

    public function testNobodyCanPromoteToARoleEqualOrAboveTheirOwn(): void
    {
        $admin   = $this->makeUser([], 'ADMIN');
        $target  = $this->makeUser();
        $service = service('users');

        $this->assertTrue($service->changeRole($target, 'MODERATOR', $admin));
        $this->assertSame('MODERATOR', $service->find($target->id)->roleCode());

        $this->assertFalse($service->changeRole($target, 'ADMIN', $admin), 'Un admin no puede crear otro admin.');
        $this->assertFalse($service->changeRole($target, 'SUPER_ADMIN', $admin));
    }

    public function testModeratorCannotChangeRoles(): void
    {
        $moderator = $this->makeUser([], 'MODERATOR');
        $target    = $this->makeUser();

        $this->assertFalse(service('users')->changeRole($target, 'PROFESSIONAL', $moderator));
    }

    public function testStaffCannotActOnPeersOrThemselves(): void
    {
        $admin = $this->makeUser([], 'ADMIN');
        $other = $this->makeUser([], 'ADMIN');
        $user  = $this->makeUser();

        $this->assertFalse(service('users')->setStatus($admin, 'suspended', $admin), 'Nadie se suspende a sí mismo.');
        $this->assertFalse(service('users')->setStatus($other, 'suspended', $admin), 'Un admin no suspende a otro admin.');
        $this->assertTrue(service('users')->setStatus($user, 'suspended', $admin, 'Prueba'));
    }

    public function testSuspendingPausesListingsAndReactivatingRestoresOnlyThose(): void
    {
        $admin  = $this->makeUser([], 'ADMIN');
        $owner  = $this->makeUser();
        $active = $this->makeListing($owner, ['title' => 'Publicación activa de prueba']);
        $mine   = $this->makeListing($owner, ['title' => 'Pausada por el propio usuario']);
        service('listings')->pause($mine, $owner->id);

        service('users')->setStatus($owner, 'suspended', $admin, 'Prueba');
        $this->assertSame('paused', service('listings')->find($active->id)->status);

        service('users')->setStatus(service('users')->find($owner->id), 'active', $admin);
        $this->assertSame('published', service('listings')->find($active->id)->status, 'La publicación pausada por la suspensión se restituye.');
        $this->assertSame('paused', service('listings')->find($mine->id)->status, 'La que el usuario pausó por su cuenta sigue pausada.');
    }

    public function testSuspensionIsAudited(): void
    {
        $admin = $this->makeUser([], 'ADMIN');
        $user  = $this->makeUser();

        service('users')->setStatus($user, 'banned', $admin, 'Estafa comprobada');

        $log = db_connect()->table('audit_logs')->where('action', 'user_status_banned')->get()->getRowArray();
        $this->assertNotNull($log);
        $this->assertSame((int) $user->id, (int) $log['entity_id']);
        $this->assertSame((int) $admin->id, (int) $log['actor_id']);
    }
}
