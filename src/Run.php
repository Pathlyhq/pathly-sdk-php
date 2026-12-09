<?php

declare(strict_types=1);

namespace Pathly;

/**
 * One execution. Property names follow the API in camelCase; $raw keeps the
 * whole row as returned (snake_case), columns not listed here included.
 */
final class Run
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public string $id,
        public ?string $monitorId = null,
        public ?string $status = null,
        public ?int $latencyMs = null,
        public ?string $message = null,
        public ?string $probeRegion = null,
        public ?string $triageVerdict = null,
        public ?bool $inMaintenance = null,
        public ?string $createdAt = null,
        public ?string $monitorName = null,
        /** Signed link to the failed step screenshot (15 minutes), on getRun() only. */
        public ?string $screenshotUrl = null,
        public ?string $screenshotExpiresAt = null,
        public array $raw = [],
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) ($data['id'] ?? ''),
            monitorId: Fields::str($data, 'monitor_id'),
            status: Fields::str($data, 'status'),
            latencyMs: Fields::int($data, 'latency_ms'),
            message: Fields::str($data, 'message'),
            probeRegion: Fields::str($data, 'probe_region'),
            triageVerdict: Fields::str($data, 'triage_verdict'),
            inMaintenance: Fields::bool($data, 'in_maintenance'),
            createdAt: Fields::str($data, 'created_at'),
            monitorName: Fields::str($data, 'monitor_name'),
            screenshotUrl: Fields::str($data, 'screenshotUrl'),
            screenshotExpiresAt: Fields::str($data, 'screenshotExpiresAt'),
            raw: $data,
        );
    }
}
