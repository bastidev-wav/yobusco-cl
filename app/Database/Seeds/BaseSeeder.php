<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Base de los seeders: informa por consola salvo en tests (evita salida durante PHPUnit).
 */
abstract class BaseSeeder extends Seeder
{
    protected function report(string $message): void
    {
        if (ENVIRONMENT !== 'testing') {
            echo $message . "\n";
        }
    }
}