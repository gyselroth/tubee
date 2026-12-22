<?php

declare(strict_types=1);

/**
 * tubee
 *
 * @copyright   Copryright (c) 2017-2026 gyselroth GmbH (https://gyselroth.com)
 * @license     GPL-3.0 https://opensource.org/licenses/GPL-3.0
 */

namespace Tubee\Endpoint;

use MongoDB\BSON\Regex;

/**
 * Evaluates a MongoDB query filter against a single document in memory.
 *
 * Used by file based endpoints (Csv, Json) which have no database to query.
 * Supports the commonly used subset of the MongoDB query language:
 *
 *  - logical:    $and, $or, $nor
 *  - comparison: implicit equality, $eq, $ne, $gt, $gte, $lt, $lte, $in, $nin
 *  - element:    $exists
 *  - evaluation: $regex (with $options), MongoDB\BSON\Regex values
 *  - array:      $size, $all, $elemMatch
 *  - negation:   $not
 *
 * Fields may use dot notation (address.city). As in MongoDB, a condition on an
 * array field matches if one of its elements matches. Scalar values are compared
 * loosely (CSV values are strings: {"age": 5} matches "5").
 * An unsupported operator throws an \InvalidArgumentException instead of being ignored.
 */
final class QueryMatcher
{
    /**
     * Check if the document matches the query, an empty query matches every document.
     */
    public static function matches(array $document, ?array $query): bool
    {
        if (empty($query)) {
            return true;
        }

        foreach ($query as $key => $condition) {
            $key = (string) $key;

            switch ($key) {
                case '$and':
                    foreach (self::expressionList($key, $condition) as $sub) {
                        if (!self::matches($document, $sub)) {
                            return false;
                        }
                    }

                    break;
                case '$or':
                    $any = false;
                    foreach (self::expressionList($key, $condition) as $sub) {
                        if (self::matches($document, $sub)) {
                            $any = true;

                            break;
                        }
                    }

                    if (!$any) {
                        return false;
                    }

                    break;
                case '$nor':
                    foreach (self::expressionList($key, $condition) as $sub) {
                        if (self::matches($document, $sub)) {
                            return false;
                        }
                    }

                    break;
                default:
                    if ('' !== $key && '$' === $key[0]) {
                        throw new \InvalidArgumentException('unsupported query operator '.$key);
                    }

                    list($exists, $value) = self::resolve($document, $key);

                    if (!self::matchesCondition($exists, $value, $condition)) {
                        return false;
                    }
            }
        }

        return true;
    }

    /**
     * Validate the operand of $and, $or and $nor.
     */
    private static function expressionList(string $operator, $operand): array
    {
        if (!is_array($operand) || [] === $operand) {
            throw new \InvalidArgumentException($operator.' expression must be a nonempty array');
        }

        foreach ($operand as $sub) {
            if (!is_array($sub)) {
                throw new \InvalidArgumentException($operator.' expression must contain query objects');
            }
        }

        return $operand;
    }

    /**
     * Resolve a (dot notation) path, returns [exists, value].
     */
    private static function resolve(array $document, string $path): array
    {
        if (array_key_exists($path, $document)) {
            return [true, $document[$path]];
        }

        $value = $document;

        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return [false, null];
            }

