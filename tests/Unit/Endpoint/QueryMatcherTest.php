<?php

declare(strict_types=1);

/**
 * tubee
 *
 * @copyright   Copryright (c) 2017-2026 gyselroth GmbH (https://gyselroth.com)
 * @license     GPL-3.0 https://opensource.org/licenses/GPL-3.0
 */

namespace Tubee\Testsuite\Unit\Endpoint;

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\Regex;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tubee\Endpoint\QueryMatcher;

class QueryMatcherTest extends TestCase
{
    public const DOCUMENT = [
        'name' => 'Foo Bar',
        'age' => '42',
        'active' => true,
        'empty' => null,
        'tags' => ['a', 'b', 'c'],
        'address' => ['city' => 'Zurich', 'zip' => 8000],
        'items' => [
            ['sku' => 'x', 'qty' => 1],
            ['sku' => 'y', 'qty' => 5],
        ],
    ];

    public static function matchingQueries(): array
    {
        return [
            'null query' => [null],
            'empty query' => [[]],
            'equality' => [['name' => 'Foo Bar']],
            'loose number equality (csv string)' => [['age' => 42]],
            'dot notation' => [['address.city' => 'Zurich']],
            'array contains' => [['tags' => 'b']],
            'whole array' => [['tags' => ['a', 'b', 'c']]],
            'null matches missing' => [['missing' => null]],
            'null matches null' => [['empty' => null]],
            '$eq' => [['name' => ['$eq' => 'Foo Bar']]],
            '$ne' => [['name' => ['$ne' => 'Bar']]],
            '$ne missing' => [['missing' => ['$ne' => 'x']]],
            '$gt numeric string' => [['age' => ['$gt' => 9]]],
            '$gte/$lte range' => [['age' => ['$gte' => 42, '$lte' => 50]]],
            '$lt' => [['address.zip' => ['$lt' => 9000]]],
            '$in' => [['name' => ['$in' => ['x', 'Foo Bar']]]],
            '$in array field' => [['tags' => ['$in' => ['z', 'c']]]],
            '$nin' => [['name' => ['$nin' => ['x', 'y']]]],
            '$exists true' => [['address' => ['$exists' => true]]],
            '$exists false' => [['missing' => ['$exists' => false]]],
            '$exists null value' => [['empty' => ['$exists' => true]]],
            '$regex' => [['name' => ['$regex' => '^foo', '$options' => 'i']]],
            '$regex with delimiters' => [['name' => ['$regex' => '/^foo/i']]],
            'regex containing a slash' => [['name' => ['$regex' => 'Foo/? Bar']]],
            'bson regex' => [['name' => new Regex('bar$', 'i')]],
            '$not' => [['name' => ['$not' => ['$regex' => '^x']]]],
            '$size' => [['tags' => ['$size' => 3]]],
            '$all' => [['tags' => ['$all' => ['c', 'a']]]],
            '$elemMatch document' => [['items' => ['$elemMatch' => ['sku' => 'y', 'qty' => ['$gt' => 2]]]]],
            '$elemMatch value' => [['tags' => ['$elemMatch' => ['$in' => ['b']]]]],
            '$and' => [['$and' => [['name' => 'Foo Bar'], ['age' => '42']]]],
            '$or' => [['$or' => [['name' => 'x'], ['age' => '42']]]],
            '$nor' => [['$nor' => [['name' => 'x'], ['age' => '1']]]],
            'nested logic' => [['$and' => [['$or' => [['name' => 'x'], ['tags' => 'a']]], ['active' => true]]]],
        ];
    }

    public static function notMatchingQueries(): array
    {
        return [
            'equality' => [['name' => 'Foo']],
            'case sensitive' => [['name' => 'foo bar']],
            'missing field' => [['missing' => 'x']],
            'bool is strict' => [['active' => 1]],
            'dot notation' => [['address.city' => 'Bern']],
            'array not containing' => [['tags' => 'z']],
            'not null' => [['name' => null]],
            '$ne' => [['name' => ['$ne' => 'Foo Bar']]],
            '$gt' => [['age' => ['$gt' => 42]]],
            '$gt missing' => [['missing' => ['$gt' => 1]]],
            '$in' => [['name' => ['$in' => ['x', 'y']]]],
            '$nin' => [['name' => ['$nin' => ['Foo Bar']]]],
            '$exists true' => [['missing' => ['$exists' => true]]],
            '$exists false' => [['name' => ['$exists' => false]]],
            '$regex' => [['name' => ['$regex' => '^foo']]],
            '$not' => [['name' => ['$not' => ['$regex' => '^Foo']]]],
            '$size' => [['tags' => ['$size' => 2]]],
            '$all' => [['tags' => ['$all' => ['a', 'z']]]],
            '$elemMatch' => [['items' => ['$elemMatch' => ['sku' => 'x', 'qty' => ['$gt' => 2]]]]],
            '$and' => [['$and' => [['name' => 'Foo Bar'], ['age' => '1']]]],
            '$or' => [['$or' => [['name' => 'x'], ['age' => '1']]]],
            '$nor' => [['$nor' => [['name' => 'x'], ['age' => '42']]]],
        ];
    }

    #[DataProvider('matchingQueries')]
    public function testMatches(?array $query): void
    {
        $this->assertTrue(QueryMatcher::matches(self::DOCUMENT, $query));
    }

    #[DataProvider('notMatchingQueries')]
    public function testDoesNotMatch(array $query): void
    {
        $this->assertFalse(QueryMatcher::matches(self::DOCUMENT, $query));
    }

    public function testObjectIdMatchesItsString(): void
    {
        $id = new ObjectId();

        $this->assertTrue(QueryMatcher::matches(['_id' => (string) $id], ['_id' => $id]));
        $this->assertTrue(QueryMatcher::matches(['_id' => $id], ['_id' => (string) $id]));
    }

    public function testUnsupportedOperatorThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        QueryMatcher::matches(self::DOCUMENT, ['name' => ['$where' => 'x']]);
    }

    public function testUnsupportedTopLevelOperatorThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        QueryMatcher::matches(self::DOCUMENT, ['$text' => ['$search' => 'foo']]);
    }

    public function testEmptyOrThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        QueryMatcher::matches(self::DOCUMENT, ['$or' => []]);
    }
}
