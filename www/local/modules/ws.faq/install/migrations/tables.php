<?php

declare(strict_types=1);

use Bitrix\Main\UpdateSystem\Migration\ConfigFactory;
use Bitrix\Main\UpdateSystem\Migration\Context;
use Bitrix\Main\UpdateSystem\Migration\CreateTableBuilder;
use Bitrix\Main\UpdateSystem\Migration\Table;

// Установка и удаление в одном PHP-процессе получают свой режим миграции.
$context = new Context(ConfigFactory::getConfig());

(new Table('ws_faq_question', $context))->create(static function (CreateTableBuilder $table): void {
    $table->addId();
    $columns = $table->addColumn();
    $columns->varchar('CODE', 64)->notNull();
    $columns->varchar('QUESTION', 500)->notNull();
    $columns->text('ANSWER')->notNull();
    $columns->char('ACTIVE', 1)->notNull()->default('Y');
    $columns->int('SORT')->notNull()->default('500');
    $columns->int('USEFUL_Y')->notNull()->default('0');
    $columns->int('USEFUL_N')->notNull()->default('0');
    $columns->datetime('DATE_CREATE')->notNull();
    $columns->datetime('DATE_MODIFY')->notNull();

    $table->addUniqueIndex('ux_ws_faq_question_code', ['CODE']);
    $table->addIndex('ix_ws_faq_question_active_sort', ['ACTIVE', 'SORT', 'ID']);
});

(new Table('ws_faq_vote', $context))->create(static function (CreateTableBuilder $table): void {
    $table->addId();
    $columns = $table->addColumn();
    $columns->int('QUESTION_ID')->notNull();
    $columns->char('VALUE', 1)->notNull();
    $columns->int('USER_ID');
    $columns->varchar('VOTER_KEY', 80)->notNull();
    $columns->datetime('DATE_CREATE')->notNull();

    $table->addUniqueIndex('ux_ws_faq_vote_question_voter', ['QUESTION_ID', 'VOTER_KEY']);
    $table->addIndex('ix_ws_faq_vote_question', ['QUESTION_ID']);
});