            $value = $value[$key];
        }

        return [true, $value];
    }

    /**
     * Match a field condition: either an operator expression ({"$gt": 1}) or a value (implicit $eq).
     */
    private static function matchesCondition(bool $exists, $value, $condition): bool
    {
        if (!self::isOperatorExpression($condition)) {
            return self::equals($exists, $value, $condition);
        }

        $options = isset($condition['$options']) ? (string) $condition['$options'] : '';

        foreach ($condition as $operator => $operand) {
            if (!self::matchesOperator((string) $operator, $operand, $exists, $value, $options)) {
                return false;
            }
        }

        return true;
    }

    private static function isOperatorExpression($condition): bool
    {
        if (!is_array($condition) || [] === $condition) {
            return false;
        }

        foreach (array_keys($condition) as $key) {
            if (!is_string($key) || '' === $key || '$' !== $key[0]) {
                return false;
            }
        }

        return true;
    }

    private static function matchesOperator(string $operator, $operand, bool $exists, $value, string $options): bool
    {
        switch ($operator) {
            case '$eq':
                return self::equals($exists, $value, $operand);
            case '$ne':
                return !self::equals($exists, $value, $operand);
            case '$gt':
            case '$gte':
            case '$lt':
            case '$lte':
                return $exists && self::anyValue($value, function ($v) use ($operator, $operand) {
                    return self::compare($operator, $v, $operand);
                });
            case '$in':
                return self::in($exists, $value, self::operandList($operator, $operand));
            case '$nin':
                return !self::in($exists, $value, self::operandList($operator, $operand));
            case '$exists':
                return (bool) $operand === $exists;
            case '$regex':
                $regex = $operand instanceof Regex ? $operand : self::regexFromString((string) $operand, $options);

                return $exists && self::anyValue($value, function ($v) use ($regex) {
                    return self::regexMatches($regex, $v);
                });
            case '$options':
                // consumed by $regex
                return true;
            case '$not':
                if ($operand instanceof Regex) {
                    return !($exists && self::anyValue($value, function ($v) use ($operand) {
                        return self::regexMatches($operand, $v);
                    }));
                }

                if (!self::isOperatorExpression($operand)) {
                    throw new \InvalidArgumentException('$not needs an operator expression or a regex');
                }

                return !self::matchesCondition($exists, $value, $operand);
            case '$size':
                return is_array($value) && count($value) === (int) $operand;
            case '$all':
                if (!is_array($value)) {
                    return false;
                }

                foreach (self::operandList($operator, $operand) as $expected) {
                    if (!self::equals(true, $value, $expected)) {
                        return false;
                    }
                }

                return true;
            case '$elemMatch':
                if (!is_array($value) || !is_array($operand)) {
                    return false;
                }

                foreach ($value as $element) {
                    if (self::isOperatorExpression($operand)) {
                        if (self::matchesCondition(true, $element, $operand)) {
                            return true;
                        }
                    } elseif (is_array($element) && self::matches($element, $operand)) {
                        return true;
                    }
                }

                return false;
            default:
                throw new \InvalidArgumentException('unsupported query operator '.$operator);
        }
    }

    private static function operandList(string $operator, $operand): array
    {
        if (!is_array($operand)) {
            throw new \InvalidArgumentException($operator.' needs an array');
        }

        return $operand;
    }

    private static function in(bool $exists, $value, array $candidates): bool
    {
        foreach ($candidates as $candidate) {
            if (self::equals($exists, $value, $candidate)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Equality as in MongoDB: null matches a missing field, a regex matches strings,
     * an array field matches if the whole array or one of its elements is equal.
     */
    private static function equals(bool $exists, $value, $expected): bool
    {
        if (null === $expected) {
            return !$exists || null === $value;
        }

        if (!$exists) {
            return false;
        }

        if ($expected instanceof Regex) {
            return self::anyValue($value, function ($v) use ($expected) {
                return self::regexMatches($expected, $v);
            });
        }

        if (is_array($value)) {
            if (is_array($expected) && self::valueEquals($value, $expected)) {
                return true;
            }

            foreach ($value as $element) {
                if (self::valueEquals($element, $expected)) {
                    return true;
                }
            }

            return false;
        }

        return self::valueEquals($value, $expected);
    }

    private static function valueEquals($a, $b): bool
    {
        if (is_array($a) || is_array($b)) {
            return is_array($a) && is_array($b) && $a == $b;
        }

        if (is_object($a) || is_object($b)) {
            // e.g. MongoDB\BSON\ObjectId compared with its string representation
            return self::stringable($a) && self::stringable($b) && (string) $a === (string) $b;
        }

        if (is_bool($a) || is_bool($b)) {
            return $a === $b;
        }

        // loose: CSV values are strings, filters may contain numbers
        return $a == $b;
    }

    private static function stringable($value): bool
    {
        return is_scalar($value) || (is_object($value) && method_exists($value, '__toString'));
    }

    /**
     * Call the callback for the value, for an array for each element (any must match).
     */
    private static function anyValue($value, callable $callback): bool
    {
        if (!is_array($value)) {
            return $callback($value);
        }

        foreach ($value as $element) {
            if ($callback($element)) {
                return true;
            }
        }

        return false;
    }

    private static function compare(string $operator, $value, $operand): bool
    {
        if (null === $value || is_array($value) || is_array($operand)) {
            return false;
        }

        // compare numbers numerically, even if they come as strings (CSV)
        if (is_numeric($value) && is_numeric($operand)) {
            $value = $value + 0;
            $operand = $operand + 0;
        } elseif (is_object($value) || is_object($operand)) {
            if (!self::stringable($value) || !self::stringable($operand)) {
                return false;
            }

            $value = (string) $value;
            $operand = (string) $operand;
        }

        switch ($operator) {
            case '$gt':
                return $value > $operand;
            case '$gte':
                return $value >= $operand;
            case '$lt':
                return $value < $operand;
            default:
                return $value <= $operand;
        }
    }

    /**
     * Accepts a MongoDB style pattern ("^foo") and, for compatibility with existing
     * filters, a complete PHP regex including delimiters ("/^foo/i").
     */
    private static function regexFromString(string $pattern, string $options): Regex
    {
        if (preg_match('#^/(.*)/([imsxu]*)$#s', $pattern, $parts)) {
            return new Regex($parts[1], $parts[2].$options);
        }

        return new Regex($pattern, $options);
    }

    private static function regexMatches(Regex $regex, $value): bool
    {
        if (!is_scalar($value) || is_bool($value)) {
            return false;
        }

        $flags = preg_replace('/[^imsxu]/', '', $regex->getFlags());
        // \x01 as delimiter: it can not occur in a pattern, so the pattern needs no escaping
        $result = @preg_match("\x01".$regex->getPattern()."\x01".$flags, (string) $value);

        if (false === $result) {
            throw new \InvalidArgumentException('invalid regex '.$regex->getPattern());
        }

        return 1 === $result;
    }
}
