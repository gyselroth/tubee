<?php

declare(strict_types=1);

/**
 * tubee
 *
 * @copyright   Copryright (c) 2017-2026 gyselroth GmbH (https://gyselroth.com)
 * @license     GPL-3.0 https://opensource.org/licenses/GPL-3.0
 */

namespace Tubee\DataObjectRelation;

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\ObjectIdInterface;
use MongoDB\Database;
use Psr\Log\LoggerInterface;
use Tubee\DataObject\DataObjectInterface;
use Tubee\DataObject\Exception\NotFound;
use Tubee\DataObjectRelation;
use Tubee\Resource\Factory as ResourceFactory;
use Tubee\ResourceNamespace\ResourceNamespaceInterface;

class Factory
{
    /**
     * Collection name.
     */
    public const COLLECTION_NAME = 'relations';

    /**
     * Number of relations which are resolved at once.
     */
    public const BATCH_SIZE = 500;

    /**
     * Database.
     *
     * @var Database
     */
    protected $db;

    /**
     * Resource factory.
     *
     * @var ResourceFactory
     */
    protected $resource_factory;

    /**
     * Logger.
     *
     * @var LoggerInterface
     */
    protected $logger;

    /**
     * Initialize.
     */
    public function __construct(Database $db, ResourceFactory $resource_factory, LoggerInterface $logger)
    {
        $this->db = $db;
        $this->resource_factory = $resource_factory;
        $this->logger = $logger;
    }

    /**
     * Has resource.
     */
    public function has(ResourceNamespaceInterface $namespace, string $name): bool
    {
        return $this->db->{self::COLLECTION_NAME}->count([
            'namespace' => $namespace->getName(),
            'name' => $name,
        ]) > 0;
    }

    /**
     * Get one.
     */
    public function getOne(ResourceNamespaceInterface $namespace, string $name): DataObjectRelationInterface
    {
        $resource = $this->db->{self::COLLECTION_NAME}->findOne([
            'namespace' => $namespace->getName(),
            'name' => $name,
        ], [
            'projection' => ['history' => 0],
        ]);

        if ($resource === null) {
            throw new Exception\NotFound('relation '.$name.' was not found');
        }

        return $this->build($resource);
    }

    /**
     * Get one from object.
     */
    public function getOneFromObject(DataObjectInterface $object, string $name): DataObjectRelationInterface
    {
        $relation = [
            'namespace' => $object->getCollection()->getResourceNamespace()->getName(),
            'collection' => $object->getCollection()->getName(),
            'object' => $object->getName(),
        ];

        $filter = [
            'name' => $name,
            'data.relation.namespace' => $relation['namespace'],
            'data.relation.collection' => $relation['collection'],
            'data.relation.object' => $relation['object'],
        ];

        $resource = $this->db->{self::COLLECTION_NAME}->findOne($filter);

        if ($resource === null) {
            throw new Exception\NotFound('relation '.$name.' was not found');
        }

        $object_1 = array_shift($resource['data']['relation']);
        $object_2 = array_shift($resource['data']['relation']);
        $related = $object_1;

        if ($object_1 == $relation) {
            $related = $object_2;
        }

        $related = $object->getCollection()->getResourceNamespace()->switch($related['namespace'])->getCollection($related['collection'])->getObject(['name' => $related['object']]);

        return $this->build($resource, $related);
    }

    /**
     * Get all from object.
     */
    public function getAllFromObject(DataObjectInterface $object, ?array $query = null, ?int $offset = null, ?int $limit = null, ?array $sort = []): \Generator
    {
        $relation = [
            'namespace' => $object->getCollection()->getResourceNamespace()->getName(),
            'collection' => $object->getCollection()->getName(),
            'object' => $object->getName(),
        ];

        $filter = [
            'data.relation.namespace' => $relation['namespace'],
            'data.relation.collection' => $relation['collection'],
            'data.relation.object' => $relation['object'],
        ];

        if (!empty($query)) {
            $filter = [
                '$and' => [$filter, $query],
            ];
        }

        $relations = $this->resource_factory->getAllFrom($this->db->{self::COLLECTION_NAME}, $filter, $offset, $limit, $sort, function (array $resource) {
            return $resource;
        });

        // Only valid for this call: a changed collection is recognized with the next object.
        $collections = [];
        $batch = [];

        foreach ($relations as $id => $resource) {
            $batch[$id] = $resource;

            if (count($batch) >= self::BATCH_SIZE) {
                yield from $this->resolveRelations($object, $relation, $batch, $collections);
                $batch = [];
            }
        }

        yield from $this->resolveRelations($object, $relation, $batch, $collections);

        return $relations->getReturn();
    }

