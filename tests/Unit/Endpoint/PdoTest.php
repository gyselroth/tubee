<?php

declare(strict_types=1);

/**
 * tubee
 *
 * @copyright   Copryright (c) 2017-2026 gyselroth GmbH (https://gyselroth.com)
 * @license     GPL-3.0 https://opensource.org/licenses/GPL-3.0
 */

namespace Tubee\Testsuite\Unit\Endpoint;

use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Tubee\Collection\CollectionInterface;
use Tubee\Endpoint\EndpointInterface;
use Tubee\Endpoint\Exception\ObjectMultipleFound;
use Tubee\Endpoint\Exception\ObjectNotFound;
use Tubee\Endpoint\Pdo;
use Tubee\Endpoint\Pdo\Wrapper as PdoWrapper;
use Tubee\EndpointObject\EndpointObjectInterface;
use Tubee\Workflow\Factory as WorkflowFactory;

class PdoTest extends TestCase
{
    public function testGetOneNotFoundDoesNotFetchPastEndOfResultSet()
    {
        $statement = $this->createSqlSrvStatement([]);
        $statement->expects($this->once())->method('fetch');
        $pdo = $this->createGetOneEndpoint($statement);
        $pdo->expects($this->never())->method('build');

        $this->expectException(ObjectNotFound::class);
        $pdo->getOne(['foo' => 'bar']);
    }

    public function testGetOneSingleRow()
    {
        $row = ['SchoolId' => '2190', 'PersonId' => '4014437', 'ChipId' => '9021C102234D04'];
        $statement = $this->createSqlSrvStatement([$row]);
        $statement->expects($this->exactly(2))->method('fetch');
        $pdo = $this->createGetOneEndpoint($statement);

        $object = $this->createMock(EndpointObjectInterface::class);
        $pdo->expects($this->once())->method('build')->with($row)->willReturn($object);

        $this->assertSame($object, $pdo->getOne(['foo' => 'bar']));
    }

    public function testGetOneMultipleRows()
    {
        $statement = $this->createSqlSrvStatement([
            ['SchoolId' => '2190', 'PersonId' => '4014437'],
            ['SchoolId' => '2190', 'PersonId' => '4014437'],
        ]);
        $pdo = $this->createGetOneEndpoint($statement);
        $pdo->expects($this->never())->method('build');

        $this->expectException(ObjectMultipleFound::class);
        $pdo->getOne(['foo' => 'bar']);
    }

    public function testSetupDefaultSettings()
    {
        $wrapper = $this->createMock(PdoWrapper::class);
        // $client->expects($this->exactly(1))->method('connect');
        $pdo = new Pdo('foo', EndpointInterface::TYPE_DESTINATION, 'foobar', $wrapper, $this->createMock(CollectionInterface::class), $this->createMock(WorkflowFactory::class), $this->createMock(LoggerInterface::class));
        $pdo->setup();
    }

    public function testShutdown()
    {
        $wrapper = $this->createMock(PdoWrapper::class);
        // $client->expects($this->exactly(1))->method('connect');
        $pdo = new Pdo('foo', EndpointInterface::TYPE_DESTINATION, 'foobar', $wrapper, $this->createMock(CollectionInterface::class), $this->createMock(WorkflowFactory::class), $this->createMock(LoggerInterface::class));
        $pdo->shutdown();
    }

    public function testTransformAndQuery()
    {
        $pdo = new Pdo('foo', EndpointInterface::TYPE_DESTINATION, 'foobar', $this->createMock(PdoWrapper::class), $this->createMock(CollectionInterface::class), $this->createMock(WorkflowFactory::class), $this->createMock(LoggerInterface::class));

        $query = [
            '$and' => [
                ['foo' => 'bar', 'foobar' => 'foobar'],
                ['bar' => 'foo', 'barf' => 'barf'],
            ],
        ];

        $efilter = '(foo= ? AND foobar= ?) AND (bar= ? AND barf= ?)';
        $evalues = ['bar', 'foobar', 'foo', 'barf'];

        list($filter, $values) = $pdo->transformQuery($query);
        $this->assertSame($efilter, $filter);
        $this->assertSame($evalues, $values);
    }

    public function testTransformIsNull()
    {
        $pdo = new Pdo('foo', EndpointInterface::TYPE_DESTINATION, 'foobar', $this->createMock(PdoWrapper::class), $this->createMock(CollectionInterface::class), $this->createMock(WorkflowFactory::class), $this->createMock(LoggerInterface::class));

        $query = [
            'foo' => null,
        ];

        $efilter = '(foo IS NULL)';
        $evalues = [];

        list($filter, $values) = $pdo->transformQuery($query);
        $this->assertSame($efilter, $filter);
        $this->assertSame($evalues, $values);
    }

    public function testTransformNotNull()
    {
        $pdo = new Pdo('foo', EndpointInterface::TYPE_DESTINATION, 'foobar', $this->createMock(PdoWrapper::class), $this->createMock(CollectionInterface::class), $this->createMock(WorkflowFactory::class), $this->createMock(LoggerInterface::class));

        $query = [
            'foo' => ['$ne' => null],
        ];

        $efilter = '(foo IS NOT NULL)';
        $evalues = [];

        list($filter, $values) = $pdo->transformQuery($query);
        $this->assertSame($efilter, $filter);
        $this->assertSame($evalues, $values);
    }

    /**
     * Statement which behaves like pdo_sqlsrv with a forward-only cursor:
     * fetch() returns the rows, then false once, and throws on any further call.
     */
    private function createSqlSrvStatement(array $rows): \PDOStatement
    {
        $statement = $this->createMock(\PDOStatement::class);
        $exhausted = false;

        $statement->method('fetch')->willReturnCallback(static function () use (&$rows, &$exhausted) {
            if ($exhausted) {
                throw new \PDOException('SQLSTATE[IMSSP]: There are no more rows in the active result set.  Since this result set is not scrollable, no more data may be retrieved.');
            }

            if ($rows === []) {
                $exhausted = true;

                return false;
            }

            return array_shift($rows);
        });

        return $statement;
    }

    private function createGetOneEndpoint(\PDOStatement $statement): Pdo
    {
        $wrapper = $this->createMock(PdoWrapper::class);
        $wrapper->expects($this->once())
            ->method('prepareValues')
            ->with('SELECT * FROM foobar WHERE (SchoolId= ? AND PersonId= ?)', ['2190', '4014437'])
            ->willReturn($statement);

        $pdo = $this->getMockBuilder(Pdo::class)
            ->setConstructorArgs(['foo', EndpointInterface::TYPE_DESTINATION, 'foobar', $wrapper, $this->createMock(CollectionInterface::class), $this->createMock(WorkflowFactory::class), $this->createMock(LoggerInterface::class)])
            ->onlyMethods(['getFilterOne', 'build'])
            ->getMock();

        $pdo->method('getFilterOne')->willReturn(['SchoolId' => '2190', 'PersonId' => '4014437']);

        return $pdo;
    }
}
