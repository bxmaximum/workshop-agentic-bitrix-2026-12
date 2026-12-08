<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Браузерные характеризационные тесты раздела «Вакансии»
|--------------------------------------------------------------------------
|
| Отдельный проект: не подключает ядро Битрикса, открывает страницы в Chromium
| через Playwright и проверяет то, что видит пользователь. URL всегда абсолютные:
| относительный путь Pest пытается отдать своему серверу (Laravel), которого здесь нет.
|
| Сайт: SITE_URL или http://agentic-12-26.bitrix:8765 (участникам — свой хост Omut).
*/

pest()->browser()->timeout(10_000);

/**
 * Абсолютный URL страницы стенда.
 */
function site(string $path = '/'): string
{
    $base = rtrim(getenv('SITE_URL') ?: 'http://agentic-12-26.bitrix:8765', '/');

    return $base . $path;
}

/**
 * Сброс данных стенда к эталону: счётчики просмотров, отклики, даты публикации.
 * Запускается через тот же PHP (Omut shim / PHP_BINARY), с нужным php.ini.
 */
function seedSite(): void
{
    $seed = dirname(__DIR__, 2) . '/docs/legacy/seed.php';
    $php = getenv('OMUT_PHP') ?: 'php';

    exec(escapeshellcmd($php) . ' ' . escapeshellarg($seed) . ' 2>&1', $output, $code);

    if ($code !== 0) {
        throw new RuntimeException("seed.php завершился с ошибкой:\n" . implode("\n", $output));
    }
}
