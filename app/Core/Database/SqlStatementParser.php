<?php

declare(strict_types=1);

namespace Intranet\Core\Database;

final class SqlStatementParser
{
    /** @return list<string> */
    public function parse(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $quote = null;
        $length = strlen($sql);

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';

            if ($quote === null && $char === '-' && $next === '-') {
                while ($i < $length && $sql[$i] !== "\n") {
                    $i++;
                }
                $buffer .= "\n";
                continue;
            }
            if ($quote === null && $char === '/' && $next === '*') {
                $i += 2;
                while ($i + 1 < $length && !($sql[$i] === '*' && $sql[$i + 1] === '/')) {
                    $i++;
                }
                $i++;
                continue;
            }
            if ($quote === null && ($char === "'" || $char === '"' || $char === '`')) {
                $quote = $char;
            } elseif ($quote !== null && $char === $quote && ($i === 0 || $sql[$i - 1] !== '\\')) {
                if ($next === $quote && $quote !== '`') {
                    $buffer .= $char . $next;
                    $i++;
                    continue;
                }
                $quote = null;
            }

            if ($quote === null && $char === ';') {
                $statement = trim($buffer);
                if ($statement !== '') {
                    $statements[] = $statement;
                }
                $buffer = '';
                continue;
            }
            $buffer .= $char;
        }

        if (trim($buffer) !== '') {
            $statements[] = trim($buffer);
        }

        return $statements;
    }
}
