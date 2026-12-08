<?php

declare(strict_types=1);

namespace Ws\Vacancies\Public\Service;

use Ws\Vacancies\Public\Dto\VacancyDto;

final class SidebarService
{
    public function __construct(
        private readonly VacancyService $vacancyService,
        private readonly StatService $statService,
    ) {}

    /**
     * @return array{popular: list<VacancyDto>, weekSummary: array{count: int, vacancies: int}}
     */
    public function getForList(bool $showPopular, int $popularCount): array
    {
        return [
            'popular' => $showPopular ? $this->vacancyService->getPopular($popularCount) : [],
            'weekSummary' => $this->statService->getWeekSummary(),
        ];
    }

    /**
     * @return array{related: list<VacancyDto>, popular: list<VacancyDto>}
     */
    public function getForDetail(VacancyDto $vacancy, int $relatedCount, bool $showPopular, int $popularCount): array
    {
        return [
            'related' => $this->vacancyService->getRelated($vacancy, $relatedCount),
            'popular' => $showPopular ? $this->vacancyService->getPopular($popularCount, $vacancy->id) : [],
        ];
    }
}
