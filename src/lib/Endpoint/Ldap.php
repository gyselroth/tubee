<?php

declare(strict_types=1);

/**
 * tubee
 *
 * @copyright   Copryright (c) 2017-2026 gyselroth GmbH (https://gyselroth.com)
 * @license     GPL-3.0 https://opensource.org/licenses/GPL-3.0
 */

namespace Tubee\Endpoint;

use Micro\Auth\Ldap\Connection as LdapServer;
use Psr\Log\LoggerInterface;
use Tubee\AttributeMap\AttributeMapInterface;
use Tubee\Collection\CollectionInterface;
use Tubee\Endpoint\Ldap\Exception as LdapEndpointException;
use Tubee\Endpoint\Ldap\QueryTransformer;
use Tubee\EndpointObject\EndpointObjectInterface;
use Tubee\Workflow\Factory as WorkflowFactory;

class Ldap extends AbstractEndpoint
{
    use LoggerTrait;

    /**
     * Kind.
     */
    public const KIND = 'LdapEndpoint';

    /**
     * Ldap.
     *
     * @var LdapServer
     */
    protected $ldap;

    /**
     * Uri.
     *
     * @var string
     */
    protected $uri = 'ldap://127.0.0.1:389';

    /**
     * Binddn.
     *
     * @var string
     */
    protected $binddn;

    /**
     * Bindpw.
     *
     * @var string
     */
    protected $bindpw;

    /**
     * Basedn.
     *
     * @var string
     */
    protected $basedn = '';

    /**
     * tls.
     *
     * @var bool
     */
    protected $tls = false;

    /**
     *  Options.
     *
     * @var array
     */
    protected $options = [];

    /**
     * Source attributes.
     *
     * @var array
     */
    protected $source_attributes = [];

    /**
     * Init endpoint.
     */
    public function __construct(string $name, string $type, LdapServer $ldap, CollectionInterface $collection, WorkflowFactory $workflow, LoggerInterface $logger, array $resource = [])
    {
        $this->ldap = $ldap;
        $this->identifier = 'entrydn';

        if (isset($resource['data']['resource'])) {
            $this->setLdapOptions($resource['data']['resource']);
        }

        if (isset($resource['data']['attributes']) && $resource['data']['attributes'] !== []) {
            $this->source_attributes = $resource['data']['attributes'];

            $logger->debug('get ldap objects with following attributes: {attributes}', [
                'category' => static::class,
                'attributes' => $resource['data']['attributes'],
            ]);
        }

        parent::__construct($name, $type, $collection, $workflow, $logger, $resource);
    }

