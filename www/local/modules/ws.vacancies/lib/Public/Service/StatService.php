<?php

declare(strict_types=1);

namespace Ws\Vacancies\Public\Service;

use Ws\Vacancies\Internals\Repository\VacancyResponseRepository;
use Ws\Vacancies\Internals\Repository\VacancyStatRepository;

final class StatService
{
    public function __construct(
        private readonly VacancyStatRepository $statRepository,
        private readonly VacancyResponseRepository $responseRepository,
    ) {}

    public function getViews(int $vacancyId): int
    {
        return $this->statRepository->getViews($vacancyId);
    }

    /**
     * @param list<int> $vacancyIds
     * @return array<int, int>
     */
    public function getViewsMap(array $vacancyIds): array
    {
        return $this->statRepository->getViewsMap($vacancyIds);
    }

    public function registerView(int $vacancyId): void
    {
        $this->statRepository->incrementViews($vacancyId);
    }

    /**
     * @return array<int, int>
     */
    public function getPopularIds(int $limit = 5): array
    {
        return $this->statRepository->getTopPopularIds($limit);
    }

    public function getResponseCount(int $vacancyId): int
    {
        return $this->responseRepository->getValidCountByVacancyId($vacancyId);
    }

    /**
     * @param list<int> $vacancyIds
     * @return array<int, int>
     */
    public function getResponseCountMap(array $vacancyIds): array
    {
        return $this->responseRepository->getValidCountMap($vacancyIds);
    }

    public function getWeekResponseCount(int $vacancyId): int
    {
        return $this->responseRepository->getWeekCountIncludingSpam($vacancyId);
    }

    /**
     * @return array{count: int, vacancies: int}
     */
    public function getWeekSummary(): array
    {
        return $this->responseRepository->getWeekSummary();
    }
}
