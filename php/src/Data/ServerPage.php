<?php

declare(strict_types=1);

namespace GameTracker\Api\Data;

/**
 * One page of a list of servers. Loop over it to get the servers.
 *
 * @implements \IteratorAggregate<int, Server>
 */
final class ServerPage implements \IteratorAggregate, \Countable
{
    /** @param list<Server> $servers */
    public function __construct(
        public readonly array $servers,
        public readonly int $page,
        public readonly int $lastPage,
        public readonly int $total,
    ) {
    }

    public function hasMore(): bool
    {
        return $this->page < $this->lastPage;
    }

    /** @return \ArrayIterator<int, Server> */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->servers);
    }

    public function count(): int
    {
        return count($this->servers);
    }
}
