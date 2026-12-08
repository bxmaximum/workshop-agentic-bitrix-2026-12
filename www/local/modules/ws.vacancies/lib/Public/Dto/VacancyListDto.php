<?php

declare(strict_types=1);

namespace Ws\Vacancies\Public\Dto;

final readonly class VacancyListDto
{
    /**
     * @param list<VacancyDto> $items
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $pages,
        public int $page,
        public int $pageSize,
    ) {}
}
