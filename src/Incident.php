<?php

declare(strict_types=1);

namespace Pathly;

/**
 * One incident. $raw keeps the whole row as returned (snake_case).
 */
final class Incident
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public string $id,
        public ?string $monitorId = null,
        public ?string $status = null,
        public ?string $title = null,
        public ?string $openedAt = null,
        public ?string $resolvedAt = null,
        public ?string $postmortem = null,
        public ?string $monitorName = null,
        public ?string $assigneeEmail = null,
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
            title: Fields::str($data, 'title'),
            openedAt: Fields::str($data, 'opened_at'),
            resolvedAt: Fields::str($data, 'resolved_at'),
            postmortem: Fields::str($data, 'postmortem'),
            monitorName: Fields::str($data, 'monitor_name'),
            assigneeEmail: Fields::str($data, 'assignee_email'),
            raw: $data,
        );
    }
}
