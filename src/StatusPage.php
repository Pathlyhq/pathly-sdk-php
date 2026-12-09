<?php

declare(strict_types=1);

namespace Pathly;

/** Public status page of the organization or of a Space. */
final class StatusPage
{
    public function __construct(
        public string $id,
        public ?string $kind = null,
        public ?string $spaceId = null,
        public ?string $name = null,
        public ?string $slug = null,
        public ?bool $public = null,
        public ?string $url = null,
        public ?string $badgeUrl = null,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) ($data['id'] ?? ''),
            kind: Fields::str($data, 'kind'),
            spaceId: Fields::str($data, 'spaceId'),
            name: Fields::str($data, 'name'),
            slug: Fields::str($data, 'slug'),
            public: Fields::bool($data, 'public'),
            url: Fields::str($data, 'url'),
            badgeUrl: Fields::str($data, 'badgeUrl'),
        );
    }
}
