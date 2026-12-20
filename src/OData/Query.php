<?php

declare(strict_types=1);

namespace MomentumAmp\OData;

use MomentumAmp\Client;
use MomentumAmp\Exception\ConfigurationException;

/**
 * Fluent builder for the read-only OData list endpoints (GET /api/{ListName}).
 *
 * The API rejects (400) a list request unless it has either a $filter, or
 * all of $top, $skip and $orderby. This builder checks that before sending.
 * Property names on lists are camelCase (e.g. databaseId, lastName).
 *
 *     $page = $amp->list('PolicyDetailList')
 *         ->where('status', 'Active')
 *         ->select(['databaseId', 'number', 'effectiveDate'])
 *         ->orderBy('effectiveDate', 'desc')
 *         ->top(50)
 *         ->count()
 *         ->get();
 */
final class Query
{
    /** @var list<string> */
    private array $filters = [];
    /** @var list<string> */
    private array $select = [];
    /** @var list<string> */
    private array $expand = [];
    /** @var list<string> */
    private array $orderBy = [];
    private ?int $top = null;
    private ?int $skip = null;
    private bool $count = false;
    /** @var array<string, string> */
    private array $extra = [];

    public function __construct(
        private readonly Client $client,
        private readonly string $listName,
    ) {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $listName)) {
            throw new ConfigurationException(sprintf('Invalid list name "%s".', $listName));
        }
    }

    /**
     * Add a raw OData filter expression. Multiple calls are AND-ed together.
     */
    public function filter(string $expression): self
    {
        $this->filters[] = $expression;

        return $this;
    }

    /**
     * Add "{field} {op} {literal}" to the filter. The value is encoded as an
     * OData literal (strings quoted/escaped, dates ISO-8601, bools, null).
     */
    public function where(string $field, mixed $value, string $operator = 'eq'): self
    {
        $operator = strtolower($operator);
        if (!in_array($operator, ['eq', 'ne', 'gt', 'ge', 'lt', 'le'], true)) {
            throw new ConfigurationException(sprintf('Unsupported operator "%s".', $operator));
        }

        return $this->filter(sprintf('%s %s %s', $field, $operator, self::literal($value)));
    }

    /**
     * Add "{field} in (v1, v2, ...)".
     *
     * @param iterable<mixed> $values
     */
    public function whereIn(string $field, iterable $values): self
    {
        $literals = [];
        foreach ($values as $v) {
            $literals[] = self::literal($v);
        }
        if ($literals === []) {
            throw new ConfigurationException('whereIn() needs at least one value.');
        }

        return $this->filter(sprintf('%s in (%s)', $field, implode(',', $literals)));
    }

    /**
     * Add contains(field, 'text'). Use startswith/endswith via filter().
     */
    public function whereContains(string $field, string $text): self
    {
        return $this->filter(sprintf('contains(%s,%s)', $field, self::literal($text)));
    }

    /**
     * @param string|list<string> $fields
     */
    public function select(string|array $fields): self
    {
        $this->select = array_merge($this->select, self::split($fields));

        return $this;
    }

    /**
     * @param string|list<string> $relations
     */
    public function expand(string|array $relations): self
    {
        $this->expand = array_merge($this->expand, self::split($relations));

        return $this;
    }

    public function orderBy(string $field, string $direction = 'asc'): self
    {
        $direction = strtolower($direction);
        if (!in_array($direction, ['asc', 'desc'], true)) {
            throw new ConfigurationException('Direction must be "asc" or "desc".');
        }
        $this->orderBy[] = $field . ' ' . $direction;

        return $this;
    }

    public function orderByDesc(string $field): self
    {
        return $this->orderBy($field, 'desc');
    }

    public function top(int $top): self
    {
        if ($top < 1) {
            throw new ConfigurationException('$top must be at least 1.');
        }
        $this->top = $top;

        return $this;
    }

    public function skip(int $skip): self
    {
        if ($skip < 0) {
            throw new ConfigurationException('$skip must be 0 or more.');
        }
        $this->skip = $skip;

        return $this;
    }

    /**
     * Ask the server to include @odata.count (total matching rows).
     */
    public function count(bool $count = true): self
    {
        $this->count = $count;

        return $this;
    }

    /**
     * Set any other query parameter (e.g. '$search' or a custom one).
     */
    public function param(string $name, string $value): self
    {
        $this->extra[$name] = $value;

        return $this;
    }

    /**
     * The query parameters that will be sent.
     *
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        $q = [];
        if ($this->filters !== []) {
            $q['$filter'] = count($this->filters) === 1
                ? $this->filters[0]
                : implode(' and ', array_map(static fn (string $f): string => '(' . $f . ')', $this->filters));
        }
        if ($this->select !== []) {
            $q['$select'] = implode(',', array_unique($this->select));
        }
        if ($this->expand !== []) {
            $q['$expand'] = implode(',', array_unique($this->expand));
        }
        if ($this->orderBy !== []) {
            $q['$orderby'] = implode(',', $this->orderBy);
        }
        if ($this->top !== null) {
            $q['$top'] = (string) $this->top;
        }
        if ($this->skip !== null) {
            $q['$skip'] = (string) $this->skip;
        }
        if ($this->count) {
            $q['$count'] = 'true';
        }

        return $q + $this->extra;
    }

    /**
     * Run the query and return one page of results.
     */
    public function get(): Result
    {
        $query = $this->toQuery();
        $this->assertAcceptable($query);

        return Result::fromResponse($this->client->get('api/' . $this->listName, $query));
    }

    /**
     * Shortcut: run the query and return just the rows.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(): array
    {
        return $this->get()->items;
    }

    /**
     * Return the first matching row, or null.
     *
     * @return array<string, mixed>|null
     */
    public function first(): ?array
    {
        $clone = clone $this;
        $clone->top = 1;
        if ($clone->filters === [] && $clone->skip === null) {
            $clone->skip = 0;
        }

        return $clone->get()->items[0] ?? null;
    }

    /**
     * GET /api/{ListName}({key}). Integers and GUIDs are sent bare, other
     * strings are quoted. $select/$expand from this builder are applied.
     *
     * @return array<string, mixed>|null
     */
    public function find(int|string $key): ?array
    {
        $keyLiteral = is_int($key) || ctype_digit($key) || self::isGuid($key) ? (string) $key : self::literal($key);

        $q = array_intersect_key($this->toQuery(), ['$select' => true, '$expand' => true]);
        $data = $this->client->get(sprintf('api/%s(%s)', $this->listName, $keyLiteral), $q);

        if (!is_array($data)) {
            return null;
        }
        // Some OData servers wrap a single entity in { value: [ ... ] }.
        if (isset($data['value']) && is_array($data['value']) && array_is_list($data['value'])) {
            return $data['value'][0] ?? null;
        }

        return $data;
    }

    /**
     * Iterate every matching row, page by page, using $top/$skip.
     * Requires an orderBy() so pages are stable.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    public function each(int $pageSize = 100): \Generator
    {
        if ($this->orderBy === []) {
            throw new ConfigurationException('each() needs orderBy() so pagination is stable, e.g. ->orderBy(\'databaseId\').');
        }
        if ($pageSize < 1) {
            throw new ConfigurationException('Page size must be at least 1.');
        }

        $skip = $this->skip ?? 0;
        $limit = $this->top; // optional overall cap
        $yielded = 0;

        while (true) {
            $take = $limit !== null ? min($pageSize, $limit - $yielded) : $pageSize;
            if ($take <= 0) {
                return;
            }

            $page = clone $this;
            $page->top = $take;
            $page->skip = $skip;
            $page->count = false;
            $items = $page->get()->items;

            foreach ($items as $item) {
                yield $item;
                $yielded++;
            }

            if (count($items) < $take) {
                return;
            }
            $skip += count($items);
        }
    }

    /**
     * Collect every matching row into an array (see each()).
     *
     * @return list<array<string, mixed>>
     */
    public function all(int $pageSize = 100): array
    {
        return iterator_to_array($this->each($pageSize), false);
    }

    /**
     * Encode a PHP value as an OData v4 literal.
     */
    public static function literal(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            is_bool($value) => $value ? 'true' : 'false',
            is_int($value) => (string) $value,
            is_float($value) => is_finite($value) ? rtrim(rtrim(sprintf('%.10F', $value), '0'), '.') : throw new ConfigurationException('Cannot encode non-finite number.'),
            $value instanceof \DateTimeInterface => $value->format('Y-m-d\TH:i:sP'),
            $value instanceof \BackedEnum => self::literal($value->value),
            $value instanceof RawLiteral => $value->value,
            is_string($value) => "'" . str_replace("'", "''", $value) . "'",
            $value instanceof \Stringable => self::literal((string) $value),
            default => throw new ConfigurationException('Cannot encode value of type ' . get_debug_type($value) . ' as an OData literal.'),
        };
    }

    /**
     * Mark a value to be inserted into a filter unquoted (e.g. a GUID or enum).
     */
    public static function raw(string $value): RawLiteral
    {
        return new RawLiteral($value);
    }

    /**
     * @param array<string, string> $query
     */
    private function assertAcceptable(array $query): void
    {
        if (isset($query['$filter'])) {
            return;
        }
        if (isset($query['$top'], $query['$skip'], $query['$orderby'])) {
            return;
        }

        throw new ConfigurationException(sprintf(
            'Momentum AMP rejects list queries without either $filter or all of $top, $skip and $orderby. '
            . 'Add ->filter()/->where(), or ->orderBy()->top()->skip() to your %s query.',
            $this->listName,
        ));
    }

    private static function isGuid(string $value): bool
    {
        return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value);
    }

    /**
     * @param string|list<string> $value
     * @return list<string>
     */
    private static function split(string|array $value): array
    {
        $parts = is_array($value) ? $value : explode(',', $value);

        return array_values(array_filter(array_map('trim', $parts), static fn (string $s): bool => $s !== ''));
    }
}
