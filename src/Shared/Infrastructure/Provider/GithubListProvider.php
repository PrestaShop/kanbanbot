<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Provider;

use Symfony\Contracts\HttpClient\HttpClientInterface;

class GithubListProvider
{
    private const PER_PAGE = 100;

    public function __construct(
        private readonly HttpClientInterface $githubClient,
    ) {
    }

    /**
     * GitHub returns 30 items by default and 100 at most, so every page has to be read.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findAll(string $path): array
    {
        $items = [];
        $page = 1;
        do {
            $pageItems = $this->githubClient->request('GET', $path, [
                'query' => ['per_page' => self::PER_PAGE, 'page' => $page++],
            ])->toArray();
            $items = [...$items, ...$pageItems];
        } while (self::PER_PAGE === count($pageItems));

        return $items;
    }
}
