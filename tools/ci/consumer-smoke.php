<?php

declare(strict_types=1);

use App\Data\Api\PhotoDto as JavMetaPhotoDto;
use JOOservices\CrawlerX\Dto\Entity\PhotoDto as CrawlerXPhotoDto;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$consumers = dirname(__DIR__, 2) . '/build/consumers';
require $consumers . '/crawlerx/src/Dto/Entity/PhotoDto.php';
require $consumers . '/javmeta/app/Data/Api/PhotoDto.php';

function check(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

$crawlerPhoto = CrawlerXPhotoDto::fromParsed([
    'id' => 'crawler-photo',
    'image_url' => 'https://example.test/image.jpg',
    'thumbnail_url' => 'https://example.test/thumb.jpg',
]);
check($crawlerPhoto->imageUrl === 'https://example.test/image.jpg', 'CrawlerX hydration failed');
check(
    $crawlerPhoto->toArray()['image_url'] === 'https://example.test/image.jpg',
    'CrawlerX serialization failed',
);
check(
    $crawlerPhoto->with(imageUrl: 'https://example.test/updated.jpg')->imageUrl
        === 'https://example.test/updated.jpg',
    'CrawlerX with() failed',
);

$javmetaPhoto = JavMetaPhotoDto::from([
    'url' => 'https://example.test/photo.jpg',
    'thumbnailUrl' => 'https://example.test/thumb.jpg',
    'crawledAt' => '2026-11-28T00:00:00Z',
    'source' => 'crawlerx',
]);
check($javmetaPhoto->thumbnailUrl === 'https://example.test/thumb.jpg', 'JavMeta hydration failed');
check(
    $javmetaPhoto->toArray()['thumbnail_url'] === 'https://example.test/thumb.jpg',
    'JavMeta serialization failed',
);

echo "CrawlerX and JavMeta DTO consumer smoke passed.\n";
