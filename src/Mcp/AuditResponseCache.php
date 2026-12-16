<?php

namespace Drutiny\Mcp;

/**
 * Holds audit response tokens in memory so audit results can omit them.
 *
 * Tokens can contain secrets (e.g. database credentials), so they are kept
 * in the server process rather than written to a persistent cache.
 */
class AuditResponseCache
{
    public const TTL = 300;

    /** @var array<string, array{expires: int, policy: string, tokens: array}> */
    private array $items = [];

    public function __construct(
        protected int $ttl = self::TTL,
    ) {
    }

    /**
     * Store tokens and return the ID to fetch them with.
     */
    public function set(string $policy, array $tokens): string
    {
        $this->prune();
        $id = bin2hex(random_bytes(8));
        $this->items[$id] = ['expires' => time() + $this->ttl, 'policy' => $policy, 'tokens' => $tokens];
        return $id;
    }

    /**
     * @return array{policy: string, tokens: array}|null
     */
    public function get(string $id): ?array
    {
        $this->prune();
        if (!isset($this->items[$id])) {
            return null;
        }
        return ['policy' => $this->items[$id]['policy'], 'tokens' => $this->items[$id]['tokens']];
    }

    public function getTtl(): int
    {
        return $this->ttl;
    }

    private function prune(): void
    {
        $now = time();
        $this->items = array_filter($this->items, fn ($item) => $item['expires'] > $now);
    }
}
