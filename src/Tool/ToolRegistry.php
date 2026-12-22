<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tool;

final readonly class ToolRegistry
{
    /**
     * @var array<string, ToolInterface>
     */
    private array $tools;

    /**
     * @param iterable<ToolInterface> $tools
     */
    public function __construct(iterable $tools)
    {
        $byName = [];
        foreach ($tools as $tool) {
            $byName[$tool::name()] = $tool;
        }
        // The order of the catalog, whatever the order of the services.
        $ordered = [];
        foreach (array_keys(ToolCatalog::all()) as $name) {
            if (isset($byName[$name])) {
                $ordered[$name] = $byName[$name];
            }
        }
        $this->tools = $ordered + $byName;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->tools);
    }

    /**
     * @param array<array-key, mixed> $input
     */
    public function call(string $name, array $input): Envelope
    {
        try {
            $definition = ToolCatalog::get($name);
            $tool = $this->tools[$name] ?? throw new ToolException('tool_unavailable', \sprintf('"%s" is not available in this project.', $name), ToolCatalog::EXPLAIN === $name ? 'It is off by default: see doctrine_mcp.explain in the README.' : 'Run bin/console doctrine-mcp:about to see what it needs.');

            return Envelope::success($name, $tool->call(ToolInput::of($definition, $input)));
        } catch (ToolException $exception) {
            return Envelope::failure($name, $exception);
        } catch (\Throwable $exception) {
            return Envelope::failure($name, ExceptionTranslator::translate($exception));
        }
    }
}
