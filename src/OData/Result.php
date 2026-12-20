<?php

declare(strict_types=1);

namespace MomentumAmp\OData;

/**
 * One page of an OData list response.
 *
 * @implements \IteratorAggregate<int, array<string, mixed>>
 */
final class Result implements \IteratorAggregate, \Countable
{
    /**
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed>|list<mixed>|null $raw
     */
    public function __construct(
        public readonly array $items,
        public readonly ?int $totalCount = null,
        public readonly ?string $nextLink = null,
        public readonly ?string $context = null,
        public readonly mixed $raw = null,
    ) {
    }

    public static function fromResponse(mixed $data): self
    {
        if (!is_array($data)) {
            return new self([], null, null, null, $data);
        }

        // Plain JSON array of rows.
        if (array_is_list($data)) {
            return new self($data, null, null, null, $data);
        }

        $items = $data['value'] ?? $data['Value'] ?? [];
        $count = $data['@odata.count'] ?? $data['odata.count'] ?? $data['Count'] ?? null;

        return new self(
            is_array($items) ? array_values($items) : [],
            $count !== null ? (int) $count : null,
            isset($data['@odata.nextLink']) ? (string) $data['@odata.nextLink'] : null,
            isset($data['@odata.context']) ? (string) $data['@odata.context'] : null,
            $data,
        );
    }

    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->items);
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }
}
