<?php

declare(strict_types=1);

namespace MomentumAmp\Tests;

use MomentumAmp\Exception\ConfigurationException;
use MomentumAmp\OData\Query;

final class ODataQueryTest extends TestCase
{
    public function testBuildsEncodedQueryString(): void
    {
        $amp = $this->client([self::json([
            '@odata.context' => 'ctx',
            '@odata.count' => 42,
            'value' => [['databaseId' => 'a'], ['databaseId' => 'b']],
        ])], ['token' => 't']);

        $result = $amp->list('InsuredDetailList')
            ->where('lastName', "O'Brien")
            ->where('active', true)
            ->select(['databaseId', 'lastName'])
            ->expand('agents')
            ->orderByDesc('changeDate')
            ->top(2)
            ->count()
            ->get();

        self::assertSame(42, $result->totalCount);
        self::assertCount(2, $result);
        self::assertSame('ctx', $result->context);

        $uri = $this->request(0)->getUri();
        self::assertSame('/api/InsuredDetailList', $uri->getPath());
        parse_str(str_replace('$', '_D_', $uri->getQuery()), $q);
        self::assertSame("(lastName eq 'O''Brien') and (active eq true)", $q['_D_filter']);
        self::assertSame('databaseId,lastName', $q['_D_select']);
        self::assertSame('agents', $q['_D_expand']);
        self::assertSame('changeDate desc', $q['_D_orderby']);
        self::assertSame('2', $q['_D_top']);
        self::assertSame('true', $q['_D_count']);
        self::assertStringContainsString('$filter=', $uri->getQuery());
        self::assertStringContainsString('%20eq%20', $uri->getQuery());
        self::assertStringNotContainsString('+', $uri->getQuery());
    }

    public function testRejectsQueriesTheApiWouldReject(): void
    {
        $amp = $this->client([], ['token' => 't']);
        $this->expectException(ConfigurationException::class);
        $amp->list('PolicyDetailList')->top(10)->get();
    }

    public function testTopSkipOrderByIsAccepted(): void
    {
        $amp = $this->client([self::json(['value' => []])], ['token' => 't']);
        $amp->list('PolicyDetailList')->orderBy('databaseId')->top(10)->skip(0)->get();
        self::assertCount(1, $this->history);
    }

    public function testEachPaginatesUntilShortPage(): void
    {
        $amp = $this->client([
            self::json(['value' => [['n' => 1], ['n' => 2]]]),
            self::json(['value' => [['n' => 3], ['n' => 4]]]),
            self::json(['value' => [['n' => 5]]]),
        ], ['token' => 't']);

        $rows = $amp->list('ClaimList')->orderBy('databaseId')->all(2);

        self::assertSame([1, 2, 3, 4, 5], array_column($rows, 'n'));
        self::assertStringContainsString('$skip=0', $this->request(0)->getUri()->getQuery());
        self::assertStringContainsString('$skip=2', $this->request(1)->getUri()->getQuery());
        self::assertStringContainsString('$skip=4', $this->request(2)->getUri()->getQuery());
    }

    public function testEachRespectsTopAsOverallLimit(): void
    {
        $amp = $this->client([
            self::json(['value' => [['n' => 1], ['n' => 2]]]),
            self::json(['value' => [['n' => 3]]]),
        ], ['token' => 't']);

        $rows = $amp->list('ClaimList')->orderBy('databaseId')->top(3)->all(2);
        self::assertSame([1, 2, 3], array_column($rows, 'n'));
        self::assertStringContainsString('$top=1', $this->request(1)->getUri()->getQuery());
    }

    public function testEachRequiresOrderBy(): void
    {
        $amp = $this->client([], ['token' => 't']);
        $this->expectException(ConfigurationException::class);
        iterator_to_array($amp->list('ClaimList')->each());
    }

    public function testFindUsesKeySegment(): void
    {
        $guid = '3f2504e0-4f89-11d3-9a0c-0305e82c3301';
        $amp = $this->client([
            self::json(['databaseId' => $guid]),
            self::json(['value' => [['id' => 7]]]),
        ], ['token' => 't']);

        self::assertSame(['databaseId' => $guid], $amp->insureds()->find($guid));
        self::assertSame('/api/InsuredDetailList(' . $guid . ')', $this->request(0)->getUri()->getPath());

        self::assertSame(['id' => 7], $amp->list('ClaimList')->find('abc'));
        self::assertSame("/api/ClaimList('abc')", rawurldecode($this->request(1)->getUri()->getPath()));
    }

    public function testLiterals(): void
    {
        self::assertSame('null', Query::literal(null));
        self::assertSame('false', Query::literal(false));
        self::assertSame('12', Query::literal(12));
        self::assertSame('1.5', Query::literal(1.5));
        self::assertSame("'it''s'", Query::literal("it's"));
        self::assertSame('2025-01-02T03:04:05+00:00', Query::literal(new \DateTimeImmutable('2025-01-02T03:04:05Z')));
        self::assertSame('abc', Query::literal(Query::raw('abc')));
    }

    public function testWhereInAndContains(): void
    {
        $q = $this->client([], ['token' => 't'])->list('DriverList')
            ->whereIn('state', ['TX', 'FL'])
            ->whereContains('lastName', 'mit')
            ->toQuery();

        self::assertSame("(state in ('TX','FL')) and (contains(lastName,'mit'))", $q['$filter']);
    }

    public function testInvalidListName(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->client([], ['token' => 't'])->list('Claim/../x');
    }
}