    /**
     * Get all.
     */
    public function getAll(ResourceNamespaceInterface $namespace, ?array $query = null, ?int $offset = null, ?int $limit = null, ?array $sort = null): \Generator
    {
        $filter = $this->prepareQuery($namespace, $query);
        $that = $this;

        return $this->resource_factory->getAllFrom($this->db->{self::COLLECTION_NAME}, $filter, $offset, $limit, $sort, function (array $resource) use ($that) {
            return $that->build($resource);
        });
    }

    /**
     * Delete resource identified by objects.
     */
    public function deleteFromObject(DataObjectInterface $object_1, DataObjectInterface $object_2, bool $simulate = false): bool
    {
        $relations = [
            [
                'data.relation.namespace' => $object_1->getCollection()->getResourceNamespace()->getName(),
                'data.relation.collection' => $object_1->getCollection()->getName(),
                'data.relation.object' => $object_1->getName(),
            ], [
                'data.relation.namespace' => $object_2->getCollection()->getResourceNamespace()->getName(),
                'data.relation.collection' => $object_2->getCollection()->getName(),
                'data.relation.object' => $object_2->getName(),
            ],
        ];

        $this->db->{self::COLLECTION_NAME}->remove([
            '$and' => $relations,
        ]);

        return true;
    }

    /**
     * Create or update realation.
     */
    public function createOrUpdate(DataObjectInterface $object_1, DataObjectInterface $object_2, array $identifiers = [], array $context = [], bool $simulate = false, ?array $endpoints = null): ObjectIdInterface
    {
        $relations = [
            [
                'data.relation.namespace' => $object_1->getCollection()->getResourceNamespace()->getName(),
                'data.relation.collection' => $object_1->getCollection()->getName(),
                'data.relation.object' => $object_1->getName(),
            ], [
                'data.relation.namespace' => $object_2->getCollection()->getResourceNamespace()->getName(),
                'data.relation.collection' => $object_2->getCollection()->getName(),
                'data.relation.object' => $object_2->getName(),
            ],
        ];

        $name = new ObjectId();
        $resource = [
            '_id' => $name,
            'name' => (string) $name,
            'data' => [
                'relation' => [
                    [
                        'namespace' => $relations[0]['data.relation.namespace'],
                        'collection' => $relations[0]['data.relation.collection'],
                        'object' => $relations[0]['data.relation.object'],
                    ],
                    [
                        'namespace' => $relations[1]['data.relation.namespace'],
                        'collection' => $relations[1]['data.relation.collection'],
                        'object' => $relations[1]['data.relation.object'],
                    ],
                ],
                'identifiers' => $identifiers,
                'context' => $context,
            ],
            'namespace' => $object_1->getCollection()->getResourceNamespace()->getName(),
        ];

        $query = [
            '$and' => [
                ['$and' => $relations],
                ['$or' => [
                    ['data.identifiers' => $identifiers],
                    ['data.identifiers' => ['$exists' => false]],
                ]],
            ],
        ];

        $exists = $this->db->{self::COLLECTION_NAME}->findOne($query);

        if ($endpoints !== null) {
            $resource['endpoints'] = $endpoints;
        }

        if ($exists !== null) {
            $update = $exists['data'];
            $update['context'] = $context;
            $update['identifiers'] = $identifiers;

            $data = [
                'data' => $update,
                'endpoints' => array_replace_recursive($exists['endpoints'], $endpoints),
            ];

            $exists = $this->build($exists);
            $this->resource_factory->updateIn($this->db->{self::COLLECTION_NAME}, $exists, $data);

            return $exists->getId();
        }

        return $this->resource_factory->addTo($this->db->{self::COLLECTION_NAME}, $resource);
    }

