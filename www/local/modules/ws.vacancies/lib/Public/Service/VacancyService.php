<?php

declare(strict_types=1);

namespace Ws\Vacancies\Public\Service;

use Ws\Vacancies\Internals\Repository\VacancyRepository;
use Ws\Vacancies\Public\Dto\SectionDto;
use Ws\Vacancies\Public\Dto\VacancyDto;
use Ws\Vacancies\Public\Dto\VacancyFilterDto;
use Ws\Vacancies\Public\Dto\VacancyListDto;

final class VacancyService
{
    public function __construct(
        private readonly VacancyRepository $vacancyRepository,
        private readonly StatService $statService,
    ) {}

    public function getIblockId(string $code = 'VACANCIES'): int
    {
        return $this->vacancyRepository->getIblockId($code);
    }

    /**
     * @return array<int, array{ID: int, VALUE: string, XML_ID: string, SORT: int}>
     */
    public function getEnumList(int $iblockId, string $propertyCode): array
    {
        return $this->vacancyRepository->getEnumList($iblockId, $propertyCode);
    }

    /**
     * @return array<int, string>
     */
    public function getCities(int $iblockId): array
    {
        $cities = [];
        foreach ($this->getEnumList($iblockId, 'CITY') as $id => $item) {
            $cities[$id] = $item['VALUE'];
        }

        return $cities;
    }

    /**
     * @return array<int, string>
     */
    public function getExperienceList(int $iblockId): array
    {
        $list = [];
        foreach ($this->getEnumList($iblockId, 'EXPERIENCE') as $id => $item) {
            $list[$id] = $item['VALUE'];
        }

        return $list;
    }

    /**
     * @return array<int, SectionDto>
     */
    public function getSectionsWithCounts(int $iblockId): array
    {
        return $this->vacancyRepository->getActiveSectionsWithCounts($iblockId);
    }

    public function existsActive(int $id, bool $checkActiveDate = false): bool
    {
        return $this->vacancyRepository->existsActive($id, $checkActiveDate);
    }

    public function findActive(?int $id = null, ?string $code = null): ?VacancyDto
    {
        return $this->vacancyRepository->findActive($id, $code);
    }

    public function findByIdRaw(int $id): ?VacancyDto
    {
        return $this->vacancyRepository->findByIdRaw($id);
    }

    public function getList(VacancyFilterDto $filter): VacancyListDto
    {
        $raw = $this->vacancyRepository->findList($filter);
        $ids = array_map(static fn (VacancyDto $dto): int => $dto->id, $raw['items']);

        $viewsMap = $this->statService->getViewsMap($ids);
        $responsesMap = $this->statService->getResponseCountMap($ids);

        $enriched = [];
        foreach ($raw['items'] as $dto) {
            $enriched[] = new VacancyDto(
                id: $dto->id,
                iblockId: $dto->iblockId,
                name: $dto->name,
                code: $dto->code,
                sectionId: $dto->sectionId,
                sectionName: $dto->sectionName,
                previewText: $dto->previewText,
                previewTextType: $dto->previewTextType,
                detailText: $dto->detailText,
                detailTextType: $dto->detailTextType,
                activeFrom: $dto->activeFrom,
                cityId: $dto->cityId,
                city: $dto->city,
                experienceId: $dto->experienceId,
                experience: $dto->experience,
                salaryFrom: $dto->salaryFrom,
                salaryTo: $dto->salaryTo,
                hot: $dto->hot,
                contactEmail: $dto->contactEmail,
                tags: $dto->tags,
                views: $viewsMap[$dto->id] ?? 0,
                responseCount: $responsesMap[$dto->id] ?? 0,
            );
        }

        // Сохраняем баг №1: sort=views сортирует только 5 элементов текущей страницы в памяти PHP
        if ($filter->sort === 'views' && count($enriched) > 1) {
            usort($enriched, static function (VacancyDto $a, VacancyDto $b): int {
                if ($a->views === $b->views) {
                    return $b->id <=> $a->id;
                }

                return $b->views <=> $a->views;
            });
        }

        return new VacancyListDto(
            items: $enriched,
            total: $raw['total'],
            pages: $raw['pages'],
            page: $raw['page'],
            pageSize: max(1, min(50, $filter->pageSize)),
        );
    }

    /**
     * @return list<VacancyDto>
     */
    public function getRelated(VacancyDto $vacancy, int $limit): array
    {
        $related = $this->vacancyRepository->findRelated(
            vacancyId: $vacancy->id,
            sectionId: $vacancy->sectionId,
            cityId: $vacancy->cityId,
            limit: $limit,
        );

        $ids = array_map(static fn (VacancyDto $dto): int => $dto->id, $related);
        $viewsMap = $this->statService->getViewsMap($ids);

        $enriched = [];
        foreach ($related as $dto) {
            $enriched[] = new VacancyDto(
                id: $dto->id,
                iblockId: $dto->iblockId,
                name: $dto->name,
                code: $dto->code,
                sectionId: $dto->sectionId,
                sectionName: $dto->sectionName,
                previewText: $dto->previewText,
                previewTextType: $dto->previewTextType,
                detailText: $dto->detailText,
                detailTextType: $dto->detailTextType,
                activeFrom: $dto->activeFrom,
                cityId: $dto->cityId,
                city: $dto->city,
                experienceId: $dto->experienceId,
                experience: $dto->experience,
                salaryFrom: $dto->salaryFrom,
                salaryTo: $dto->salaryTo,
                hot: $dto->hot,
                contactEmail: $dto->contactEmail,
                tags: $dto->tags,
                views: $viewsMap[$dto->id] ?? 0,
                responseCount: 0,
            );
        }

        return $enriched;
    }

    /**
     * @return list<VacancyDto>
     */
    public function getPopular(int $limit, int $excludeId = 0): array
    {
        // Сохраняем баг: запрашиваем limit (или limit + 1 для детальной) из статистики до фильтра по активности
        $fetchLimit = $excludeId > 0 ? $limit + 1 : $limit;
        $popularIds = $this->statService->getPopularIds($fetchLimit);

        return $this->vacancyRepository->findActiveByPopularOrder($popularIds, $limit, $excludeId);
    }
}
