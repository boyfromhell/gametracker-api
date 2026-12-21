<?php

declare(strict_types=1);

namespace GameTracker\Api\Data;

final class Server implements \JsonSerializable
{
    /**
     * @param string $name The hostname, or the address when the server reports none.
     * @param string $address `ip:port`, or the guild id of a Discord server.
     * @param int $players Without the bots the server declares.
     * @param int|null $rank The position among the servers of the same game.
     * @param float|null $reputation From 0 to 100; only when the server was asked for by its id.
     * @param string $url The page of the server on GameTracker.
     * @param array<string, mixed> $raw The answer as it came.
     */
    private function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $address,
        public readonly string $ip,
        public readonly ?string $dns,
        public readonly int $port,
        public readonly bool $online,
        public readonly int $players,
        public readonly int $bots,
        public readonly int $maxPlayers,
        public readonly ?string $map,
        public readonly ?Game $game,
        public readonly ?string $countryCode,
        public readonly ?string $countryName,
        public readonly ?int $rank,
        public readonly int $votes,
        public readonly ?float $reputation,
        public readonly ?\DateTimeImmutable $lastScanAt,
        public readonly ?\DateTimeImmutable $lastOnlineAt,
        public readonly string $url,
        public readonly array $raw,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, string $baseUrl): self
    {
        $date = static fn (?string $value): ?\DateTimeImmutable => $value === null ? null : new \DateTimeImmutable($value);
        $reputation = $data['reputation']['score'] ?? null;

        return new self(
            id: (int) $data['id'],
            name: trim((string) ($data['hostname'] ?? '')) ?: (string) $data['address'],
            address: (string) $data['address'],
            ip: (string) $data['ip'],
            dns: ($data['dns'] ?? '') ?: null,
            port: (int) $data['port'],
            online: (bool) $data['online'],
            players: (int) $data['players']['current'],
            bots: (int) ($data['players']['bots'] ?? 0),
            maxPlayers: (int) $data['players']['max'],
            map: ($data['map'] ?? '') ?: null,
            game: isset($data['game']['slug']) ? Game::fromArray($data['game']) : null,
            countryCode: $data['country']['code'] ?? null,
            countryName: $data['country']['name'] ?? null,
            rank: $data['ranking']['rank'] ?? null,
            votes: (int) ($data['votes']['score'] ?? 0),
            reputation: $reputation === null ? null : (float) $reputation,
            lastScanAt: $date($data['last_scan_on'] ?? null),
            lastOnlineAt: $date($data['last_online_on'] ?? null),
            url: $baseUrl . '/server/' . str_replace('%3A', ':', rawurlencode((string) $data['url_slug'])),
            raw: $data,
        );
    }

    public function isFull(): bool
    {
        return $this->maxPlayers > 0 && $this->players + $this->bots >= $this->maxPlayers;
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->raw;
    }
}
