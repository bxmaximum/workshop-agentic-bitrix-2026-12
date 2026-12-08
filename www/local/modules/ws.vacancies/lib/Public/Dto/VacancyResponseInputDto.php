<?php

declare(strict_types=1);

namespace Ws\Vacancies\Public\Dto;

final readonly class VacancyResponseInputDto
{
    public function __construct(
        public int $vacancyId,
        public int $userId,
        public string $name,
        public string $email,
        public string $phone,
        public string $message,
        public string $ip,
    ) {}
}
