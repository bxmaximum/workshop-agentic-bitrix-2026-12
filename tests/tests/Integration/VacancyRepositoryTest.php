<?php

declare(strict_types=1);

use Bitrix\Main\Application;
use Bitrix\Main\DI\ServiceLocator;
use Ws\Vacancies\Internals\Model\LegacyVacancyStatTable;
use Ws\Vacancies\Internals\Repository\VacancyRepository;
use Ws\Vacancies\Internals\Repository\VacancyResponseRepository;
use Ws\Vacancies\Public\Dto\VacancyDto;
use Ws\Vacancies\Public\Dto\VacancyFilterDto;
use Ws\Vacancies\Public\Service\ResponseService;
use Ws\Vacancies\Public\Service\VacancyService;

$upsertViews = static function (int $vacancyId, int $views): void {
    $table = LegacyVacancyStatTable::getTableName();
    Application::getConnection()->queryExecute(sprintf(
        'INSERT INTO %s (VACANCY_ID, VIEWS, LAST_VIEW) VALUES (%d, %d, NOW()) ON DUPLICATE KEY UPDATE VIEWS = VALUES(VIEWS)',
        $table,
        $vacancyId,
        $views,
    ));
};

describe('VacancyRepository и VacancyService — выборки на БД стенда', function () use ($upsertViews) {
    test('список по умолчанию возвращает 14 активных вакансий и 5 на первой странице', function () {
        $repo = new VacancyRepository();
        $result = $repo->findList(new VacancyFilterDto());

        expect($result['total'])->toBe(14)
            ->and($result['pages'])->toBe(3)
            ->and($result['page'])->toBe(1)
            ->and($result['items'])->toHaveCount(5)
            ->and($result['items'][0]->code)->toBe('senior-php-bitrix');
    });

    test('фильтры по направлению, горячим и поиску работают корректно', function () {
        $repo = new VacancyRepository();

        expect($repo->findList(new VacancyFilterDto(section: 1))['total'])->toBe(7)
            ->and($repo->findList(new VacancyFilterDto(section: 2))['total'])->toBe(4)
            ->and($repo->findList(new VacancyFilterDto(hot: true))['total'])->toBe(5)
            ->and($repo->findList(new VacancyFilterDto(q: 'b2b & b2c'))['total'])->toBe(1);
    });

    test('фильтр salary=200000 не находит sales-manager-b2b из-за игнорирования SALARY_TO (баг №8)', function () {
        $repo = new VacancyRepository();
        $result = $repo->findList(new VacancyFilterDto(salary: 200000, pageSize: 20));
        $codes = array_map(static fn (VacancyDto $v): string => $v->code, $result['items']);

        expect($result['total'])->toBe(4)
            ->and($codes)->not->toContain('sales-manager-b2b');
    });

    test('sort=views сортирует глобально по просмотрам до пагинации (фикс бага №1)', function () {
        /** @var VacancyService $service */
        $service = ServiceLocator::getInstance()->get(VacancyService::class);

        $page1 = $service->getList(new VacancyFilterDto(sort: 'views', page: 1, pageSize: 5));
        $codes1 = array_map(static fn (VacancyDto $v): string => $v->code, $page1->items);

        expect($codes1)->toBe([
            'senior-php-bitrix',
            'frontend-vue',
            'devops-engineer',
            'sales-manager-b2b',
            'support-l2',
        ]);

        $page2 = $service->getList(new VacancyFilterDto(sort: 'views', page: 2, pageSize: 5));
        $codes2 = array_map(static fn (VacancyDto $v): string => $v->code, $page2->items);
        expect($codes2)->not->toContain('devops-engineer');
    });

    test('sort=views при равных просмотрах сортирует по ID DESC (по находке ревью)', function () use ($upsertViews) {
        $repo = new VacancyRepository();
        $first = $repo->findActive(code: 'junior-php');
        $second = $repo->findActive(code: 'support-l1');
        expect($first)->not->toBeNull()->and($second)->not->toBeNull();

        $lowId = min($first->id, $second->id);
        $highId = max($first->id, $second->id);

        $savedLow = (int)LegacyVacancyStatTable::getByPrimary($lowId)->fetch()['VIEWS'];
        $savedHigh = (int)LegacyVacancyStatTable::getByPrimary($highId)->fetch()['VIEWS'];

        try {
            $upsertViews($lowId, 250);
            $upsertViews($highId, 250);

            $result = $repo->findList(new VacancyFilterDto(sort: 'views', pageSize: 50));
            $ids = array_map(static fn (VacancyDto $v): int => $v->id, $result['items']);

            expect(array_search($highId, $ids, true))->toBeLessThan(array_search($lowId, $ids, true));
        } finally {
            $upsertViews($lowId, $savedLow);
            $upsertViews($highId, $savedHigh);
        }
    });

    test('sort=views оставляет вакансию без строки статистики и считает её как 0 (по находке ревью)', function () use ($upsertViews) {
        $repo = new VacancyRepository();
        $withZero = $repo->findActive(code: 'junior-php');
        $withoutStat = $repo->findActive(code: 'support-l1');
        expect($withZero)->not->toBeNull()->and($withoutStat)->not->toBeNull();

        $zeroId = min($withZero->id, $withoutStat->id);
        $missingId = max($withZero->id, $withoutStat->id);

        $savedZero = (int)LegacyVacancyStatTable::getByPrimary($zeroId)->fetch()['VIEWS'];
        $savedMissing = (int)LegacyVacancyStatTable::getByPrimary($missingId)->fetch()['VIEWS'];
        $connection = Application::getConnection();

        try {
            $upsertViews($zeroId, 0);
            $connection->queryExecute(
                'DELETE FROM ' . LegacyVacancyStatTable::getTableName() . ' WHERE VACANCY_ID = ' . $missingId
            );

            $result = $repo->findList(new VacancyFilterDto(sort: 'views', pageSize: 50));
            $ids = array_map(static fn (VacancyDto $v): int => $v->id, $result['items']);

            expect($result['total'])->toBe(14)
                ->and($ids)->toHaveCount(14)
                ->and(array_search($missingId, $ids, true))->not->toBeFalse()
                // NULL ≡ 0, среди нулей действует ID DESC: вакансия без строки STAT (больший ID) выше явного нуля
                ->and(array_search($missingId, $ids, true))->toBeLessThan(array_search($zeroId, $ids, true));
        } finally {
            $upsertViews($zeroId, $savedZero);
            $upsertViews($missingId, $savedMissing);
        }
    });
});

