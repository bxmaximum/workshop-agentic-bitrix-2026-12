#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * MCP-сервер стенда bitrix-stand (только чтение).
 *
 * Харнесс (Codex, Claude Code, Cursor, IDE) запускает его подпроцессом через mcp/run.sh
 * и общается JSON-RPC построчно через STDIN/STDOUT.
 *
 * STDOUT занят протоколом: любой echo или PHP warning в него ломает обмен.
 * Поэтому ошибки PHP идут в STDERR, а вывод ядра при загрузке перехватывает Kernel::boot().
 */

ini_set('display_errors', 'stderr');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

require __DIR__ . '/vendor/autoload.php';

use Mcp\Server\Server;
use Mcp\Server\Transport\StdioTransport;

$server = Server::builder()
    ->setServerInfo('bitrix-stand', '0.2.0')
    ->setInstructions(
        'Доступ только на чтение к стенду 1С-Битрикс (agentic-12-26.bitrix): опции модулей, инфоблоки и SELECT-запросы к БД. '
        . 'Сначала проверяй структуру (iblock_elements, SHOW TABLES / DESCRIBE), потом пиши выборку.'
    )
    ->setDiscovery(__DIR__, ['src'])
    ->build();

exit($server->run(new StdioTransport()));
