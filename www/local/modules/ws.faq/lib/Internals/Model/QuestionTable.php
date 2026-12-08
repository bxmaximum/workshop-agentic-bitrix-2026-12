<?php

declare(strict_types=1);

namespace Ws\Faq\Internals\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields;
use Bitrix\Main\ORM\Fields\Validators\LengthValidator;
use Bitrix\Main\ORM\Fields\Validators\RegExpValidator;
use Bitrix\Main\Type\DateTime;

final class QuestionTable extends DataManager
{
    public const CODE_PATTERN = '/\A[a-z0-9-]{1,64}\z/';

    public static function getTableName(): string
    {
        return 'ws_faq_question';
    }

    public static function getMap(): array
    {
        return [
            (new Fields\IntegerField('ID'))->configurePrimary()->configureAutocomplete(),
            (new Fields\StringField('CODE'))->configureRequired()->configureSize(64)
                ->addValidator(new RegExpValidator(self::CODE_PATTERN)),
            (new Fields\StringField('QUESTION'))->configureRequired()->configureSize(500)
                ->addValidator(new LengthValidator(null, 500)),
            (new Fields\TextField('ANSWER'))->configureRequired(),
            (new Fields\BooleanField('ACTIVE'))->configureValues('N', 'Y')->configureDefaultValue('Y'),
            (new Fields\IntegerField('SORT'))->configureDefaultValue(500),
            (new Fields\IntegerField('USEFUL_Y'))->configureDefaultValue(0),
            (new Fields\IntegerField('USEFUL_N'))->configureDefaultValue(0),
            (new Fields\DatetimeField('DATE_CREATE'))->configureDefaultValue(static fn () => new DateTime()),
            (new Fields\DatetimeField('DATE_MODIFY'))->configureDefaultValue(static fn () => new DateTime()),
        ];
    }
}
