<?php

declare(strict_types=1);

/**
 * tubee
 *
 * @copyright   Copryright (c) 2017-2026 gyselroth GmbH (https://gyselroth.com)
 * @license     GPL-3.0 https://opensource.org/licenses/GPL-3.0
 */

namespace Tubee\V8;

use Psr\Log\LoggerInterface;
use Tubee\V8\Exception\MemoryLimitExceeded;

/**
 * Executes scripts in a V8 runtime and replaces the runtime regularly.
 *
 * The V8 heap grows while many objects are processed by the same runtime. Once the memory limit
 * is reached every further script fails, therefore a runtime is only used for a limited number of
 * objects. The runtime is created on demand.
 */
class Engine
{
    /**
     * Number of objects (workflow runs) which are processed by the same runtime.
     */
    public const MAX_OBJECTS = 100;

    /**
     * LoggerInterface.
     *
     * @var LoggerInterface
     */
    protected $logger;

    /**
     * Current runtime.
     *
     * @var null|Runtime
     */
    protected $runtime;

    /**
     * Current object (core.object).
     *
     * @var mixed
     */
    protected $object;

    /**
     * Whether the current object is not available within the runtime yet.
     *
     * @var bool
     */
    protected $changed = false;

    /**
     * Processed objects of the current runtime.
     *
     * @var int
     */
    protected $objects = 0;

    /**
     * Whether a script was already executed for the current object.
     *
     * @var bool
     */
    protected $executed = false;

    /**
     * Init engine.
     */
    public function __construct(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }

    /**
     * Start with a new object. The runtime is only replaced here, scripts of the same object share
     * one runtime.
     */
    public function beginObject(): void
    {
        if ($this->objects >= self::MAX_OBJECTS) {
            $this->logger->debug('replace v8 runtime after ['.$this->objects.'] objects', [
                'category' => static::class,
            ]);

            $this->reset();
        }

        ++$this->objects;
        $this->executed = false;
    }

    /**
     * Set the object which is available as core.object.
     */
    public function setObject($object): void
    {
        $this->object = $object;
        $this->changed = true;
    }

    /**
     * Execute script.
     */
    public function executeString(string $script, string $identifier = '', int $flags = \V8Js::FLAG_NONE)
    {
        $first = !$this->executed;
        $this->executed = true;

        try {
            return $this->getRuntime()->executeString($script, $identifier, $flags);
        } catch (\V8JsMemoryLimitException $e) {
            $this->logger->warning('v8 memory limit exceeded after ['.$this->objects.'] objects, replace v8 runtime', [
                'category' => static::class,
            ]);

            // The runtime is not usable anymore.
            $this->reset();

            // Previous scripts of the same object may have left a state, only the first one can be repeated.
            if (!$first) {
                throw new MemoryLimitExceeded('v8 memory limit exceeded', 0, $e);
            }
        }

        try {
            return $this->getRuntime()->executeString($script, $identifier, $flags);
        } catch (\V8JsMemoryLimitException $e) {
            $this->reset();

            throw new MemoryLimitExceeded('v8 memory limit exceeded with a new v8 runtime, the object or script requires too much memory', 0, $e);
        }
    }

    /**
     * Get (and reset) the result of the last script.
     */
    public function getLastResult()
    {
        return $this->runtime === null ? null : $this->runtime->getLastResult();
    }

    /**
     * Release the current runtime including its V8 heap.
     */
    protected function reset(): void
    {
        $this->runtime = null;
        $this->objects = 0;
        gc_collect_cycles();
    }

    /**
     * Get current runtime.
     */
    protected function getRuntime(): Runtime
    {
        if ($this->runtime === null) {
            $this->runtime = $this->createRuntime();
            $this->changed = true;
        }

        if ($this->changed) {
            $this->runtime->setObject($this->object);
            $this->changed = false;
        }

        return $this->runtime;
    }

    /**
     * Create runtime.
     */
    protected function createRuntime(): Runtime
    {
        return new Runtime($this->logger);
    }
}
