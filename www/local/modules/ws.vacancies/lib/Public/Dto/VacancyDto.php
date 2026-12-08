<?php

declare(strict_types=1);

namespace Ws\Vacancies\Public\Dto;

final readonly class VacancyDto
{
    /**
     * @param list<string> $tags
     */
    public function __construct(
        public int $id,
        public int $iblockId,
        public string $name,
        public string $code,
        public int $sectionId,
        public string $sectionName,
        public string $previewText,
        public string $previewTextType,
        public string $detailText,
        public string $detailTextType,
        public string $activeFrom,
        public int $cityId,
        public string $city,
        public int $experienceId,
        public string $experience,
        public int $salaryFrom,
        public int $salaryTo,
        public bool $hot,
        public string $contactEmail,
        public array $tags,
        public int $views = 0,
        public int $responseCount = 0,
    ) {}
}
