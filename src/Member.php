<?php

declare(strict_types=1);

namespace Pathly;

/** An organization member (read only). */
final class Member
{
    public function __construct(
        public string $id,
        public ?string $email = null,
        public ?string $name = null,
        public ?string $role = null,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) ($data['id'] ?? ''),
            email: Fields::str($data, 'email'),
            name: Fields::str($data, 'name'),
            role: Fields::str($data, 'role'),
        );
    }
}
