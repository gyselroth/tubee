<?php

declare(strict_types=1);

/**
 * tubee
 *
 * @copyright   Copryright (c) 2017-2026 gyselroth GmbH (https://gyselroth.com)
 * @license     GPL-3.0 https://opensource.org/licenses/GPL-3.0
 */

namespace Tubee\Testsuite\Unit;

use MongoDB\BSON\ObjectId;
use Monolog\Logger;
use TaskScheduler\Process;
use TaskScheduler\Scheduler;
use Tubee\Async\Sync;
use Tubee\Collection\CollectionInterface;
use Tubee\Endpoint\EndpointInterface;
use Tubee\ResourceNamespace\Factory as ResourceNamespaceFactory;
use Tubee\ResourceNamespace\ResourceNamespaceInterface;
use Tubee\Testsuite\Unit\MongoTestCase;

class SyncTest extends MongoTestCase
{
    public function testSimpleSyncBrowseType()
    {
        $factory = $this->createMock(ResourceNamespaceFactory::class);
        $factory
            ->expects($this->once())
            ->method('getOne')
            ->with('foo')
            ->willReturn($this->getMockNamespace('foo'));

        $scheduler = $this->createScheduler();
        $scheduler->expects($this->never())->method('addJob');

        $sync = new Sync($factory, $this->getDb(), $scheduler, $this->createMock(Logger::class));
        $sync->setId(new ObjectId());
        $sync->setData([
            'namespace' => 'foo',
            'collections' => ['bar'],
            'endpoints' => ['foobar'],
            'log_level' => 'debug',
            'ignore' => false,
            'filter' => [],
            'simulate' => false,
            'notification' => [
                'enabled' => false,
                'receiver' => [],
            ],
        ]);

        $sync->start();
    }

    public function testSyncParalellCollections()
    {
        $factory = $this->createMock(ResourceNamespaceFactory::class);
        $factory
            ->expects($this->once())
            ->method('getOne')
            ->with('foo')
            ->willReturn($this->getMockNamespace('foo'));

        $id = new ObjectId();

        $data = [
            'namespace' => 'foo',
            'log_level' => 'debug',
            'ignore' => false,
            'filter' => [],
            'simulate' => false,
            'notification' => [
                'enabled' => false,
                'receiver' => [],
            ],
        ];

        $expected = [];
        $data['parent'] = $id;
        $data['collections'] = ['bar'];
        $data['endpoints'] = ['foobar'];
        $expected[] = [Sync::class, $data];

        $data['collections'] = ['foo'];
        $expected[] = [Sync::class, $data];

        $calls = [];
        $scheduler = $this->createSchedulerRecordingAddJob($calls);

        $sync = new Sync($factory, $this->getDb(), $scheduler, $this->createMock(Logger::class));
        $sync->setId($id);
        unset($data['parent']);
        $data['collections'] = [['bar', 'foo']];
        $data['endpoints'] = ['foobar'];

        $sync->setData($data);
        $sync->start();

        $this->assertEquals($expected, $calls);
    }

    public function testSyncNonParalellCollections()
    {
        $factory = $this->createMock(ResourceNamespaceFactory::class);
        $factory
            ->expects($this->once())
            ->method('getOne')
            ->with('foo')
            ->willReturn($this->getMockNamespace('foo'));

        $id = new ObjectId();

        $data = [
            'namespace' => 'foo',
            'log_level' => 'debug',
            'ignore' => false,
            'filter' => [],
            'simulate' => false,
            'notification' => [
                'enabled' => false,
                'receiver' => [],
            ],
        ];

        $scheduler = $this->createScheduler();
        $scheduler->expects($this->never())->method('addJob');

        $sync = new Sync($factory, $this->getDb(), $scheduler, $this->createMock(Logger::class));
        $sync->setId($id);
        $data['collections'] = ['bar', 'foo'];
        $data['endpoints'] = ['foobar'];

        $sync->setData($data);
        $sync->start();
    }