    /**
     * Add.
     */
    public function add(ResourceNamespaceInterface $namespace, array $resource): ObjectIdInterface
    {
        $resource['kind'] = 'DataObjectRelation';
        $resource = $this->resource_factory->validate($resource);

        $resource['_id'] = new ObjectId();
        if (!isset($resource['name'])) {
            $resource['name'] = (string) $resource['_id'];
        }

        if ($this->has($namespace, $resource['name'])) {
            throw new Exception\NotUnique('relation '.$resource['name'].' does already exists');
        }

        $resource['namespace'] = $namespace->getName();

        return $this->resource_factory->addTo($this->db->{self::COLLECTION_NAME}, $resource);
    }

    /**
     * Update.
     */
    public function update(DataObjectRelationInterface $resource, array $data): bool
    {
        $data['name'] = $resource->getName();
        $data['kind'] = $resource->getKind();
        $data = $this->resource_factory->validate($data);

        return $this->resource_factory->updateIn($this->db->{self::COLLECTION_NAME}, $resource, $data);
    }

    /**
     * Delete one.
     */
    public function deleteOne(DataObjectRelationInterface $relation, bool $simulate = false): bool
    {
        if (!$simulate) {
            $this->resource_factory->deleteFrom($this->db->{self::COLLECTION_NAME}, $relation->getId());
        }

        return true;
    }

    /**
     * Change stream.
     */
    public function watch(ResourceNamespaceInterface $namespace, ?ObjectIdInterface $after = null, bool $existing = true, ?array $query = null, ?int $offset = null, ?int $limit = null, ?array $sort = null): \Generator
    {
        $filter = $this->prepareQuery($namespace, $query);
        $that = $this;

        return $this->resource_factory->watchFrom($this->db->{self::COLLECTION_NAME}, $after, $existing, $filter, function (array $resource) use ($that) {
            return $that->build($resource);
        }, $offset, $limit, $sort);
    }

    /**
     * Build.
     */
    public function build(array $resource, ?DataObjectInterface $object = null): DataObjectRelationInterface
    {
        return $this->resource_factory->initResource(new DataObjectRelation($resource, $object));
    }

    /**
     * Prepare query.
     */
    protected function prepareQuery(ResourceNamespaceInterface $namespace, ?array $query = null): array
    {
        $filter = [
            'namespace' => $namespace->getName(),
        ];

        if (!empty($query)) {
            $filter = [
                '$and' => [$filter, $query],
            ];
        }

        return $filter;
    }

    /**
     * Resolve the related objects of multiple relations using one query for each collection.
     */
    protected function resolveRelations(DataObjectInterface $object, array $relation, array $resources, array &$collections): \Generator
    {
        $related = [];
        $names = [];
        $objects = [];
        $seen = [];

        foreach ($resources as $id => $resource) {
            $related[$id] = $resource['data']['relation'][0];

            if ($related[$id] == $relation) {
                $related[$id] = $resource['data']['relation'][1];
            }

            $key = $related[$id]['namespace'].'::'.$related[$id]['collection'];
            $names[$key][] = $related[$id]['object'];

            if (!isset($collections[$key])) {
                $collections[$key] = $object->getCollection()->getResourceNamespace()->switch($related[$id]['namespace'])->getCollection($related[$id]['collection']);
            }
        }

        foreach ($names as $key => $list) {
            foreach ($collections[$key]->getObjects(['name' => ['$in' => array_values(array_unique($list))]]) as $found) {
                // Ambiguous names are resolved (and rejected) by the single query below.
                $objects[$key][$found->getName()] = isset($seen[$key][$found->getName()]) ? null : $found;
                $seen[$key][$found->getName()] = true;
            }
        }

        foreach ($resources as $id => $resource) {
            $key = $related[$id]['namespace'].'::'.$related[$id]['collection'];
            $name = $related[$id]['object'];

            try {
                // Verify a missing object with a single query before the relation gets dropped.
                yield $id => $this->build($resource, $objects[$key][$name] ?? $collections[$key]->getObject(['name' => $name]));
            } catch (NotFound $e) {
                $this->logger->error('could not resolve related data object, drop relation', [
                    'category' => static::class,
                    'exception' => $e,
                ]);

                $this->resource_factory->deleteFrom($this->db->{self::COLLECTION_NAME}, $resource['_id']);
            }
        }
    }
}
