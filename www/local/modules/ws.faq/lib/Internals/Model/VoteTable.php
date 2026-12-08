<?php

declare(strict_types=1);

namespace Ws\Faq\Internals\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields;
use Bitrix\Main\ORM\Fields\Validators\LengthValidator;
use Bitrix\Main\Type\DateTime;

final class VoteTable extends DataManager
{
    public const VALUES = ['Y', 'N'];

    public static function getTableName(): string
    {
        return 'ws_faq_vote';
    }

    public static function getMap(): array
    {
        return [
            (new Fields\IntegerField('ID'))->configurePrimary()->configureAutocomplete(),
            (new Fields\IntegerField('QUESTION_ID'))->configureRequired(),
            (new Fields\EnumField('VALUE'))->configureValues(self::VALUES)->configureRequired(),
            (new Fields\IntegerField('USER_ID'))->configureNullable(),
            (new Fields\StringField('VOTER_KEY'))->configureRequired()->configureSize(80)
                ->addValidator(new LengthValidator(null, 80)),
            (new Fields\DatetimeField('DATE_CREATE'))->configureDefaultValue(static fn () => new DateTime()),
        ];
    }
}
