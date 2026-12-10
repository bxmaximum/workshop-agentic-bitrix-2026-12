<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Пирамида тестов модуля ws.vacancies
|--------------------------------------------------------------------------
|
| Три сьюта с разной стоимостью и зоной ответственности:
|
|  Unit         — чистые классы модуля (Presenter, DTO). Ядро Битрикса не грузится,
|                 классы подхватывает PSR-4 из composer.json (../www/local/modules/ws.vacancies/lib).
|  Integration  — ядро Битрикса из ../www поднимается один раз на процесс, как в docs/legacy/seed.php,
|                 подключается модуль ws.vacancies, данные сбрасываются к эталону seed.php.
|  Feature      — HTTP-контракт без браузера: Guzzle-клиент http() на SITE_URL
|                 (по умолчанию http://agentic-12-26.bitrix:8765), перед сьютом тоже один раз seed.
|
| Структура tests/tests/ совпадает с e2e/tests/ и штатной раскладкой Pest 5,
| поэтому и ./vendor/bin/pest, и ./vendor/bin/pest stress работают без лишних флагов.
*/

use Bitrix\Iblock\Elements\ElementVacancyTable;
use Bitrix\Main\Loader;
use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;

pest()->beforeAll(function (): void {
    seedSite();
    bootBitrix();
})->in('Integration');

pest()->beforeAll(fn () => seedSite())->in('Feature');

// Каждый Feature-тест стартует с чистой cookie-сессией.
pest()->beforeEach(fn () => http(fresh: true))->in('Feature');

/**
 * Поднимает ядро Битрикса в CLI так же, как docs/legacy/seed.php. Один раз на процесс.
 */
function bootBitrix(): void
{
    if (defined('B_PROLOG_INCLUDED')) {
        return;
    }

    $documentRoot = realpath(dirname(__DIR__, 2) . '/www');
    if ($documentRoot === false) {
        throw new RuntimeException('Не найден корень сайта ../www рядом с tests/');
    }

    $_SERVER['DOCUMENT_ROOT'] = $documentRoot;

    define('NO_KEEP_STATISTIC', true);
    define('NOT_CHECK_PERMISSIONS', true);
    define('BX_NO_ACCELERATOR_RESET', true);
    define('BX_CRONTAB', true);
    define('BX_WITH_ON_AFTER_EPILOG', true);

    require $documentRoot . '/bitrix/modules/main/include/prolog_before.php';

    Loader::requireModule('iblock');
    Loader::requireModule('ws.vacancies');
    // Прогреваем ORM-сущность инфоблока при загрузке ядра, чтобы core-deprecation PHP 8.5 не шумел в первом тесте.
    ElementVacancyTable::getEntity();
}

/**
 * Сброс данных стенда к эталону через docs/legacy/seed.php.
 * Используем escapeshellarg($php): путь Omut на macOS содержит пробел ("Application Support").
 */
function seedSite(): void
{
    $seed = dirname(__DIR__, 2) . '/docs/legacy/seed.php';
    $php = getenv('OMUT_PHP') ?: PHP_BINARY;

    exec(escapeshellarg($php) . ' ' . escapeshellarg($seed) . ' 2>&1', $output, $code);

    if ($code !== 0) {
        throw new RuntimeException("seed.php завершился с ошибкой:\n" . implode("\n", $output));
    }
}

/**
 * Базовый URL стенда (SITE_URL или хост ведущего по умолчанию).
 */
function siteUrl(): string
{
    return rtrim(getenv('SITE_URL') ?: 'http://agentic-12-26.bitrix:8765', '/');
}

/**
 * HTTP-клиент для Feature-тестов: не бросает исключения на 4xx/5xx и не следует за 302 сам,
 * чтобы проверять реальные статусы и заголовки Location.
 */
function http(bool $fresh = false): Client
{
    static $client = null;

    if ($fresh || $client === null) {
        $client = new Client([
            'base_uri' => siteUrl(),
            'http_errors' => false,
            'allow_redirects' => false,
            'cookies' => new CookieJar(),
            'timeout' => 10.0,
        ]);
    }

    return $client;
}
