<?php

declare(strict_types=1);

/**
 * tubee
 *
 * @copyright   Copryright (c) 2017-2026 gyselroth GmbH (https://gyselroth.com)
 * @license     GPL-3.0 https://opensource.org/licenses/GPL-3.0
 */

namespace Tubee\V8;

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use Psr\Log\LoggerInterface;

/**
 * V8 context which executes the workflow scripts, exposed as "core" within the scripts.
 * Do not use it directly, it is created and replaced by the Engine.
 */
class Runtime extends \V8Js
{
    /**
     * Objects with more relations get them passed as JSON, see setObject().
     */
    public const MAX_NATIVE_RELATIONS = 500;

    /**
     * Longer strings within these relations are only passed to V8 if a script reads them.
     */
    public const MAX_STRING_LENGTH = 1024;

    /**
     * Replaces core.object.relations. Values which can not be expressed as JSON are read using a getter.
     * The getters are shared by all objects, V8 would need much more memory otherwise.
     */
    protected const LOAD_RELATIONS = <<<'JS'
        core.object.relations = (function(text, token) {
            const has = Object.prototype.hasOwnProperty, values = Symbol('values'), properties = new Map();

            const property = function(key) {
                if (!properties.has(key)) {
                    properties.set(key, {
                        configurable: true,
                        enumerable: true,
                        get: function() {
                            return core.relationValue(this[values][key]);
                        },
                        set: function(value) {
                            Object.defineProperty(this, key, {configurable: true, enumerable: true, writable: true, value: value});
                        }
                    });
                }

                return properties.get(key);
            };

            const load = function(node) {
                for (const key of Object.keys(node)) {
                    const value = node[key];

                    if (value === null || typeof value !== 'object') {
                        continue;
                    }

                    if (has.call(value, token)) {
                        if (!has.call(node, values)) {
                            Object.defineProperty(node, values, {value: {}});
                        }

                        node[values][key] = value[token];
                        Object.defineProperty(node, key, property(key));
                    } else {
                        load(value);
                    }
                }

                return node;
            };

            return load(JSON.parse(text));
        })(core.relationData(), core.relationToken());
        null;
        JS;

    protected $__result;

    /**
     * Relations as JSON.
     *
     * @var string
     */
    protected $relation_data = '';

    /**
     * Marks values within the JSON which are stored in relation_values.
     *
     * @var string
     */
    protected $relation_token = '';

    /**
     * Values of relations which are read on demand.
     *
     * @var array
     */
    protected $relation_values = [];

    /**
     * LoggerInterface.
     *
     * @var LoggerInterface
     */
    protected $logger;

    /**
     * Create v8 engine with some default functionality.
     */
    public function __construct(LoggerInterface $logger)
    {
        parent::__construct('core');
        $this->logger = $logger;
        $this->registerFunctions();
        $this->setMemoryLimit(268435456);
    }

    /**
     * Set the object which is available as core.object.
     *
     * V8Js converts the whole object at once and wraps each PHP object (dates, ids, ...). This takes that much
     * memory for thousands of relations that the process crashes. The relations are passed as JSON in this case.
     */
    public function setObject($object): void
    {
        $this->relation_values = [];

        if (!is_array($object) || !is_array($object['relations'] ?? null) || count($object['relations']) <= self::MAX_NATIVE_RELATIONS) {
            $this->object = $object;

            return;
        }

        $this->relation_token = 'value-'.bin2hex(random_bytes(8));
        $this->relation_data = json_encode($this->prepareRelationValue($object['relations']), JSON_THROW_ON_ERROR);
        $object['relations'] = [];
        $this->object = $object;

        try {
            $this->executeString(self::LOAD_RELATIONS, 'relations');
        } finally {
            $this->relation_data = '';
        }
    }

    /**
     * Internal: relations as JSON.
     */
    public function relationData(): string
    {
        return $this->relation_data;
    }

