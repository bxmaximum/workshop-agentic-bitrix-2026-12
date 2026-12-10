<?php

declare(strict_types=1);

$extractSessid = static function (string $html): string {
    if (preg_match('/name="sessid"[^>]*value="([^"]+)"/', $html, $m)) {
        return $m[1];
    }
    if (preg_match('/data-sessid="([^"]+)"/', $html, $m)) {
        return $m[1];
    }

    throw new RuntimeException('Не удалось извлечь sessid из HTML');
};

describe('HTTP-контракт страниц /vacancies/ (без браузера)', function () use ($extractSessid) {
    test('список вакансий отвечает 200 и text/html', function () {
        $response = http()->get('/vacancies/');

        expect($response->getStatusCode())->toBe(200)
            ->and($response->getHeaderLine('Content-Type'))->toContain('text/html')
            ->and((string)$response->getBody())->toContain('Вакансии <small>(14)</small>');
    });

    test('несуществующая вакансия возвращает реальный HTTP-статус 404', function () {
        $response = http()->get('/vacancies/?CODE=nonexistent');

        expect($response->getStatusCode())->toBe(404)
            ->and((string)$response->getBody())->toContain('Вакансия не найдена');
    });

    test('ЧПУ /vacancies/senior-php-bitrix/ отдаёт 200 и пустое тело (баг №6)', function () {
        $response = http()->get('/vacancies/senior-php-bitrix/');

        expect($response->getStatusCode())->toBe(200)
            ->and(trim((string)$response->getBody()))->toBe('');
    });

    test('кеш компонента не смешивает избранное и sessid между двумя сессиями', function () use ($extractSessid) {
        $clientA = new \GuzzleHttp\Client([
            'base_uri' => siteUrl(),
            'http_errors' => false,
            'allow_redirects' => false,
            'cookies' => new \GuzzleHttp\Cookie\CookieJar(),
        ]);
        $clientB = new \GuzzleHttp\Client([
            'base_uri' => siteUrl(),
            'http_errors' => false,
            'allow_redirects' => false,
            'cookies' => new \GuzzleHttp\Cookie\CookieJar(),
        ]);

        $htmlA1 = (string)$clientA->get('/vacancies/')->getBody();
        $sessidA = $extractSessid($htmlA1);

        $clientA->post('/vacancies/ajax.php', [
            'form_params' => ['action' => 'favorite', 'id' => 1, 'sessid' => $sessidA],
        ]);

        $htmlA2 = (string)$clientA->get('/vacancies/')->getBody();
        $htmlB = (string)$clientB->get('/vacancies/')->getBody();
        $sessidB = $extractSessid($htmlB);

        expect($htmlA2)->toContain('class="lv-fav lv-fav-on"')
            ->and($htmlB)->not->toContain('class="lv-fav lv-fav-on"')
            ->and($sessidB)->not->toBe($sessidA);
    });
});

