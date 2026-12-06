<?php

declare(strict_types=1);

/**
 * tubee
 *
 * @copyright   Copryright (c) 2017-2026 gyselroth GmbH (https://gyselroth.com)
 * @license     GPL-3.0 https://opensource.org/licenses/GPL-3.0
 */

namespace Tubee\Bootstrap;

use Psr\Log\LoggerInterface;

abstract class AbstractBootstrap
{
    /**
     * Logger.
     *
     * @var LoggerInterface
     */
    protected $logger;

    /**
     * Inject object.
     */
    public function inject($object): self
    {
        return $this;
    }

    /**
     * Set error handler.
     */
    protected function setErrorHandler(): self
    {
        set_error_handler(function ($severity, $message, $file, $line) {
            $log = $message.' in '.$file.':'.$line;

            switch ($severity) {
                case E_ERROR:
                case E_USER_ERROR:
                    $this->logger->error($log, [
                        'category' => static::class,
                    ]);

                    break;
                case E_WARNING:
                case E_USER_WARNING:
                    $this->logger->warning($log, [
                        'category' => static::class,
                    ]);

                    break;
                default:
                    $this->logger->debug($log, [
                        'category' => static::class,
                    ]);

                    break;
            }

            throw new \ErrorException($message, 0, $severity, $file, $line);
        });

        return $this;
    }
}