    /**
     * {@inheritdoc}
     */
    public function setup(bool $simulate = false): EndpointInterface
    {
        $this->logger->debug('connect to ldap server ['.$this->uri.']', [
            'category' => static::class,
        ]);

        if (null === $this->binddn) {
            $this->logger->warning('no binddn set for ldap connection, you should avoid anonymous bind', [
                'category' => static::class,
            ]);
        }

        if (false === $this->tls && 'ldaps' !== substr($this->uri, 0, 5)) {
            $this->logger->warning('neither tls nor ldaps enabled for ldap connection, it is strongly reccommended to encrypt ldap connections', [
                'category' => static::class,
            ]);
        }

        $this->ldap->connect($this->uri);

        $this->ldap->setOption(LDAP_OPT_REFERRALS, 0);

        foreach ($this->options as $opt => $value) {
            $this->ldap->setOption(constant($opt), $value);
        }

        if (true === $this->tls) {
            $this->ldap->startTls();
        }

        $this->logger->info('bind to ldap server ['.$this->uri.'] with binddn ['.$this->binddn.']', [
            'category' => static::class,
        ]);

        $this->ldap->bind($this->binddn, $this->bindpw);

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function setLdapOptions(?array $config = null): EndpointInterface
    {
        if ($config === null) {
            return $this;
        }

        foreach ($config as $option => $value) {
            switch ($option) {
                case 'options':
                    $this->options = $value;

                    break;
                case 'uri':
                case 'binddn':
                case 'bindpw':
                case 'basedn':
                    $this->{$option} = (string) $value;

                    break;
                case 'tls':
                    $this->tls = (bool) $value;

                    break;
                default:
                    throw new \InvalidArgumentException('unknown ldap option '.$option.' given');
            }
        }

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function shutdown(bool $simulate = false): EndpointInterface
    {
        $this->ldap->close();

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function change(AttributeMapInterface $map, array $diff, array $object, EndpointObjectInterface $endpoint_object, bool $simulate = false): ?string
    {
        $object = array_change_key_case($object);
        $endpoint_object = $endpoint_object->getData();
        $dn = $this->getDn($object, $endpoint_object);

        $this->logChange($dn, $diff);

        if (strtolower($dn) !== strtolower($endpoint_object['entrydn'])) {
            $this->moveLdapObject($dn, $endpoint_object['entrydn'], $simulate);
            $rdn_attr = explode('=', $dn);
            $rdn_attr = strtolower(array_shift($rdn_attr));

            // $diff is a list of ldap_modify_batch() entries (see getDiff()),
            // the rdn attribute has already been set by the rename.
            $diff = array_values(array_filter($diff, function ($mod, $key) use ($rdn_attr) {
                if (is_string($key) && strtolower($key) === $rdn_attr) {
                    return false;
                }

                return !isset($mod['attrib']) || strtolower($mod['attrib']) !== $rdn_attr;
            }, ARRAY_FILTER_USE_BOTH));
        }

        if ($simulate === false) {
            $this->ldap->modifyBatch($dn, $diff);

            return $dn;
        }

        return null;
    }

    /**
     * {@inheritdoc}
     */
    public function delete(AttributeMapInterface $map, array $object, EndpointObjectInterface $endpoint_object, bool $simulate = false): bool
    {
        $endpoint_object = $endpoint_object->getData();
        $dn = $this->getDn($object, $endpoint_object);
        $this->logDelete($dn);

        if ($simulate === false) {
            $this->ldap->delete($dn);
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function create(AttributeMapInterface $map, array $object, bool $simulate = false): ?string
    {
        $dn = $this->getDn($object);

        if (isset($object['entrydn'])) {
            unset($object['entrydn']);
        }

        $this->logCreate($object);

        if ($simulate === false) {
            $this->ldap->add($dn, $object);

            return $dn;
        }

        return null;
    }

    /**
     * {@inheritdoc}
     */
    public function transformQuery(?array $query = null)
    {
        if ($this->filter_all !== null && empty($query)) {
            return QueryTransformer::transform($this->getFilterAll());
        }
        if (!empty($query)) {
            if ($this->filter_all === null) {
                return QueryTransformer::transform($query);
            }

            return QueryTransformer::transform([
                '$and' => [
                    $this->getFilterAll(),
                    $query,
                ],
            ]);
        }

        return '(objectClass=*)';
    }

    /**
     * {@inheritdoc}
     */
    public function count(?array $query = null): int
    {
        $filter = $this->transformQuery($query);

        return count($this->ldap->search($this->basedn, $filter, ['1.1']));
    }

    /**
     * {@inheritdoc}
     */
    public function getAll(?array $query = null): \Generator
    {
        $filter = $this->transformQuery($query);
        $this->logGetAll($filter);

        $i = 0;

        $result = $this->ldap->search($this->basedn, $filter, $this->source_attributes);

        foreach ($result as $object) {
            yield $this->build($this->prepareRawObject($object));
        }

        return $i;
    }

    /**
     * {@inheritdoc}
     */
    public function getDiff(AttributeMapInterface $map, array $diff): array
    {
        $result = [];
        foreach ($diff as $attribute => $update) {
            if ($attribute === 'entrydn') {
                continue;
            }

            switch ($update['action']) {
                case AttributeMapInterface::ACTION_REPLACE:
                    $result[] = [
                        'attrib' => $attribute,
                        'modtype' => LDAP_MODIFY_BATCH_REPLACE,
                        'values' => (array) $update['value'],
                    ];

                    break;
                case AttributeMapInterface::ACTION_REMOVE:
                    $result[] = [
                        'attrib' => $attribute,
                        'modtype' => LDAP_MODIFY_BATCH_REMOVE_ALL,
                    ];

                    break;
                case AttributeMapInterface::ACTION_ADD:
                    $result[] = [
                        'attrib' => $attribute,
                        'modtype' => LDAP_MODIFY_BATCH_ADD,
                        'values' => (array) $update['value'],
                    ];

                    break;
                default:
                    throw new \InvalidArgumentException('unknown diff action '.$update['action'].' given');
            }
        }

        return $result;
    }

    /**
     * {@inheritdoc}
     */
    public function getOne(array $object, ?array $attributes = []): EndpointObjectInterface
    {
        $filter = $this->transformQuery($this->getFilterOne($object));
        $this->logGetOne($filter);

        $result = $this->ldap->search($this->basedn, $filter, $attributes);
        $count = count($result);

        if ($count > 1) {
            throw new Exception\ObjectMultipleFound('found more than one object with filter '.$filter);
        }
        if ($count === 0) {
            throw new Exception\ObjectNotFound('no object found with filter '.$filter);
        }

        return $this->build($this->prepareRawObject($result[0]), $filter);
    }

    /**
     * Normalize dn.
     */
    protected function normalizeDn(string $dn): string
    {
        $parts = explode(',', $dn);
        $normalized = [];

        foreach ($parts as $part) {
            $subs = explode('=', $part);
            $normalized[] = strtolower($subs[0]).'='.$subs[1];
        }

        return join(',', $normalized);
    }

    /**
     * Prepare object.
     */
    protected function prepareRawObject(array $result): array
    {
        $object = [];
        foreach ($result as $key => $attr) {
            if ($key === 'count') {
                continue;
            }

            if ($key === 'dn') {
                $object['entrydn'] = $this->normalizeDn($attr);
            } elseif (!is_int($key)) {
                if ($attr['count'] === 1) {
                    if (json_encode($attr[0]) === false) {
                        $object[$key] = base64_encode($attr[0]);
                    } else {
                        $object[$key] = $attr[0];
                    }
                } else {
                    $val = $attr;
                    unset($val['count']);

                    foreach ($val as $v) {
                        if (json_encode($v) === false) {
                            $object[$key][] = base64_encode($v);
                        } else {
                            $object[$key][] = $v;
                        }
                    }
                }
            }
        }

        return $object;
    }

    /**
     * Move ldap object.
     */
    protected function moveLdapObject(string $new_dn, string $current_dn, bool $simulate = false): bool
    {
        $this->logger->info('found object ['.$current_dn.'] but is not at the expected place ['.$new_dn.'], move object', [
            'category' => static::class,
        ]);

        $result = explode(',', $new_dn);
        $rdn = array_shift($result);
        $parent_dn = implode(',', $result);

        if ($simulate === false) {
            $this->ldap->rename($current_dn, $rdn, $parent_dn, true);
        }

        return true;
    }

    /**
     * Get dn.
     */
    protected function getDn(array $object, array $endpoint_object = []): string
    {
        if (isset($object['entrydn'])) {
            return $this->normalizeDn($object['entrydn']);
        }
        if (isset($endpoint_object['entrydn'])) {
            return $endpoint_object['entrydn'];
        }

        throw new LdapEndpointException\NoEntryDn('no attribute entrydn found in data object');
    }
}
