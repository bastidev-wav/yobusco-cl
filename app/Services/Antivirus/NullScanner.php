<?php

declare(strict_types=1);

namespace App\Services\Antivirus;

/**
 * Sin antivirus (platform.antivirusDriver = none): no analiza nada y lo dice con claridad, para que los archivos
 * queden marcados como "sin analizar" en vez de aparentar que se revisaron.
 */
final class NullScanner implements MalwareScannerInterface
{
    public function name(): string
    {
        return 'none';
    }

    public function isActive(): bool
    {
        return false;
    }

    public function scan(string $path): ScanResult
    {
        return ScanResult::skipped();
    }
}