describe('HTTP-контракт /vacancies/ajax.php (с защитой CSRF — фикс бага №11)', function () use ($extractSessid) {
    test('GET action=favorite без sessid отклоняется с ошибкой CSRF', function () {
        $response = http()->get('/vacancies/ajax.php?action=favorite&id=2');
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        expect($response->getStatusCode())->toBe(200)
            ->and($response->getHeaderLine('Content-Type'))->toContain('application/json')
            ->and($response->getHeaderLine('Cache-Control'))->toContain('no-store')
            ->and($body)->toBe([
                'success' => false,
                'error' => 'Сессия устарела, обновите страницу',
            ]);
    });

    test('POST action=favorite с валидным sessid переключает избранное и проверяет ошибки id', function () use ($extractSessid) {
        $page = http()->get('/vacancies/');
        $sessid = $extractSessid((string)$page->getBody());

        $first = http()->post('/vacancies/ajax.php', [
            'form_params' => ['action' => 'favorite', 'id' => 2, 'sessid' => $sessid],
        ]);
        expect(json_decode((string)$first->getBody(), true, 512, JSON_THROW_ON_ERROR))
            ->toBe(['success' => true, 'favorite' => true, 'count' => 1]);

        $second = http()->post('/vacancies/ajax.php', [
            'form_params' => ['action' => 'favorite', 'id' => 2, 'sessid' => $sessid],
        ]);
        expect(json_decode((string)$second->getBody(), true, 512, JSON_THROW_ON_ERROR))
            ->toBe(['success' => true, 'favorite' => false, 'count' => 0]);

        $missingId = http()->post('/vacancies/ajax.php', [
            'form_params' => ['action' => 'favorite', 'sessid' => $sessid],
        ]);
        expect(json_decode((string)$missingId->getBody(), true, 512, JSON_THROW_ON_ERROR))
            ->toBe(['success' => false, 'error' => 'Не указана вакансия']);

        $inactive = http()->post('/vacancies/ajax.php', [
            'form_params' => ['action' => 'favorite', 'id' => 15, 'sessid' => $sessid],
        ]);
        expect(json_decode((string)$inactive->getBody(), true, 512, JSON_THROW_ON_ERROR))
            ->toBe(['success' => false, 'error' => 'Вакансия не найдена']);
    });

    test('action=views возвращает просмотры и отклики; action=respond по GET запрещён', function () {
        $views = http()->get('/vacancies/ajax.php?action=views&id=1');
        $viewsData = json_decode((string)$views->getBody(), true, 512, JSON_THROW_ON_ERROR);

        expect($views->getStatusCode())->toBe(200)
            ->and($viewsData['success'])->toBeTrue()
            ->and($viewsData['views'])->toBeGreaterThanOrEqual(340)
            ->and($viewsData['responses'])->toBe(2);

        $respondGet = http()->get('/vacancies/ajax.php?action=respond');
        $respondData = json_decode((string)$respondGet->getBody(), true, 512, JSON_THROW_ON_ERROR);

        expect($respondData)->toBe(['success' => false, 'error' => 'Только POST']);
    });
});

describe('HTTP-контракт формы отклика (с защитой CSRF — фикс бага №11)', function () use ($extractSessid) {
    test('POST формы с пустым sessid отклоняется (200, ошибка CSRF, без редиректа)', function () {
        $response = http()->post('/vacancies/?CODE=presale-engineer', [
            'form_params' => [
                'sessid' => '',
                'legacy_respond' => 'Y',
                'name' => 'Без CSRF',
                'email' => 'nocsrf@example.com',
                'phone' => '+7 999 000-00-00',
                'message' => 'Достаточно длинное сообщение для проверки CSRF',
            ],
        ]);

        expect($response->getStatusCode())->toBe(200)
            ->and($response->getHeaderLine('Location'))->toBe('')
            ->and((string)$response->getBody())->toContain('Сессия устарела, обновите страницу');
    });

    test('POST с валидным sessid и невалидными полями отдаёт 200 и тексты ошибок валидации', function () use ($extractSessid) {
        $page = http()->get('/vacancies/?CODE=qa-engineer');
        $sessid = $extractSessid((string)$page->getBody());

        $response = http()->post('/vacancies/?CODE=qa-engineer', [
            'form_params' => [
                'sessid' => $sessid,
                'legacy_respond' => 'Y',
                'name' => '',
                'email' => 'bad',
                'message' => 'мало',
            ],
        ]);

        expect($response->getStatusCode())->toBe(200)
            ->and((string)$response->getBody())
            ->toContain('Укажите имя')
            ->toContain('Некорректный e-mail')
            ->toContain('Напишите пару слов о себе');
    });

    test('POST с валидным sessid и валидными полями делает 302 на &sent=Y', function () use ($extractSessid) {
        $page = http()->get('/vacancies/?CODE=presale-engineer');
        $sessid = $extractSessid((string)$page->getBody());

        $response = http()->post('/vacancies/?CODE=presale-engineer', [
            'form_params' => [
                'sessid' => $sessid,
                'legacy_respond' => 'Y',
                'name' => 'HTTP Тест',
                'email' => 'http-test@example.com',
                'phone' => '+7 999 000-00-00',
                'message' => 'Достаточно длинное сообщение для проверки HTTP-редиректа',
            ],
        ]);

        expect($response->getStatusCode())->toBe(302)
            ->and($response->getHeaderLine('Location'))->toContain('sent=Y');
    });
});
