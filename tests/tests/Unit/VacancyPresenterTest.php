<?php

declare(strict_types=1);

use Ws\Vacancies\Internals\Presenter\VacancyPresenter;
use Ws\Vacancies\Public\Dto\VacancyFilterDto;

describe('VacancyPresenter — форматирование и URL (без ядра)', function () {
    $presenter = new VacancyPresenter();

    test('форматирование зарплаты: вилка, только от, только до, равные, по договорённости', function () use ($presenter) {
        expect($presenter->formatSalary(0, 0))->toBe('по договорённости')
            ->and($presenter->formatSalary(280000, 350000))->toBe('от 280 000 до 350 000 ₽')
            ->and($presenter->formatSalary(350000, 0))->toBe('от 350 000 ₽')
            ->and($presenter->formatSalary(0, 180000))->toBe('до 180 000 ₽')
            ->and($presenter->formatSalary(200000, 200000))->toBe('200 000 ₽')
            ->and($presenter->formatSalary(3000, 4000, '$'))->toBe('от 3 000 до 4 000 $');
    });

    test('форматирование чисел с пробелами между разрядами', function () use ($presenter) {
        expect($presenter->formatNumber(0))->toBe('0')
            ->and($presenter->formatNumber(340))->toBe('340')
            ->and($presenter->formatNumber(1250000))->toBe('1 250 000');
    });

    test('ссылка на вакансию: приоритет CODE над ID', function () use ($presenter) {
        expect($presenter->vacancyUrl(1, 'senior-php-bitrix'))->toBe('/vacancies/?CODE=senior-php-bitrix')
            ->and($presenter->vacancyUrl(42, ''))->toBe('/vacancies/?ID=42')
            ->and($presenter->vacancyUrl(7, 'php+dev', '/jobs/'))->toBe('/jobs/?CODE=php%2Bdev');
    });

    test('buildUrl: объединяет параметры, убирает пустые и кодирует амперсанд', function () use ($presenter) {
        expect($presenter->buildUrl('/vacancies/', ['section' => 1, 'city' => 0, 'q' => ''], ['page' => 2]))
            ->toBe('/vacancies/?section=1&page=2')
            ->and($presenter->buildUrl('/vacancies/', ['section' => 1, 'page' => 2], ['page' => '']))
            ->toBe('/vacancies/?section=1')
            ->and($presenter->buildUrl('/vacancies/', [], ['q' => 'b2b & b2c']))
            ->toBe('/vacancies/?q=b2b+%26+b2c')
            ->and($presenter->buildUrl('/vacancies/', ['section' => 1], ['section' => 0]))
            ->toBe('/vacancies/');
    });

    test('VacancyFilterDto хранит ожидаемые значения по умолчанию', function () {
        $dto = new VacancyFilterDto();

        expect($dto->city)->toBe(0)
            ->and($dto->section)->toBe(0)
            ->and($dto->salary)->toBe(0)
            ->and($dto->q)->toBe('')
            ->and($dto->hot)->toBeFalse()
            ->and($dto->fav)->toBeFalse()
            ->and($dto->sort)->toBe('date')
            ->and($dto->page)->toBe(1)
            ->and($dto->pageSize)->toBe(5);
    });
});
