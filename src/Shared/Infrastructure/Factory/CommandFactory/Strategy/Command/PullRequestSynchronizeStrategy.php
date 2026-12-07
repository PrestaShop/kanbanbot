<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Factory\CommandFactory\Strategy\Command;

use App\PullRequest\Application\Command\AddLabelByApprovalCountCommand;
use App\PullRequest\Application\Command\CheckTranslationsCommand;
use App\PullRequest\Application\Command\RemoveLabelCommand;
use App\PullRequest\Domain\Aggregate\PullRequest\PullRequest;
use App\PullRequestDashboard\Application\Command\MovePullRequestCardToColumnByApprovalCountCommand;
use App\Shared\Infrastructure\Factory\CommandFactory\CommandStrategyInterface;

class PullRequestSynchronizeStrategy implements CommandStrategyInterface
{
    public function __construct(
        private readonly string $pullRequestDashboardNumber,
    ) {
    }

    /**
     * @param array{
     *     action: string,
     *     pull_request: array{
     *          state: string
     *     }
     * } $payload
     */
    public function supports(string $eventType, array $payload): bool
    {
        return 'pull_request' === $eventType and 'synchronize' === $payload['action'] and 'open' === $payload['pull_request']['state'];
    }

    /**
     * @param array{
     *     pull_request: array{
     *         base: array{
     *             repo: array{
     *                 name: string,
     *                 owner: array{
     *                     login: string
     *                 }
     *             }
     *         },
     *         number: int,
     *         draft?: bool,
     *         labels?: array<array{name: string}>,
     *     },
     * } $payload
     *
     * @return array<CheckTranslationsCommand|RemoveLabelCommand|AddLabelByApprovalCountCommand|MovePullRequestCardToColumnByApprovalCountCommand>
     */
    public function createCommandsFromPayload(array $payload): array
    {
        $repoOwner = $payload['pull_request']['base']['repo']['owner']['login'];
        $repoName = $payload['pull_request']['base']['repo']['name'];
        $prNumber = (string) $payload['pull_request']['number'];
        $labels = array_column($payload['pull_request']['labels'] ?? [], 'name');

        return array_values(array_filter([
            new CheckTranslationsCommand(
                $repoOwner,
                $repoName,
                $prNumber
            ),
            // The author pushed a fix, and a former QA validation no longer covers the new code.
            // A rebase-only push doesn't change the code, so keep the labels in that case.
            in_array(PullRequest::WAITING_FOR_REBASE, $labels, true)
                ? null
                : new RemoveLabelCommand($repoOwner, $repoName, $prNumber, [PullRequest::WAITING_FOR_AUTHOR, ...PullRequest::QA_VALIDATED_LABELS]),
            // The push may have dismissed stale approvals
            new AddLabelByApprovalCountCommand($repoOwner, $repoName, $prNumber),
            // Moving the card would add a draft PR to the dashboard
            ($payload['pull_request']['draft'] ?? false)
                ? null
                : new MovePullRequestCardToColumnByApprovalCountCommand($this->pullRequestDashboardNumber, $repoOwner, $repoName, $prNumber, approvalsDropped: true, authorPushed: true),
        ]));
    }
}
