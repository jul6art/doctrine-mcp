<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Tool;

interface ToolInterface
{
    public static function name(): string;

    /**
     * @throws ToolException
     */
    public function call(ToolInput $input): ToolResult;
}