    /**
     * Internal: token which marks values to be read using relationValue().
     */
    public function relationToken(): string
    {
        return $this->relation_token;
    }

    /**
     * Internal: read a value of a relation.
     */
    public function relationValue(int $index)
    {
        return $this->relation_values[$index] ?? null;
    }

    public function result($result)
    {
        $this->__result = $result;
    }

    public function getLastResult()
    {
        $result = $this->__result;
        $this->__result = null;

        return $result;
    }

    /**
     * Convert to UTF16.
     */
    public function utf16(string $string): string
    {
        $len = strlen($string);
        $new = '';

        for ($i = 0; $i < $len; ++$i) {
            $new .= "{$string[$i]}\000";
        }

        return $new;
    }

    /**
     * Create UUIDv4.
     */
    public function uuidv4(): string
    {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            // 32 bits for "time_low"
            mt_rand(0, 0xFFFF),
            mt_rand(0, 0xFFFF),

            // 16 bits for "time_mid"
            mt_rand(0, 0xFFFF),

            // 16 bits for "time_hi_and_version",
            // four most significant bits holds version number 4
            mt_rand(0, 0x0FFF) | 0x4000,

            // 16 bits, 8 bits for "clk_seq_hi_res",
            // 8 bits for "clk_seq_low",
            // two most significant bits holds zero and one for variant DCE1.1
            mt_rand(0, 0x3FFF) | 0x8000,

            // 48 bits for "node"
            mt_rand(0, 0xFFFF),
            mt_rand(0, 0xFFFF),
            mt_rand(0, 0xFFFF)
        );
    }

    /**
     * Create MongoDB\BSON\UTCDateTime.
     */
    public function isoDate($miliseconds = null): UTCDateTime
    {
        return new UTCDateTime($miliseconds);
    }

    /**
     * Create MongoDB\BSON\ObjectId.
     */
    public function objectId(?string $id = null): ObjectId
    {
        return new ObjectId($id);
    }

    public function hmacHash(string $data, string $secret, string $algo = 'sha256'): string
    {
        return hash_hmac($algo, $data, $secret);
    }

    public function reduceImageFileSizeByBlob(string $blob, int $quality = 50): string
    {
        $image = new \Imagick();
        $image->readImageBlob(base64_decode($blob));
        $image->stripImage();

        switch (strtolower($image->getImageFormat())) {
            case 'jpeg':
            case 'jpg':
                $image->setImageCompression(\Imagick::COMPRESSION_JPEG);
                $image->setImageCompressionQuality($quality);

                break;
            case 'webp':
                $image->setImageCompressionQuality($quality);

                break;
            case 'png':
                $image->setOption('png:compression-level', '9');

                break;
        }

        $result = $image->getImageBlob();
        $image->clear();

        return base64_encode($result);
    }

    /**
     * Register functions.
     */
    protected function registerFunctions(): void
    {
        // Must be static: a closure bound to $this is a reference cycle, the V8 heap would not be
        // released immediately when the runtime gets replaced.
        $this->crypt = [
            'hash' => static function ($algo, $data, $raw_output = false) {
                return hash($algo, $data, $raw_output);
            },
        ];
    }

    /**
     * Replace all values which can not be converted to JSON without loss.
     */
    protected function prepareRelationValue($value)
    {
        if (is_array($value)) {
            foreach ($value as $key => $child) {
                if (is_array($child) || is_object($child) || is_string($child) || is_float($child)) {
                    $value[$key] = $this->prepareRelationValue($child);
                }
            }

            return $value;
        }

        if (
            is_object($value)
            || (is_string($value) && (strlen($value) > self::MAX_STRING_LENGTH || !mb_check_encoding($value, 'UTF-8')))
            || (is_float($value) && !is_finite($value))
        ) {
            $this->relation_values[] = $value;

            return [$this->relation_token => count($this->relation_values) - 1];
        }

        return $value;
    }
}
