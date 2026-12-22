<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Mapping;

use Jul6Art\DoctrineMcp\Tests\Fixtures\TestKernel;
use Jul6Art\DoctrineMcp\Tests\KernelCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Filesystem\Filesystem;

final class LargeModelTest extends KernelCase
{
    private string $directory;

    #[\Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/doctrine-mcp-large-'.getmypid();
        new Filesystem()->mkdir($this->directory);
        for ($i = 0; $i < 300; ++$i) {
            // Everything points to the first one: the worst case of the graph.
            $code = \sprintf("<?php\nnamespace DoctrineMcpLarge;\nuse Doctrine\\ORM\\Mapping as ORM;\n#[ORM\\Entity]\nclass Entity%d {\n#[ORM\\Id] #[ORM\\Column] public int \$id = 0;\n#[ORM\\ManyToOne] public ?Entity0 \$hub = null;\n}\n", $i);
            file_put_contents($this->directory.'/Entity'.$i.'.php', $code);
        }
    }

    #[\Override]
    protected function tearDown(): void
    {
        parent::tearDown();
        new Filesystem()->remove($this->directory);
    }

    public function testAnswersStayBounded(): void
    {
        $kernel = $this->boot(new TestKernel(build: function (ContainerBuilder $container): void {
            $container->loadFromExtension('doctrine', ['orm' => ['entity_managers' => ['default' => ['mappings' => ['Large' => ['type' => 'attribute', 'dir' => $this->directory, 'prefix' => 'DoctrineMcpLarge', 'is_bundle' => false]]]]]]);
        }));

        $list = $this->answer($kernel, 'list_entities', ['query' => 'Large']);
        self::assertSame(300, $list['data']['total']);
        self::assertCount(50, $list['data']['entities']);
        self::assertTrue($list['truncated']);

        $graph = $this->answer($kernel, 'relation_graph', ['entity' => 'Entity0', 'depth' => 3]);
        self::assertCount(40, $graph['data']['entities']);
        self::assertTrue($graph['truncated']);

        self::assertCount(50, $this->data($kernel, 'find_column', ['column' => 'hub_id'])['matches']);
    }
}
