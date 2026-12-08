<?php

declare(strict_types=1);

namespace Ws\Vacancies\Public\Service;

use Bitrix\Main\Application;
use Bitrix\Main\Error;
use Bitrix\Main\Result;
use Ws\Vacancies\Internals\Repository\VacancyResponseRepository;
use Ws\Vacancies\Public\Dto\VacancyResponseInputDto;

final class ResponseService
{
    private const SESSION_LAST_RESPONSE_KEY = 'LEGACY_LAST_RESPONSE';

    public function __construct(
        private readonly VacancyResponseRepository $responseRepository,
    ) {}

    public function create(VacancyResponseInputDto $dto): Result
    {
        return $this->responseRepository->create($dto);
    }

    public function validate(
        string $name,
        string $email,
        string $phone,
        string $message,
        int $timeoutSeconds = 60,
    ): Result {
        $result = new Result();

        // Сохраняем легаси-поведение: байтовый strlen для имени и порог < 10 для сообщения (баг №10)
        if (strlen($name) < 2) {
            $result->addError(new Error('Укажите имя', 'name'));
        }
        if (!(bool)preg_match('/^[^@\s]+@[^@\s]+\.[a-z]{2,}$/i', $email)) {
            $result->addError(new Error('Некорректный e-mail', 'email'));
        }
        if (strlen($phone) > 0) {
            $digits = (string)preg_replace('/[^0-9]/', '', $phone);
            if (strlen($digits) < 10 || strlen($digits) > 15) {
                $result->addError(new Error('Некорректный телефон', 'phone'));
            }
        }
        if (mb_strlen($message) < 10) {
            $result->addError(new Error('Напишите пару слов о себе', 'message'));
        }
        if ($this->isThrottled($timeoutSeconds)) {
            $result->addError(new Error('Вы уже отправляли отклик, подождите минуту', 'timeout'));
        }

        return $result;
    }

    public function isThrottled(int $timeoutSeconds): bool
    {
        if ($timeoutSeconds <= 0) {
            return false;
        }

        $last = (int)(Application::getInstance()->getSession()->get(self::SESSION_LAST_RESPONSE_KEY) ?? 0);

        return $last > 0 && (time() - $last) < $timeoutSeconds;
    }

    public function markSent(): void
    {
        Application::getInstance()->getSession()->set(self::SESSION_LAST_RESPONSE_KEY, time());
    }
}