describe('VacancyResponseRepository и ResponseService — отклики и валидация', function () {
    test('счётчики откликов senior-php: валидных 2, но недельный включает SPAM и даёт 3 (баг №2)', function () {
        $vacancyRepo = new VacancyRepository();
        $responseRepo = new VacancyResponseRepository();
        $senior = $vacancyRepo->findActive(code: 'senior-php-bitrix');

        expect($senior)->not->toBeNull();
        expect($responseRepo->getValidCountByVacancyId($senior->id))->toBe(2)
            ->and($responseRepo->getWeekCountIncludingSpam($senior->id))->toBe(3);

        $summary = $responseRepo->getWeekSummary();
        expect($summary)->toBe(['count' => 7, 'vacancies' => 6]);
    });

    test('валидация формы отклика возвращает коды ошибок name, email, phone, message (баг №10)', function () {
        /** @var ResponseService $service */
        $service = ServiceLocator::getInstance()->get(ResponseService::class);

        $empty = $service->validate('', 'bad-email', 'abc', 'коротко', timeoutSeconds: 0);
        $codes = array_map(static fn ($e): string => (string)$e->getCode(), $empty->getErrors());

        expect($empty->isSuccess())->toBeFalse()
            ->and($codes)->toBe(['name', 'email', 'phone', 'message']);

        $valid = $service->validate('Иван', 'ivan@example.com', '+7 999 123-45-67', 'Достаточно длинное сообщение', timeoutSeconds: 0);
        expect($valid->isSuccess())->toBeTrue();
    });
});
