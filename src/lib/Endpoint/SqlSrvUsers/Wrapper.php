<?php

declare(strict_types=1);

/**
 * tubee
 *
 * @copyright   Copryright (c) 2017-2026 gyselroth GmbH (https://gyselroth.com)
 * @license     GPL-3.0 https://opensource.org/licenses/GPL-3.0
 */

namespace Tubee\Endpoint\SqlSrvUsers;

use Psr\Log\LoggerInterface;

class Wrapper
{
    /**
     * Logger.
     *
     * @var LoggerInterface
     */
    protected $logger;

    /**
     * Host.
     *
     * @var string
     */
    protected $host;

    /**
     * Username.
     *
     * @var string
     */
    protected $username;

    /**
     * Password.
     *
     * @var string
     */
    protected $passwd;

    /**
     * dbname.
     *
     * @var string
     */
    protected $dbname;

    /**
     * Port.
     *
     * @var int
     */
    protected $port = 1433;

    /**
     * Trust server certificate.
     *
     * @var bool
     */
    protected $trustServerCertificate = false;

    /**
     * Resource.
     *
     * @var resource
     */
    protected $resource;

    /**
     * Charset.
     *
     * @var string
     */
    protected $charset = 'utf8';

    /**
     * construct.
     */
    public function __construct(string $host, LoggerInterface $logger, ?string $dbname = null, ?string $username = null, ?string $passwd = null, int $port = 1433, bool $trustServerCertificate = false)
    {
        $this->logger = $logger;
        $this->host = $host;
        $this->username = $username;
        $this->passwd = $passwd;
        $this->dbname = $dbname;
        $this->port = $port;
        $this->trustServerCertificate = $trustServerCertificate;
    }

    /**
     * Setup.
     */
    public function initialize(): Wrapper
    {
        $this->logger->debug('connect to sql server ['.$this->host.'] and use table ['.$this->dbname.']', [
            'category' => static::class,
        ]);

        $this->resource = sqlsrv_connect($this->host.', '.$this->port, ['Database' => $this->dbname ?? '', 'UID' => $this->username ?? '', 'PWD' => $this->passwd ?? '', 'TrustServerCertificate' => $this->trustServerCertificate]);

        if ($this->resource === false) {
            throw new Exception\InvalidQuery('failed to connect to sql server ['.$this->host.'] with error '.sqlsrv_errors()[0]['message']);
        }

        return $this;
    }

    public function close(bool $simulate = false): Wrapper
    {
        sqlsrv_close($this->resource);

        return $this;
    }

    public function beginTransaction(): void
    {
        $this->logger->debug('begin transaction on host ['.$this->host.']', [
            'category' => static::class,
        ]);

        if (sqlsrv_begin_transaction($this->resource) === false) {
            throw new Exception\InvalidQuery('failed to start transaction on host ['.$this->host.'] with error '.sqlsrv_errors()[0]['message']);
        }
    }

    public function commit(): void
    {
        $this->logger->debug('commit transaction on host ['.$this->host.']', [
            'category' => static::class,
        ]);

        sqlsrv_commit($this->resource);
    }

    /**
     * query.
     */
    public function query(string $query, bool $simulate): void
    {
        $this->logger->debug('execute sqlsrv query ['.$query.']', [
            'category' => static::class,
        ]);

        if (!$simulate) {
            $result = sqlsrv_query($this->resource, $query);

            if (!$result) {
                throw new Exception\InvalidQuery('failed to execute sqlsrv query with error '.sqlsrv_errors()[0]['message']);
            }
        }
    }

    /**
     * Prepare query.
     */
    public function prepareValues(string $query, array $values)
    {
        $this->logger->debug('prepare and execute sqlsrv query ['.$query.'] with values [{values}]', [
            'category' => static::class,
            'values' => $values,
        ]);

        $stmt = sqlsrv_prepare($this->resource, $query, $values);

        if (!$stmt) {
            throw new Exception\InvalidQuery('failed to prepare sqlsrv query with error '.sqlsrv_errors()[0]['message']);
        }

        if (!sqlsrv_execute($stmt)) {
            throw new Exception\InvalidQuery('failed to execute prepared sqlsrv query with error '.sqlsrv_errors()[0]['message']);
        }

        return $stmt;
    }

    public function getQueryResult($query): array
    {
        $return = [];

        while ($row = sqlsrv_fetch_array($query, SQLSRV_FETCH_ASSOC)) {
            $return[] = $row;
        }

        return $return;
    }

    public function queryOnAllDbs(string $query, bool $simulate): array
    {
        $result = [];
        $sql = "EXEC sp_msforeachdb 'USE [?] $query";

        $this->logger->debug('execute sqlsrv query on all databases ['.$sql.']', [
            'category' => static::class,
        ]);

        if (!$simulate) {
            $stmt = sqlsrv_query($this->resource, $sql);

            if (!$stmt) {
                throw new Exception\InvalidQuery('failed to execute sqlsrv query with error '.sqlsrv_errors()[0]['message']);
            }

            do {
                while ($row = sqlsrv_fetch_array($stmt)) {
                    $result[] = $row;
                }
            } while (sqlsrv_next_result($stmt));
        }

        return $result;
    }
}
