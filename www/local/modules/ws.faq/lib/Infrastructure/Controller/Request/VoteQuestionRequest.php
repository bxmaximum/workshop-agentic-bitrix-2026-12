<?php

declare(strict_types=1);

namespace Ws\Faq\Infrastructure\Controller\Request;

use Bitrix\Main\HttpRequest;
use Bitrix\Main\Validation\Rule\InArray;
use Bitrix\Main\Validation\Rule\RegExp;
use Ws\Faq\Internals\Model\QuestionTable;
use Ws\Faq\Internals\Model\VoteTable;

final class VoteQuestionRequest
{
    public function __construct(
        #[RegExp(QuestionTable::CODE_PATTERN)]
        public readonly string $code,
        #[InArray(VoteTable::VALUES, strict: true)]
        public readonly string $value,
    ) {}

    public static function createFromRequest(HttpRequest $request): self
    {
        $code = $request->getPost('code');
        $value = $request->getPost('value');

        return new self(is_string($code) ? $code : '', is_string($value) ? $value : '');
    }
}
