<?php

declare(strict_types=1);

namespace Ws\Vacancies\Internals\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;

final class LegacyVacancyStatTable extends DataManager
{
    public static function getTableName(): string
    {
        return 'legacy_vacancy_stat';
    }

    public static function getMap(): array
    {
        return [
            (new IntegerField('VACANCY_ID'))
                ->configurePrimary(),
            (new IntegerField('VIEWS'))
                ->configureRequired()
                ->configureDefaultValue(0),
            (new DatetimeField('LAST_VIEW'))
                ->configureNullable(),
        ];
    }
}
