<?php

declare(strict_types=1);

namespace Ws\Vacancies\Internals\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;
use Bitrix\Main\ORM\Fields\Validators\LengthValidator;

final class LegacyVacancyResponseTable extends DataManager
{
    public static function getTableName(): string
    {
        return 'legacy_vacancy_response';
    }

    public static function getMap(): array
    {
        return [
            (new IntegerField('ID'))
                ->configurePrimary()
                ->configureAutocomplete(),
            (new IntegerField('VACANCY_ID'))
                ->configureRequired(),
            (new IntegerField('USER_ID'))
                ->configureRequired()
                ->configureDefaultValue(0),
            (new StringField('NAME'))
                ->configureRequired()
                ->configureDefaultValue('')
                ->addValidator(new LengthValidator(min: 1, max: 100)),
            (new StringField('EMAIL'))
                ->configureRequired()
                ->configureDefaultValue('')
                ->addValidator(new LengthValidator(min: 1, max: 100)),
            (new StringField('PHONE'))
                ->configureDefaultValue('')
                ->addValidator(new LengthValidator(min: 0, max: 30)),
            (new TextField('MESSAGE'))
                ->configureNullable(),
            (new StringField('IP'))
                ->configureDefaultValue('')
                ->addValidator(new LengthValidator(min: 0, max: 45)),
            (new StringField('STATUS'))
                ->configureRequired()
                ->configureDefaultValue('NEW')
                ->addValidator(new LengthValidator(min: 1, max: 10)),
            (new DatetimeField('CREATED'))
                ->configureRequired(),
        ];
    }
}
