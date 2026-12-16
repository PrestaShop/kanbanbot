<?php

declare(strict_types=1);

namespace App\PullRequest\Domain\Aggregate\PullRequest;

class PullRequest
{
    public const WAITING_FOR_QA_LABELS = ['Waiting for QA', 'Waiting for QA by Community'];
    // hummingbird names its community label "QA by Community ✓"
    public const QA_VALIDATED_LABELS = ['QA ✔️', 'QA ✔️ by Community', 'QA by Community ✓'];
    public const NO_NEED_FOR_QA = 'No need for QA';
    public const WAITING_FOR_AUTHOR = 'Waiting for author';
    public const WAITING_FOR_REBASE = 'Waiting for rebase';

    /**
     * @param string[]   $labels
     * @param Approval[] $approvals
     */
    private function __construct(
        private PullRequestId $id,
        private array $labels,
        private array $approvals,
        private string $targetBranch,
        private string $bodyDescription = '',
        private ?int $milestoneNumber = null,
    ) {
    }

    /**
     * @param string[]   $labels
     * @param Approval[] $approvals
     */
    public static function create(PullRequestId $id, array $labels, array $approvals, string $targetBranch, string $bodyDescription = '', ?int $milestoneNumber = null): self
    {
        return new self($id, $labels, $approvals, $targetBranch, $bodyDescription, $milestoneNumber);
    }

    public function getId(): PullRequestId
    {
        return $this->id;
    }

    /**
     * @return string[]
     */
    public function getLabels(): array
    {
        return $this->labels;
    }

    public function requestChanges(): void
    {
        $this->removeLabel(...self::WAITING_FOR_QA_LABELS);
        if (!in_array(PullRequest::WAITING_FOR_AUTHOR, $this->labels, true)) {
            $this->labels[] = PullRequest::WAITING_FOR_AUTHOR;
        }
    }

    public function removeLabel(string ...$labels): void
    {
        $this->labels = array_values(array_diff($this->labels, $labels));
    }

    public function waitingForWording(): void
    {
        if (!in_array('Waiting for wording', $this->labels, true)) {
            $this->labels[] = 'Waiting for wording';
        }
    }

    /**
     * Adds "Waiting for QA" once the PR has enough committer approvals (unless it already waits for a QA, is validated,
     * or needs no QA),
     * removes the "Waiting for QA" labels when it falls below.
     *
     * @param string[] $committers
     */
    public function addLabelByApprovalCount(array $committers): void
    {
        if ('PrestaShop' !== $this->id->repositoryOwner) {
            return;
        }
        $validApprovals = array_filter(
            $this->approvals,
            static fn (Approval $approval) => in_array($approval->author, $committers, true)
        );
        $requiredApprovals = 'PrestaShop' === $this->id->repositoryName ? 2 : 1;

        if (count($validApprovals) < $requiredApprovals) {
            $this->removeLabel(...self::WAITING_FOR_QA_LABELS);
        } elseif (
            !$this->isQAValidated()
            && !in_array(self::NO_NEED_FOR_QA, $this->labels, true)
            && [] === array_intersect(self::WAITING_FOR_QA_LABELS, $this->labels)
        ) {
            $this->labels[] = 'Waiting for QA';
        }
    }

    public function getTargetBranch(): string
    {
        return $this->targetBranch;
    }

    public function getBodyDescription(): string
    {
        return $this->bodyDescription;
    }

    public function getMilestoneNumber(): ?int
    {
        return $this->milestoneNumber;
    }

    public function addLabelsByDescription(PullRequestDescription $description): void
    {
        // Remove some labels in labels list
        $this->labels = array_diff($this->labels, [
            'develop',
            '9.2.x',
            '8.1.x',
            '8.2.x',
            '9.0.x',
            '9.1.x',
            'Bug fix',
            'Improvement',
            'Feature',
            'Refactoring',
            'BC break',
        ]);

        // Add label for branch
        if ($description->getBranch()) {
            $this->labels[] = $description->getBranch();
        }

        // Add label for PR type
        if ($description->getType()) {
            $mapLabelTypes = [
                'bug fix' => 'Bug fix',
                'improvement' => 'Improvement',
                'new feature' => 'Feature',
                'refacto' => 'Refactoring',
            ];
            $this->labels[] = $mapLabelTypes[$description->getType()];
        }

        // Add label if BC break declared
        if ($description->isBCBreak()) {
            $this->labels[] = 'BC break';
        }
    }

    public function isQAValidated(): bool
    {
        return [] !== array_intersect(self::QA_VALIDATED_LABELS, $this->labels);
    }
}
