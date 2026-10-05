<?php

declare(strict_types=1);

namespace App\Commands;

use App\Enums\RoleCode;
use App\Libraries\Password;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

/**
 * Crea (o promueve) un administrador. Es la forma segura de obtener el primer acceso al panel en un
 * servidor nuevo: no existe ninguna cuenta ni contraseña por defecto.
 *
 *   php spark app:create-admin correo@dominio.cl "Nombre" "Apellido" --role=SUPER_ADMIN
 *
 * La contraseña se pide por consola (sin mostrarse) o se genera una aleatoria con --generate.
 */
class CreateAdmin extends BaseCommand
{
    protected $group       = 'YoBusco';
    protected $name        = 'app:create-admin';
    protected $description = 'Crea un usuario administrador (o promueve a uno existente).';
    protected $usage       = 'app:create-admin <correo> [nombre] [apellido] [--role=SUPER_ADMIN|ADMIN|MODERATOR] [--generate]';
    protected $arguments   = ['correo' => 'Correo del administrador.', 'nombre' => 'Nombre (si la cuenta es nueva).', 'apellido' => 'Apellido (si la cuenta es nueva).'];
    protected $options     = ['--role' => 'Rol: SUPER_ADMIN (por defecto), ADMIN o MODERATOR.', '--generate' => 'Genera una contraseña aleatoria y la muestra una sola vez.'];

    public function run(array $params): int
    {
        $email = mb_strtolower(trim((string) ($params[0] ?? CLI::prompt('Correo del administrador'))));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            CLI::error('El correo no es válido.');

            return EXIT_USER_INPUT;
        }

        $role = strtoupper((string) (CLI::getOption('role') ?: RoleCode::SUPER_ADMIN->value));
        if (! in_array($role, [RoleCode::SUPER_ADMIN->value, RoleCode::ADMIN->value, RoleCode::MODERATOR->value], true)) {
            CLI::error('Rol no válido. Usa SUPER_ADMIN, ADMIN o MODERATOR.');

            return EXIT_USER_INPUT;
        }

        $users    = service('users');
        $existing = $users->findByEmail($email);

        try {
            if ($existing !== null) {
                model(\App\Models\UserModel::class)->update($existing->id, ['role_id' => service('permissions')->roleId($role), 'status' => 'active']);
                service('audit')->log('role_changed', 'user', $existing->id, ['role' => $existing->roleCode()], ['role' => $role], ['via' => 'cli'], $existing->id);
                CLI::write("✔ {$email} ahora tiene el rol {$role}.", 'green');

                return EXIT_SUCCESS;
            }

            $first = trim((string) ($params[1] ?? CLI::prompt('Nombre')));
            $last  = trim((string) ($params[2] ?? CLI::prompt('Apellido')));

            $generated = CLI::getOption('generate') !== null;
            $password  = $generated ? bin2hex(random_bytes(9)) . 'Aa1!' : $this->askPassword();
            $problem = $generated ? null : Password::validate($password, 10, ['email' => $email, 'first_name' => $first, 'last_name' => $last]);
            if ($problem !== null) {
                CLI::error('La contraseña no cumple la política: ' . $problem);

                return EXIT_USER_INPUT;
            }

            $user = $users->register(['first_name' => $first, 'last_name' => $last, 'email' => $email, 'phone' => '', 'password' => $password, 'marketing_opt_in' => false]);
            model(\App\Models\UserModel::class)->update($user->id, ['role_id' => service('permissions')->roleId($role), 'email_verified_at' => now_db()]);
            service('audit')->log('admin_created_cli', 'user', $user->id, [], ['role' => $role], ['via' => 'cli']);

            CLI::write("✔ Administrador creado: {$email} ({$role}).", 'green');
            if ($generated) {
                CLI::write('Contraseña generada (se muestra una sola vez): ' . $password, 'yellow');
                CLI::write('Cámbiala al ingresar en Cuenta → Seguridad.');
            }
        } catch (Throwable $e) {
            CLI::error('No se pudo crear el administrador: ' . $e->getMessage());

            return EXIT_ERROR;
        }

        return EXIT_SUCCESS;
    }

    private function askPassword(): string
    {
        $first = CLI::prompt('Contraseña (mínimo 10 caracteres, con letras y números)');
        $again = CLI::prompt('Repite la contraseña');

        if ($first !== $again) {
            CLI::error('Las contraseñas no coinciden.');
            exit(EXIT_USER_INPUT);
        }

        return $first;
    }
}
