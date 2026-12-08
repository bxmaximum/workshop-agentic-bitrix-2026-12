<?php

declare(strict_types=1);

namespace Ws\Vacancies\Public\Dto;

final readonly class VacancyFilterDto
{
    /**
     * @param list<int> $favoriteIds
     */
    public function __construct(
        public int $city = 0,
        public int $section = 0,
        public int $exp = 0,
        public int $salary = 0,
        public string $q = '',
        public bool $hot = false,
        public bool $fav = false,
        public array $favoriteIds = [],
        public string $sort = 'date',
        public int $page = 1,
        public int $pageSize = 5,
    ) {}
}
