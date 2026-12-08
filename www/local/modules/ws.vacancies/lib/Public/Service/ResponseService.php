<?php

declare(strict_types=1);

namespace Ws\Vacancies\Public\Service;

use Bitrix\Main\Result;
use Ws\Vacancies\Internals\Repository\VacancyResponseRepository;
use Ws\Vacancies\Public\Dto\VacancyResponseInputDto;

final class ResponseService
{
    public function __construct(
        private readonly VacancyResponseRepository $responseRepository,
    ) {}

    public function create(VacancyResponseInputDto $dto): Result
    {
        return $this->responseRepository->create($dto);
    }
}
