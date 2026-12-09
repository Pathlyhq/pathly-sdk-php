<?php

declare(strict_types=1);

namespace Pathly;

/** A Space groups the scenarios of one client, site or application. */
final class Space
{
    /** @param list<string>|null $scenarioIds */
    public function __construct(
        public string $id,
        public ?string $name = null,
        public ?string $slug = null,
        public ?string $kind = null,
        public ?string $brandName = null,
        public ?string $brandColor = null,
        public ?string $brandLogoUrl = null,
        public ?string $brandFooter = null,
        public ?bool $statusPublic = null,
        public ?string $createdAt = null,
        public ?string $updatedAt = null,
        /** Number of scenarios, on listSpaces() only. */
        public ?int $sites = null,
        /** Scenarios filed in the Space, on getSpace() only. */
        public ?array $scenarioIds = null,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) ($data['id'] ?? ''),
            name: Fields::str($data, 'name'),
            slug: Fields::str($data, 'slug'),
            kind: Fields::str($data, 'kind'),
            brandName: Fields::str($data, 'brandName'),
            brandColor: Fields::str($data, 'brandColor'),
            brandLogoUrl: Fields::str($data, 'brandLogoUrl'),
            brandFooter: Fields::str($data, 'brandFooter'),
            statusPublic: Fields::bool($data, 'statusPublic'),
            createdAt: Fields::str($data, 'createdAt'),
            updatedAt: Fields::str($data, 'updatedAt'),
            sites: Fields::int($data, 'sites'),
            scenarioIds: isset($data['scenarioIds']) && is_array($data['scenarioIds'])
                ? array_values(array_map('strval', $data['scenarioIds']))
                : null,
        );
    }
}
