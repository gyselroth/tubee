<?php

declare(strict_types=1);

/**
 * tubee
 *
 * @copyright   Copryright (c) 2017-2026 gyselroth GmbH (https://gyselroth.com)
 * @license     GPL-3.0 https://opensource.org/licenses/GPL-3.0
 */

namespace Tubee\Testsuite\Unit;

use MongoDB\Client;
use MongoDB\Database;
use PHPUnit\Framework\TestCase;

/**
 * Base class for tests which need a MongoDB (see tests/Unit/Bootstrap.php).
 *
 * Every test gets its own, empty database which is dropped afterwards,
 * so tests can neither see nor influence each other.
 */
abstract class MongoTestCase extends TestCase
{
    /**
     * @var Database|null
     */
    protected $mongodb;

    /**
     * @var Client|null
     */
    private $mongoClient;

    /**
     * Pid of the process which created the database.
     *
     * @var int|false
     */
    private $ownerPid = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ownerPid = getmypid();

        // No persistent client: a forked process using an inherited persistent client
        // shares its connections and session pool with all later tests.
        $this->mongoClient = new Client(
            getenv('MONGODB_URI') ?: 'mongodb://127.0.0.1:27017/?directConnection=true',
            [],
            ['disableClientPersistence' => true]
        );

        $this->mongodb = $this->mongoClient->selectDatabase(
            'tubee_test_'.bin2hex(random_bytes(6)),
            [
                'typeMap' => [
                    'root' => 'array',
                    'document' => 'array',
                    'array' => 'array',
                ],
            ]
        );
    }

    protected function tearDown(): void
    {
        // Only the process which created the database drops it, never a forked child.
        if (null !== $this->mongodb && $this->ownerPid === getmypid()) {
            $this->mongodb->drop();
        }

        $this->mongodb = null;
        $this->mongoClient = null;

        parent::tearDown();
    }
}
