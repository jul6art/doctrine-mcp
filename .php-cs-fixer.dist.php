<?php

declare(strict_types=1);

$finder = new PhpCsFixer\Finder()
    ->in(array_values(array_filter([__DIR__.'/src', __DIR__.'/tests'], is_dir(...))))
    ->append(array_values(array_filter([__FILE__, __DIR__.'/bin/doctrine-mcp', __DIR__.'/rector.php'], is_file(...))));

return new PhpCsFixer\Config()
    // PHP CS Fixer knows PHP syntax up to 8.5: on PHP 8.6 it runs only when allowed. The code targets PHP 8.4;
    // drop this line once a release supports 8.6.
    ->setUnsupportedPhpVersionAllowed(true)
    ->setRiskyAllowed(true)
    ->setFinder($finder)
    ->setRules([
        '@Symfony' => true,
        '@Symfony:risky' => true,
        '@PHP8x4Migration' => true,
        '@PHP8x4Migration:risky' => true,
        'declare_strict_types' => true,
        'native_function_invocation' => ['include' => ['@compiler_optimized'], 'scope' => 'namespaced', 'strict' => true],
        'ordered_class_elements' => [
            'order' => ['use_trait', 'case', 'constant', 'property', 'construct', 'destruct', 'magic', 'phpunit', 'method'],
        ],
        'php_unit_test_case_static_method_calls' => ['call_type' => 'self'],
    ]);
