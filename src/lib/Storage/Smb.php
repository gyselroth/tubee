<?php

declare(strict_types=1);

/**
 * tubee
 *
 * @copyright   Copryright (c) 2017-2026 gyselroth GmbH (https://gyselroth.com)
 * @license     GPL-3.0 https://opensource.org/licenses/GPL-3.0
 */

namespace Tubee\Storage;

use Icewind\SMB\Exception\NotFoundException;
use Icewind\SMB\IServer;
use Icewind\SMB\IShare;
use Psr\Log\LoggerInterface;

class Smb implements StorageInterface
{
    /**
     * Logger.
     *
     * @var LoggerInterface
     */
    protected $logger;

    /**
     * SMB server.
     *
     * @var IServer
     */
    protected $server;

    /**
     * Share.
     *
     * @var IShare
     */
    protected $share;

    /**
     * Root.
     *
     * @var string
     */
    protected $root;

    /**
     * Init storage.
     */
    public function __construct(IServer $server, LoggerInterface $logger, string $share, string $root = '/')
    {
        $this->server = $server;
        $this->logger = $logger;
        $this->share = $server->getShare($share);
        $this->root = $root;
    }

    /**
     * {@inheritdoc}
     */
    public function openReadStreams(string $pattern): \Generator
    {
        $streams = [];
        $files = $this->getFiles($pattern);
        if (count($files) === 0) {
            throw new Exception\NoFilesFound('no files found for '.$pattern);
        }

        foreach ($files as $file) {
            $this->logger->debug('open read stream from file ['.$file.']', [
                'category' => static::class,
            ]);

            $stream = $this->share->read($file);
            if ($stream === false) {
                throw new Exception\OpenStreamFailed('failed open read stream for '.$file);
            }

            yield $file => $stream;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function openReadStream(string $file)
    {
        $path = preg_replace('#/+#', '/', $this->root.DIRECTORY_SEPARATOR.$file);

        $this->logger->debug('open read stream from file ['.$path.']', [
            'category' => static::class,
        ]);

        if (!$this->fileExists($path)) {
            throw new Exception\NoFilesFound('file '.$path.' not found');
        }

        try {
            $stream = $this->share->read($path);
        } catch (NotFoundException $e) {
            throw new Exception\NoFilesFound('file '.$path.' not found');
        }

        if ($stream === false) {
            throw new Exception\OpenStreamFailed('failed open read stream for '.$path);
        }

        return $stream;
    }

    /**
     * {@inheritdoc}
     */
    public function openWriteStream(string $file)
    {
        $path = preg_replace('#/+#', '/', $this->root.DIRECTORY_SEPARATOR.$file);

        $this->logger->debug('open write stream from file ['.$path.']', [
            'category' => static::class,
        ]);

        $stream = $this->share->write($path);

        if ($stream === false) {
            throw new Exception\OpenStreamFailed('failed open write stream for '.$path);
        }

        return $stream;
    }

    /**
     * {@inheritdoc}
     */
    public function SyncWriteStream($stream, string $file): bool
    {
        return fclose($stream);
    }

    /**
     * Check if a file exists, without triggering a PHP warning.
     *
     * Name comparison is case-insensitive like SMB itself, otherwise an
     * existing "FILE.xml" would be treated as missing and then overwritten.
     */
    protected function fileExists(string $path): bool
    {
        $dir = dirname($path);
        $name = basename($path);

        if ($dir === '.' || $dir === '') {
            $dir = '/';
        }

        foreach ($this->share->dir($dir) as $node) {
            if (strcasecmp($node->getName(), $name) === 0) {
                return !$node->isDirectory();
            }
        }

        return false;
    }

    /**
     * Search smb share for files matching pattern.
     */
    protected function getFiles(string $pattern): array
    {
        $result = [];
        $base = dirname($pattern);

        if ($base === '.') {
            $base = '';
        }

        $path = $this->root.DIRECTORY_SEPARATOR.$base;
        $content = $this->share->dir($path);
        $pattern = basename($pattern);

        foreach ($content as $node) {
            if ($node->getName() === $pattern || preg_match('#'.$pattern.'#', $node->getName())) {
                $result[] = ltrim(preg_replace('#/+#', '/', $path.DIRECTORY_SEPARATOR.$node->getName()), '/');
            }
        }

        return $result;
    }
}
