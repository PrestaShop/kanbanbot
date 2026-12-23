<?php

declare(strict_types=1);

namespace App\Tests\PullRequest\Infrastructure\Adapter;

use App\PullRequest\Domain\Aggregate\PullRequest\Approval;
use App\PullRequest\Domain\Aggregate\PullRequest\PullRequestId;
use App\PullRequest\Infrastructure\Adapter\RestPullRequestRepository;
use App\Shared\Infrastructure\Provider\GithubListProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

class RestPullRequestRepositoryPaginationTest extends TestCase
{
    public function testGetApprovalsReadsTheReviewsAfterTheDefaultPageSize(): void
    {
        $reviews = [
            ['state' => 'APPROVED', 'user' => ['login' => 'dismissed-later']],
            ...array_fill(0, 50, ['state' => 'COMMENTED', 'user' => ['login' => 'author']]),
            ['state' => 'DISMISSED', 'user' => ['login' => 'dismissed-later']],
            ['state' => 'APPROVED', 'user' => ['login' => 'late-approver']],
        ];

        $approvals = $this->createRepository($this->createPaginatedClient($reviews))
            ->getApprovals(new PullRequestId('PrestaShop', 'PrestaShop', '1'));

        $this->assertEquals(['late-approver' => new Approval('late-approver')], $approvals);
    }

    public function testAnExistingCommentIsFoundAfterTheDefaultPageSize(): void
    {
        $client = $this->createPaginatedClient([
            ...array_fill(0, 40, ['id' => 1, 'body' => 'A comment']),
            ['id' => 2, 'body' => '<!-- PR_WELCOME --> Hello'],
        ]);

        $this->createRepository($client)->addWelcomeComment(new PullRequestId('PrestaShop', 'PrestaShop', '1'), 'contributor');

        $this->assertSame(1, $client->getRequestsCount(), 'The welcome comment must not be posted twice.');
    }

    private function createRepository(MockHttpClient $client): RestPullRequestRepository
    {
        $twig = new Environment(new ArrayLoader(['pr_comments/welcome.html.twig' => 'welcome']));

        return new RestPullRequestRepository($client, $twig, new GithubListProvider($client));
    }

    /**
     * @param array<int, array<string, mixed>> $items
     */
    private function createPaginatedClient(array $items): MockHttpClient
    {
        return new MockHttpClient(static function (string $method, string $url) use ($items): MockResponse {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $perPage = (int) ($query['per_page'] ?? 30);

            return new MockResponse((string) json_encode(array_slice($items, ((int) ($query['page'] ?? 1) - 1) * $perPage, $perPage)));
        }, 'https://api.github.com');
    }
}
