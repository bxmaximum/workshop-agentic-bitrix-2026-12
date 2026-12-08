<?php

declare(strict_types=1);

namespace Ws\Vacancies\Internals\Repository;

use Bitrix\Main\DB\SqlExpression;
use Bitrix\Main\DB\SqlQueryException;
use Bitrix\Main\Type\DateTime;
use Ws\Vacancies\Internals\Model\LegacyVacancyStatTable;

final class VacancyStatRepository
{
    public function getViews(int $vacancyId): int
    {
        if ($vacancyId <= 0) {
            return 0;
        }

        $row = LegacyVacancyStatTable::getList([
            'select' => ['VIEWS'],
            'filter' => ['=VACANCY_ID' => $vacancyId],
            'limit' => 1,
        ])->fetch();

        return $row ? (int)$row['VIEWS'] : 0;
    }

    /**
     * @param list<int> $vacancyIds
     * @return array<int, int>
     */
    public function getViewsMap(array $vacancyIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $vacancyIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $map = array_fill_keys($ids, 0);
        $rows = LegacyVacancyStatTable::getList([
            'select' => ['VACANCY_ID', 'VIEWS'],
            'filter' => ['@VACANCY_ID' => $ids],
        ]);
        while ($row = $rows->fetch()) {
            $map[(int)$row['VACANCY_ID']] = (int)$row['VIEWS'];
        }

        return $map;
    }

    public function incrementViews(int $vacancyId): void
    {
        if ($vacancyId <= 0) {
            return;
        }

        $now = new DateTime();
        $exists = LegacyVacancyStatTable::getList([
            'select' => ['VACANCY_ID'],
            'filter' => ['=VACANCY_ID' => $vacancyId],
            'limit' => 1,
        ])->fetch();

        if ($exists) {
            LegacyVacancyStatTable::update($vacancyId, [
                'VIEWS' => new SqlExpression('?# + 1', 'VIEWS'),
                'LAST_VIEW' => $now,
            ]);
            return;
        }

        try {
            LegacyVacancyStatTable::add([
                'VACANCY_ID' => $vacancyId,
                'VIEWS' => 1,
                'LAST_VIEW' => $now,
            ]);
        } catch (SqlQueryException) {
            LegacyVacancyStatTable::update($vacancyId, [
                'VIEWS' => new SqlExpression('?# + 1', 'VIEWS'),
                'LAST_VIEW' => $now,
            ]);
        }
    }

    /**
     * @return array<int, int> VACANCY_ID => VIEWS
     */
    public function getTopPopularIds(int $limit = 5): array
    {
        $limit = $limit > 0 ? $limit : 5;
        $result = [];
        $rows = LegacyVacancyStatTable::getList([
            'select' => ['VACANCY_ID', 'VIEWS'],
            'order' => ['VIEWS' => 'DESC', 'VACANCY_ID' => 'ASC'],
            'limit' => $limit,
        ]);
        while ($row = $rows->fetch()) {
            $result[(int)$row['VACANCY_ID']] = (int)$row['VIEWS'];
        }

        return $result;
    }
}
