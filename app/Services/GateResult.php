<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Resultado de consultar el FeatureGate: permitido o no, con el motivo y el uso/límite
 * para poder mostrar al usuario un mensaje claro (y un llamado a mejorar de plan).
 */
final class GateResult
{
    public function __construct(
        public readonly bool $allowed,
        public readonly string $reason = '',
        public readonly ?int $limit = null,
        public readonly int $used = 0,
        public readonly bool $upgradeHelps = false,
    ) {
    }

    public static function allow(?int $limit = null, int $used = 0): self
    {
        return new self(true, '', $limit, $used);
    }

    public static function deny(string $reason, ?int $limit = null, int $used = 0, bool $upgradeHelps = true): self
    {
        return new self(false, $reason, $limit, $used, $upgradeHelps);
    }

    public function remaining(): ?int
    {
        return $this->limit === null || $this->limit < 0 ? null : max($this->limit - $this->used, 0);
    }
}
