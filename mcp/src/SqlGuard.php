<?php

declare(strict_types=1);

namespace Workshop\Mcp;

use InvalidArgumentException;

/**
 * Первый слой защиты sql_select: пропускает только один читающий запрос.
 *
 * Не зависит от MCP SDK, поэтому тестируется быстрыми Unit-тестами без ядра и без mcp/vendor/.
 * Регулярки можно обойти, поэтому слой не единственный: запрос также идёт в START TRANSACTION READ ONLY
 * с таймаутом MAX_EXECUTION_TIME, а на общем стенде — под отдельным MySQL-пользователем только с правами SELECT.
 */
final class SqlGuard
{
    /** SHOW и DESCRIBE ничего не меняют, их проверяем только на точку с запятой и комментарии. */
    private const META = '/^(SHOW|DESCRIBE|DESC)\b/i';

    private const SELECT = '/^(SELECT|EXPLAIN)\b/i';

    private const COMMENTS = [
        '/--/',
        '/\/\*/',
        '/#/',
    ];

    private const FORBIDDEN = [
        '/\b(INSERT|UPDATE|DELETE|REPLACE|DROP|ALTER|CREATE|TRUNCATE|RENAME|GRANT|REVOKE|LOAD|HANDLER|CALL|LOCK|UNLOCK|SET|DO|PREPARE|EXECUTE)\b/i',
        '/\bINTO\s+(OUTFILE|DUMPFILE)\b/i',
        '/\bFOR\s+(UPDATE|SHARE)\b/i',
        '/\b(SLEEP|BENCHMARK|GET_LOCK|LOAD_FILE)\s*\(/i',
    ];

    public static function assertReadOnly(string $sql): string
    {
        $sql = rtrim(trim($sql), "; \t\n\r");

        if ($sql === '') {
            throw new InvalidArgumentException('Пустой запрос.');
        }

        if (str_contains($sql, ';')) {
            throw new InvalidArgumentException('Разрешён только один запрос, без «;» внутри.');
        }

        foreach (self::COMMENTS as $pattern) {
            if (preg_match($pattern, $sql)) {
                throw new InvalidArgumentException('SQL-комментарии запрещены в sql_select.');
            }
        }

        if (preg_match(self::META, $sql)) {
            return $sql;
        }

        if (!preg_match(self::SELECT, $sql)) {
            throw new InvalidArgumentException('Разрешены только SELECT, SHOW, DESCRIBE и EXPLAIN.');
        }

        foreach (self::FORBIDDEN as $pattern) {
            if (preg_match($pattern, $sql, $match)) {
                throw new InvalidArgumentException("Запрещённая конструкция «{$match[0]}»: инструмент только читает.");
            }
        }

        return $sql;
    }
}
