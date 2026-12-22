<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tests\Security;

use Jul6Art\DoctrineMcp\Security\Redactor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RedactorTest extends TestCase
{
    #[DataProvider('provideSecrets')]
    public function testASecretIsRemoved(string $text): void
    {
        self::assertStringNotContainsString('hunter2', Redactor::clean($text));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideSecrets(): iterable
    {
        yield 'url' => ['postgresql://app:hunter2@db:5432/app'];
        yield 'password with an at sign' => ['mysql://app:x@hunter2@db/app'];
        yield 'variable' => ['MAILER_PASSWORD=hunter2 is wrong'];
        yield 'json' => ['{"api_key": "hunter2"}'];
        yield 'php array' => ["['password' => 'hunter2']"];
        yield 'header' => ['Authorization: Bearer hunter2'];
    }

    public function testTheRestIsKept(): void
    {
        self::assertSame('Column "num_fac" of app at db.', Redactor::clean('Column "num_fac" of app at db.'));
        self::assertSame(2001, mb_strlen(Redactor::clean(str_repeat('é', 5000))));
    }
}
