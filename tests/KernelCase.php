<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests;

use Jul6Art\DoctrineMcp\Tests\Fixtures\TestKernel;
use Jul6Art\DoctrineMcp\Tool\ToolRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\ErrorHandler\ErrorHandler;

abstract class KernelCase extends TestCase
{
    /**
     * @var list<TestKernel>
     */
    private array $kernels = [];

    #[\Override]
    protected function tearDown(): void
    {
        foreach ($this->kernels as $kernel) {
            $kernel->clean();
        }
        $this->kernels = [];
        // The kernel installs its error handler and leaves it there.
        while (true) {
            $previous = set_error_handler(static fn (): bool => false);
            restore_error_handler();
            if (!\is_array($previous) || !$previous[0] instanceof ErrorHandler) {
                break;
            }
            restore_error_handler();
            restore_exception_handler();
        }
    }

    protected function boot(TestKernel $kernel = new TestKernel()): TestKernel
    {
        $this->kernels[] = $kernel;
        $kernel->boot();

        return $kernel;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array<array-key, mixed>
     */
    protected function answer(TestKernel $kernel, string $tool, array $input = []): array
    {
        $registry = $kernel->getContainer()->get(ToolRegistry::class);
        self::assertInstanceOf(ToolRegistry::class, $registry);
        $answer = json_decode($registry->call($tool, $input)->toJson(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($answer);

        return $answer;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    protected function data(TestKernel $kernel, string $tool, array $input = []): array
    {
        $answer = $this->answer($kernel, $tool, $input);
        self::assertTrue($answer['ok'], json_encode($answer, \JSON_THROW_ON_ERROR));
        self::assertIsArray($answer['data']);

        /** @var array<string, mixed> $data */
        $data = $answer['data'];

        return $data;
    }

    /**
     * @param array<string, mixed> $input
     */
    protected function console(TestKernel $kernel, string $command, array $input = []): ApplicationTester
    {
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);
        $tester->run(['command' => $command] + $input);

        return $tester;
    }
}
