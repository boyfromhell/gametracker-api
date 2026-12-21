<?php

declare(strict_types=1);

namespace GameTracker\Api\Data;

final class Game
{
    /**
     * @param int|null $id Only in the list of games; a server names its game without it.
     * @param string $slug The short name the filters take, like `cs16`.
     */
    public function __construct(
        public readonly ?int $id,
        public readonly string $slug,
        public readonly string $title,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self($data['id'] ?? null, (string) $data['slug'], (string) $data['title']);
    }
}
