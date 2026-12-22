<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Bridge\DevTools;

use Composer\InstalledVersions;
use Jul6Art\DoctrineMcp\Mapping\EntityEnricherInterface;
use Jul6Art\DoctrineMcp\Mapping\EntityModel;
use Jul6Art\DoctrineMcp\Mapping\Mark;
use Symfony\Component\Process\Process;

final readonly class WorkflowEnricher implements EntityEnricherInterface
{
    private const int LIMIT = 20;

    /**
     * @param non-empty-list<string>|null $command how to run devtools, for the tests
     */
    public function __construct(
        private string $projectDir,
        private ?array $command = null,
    ) {
    }

    #[\Override]
    public function enrich(EntityModel $entity): iterable
    {
        // Without its documentation, DevTools has nothing to say.
        if (null === $entity->file || !is_dir($this->projectDir.'/.devtools')) {
            return;
        }

        $command = $this->command ?? [\PHP_BINARY, InstalledVersions::getInstallPath('jul6art/devtools').'/bin/devtools'];
        $process = new Process([...$command, 'workflows:impact', '--format=json', '--path='.$this->projectDir, $entity->file], $this->projectDir, timeout: 10);
        try {
            $process->run();
        } catch (\Throwable) {
            return;
        }

        $answer = json_decode($process->getOutput(), true);
        $workflows = \is_array($answer) && \is_array($answer['workflows'] ?? null) ? $answer['workflows'] : [];
        $titles = [];
        foreach ($workflows as $workflow) {
            if (\is_array($workflow) && \is_string($workflow['title'] ?? null) && \is_string($workflow['page'] ?? null)) {
                $titles[] = $workflow['title'].' ('.$workflow['page'].')';
            }
        }

        if ([] !== $titles) {
            $rest = \count($titles) - self::LIMIT;
            yield new Mark('workflows', 'A change reaches: '.implode('; ', \array_slice($titles, 0, self::LIMIT)).($rest > 0 ? \sprintf('; and %d more', $rest) : '').'.');
        }
    }
}
