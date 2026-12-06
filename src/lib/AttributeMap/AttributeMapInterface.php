<?php

declare(strict_types=1);

/**
 * tubee
 *
 * @copyright   Copryright (c) 2017-2026 gyselroth GmbH (https://gyselroth.com)
 * @license     GPL-3.0 https://opensource.org/licenses/GPL-3.0
 */

namespace Tubee\AttributeMap;

interface AttributeMapInterface
{
    /**
     * Attribute kinds.
     */
    public const KIND_MAP = 'map';
    public const KIND_STATIC = 'static';
    public const KIND_SCRIPT = 'script';

    /**
     * Ensure states.
     */
    public const ENSURE_EXISTS = 'exists';
    public const ENSURE_LAST = 'last';
    public const ENSURE_ABSENT = 'absent';
    public const ENSURE_MERGE = 'merge';

    public const VALID_ENSURES = [
        self::ENSURE_EXISTS,
        self::ENSURE_LAST,
        self::ENSURE_ABSENT,
        self::ENSURE_MERGE,
    ];

    /**
     * Diff actions.
     */
    public const ACTION_REPLACE = 0;
    public const ACTION_REMOVE = 1;
    public const ACTION_ADD = 2;

    /**
     * Types.
     */
    public const TYPE_STRING = 'string';
    public const TYPE_ARRAY = 'array';
    public const TYPE_INT = 'int';
    public const TYPE_FLOAT = 'float';
    public const TYPE_BOOL = 'bool';
    public const TYPE_NULL = 'null';
    public const TYPE_BINARY = 'binary';

    /**
     * Valid types.
     */
    public const VALID_TYPES = [
        self::TYPE_STRING,
        self::TYPE_ARRAY,
        self::TYPE_INT,
        self::TYPE_FLOAT,
        self::TYPE_BOOL,
        self::TYPE_NULL,
        self::TYPE_BINARY,
    ];

    /**
     * Get attribute map.
     */
    public function getMap(): array;

    /**
     * Get attributes.
     */
    public function getAttributes(): array;

    /**
     * Map attributes.
     */
    public function map(array $data): array;

    /**
     * Create attribute diff.
     */
    public function getDiff(array $mapped, array $endpoint_object): array;
}