    public function testSyncParalellCollectionsAndEndpoints()
    {
        $factory = $this->createMock(ResourceNamespaceFactory::class);
        $factory
            ->expects($this->once())
            ->method('getOne')
            ->with('foo')
            ->willReturn($this->getMockNamespace('foo'));

        $id = new ObjectId();

        $data = [
            'namespace' => 'foo',
            'log_level' => 'debug',
            'ignore' => false,
            'filter' => [],
            'simulate' => false,
            'notification' => [
                'enabled' => false,
                'receiver' => [],
            ],
        ];

        $expected = [];
        $data['parent'] = $id;
        $data['collections'] = ['bar'];
        $data['endpoints'] = ['foo'];
        $expected[] = [Sync::class, $data];

        $data['collections'] = ['bar'];
        $data['endpoints'] = ['bar'];
        $expected[] = [Sync::class, $data];

        $data['collections'] = ['foo'];
        $data['endpoints'] = ['foo'];
        $expected[] = [Sync::class, $data];

        $data['collections'] = ['foo'];
        $data['endpoints'] = ['bar'];
        $expected[] = [Sync::class, $data];

        $calls = [];
        $scheduler = $this->createSchedulerRecordingAddJob($calls);

        $sync = new Sync($factory, $this->getDb(), $scheduler, $this->createMock(Logger::class));
        $sync->setId($id);
        unset($data['parent']);
        $data['collections'] = [['bar', 'foo']];
        $data['endpoints'] = [['foo', 'bar']];

        $sync->setData($data);
        $sync->start();

        $this->assertEquals($expected, $calls);
    }

    public function testSyncParalellCollectionsAndNonParalellEndpoints()
    {
        $factory = $this->createMock(ResourceNamespaceFactory::class);
        $factory
            ->expects($this->once())
            ->method('getOne')
            ->with('foo')
            ->willReturn($this->getMockNamespace('foo'));

        $id = new ObjectId();

        $data = [
            'namespace' => 'foo',
            'log_level' => 'debug',
            'ignore' => false,
            'filter' => [],
            'simulate' => false,
            'notification' => [
                'enabled' => false,
                'receiver' => [],
            ],
        ];

        $expected = [];
        $data['parent'] = $id;
        $data['collections'] = ['bar'];
        $data['endpoints'] = ['foo'];
        $expected[] = [Sync::class, $data];

        $data['collections'] = ['foo'];
        $data['endpoints'] = ['foo'];
        $expected[] = [Sync::class, $data];

        $data['collections'] = ['bar'];
        $data['endpoints'] = ['bar'];
        $expected[] = [Sync::class, $data];

        $data['collections'] = ['foo'];
        $data['endpoints'] = ['bar'];
        $expected[] = [Sync::class, $data];

        $calls = [];
        $scheduler = $this->createSchedulerRecordingAddJob($calls);

        $sync = new Sync($factory, $this->getDb(), $scheduler, $this->createMock(Logger::class));
        $sync->setId($id);
        unset($data['parent']);
        $data['collections'] = [['bar', 'foo']];
        $data['endpoints'] = ['foo', 'bar'];

        $sync->setData($data);
        $sync->start();

        $this->assertEquals($expected, $calls);
    }

    protected function getDb()
    {
        return $this->mongodb;
    }

    /**
     * Scheduler mock which records class and data of every addJob() call in order.
     *
     * Replaces the former $this->at() expectations (removed in PHPUnit 10): the
     * expected jobs are compared with assertEquals() after the sync has run.
     */
    protected function createSchedulerRecordingAddJob(array &$calls): Scheduler
    {
        $scheduler = $this->createScheduler();
        $scheduler
            ->method('addJob')
            ->willReturnCallback(function ($class, $data) use (&$calls) {
                $calls[] = [$class, $data];

                // ObjectId is final, PHPUnit can not generate it as return value of a stub
                $process = $this->createStub(Process::class);
                $process->method('getId')->willReturn(new ObjectId());

                return $process;
            });

        return $scheduler;
    }

    /**
     * Scheduler mock with a valid job queue name, the sync accesses the job collection
     * (a real database rejects the empty name a plain mock would return).
     */
    protected function createScheduler()
    {
        $scheduler = $this->createMock(Scheduler::class);
        $scheduler->method('getJobQueue')->willReturn('taskscheduler');

        return $scheduler;
    }

    protected function getMockEndpoint($name)
    {
        $mock = $this->createMock(EndpointInterface::class);
        $mock
            ->method('getName')
            ->willReturn($name);

        return $mock;
    }

    protected function getMockCollection($name)
    {
        $that = $this;
        $mock = $this->createMock(CollectionInterface::class);
        $mock
            ->method('getEndpoints')
            ->willReturnCallback(function ($query) use ($that) {
                $endpoints = $query['name']['$in'];
                foreach ($endpoints as $endpoint) {
                    yield $that->getMockEndpoint($endpoint);
                }
            });

        $mock->method('getName')->willReturn($name);

        return $mock;
    }

    protected function getMockNamespace($name)
    {
        $that = $this;
        $mock = $this->createMock(ResourceNamespaceInterface::class);
        $mock
            ->method('getCollections')
            ->willReturnCallback(function ($query) use ($that) {
                $collections = $query['name']['$in'];
                foreach ($collections as $collection) {
                    yield $that->getMockCollection($collection);
                }
            });

        $mock->method('getName')->willReturn($name);

        return $mock;
    }
}
