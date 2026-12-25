<?php

declare(strict_types=1);

/**
 * tubee
 *
 * @copyright   Copryright (c) 2017-2026 gyselroth GmbH (https://gyselroth.com)
 * @license     GPL-3.0 https://opensource.org/licenses/GPL-3.0
 */

namespace Tubee\V8\Exception;

/**
 * A script could not be executed because of the V8 memory limit. This must never be handled like
 * a script which returned no result, the current object would be processed incomplete.
 */
class MemoryLimitExceeded extends \RuntimeException
{
}
