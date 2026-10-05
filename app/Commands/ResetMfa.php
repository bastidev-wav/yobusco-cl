<?php

declare(strict_types=1);

namespace App\Commands;

use App\Models\UserMfaModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Último recurso cuando nadie del panel puede restablecer el 2FA (p. ej. el único SUPER_ADMIN perdió su teléfono
 * y sus códigos de recuperación). Exige acceso al servidor: queda en la auditoría.
 */
class ResetMfa extends BaseCommand
{
    protected $group       = 'YoBusco';
    protected $name        = 'app:reset-2fa';
    protected $description = 'Quita la verificación en dos pasos de una cuenta (hay que volver a configurarla).';
    protected $usage       = 'app:reset-2fa <correo>';
    protected $arguments   = ['correo' => 'Correo de la cuenta.'];

    public function run(array $params): int
    {
        $email = mb_strtolower(trim((string) ($params[0] ?? CLI::prompt('Correo de la cuenta'))));
        $user  = service('users')->findByEmail($email);

        if ($user === null) {
            CLI::error('No existe una cuenta con ese correo.');

            return EXIT_USER_INPUT;
        }

        if (service('mfa')->row($user->id) === null) {
            CLI::write('Esa cuenta no tiene verificación en dos pasos.', 'yellow');

            return EXIT_SUCCESS;
        }

        model(UserMfaModel::class)->delete($user->id);
        service('auth')->revokeAllRemembered($user->id);
        service('audit')->log('mfa_reset_by_admin', 'user', $user->id, [], [], ['via' => 'cli'], $user->id);

        CLI::write("✔ Quitamos la verificación en dos pasos de {$email}. Deberá configurarla de nuevo al iniciar sesión.", 'green');

        return EXIT_SUCCESS;
    }
}
