<?php

declare(strict_types=1);

namespace Pathly;

/** An SLA objective with its measured uptime and error budget ($status). */
final class SlaStatus
{
    /** @param array<string, mixed> $status */
    public function __construct(
        public string $id,
        public ?string $monitorId = null,
        public ?string $monitorName = null,
        public ?string $spaceId = null,
        public ?string $spaceName = null,
        public ?string $name = null,
        public ?float $objectivePct = null,
        public ?int $windowDays = null,
        public ?bool $excludeMaintenance = null,
        public ?float $warnAtBudgetRatio = null,
        public ?bool $enabled = null,
        public array $status = [],
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) ($data['id'] ?? ''),
            monitorId: Fields::str($data, 'monitorId'),
            monitorName: Fields::str($data, 'monitorName'),
            spaceId: Fields::str($data, 'spaceId'),
            spaceName: Fields::str($data, 'spaceName'),
            name: Fields::str($data, 'name'),
            objectivePct: Fields::float($data, 'objectivePct'),
            windowDays: Fields::int($data, 'windowDays'),
            excludeMaintenance: Fields::bool($data, 'excludeMaintenance'),
            warnAtBudgetRatio: Fields::float($data, 'warnAtBudgetRatio'),
            enabled: Fields::bool($data, 'enabled'),
            status: Fields::map($data, 'status'),
        );
    }
}
