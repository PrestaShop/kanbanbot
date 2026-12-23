<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Provider;

use App\Shared\Infrastructure\Provider\GithubListProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class GithubListProviderTest extends TestCase
{
    #[DataProvider('itemCounts')]
    public function testFindAllReadsEveryPage(int $itemCount, int $expectedRequests): void
    {
        $items = array_map(static fn (int $id): array => ['id' => $id], range(1, $itemCount));
        $client = new MockHttpClient(static function (string $method, string $url) use ($items): MockResponse {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $perPage = (int) $query['per_page'];

            return new MockResponse((string) json_encode(array_slice($items, ((int) $query['page'] - 1) * $perPage, $perPage)));
        }, 'https://api.github.com');

        $this->assertSame($items, (new GithubListProvider($client))->findAll('/list'));
        $this->assertSame($expectedRequests, $client->getRequestsCount());
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function itemCounts(): iterable
    {
        yield 'one page' => [34, 1];
        yield 'a full last page' => [100, 2];
        yield 'several pages' => [250, 3];
    }
}
