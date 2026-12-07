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

class Engine extends \V8Js
{
    protected $__result;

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
        $this->setMemoryLimit(50000000);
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
        $this->crypt = [
            'hash' => function ($algo, $data, $raw_output = false) {
                return hash($algo, $data, $raw_output);
            },
        ];
    }
}
