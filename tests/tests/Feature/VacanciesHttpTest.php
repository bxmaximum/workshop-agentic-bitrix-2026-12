<?php

declare(strict_types=1);

describe('HTTP-контракт страниц /vacancies/ (без браузера)', function () {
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
});

describe('HTTP-контракт /vacancies/ajax.php', function () {
    test('заголовки JSON и Cache-Control: no-store, GET favorite работает без sessid (баг №11)', function () {
        $first = http()->get('/vacancies/ajax.php?action=favorite&id=2');
        $body1 = json_decode((string)$first->getBody(), true, 512, JSON_THROW_ON_ERROR);

        expect($first->getStatusCode())->toBe(200)
            ->and($first->getHeaderLine('Content-Type'))->toContain('application/json')
            ->and($first->getHeaderLine('Cache-Control'))->toContain('no-store')
            ->and($body1)->toBe(['success' => true, 'favorite' => true, 'count' => 1]);

        $second = http()->get('/vacancies/ajax.php?action=favorite&id=2');
        $body2 = json_decode((string)$second->getBody(), true, 512, JSON_THROW_ON_ERROR);

        expect($body2)->toBe(['success' => true, 'favorite' => false, 'count' => 0]);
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

describe('HTTP-контракт формы отклика', function () {
    test('POST с невалидными полями отдаёт 200 и тексты ошибок', function () {
        $response = http()->post('/vacancies/?CODE=qa-engineer', [
            'form_params' => [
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

    test('POST формы с пустым sessid проходит и делает 302 на &sent=Y (баг №11)', function () {
        $response = http()->post('/vacancies/?CODE=presale-engineer', [
            'form_params' => [
                'sessid' => '',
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
