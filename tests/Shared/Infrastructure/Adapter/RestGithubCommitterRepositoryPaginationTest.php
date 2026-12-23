<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Adapter;

use App\Shared\Infrastructure\Adapter\RestGithubCommitterRepository;
use App\Shared\Infrastructure\Provider\GithubListProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class RestGithubCommitterRepositoryPaginationTest extends TestCase
{
    public function testFindAllReturnsACommitterListedAfterTheDefaultPageSize(): void
    {
        $members = array_map(static fn (int $id): array => ['login' => 'committer-'.$id], range(1, 34));
        $client = new MockHttpClient(static function (string $method, string $url) use ($members): MockResponse {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $perPage = (int) ($query['per_page'] ?? 30);

            return new MockResponse((string) json_encode(array_slice($members, ((int) ($query['page'] ?? 1) - 1) * $perPage, $perPage)));
        }, 'https://api.github.com');

        $repository = new RestGithubCommitterRepository($client, new ArrayAdapter(), new GithubListProvider($client));

        $this->assertSame(array_column($members, 'login'), $repository->findAll('PrestaShop'));
    }
}
