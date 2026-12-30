<?php

declare(strict_types=1);

/**
 * tubee
 *
 * @copyright   Copryright (c) 2017-2026 gyselroth GmbH (https://gyselroth.com)
 * @license     GPL-3.0 https://opensource.org/licenses/GPL-3.0
 */

namespace Tubee\Testsuite\Unit\Endpoint;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use MongoDB\BSON\Binary;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Tubee\Collection\CollectionInterface;
use Tubee\Endpoint\EndpointInterface;
use Tubee\Endpoint\Polyright;
use Tubee\Workflow\Factory as WorkflowFactory;

class PolyrightTest extends TestCase
{
    public function testIdenticalPhotoIsNotUploaded()
    {
        $photo = $this->createPhoto();
        $this->assertSame([['name' => 'foo'], []], $this->checkPhoto($photo, $photo));
    }

    public function testRecompressedAndScaledPhotoIsNotUploaded()
    {
        $image = new \Imagick();
        $image->readImageBlob($this->createPhoto());
        $image->resizeImage(200, 0, \Imagick::FILTER_LANCZOS, 1);
        $image->setImageCompressionQuality(50);

        $this->assertSame([['name' => 'foo'], []], $this->checkPhoto($image->getImageBlob(), $this->createPhoto()));
    }

    public function testSimilarPhotoIsUploaded()
    {
        $photo = $this->createPhoto(12);
        list($object, $photoAttr) = $this->checkPhoto($this->createPhoto(), $photo);

        $this->assertSame(['name' => 'foo'], $object);
        $this->assertInstanceOf(Binary::class, $photoAttr);
        $this->assertSame($photo, $photoAttr->getData());
    }

    public function testSimilarBase64PhotoIsUploaded()
    {
        $photo = $this->createPhoto(12);
        list(, $photoAttr) = $this->checkPhoto($this->createPhoto(), base64_encode($photo));

        $this->assertInstanceOf(Binary::class, $photoAttr);
        $this->assertSame($photo, $photoAttr->getData());
    }

    public function testPhotoWithLocalChangeIsUploaded()
    {
        list(, $photoAttr) = $this->checkPhoto($this->createPhoto(), $this->createPhoto(0, true));
        $this->assertInstanceOf(Binary::class, $photoAttr);
    }

    public function testPhotoIsUploadedIfEndpointHasNone()
    {
        $photo = $this->createPhoto();
        list($object, $photoAttr) = $this->checkPhoto('', $photo, 404);

        $this->assertSame(['name' => 'foo'], $object);
        $this->assertInstanceOf(Binary::class, $photoAttr);
        $this->assertSame($photo, $photoAttr->getData());
    }

    public function testOtherRequestErrorsAreThrown()
    {
        $this->expectException(RequestException::class);
        $this->expectExceptionCode(500);
        $this->checkPhoto('', $this->createPhoto(), 500);
    }

    protected function checkPhoto(string $endpointPhoto, string $sourcePhoto, int $status = 200): array
    {
        $client = new Client([
            'base_uri' => 'https://polyright.test/persons',
            'handler' => HandlerStack::create(new MockHandler([new Response($status, [], $endpointPhoto)])),
        ]);

        $polyright = new Polyright('foo', EndpointInterface::TYPE_DESTINATION, $client, $this->createMock(CollectionInterface::class), $this->createMock(WorkflowFactory::class), $this->createMock(LoggerInterface::class));
        $value = str_starts_with($sourcePhoto, '/9j/') ? $sourcePhoto : new Binary($sourcePhoto, Binary::TYPE_GENERIC);

        $method = new \ReflectionMethod($polyright, 'checkPhotoAttr');
        $method->setAccessible(true);

        return $method->invoke($polyright, ['name' => 'foo', 'photo' => $value], true, '1');
    }

    /**
     * Draw a simple portrait.
     */
    protected function createPhoto(int $offset = 0, bool $openMouth = false): string
    {
        $draw = new \ImagickDraw();
        $draw->setFillColor('#203050');
        $draw->ellipse(265 + $offset, 760, 230, 200, 0, 360);
        $draw->setFillColor('#402a1a');
        $draw->ellipse(265 + $offset, 270, 150, 190, 0, 360);
        $draw->setFillColor('#d8a888');
        $draw->ellipse(265 + $offset, 330, 120, 170, 0, 360);
        $draw->setFillColor('#702020');
        $draw->ellipse(265 + $offset, 430, 45, $openMouth ? 30 : 5, 0, 360);

        $image = new \Imagick();
        $image->newImage(531, 708, '#d0d0d8');
        $image->setImageFormat('jpeg');
        $image->setImageCompressionQuality(90);
        $image->drawImage($draw);

        return $image->getImageBlob();
    }
}
