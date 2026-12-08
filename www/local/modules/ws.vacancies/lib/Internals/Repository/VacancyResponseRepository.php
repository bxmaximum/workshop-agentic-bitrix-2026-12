<?php

declare(strict_types=1);

namespace Ws\Vacancies\Internals\Repository;

use Bitrix\Main\Error;
use Bitrix\Main\ORM\Fields\ExpressionField;
use Bitrix\Main\Result;
use Bitrix\Main\Type\DateTime;
use Ws\Vacancies\Internals\Model\LegacyVacancyResponseTable;
use Ws\Vacancies\Public\Dto\VacancyResponseInputDto;

final class VacancyResponseRepository
{
    public function create(VacancyResponseInputDto $dto): Result
    {
        $result = new Result();
        $addResult = LegacyVacancyResponseTable::add([
            'VACANCY_ID' => $dto->vacancyId,
            'USER_ID' => $dto->userId,
            'NAME' => $dto->name,
            'EMAIL' => $dto->email,
            'PHONE' => $dto->phone,
            'MESSAGE' => $dto->message,
            'IP' => mb_substr($dto->ip, 0, 45),
            'STATUS' => 'NEW',
            'CREATED' => new DateTime(),
        ]);

        if (!$addResult->isSuccess()) {
            foreach ($addResult->getErrors() as $error) {
                $result->addError(new Error($error->getMessage(), 'WS_VACANCIES_RESPONSE_SAVE_FAILED'));
            }
            return $result;
        }

        $result->setData(['ID' => (int)$addResult->getId()]);
        return $result;
    }

    public function getValidCountByVacancyId(int $vacancyId): int
    {
        if ($vacancyId <= 0) {
            return 0;
        }

        return LegacyVacancyResponseTable::getCount([
            '=VACANCY_ID' => $vacancyId,
            '!=STATUS' => 'SPAM',
        ]);
    }

    /**
     * @param list<int> $vacancyIds
     * @return array<int, int>
     */
    public function getValidCountMap(array $vacancyIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $vacancyIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $map = array_fill_keys($ids, 0);
        $rows = LegacyVacancyResponseTable::getList([
            'select' => ['VACANCY_ID', 'CNT'],
            'filter' => [
                '@VACANCY_ID' => $ids,
                '!=STATUS' => 'SPAM',
            ],
            'group' => ['VACANCY_ID'],
            'runtime' => [
                new ExpressionField('CNT', 'COUNT(*)'),
            ],
        ]);
        while ($row = $rows->fetch()) {
            $map[(int)$row['VACANCY_ID']] = (int)$row['CNT'];
        }

        return $map;
    }

    /**
     * Сохраняем баг №2: недельный счётчик на детальной включает SPAM.
     */
    public function getWeekCountIncludingSpam(int $vacancyId): int
    {
        if ($vacancyId <= 0) {
            return 0;
        }

        $weekAgo = (new DateTime())->add('-7 days');

        return LegacyVacancyResponseTable::getCount([
            '=VACANCY_ID' => $vacancyId,
            '>=CREATED' => $weekAgo,
        ]);
    }

    /**
     * @return array{count: int, vacancies: int}
     */
    public function getWeekSummary(): array
    {
        $weekAgo = (new DateTime())->add('-7 days');
        $row = LegacyVacancyResponseTable::getList([
            'select' => ['CNT', 'VAC'],
            'filter' => [
                '>=CREATED' => $weekAgo,
                '!=STATUS' => 'SPAM',
            ],
            'runtime' => [
                new ExpressionField('CNT', 'COUNT(*)'),
                new ExpressionField('VAC', 'COUNT(DISTINCT %s)', ['VACANCY_ID']),
            ],
        ])->fetch();

        return [
            'count' => $row ? (int)$row['CNT'] : 0,
            'vacancies' => $row ? (int)$row['VAC'] : 0,
        ];
    }
}
