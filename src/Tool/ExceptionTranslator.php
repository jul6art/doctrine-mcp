<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tool;

use Doctrine\DBAL\Exception\ConnectionException;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\ORM\Mapping\MappingException;
use Doctrine\Persistence\Mapping\MappingException as PersistenceMappingException;
use Jul6Art\DoctrineMcp\Security\Redactor;

final class ExceptionTranslator
{
    public static function translate(\Throwable $exception): ToolException
    {
        $untrusted = ['exception' => $exception::class, 'message' => Redactor::clean($exception->getMessage())];

        if ($exception instanceof \ParseError) {
            $untrusted['at'] = basename($exception->getFile()).':'.$exception->getLine();

            return new ToolException('invalid_code', 'A PHP file of the project has a syntax error.', 'Fix it, then call the tool again.', $untrusted, $exception);
        }

        for ($cause = $exception; $cause instanceof \Throwable; $cause = $cause->getPrevious()) {
            if ($cause instanceof ConnectionException) {
                return new ToolException('database_unreachable', 'The database does not answer.', 'Start it, or check DATABASE_URL. The tools that read the mapping do not need the database when doctrine.dbal.server_version, or serverVersion in the URL, is set.', $untrusted, $exception);
            }
            if ($cause instanceof MappingException || $cause instanceof PersistenceMappingException) {
                return new ToolException('invalid_mapping', 'Doctrine cannot read the mapping of this project.', 'Fix the entity named in the message, then call the tool again.', $untrusted, $exception);
            }
            if ($cause instanceof DriverException) {
                return new ToolException('database_error', 'The database refused the request.', 'Read the message: a missing table, column or privilege.', $untrusted, $exception);
            }
        }

        return new ToolException('unexpected_error', 'The tool failed.', 'Run the same call in a terminal, with bin/console doctrine-mcp:call and -vvv, to see where.', $untrusted, $exception);
    }
}
