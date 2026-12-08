<?php

declare(strict_types=1);

namespace Ws\Faq\Public\Service;

use Bitrix\Main\DB\Connection;
use Bitrix\Main\DB\DuplicateEntryException;
use Bitrix\Main\DB\SqlExpression;
use Bitrix\Main\Error;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Result;
use Bitrix\Main\Type\DateTime;
use Bitrix\Main\UI\PageNavigation;
use Ws\Faq\Internals\Model\QuestionTable;
use Ws\Faq\Internals\Model\VoteTable;

Loc::loadMessages(__FILE__);

final class QuestionService
{
    public const ERROR_VOTE_INVALID = 'WS_FAQ_VOTE_INVALID';

    private const ERROR_NOT_FOUND = 'WS_FAQ_QUESTION_NOT_FOUND';
    private const ERROR_ALREADY_VOTED = 'WS_FAQ_ALREADY_VOTED';
    private const ITEM_FIELDS = ['ID', 'CODE', 'QUESTION', 'ANSWER', 'SORT', 'USEFUL_Y', 'USEFUL_N'];

    public function listActive(PageNavigation $nav): Result
    {
        $filter = ['=ACTIVE' => 'Y'];
        $total = QuestionTable::getCount($filter);
        $nav->setRecordCount($total);

        $items = [];
        if ($nav->getCurrentPage() <= $nav->getPageCount()) {
            $rows = QuestionTable::query()
                ->setSelect(self::ITEM_FIELDS)
                ->setFilter($filter)
                ->setOrder(['SORT' => 'ASC', 'ID' => 'ASC'])
                ->setOffset($nav->getOffset())
                ->setLimit($nav->getLimit())
                ->fetchAll();

            $items = array_map(self::mapItem(...), $rows);
        }

        return (new Result())->setData(['items' => $items, 'total' => $total]);
    }

    public function getActiveByCode(string $code): Result
    {
        if (!preg_match(QuestionTable::CODE_PATTERN, $code)) {
            return self::failure(self::ERROR_NOT_FOUND);
        }

        $row = QuestionTable::query()
            ->setSelect(self::ITEM_FIELDS)
            ->where('CODE', $code)
            ->where('ACTIVE', 'Y')
            ->fetch();

        return $row
            ? (new Result())->setData(['item' => self::mapItem($row)])
            : self::failure(self::ERROR_NOT_FOUND);
    }

    public function vote(string $code, string $value, string $voterKey, ?int $userId): Result
    {
        if (!preg_match(QuestionTable::CODE_PATTERN, $code) || !in_array($value, VoteTable::VALUES, true)) {
            return self::failure(self::ERROR_VOTE_INVALID);
        }

        $connection = QuestionTable::getEntity()->getConnection();
        $connection->startTransaction();
        try {
            $result = $this->recordVote($connection, $code, $value, $voterKey, $userId);
        } catch (DuplicateEntryException) {
            $connection->rollbackTransaction();
            return self::failure(self::ERROR_ALREADY_VOTED);
        } catch (\Throwable $exception) {
            $connection->rollbackTransaction();
            throw $exception;
        }
        $connection->commitTransaction();

        return $result;
    }

    private function recordVote(
        Connection $connection,
        string $code,
        string $value,
        string $voterKey,
        ?int $userId,
    ): Result {
        $counter = $value === 'Y' ? 'USEFUL_Y' : 'USEFUL_N';
        // Блокировка вопроса сохраняет его активным до записи голоса и счётчика.
        $question = $connection->query(new SqlExpression(
            'SELECT ?#, ?# FROM ?# WHERE ?# = ? AND ?# = ? FOR UPDATE',
            'ID',
            $counter,
            QuestionTable::getTableName(),
            'CODE',
            $code,
            'ACTIVE',
            'Y',
        ))->fetch();
        if (!$question) {
            return self::failure(self::ERROR_NOT_FOUND);
        }
        $questionId = (int)$question['ID'];

        $previousVote = VoteTable::query()
            ->setSelect(['ID'])
            ->where('QUESTION_ID', $questionId)
            ->where('VOTER_KEY', $voterKey)
            ->fetch();
        if ($previousVote) {
            return self::failure(self::ERROR_ALREADY_VOTED);
        }

        $insert = VoteTable::add([
            'QUESTION_ID' => $questionId,
            'VALUE' => $value,
            'USER_ID' => $userId,
            'VOTER_KEY' => $voterKey,
        ]);
        if (!$insert->isSuccess()) {
            throw new \RuntimeException('Could not save the FAQ vote: ' . implode(', ', $insert->getErrorMessages()));
        }

        $update = QuestionTable::update($questionId, [
            $counter => new SqlExpression('?# + 1', $counter),
            'DATE_MODIFY' => new DateTime(),
        ]);
        if (!$update->isSuccess() || $update->getAffectedRowsCount() !== 1) {
            throw new \RuntimeException('Could not increment the FAQ vote counter.');
        }

        $row = QuestionTable::query()
            ->setSelect(self::ITEM_FIELDS)
            ->where('ID', $questionId)
            ->fetch();
        if (!$row || (int)$row[$counter] !== (int)$question[$counter] + 1) {
            throw new \RuntimeException('Could not verify the FAQ vote counter increment.');
        }

        return (new Result())->setData(['item' => self::mapItem($row), 'value' => $value]);
    }

    private static function failure(string $code): Result
    {
        return (new Result())->addError(new Error(Loc::getMessage($code) ?? $code, $code));
    }

    private static function mapItem(array $row): array
    {
        return [
            'id' => (int)$row['ID'],
            'code' => $row['CODE'],
            'question' => $row['QUESTION'],
            'answer' => $row['ANSWER'],
            'sort' => (int)$row['SORT'],
            'usefulY' => (int)$row['USEFUL_Y'],
            'usefulN' => (int)$row['USEFUL_N'],
        ];
    }
}
