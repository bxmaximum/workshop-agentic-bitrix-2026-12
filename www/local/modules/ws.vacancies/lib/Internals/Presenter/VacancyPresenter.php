<?php

declare(strict_types=1);

namespace Ws\Vacancies\Internals\Presenter;

use Ws\Vacancies\Public\Dto\SectionDto;
use Ws\Vacancies\Public\Dto\VacancyDto;

/**
 * Единственная точка маппинга DTO в структуру $arResult для шаблона legacy:vacancies.
 * Сохраняет контракт экранирования GetFields()/GetProperties() (KEY / ~KEY) и логику result_modifier.php.
 */
final class VacancyPresenter
{
    private const NEW_DAYS = 3;

    /**
     * @param array<int, SectionDto> $sections
     * @return array<int, array<string, mixed>>
     */
    public function presentSections(array $sections, string $baseUrl, int $selectedSectionId): array
    {
        $result = [];
        foreach ($sections as $section) {
            $result[$section->id] = [
                'ID' => $section->id,
                'NAME' => htmlspecialcharsEx($section->name),
                'CODE' => htmlspecialcharsEx($section->code),
                'COUNT' => $section->count,
                'URL' => $this->buildUrl($baseUrl, [], ['section' => $section->id]),
                'SELECTED' => ($selectedSectionId === $section->id),
            ];
        }

        return $result;
    }

    /**
     * @param array<int, array<string, mixed>> $presentedSections
     * @return array<string, mixed>
     */
    public function presentItem(
        VacancyDto $dto,
        array $presentedSections,
        string $baseUrl,
        bool $isFavorite,
        bool $forList,
    ): array {
        $sectionName = '';
        $sectionUrl = '';
        if ($dto->sectionId > 0 && isset($presentedSections[$dto->sectionId])) {
            $sectionName = (string)$presentedSections[$dto->sectionId]['NAME'];
            $sectionUrl = (string)$presentedSections[$dto->sectionId]['URL'];
        } elseif ($dto->sectionName !== '') {
            $sectionName = htmlspecialcharsEx($dto->sectionName);
        }

        $tags = [];
        foreach ($dto->tags as $tag) {
            $tags[] = $forList ? htmlspecialcharsEx($tag) : $tag;
        }
        $tags = $this->prepareTags($tags);

        $previewEscaped = htmlspecialcharsEx($dto->previewText);
        if ($forList && mb_strlen($previewEscaped) > 220) {
            $previewEscaped = mb_substr($previewEscaped, 0, 217) . '...';
        }

        return [
            'ID' => $dto->id,
            'IBLOCK_ID' => $dto->iblockId,
            'NAME' => htmlspecialcharsEx($dto->name),
            '~NAME' => $dto->name,
            'CODE' => htmlspecialcharsEx($dto->code),
            '~CODE' => $dto->code,
            'IBLOCK_SECTION_ID' => $dto->sectionId,
            'PREVIEW_TEXT' => $previewEscaped,
            '~PREVIEW_TEXT' => $dto->previewText,
            'PREVIEW_TEXT_TYPE' => $dto->previewTextType,
            'DETAIL_TEXT' => htmlspecialcharsEx($dto->detailText),
            '~DETAIL_TEXT' => $dto->detailText,
            'DETAIL_TEXT_TYPE' => $dto->detailTextType,
            'ACTIVE_FROM' => $dto->activeFrom,
            'URL' => $this->vacancyUrl($dto->id, $dto->code, $baseUrl),
            'DATE_TEXT' => $this->daysAgo($dto->activeFrom),
            'DATE_FORMATTED' => $dto->activeFrom !== '' ? FormatDate('d.m.Y', MakeTimeStamp($dto->activeFrom)) : '',
            'CITY' => htmlspecialcharsEx($dto->city),
            'CITY_ID' => $dto->cityId,
            'EXPERIENCE' => htmlspecialcharsEx($dto->experience),
            'SALARY_FROM' => $dto->salaryFrom,
            'SALARY_TO' => $dto->salaryTo,
            'SALARY_TEXT' => $this->formatSalary($dto->salaryFrom, $dto->salaryTo),
            'HOT' => $dto->hot,
            'IS_NEW' => $this->isNew($dto->activeFrom),
            'CONTACT_EMAIL' => htmlspecialcharsEx($dto->contactEmail),
            'TAGS' => $tags,
            'SECTION_NAME' => $sectionName,
            'SECTION_URL' => $sectionUrl,
            'IS_FAVORITE' => $isFavorite,
            'VIEWS' => $dto->views,
            'VIEWS_FORMATTED' => $this->formatNumber($dto->views),
            'RESPONSES' => $dto->responseCount,
        ];
    }

    public function vacancyUrl(int $id, string $code, string $baseUrl = '/vacancies/'): string
    {
        if ($code !== '') {
            return $baseUrl . '?CODE=' . urlencode($code);
        }

        return $baseUrl . '?ID=' . $id;
    }

    /**
     * @param array<string, mixed> $current
     * @param array<string, mixed> $replace
     */
    public function buildUrl(string $baseUrl, array $current, array $replace = []): string
    {
        $params = [];
        foreach ($current as $k => $v) {
            if ($v === '' || $v === null || $v === 0 || $v === '0') {
                continue;
            }
            $params[$k] = $v;
        }
        foreach ($replace as $k => $v) {
            if ($v === '' || $v === null || $v === 0 || $v === '0') {
                unset($params[$k]);
            } else {
                $params[$k] = $v;
            }
        }

        return $params === [] ? $baseUrl : $baseUrl . '?' . http_build_query($params);
    }

    public function formatSalary(int $from, int $to, string $currency = '₽'): string
    {
        if ($from <= 0 && $to <= 0) {
            return 'по договорённости';
        }
        if ($from > 0 && $to > 0) {
            if ($from === $to) {
                return $this->formatNumber($from) . ' ' . $currency;
            }
            return 'от ' . $this->formatNumber($from) . ' до ' . $this->formatNumber($to) . ' ' . $currency;
        }
        if ($from > 0) {
            return 'от ' . $this->formatNumber($from) . ' ' . $currency;
        }

        return 'до ' . $this->formatNumber($to) . ' ' . $currency;
    }

    public function formatNumber(int $n): string
    {
        return number_format($n, 0, '.', ' ');
    }

    /**
     * Сохраняем баг №18: (time() - ts) < 3 * 86400 даёт бейдж «Новая» только при daysAgo <= 2.
     */
    private function isNew(string $activeFrom): bool
    {
        if ($activeFrom === '') {
            return false;
        }
        $ts = MakeTimeStamp($activeFrom);

        return $ts > 0 && (time() - $ts) < self::NEW_DAYS * 86400;
    }

    /**
     * @param list<string> $tags
     * @return list<string>
     */
    private function prepareTags(array $tags): array
    {
        $tags = array_unique(array_map('trim', $tags));
        usort($tags, static fn (string $a, string $b): int => strcasecmp($a, $b));

        return array_values($tags);
    }

    private function daysAgo(string $dateString): string
    {
        if ($dateString === '') {
            return '';
        }
        $ts = MakeTimeStamp($dateString);
        if ($ts <= 0) {
            return $dateString;
        }
        $today = mktime(0, 0, 0);
        $day = mktime(0, 0, 0, (int)date('n', $ts), (int)date('j', $ts), (int)date('Y', $ts));
        $diff = (int)(($today - $day) / 86400);
        if ($diff <= 0) {
            return 'сегодня';
        }
        if ($diff === 1) {
            return 'вчера';
        }
        if ($diff < 30) {
            return $diff . ' ' . $this->plural($diff, 'день', 'дня', 'дней') . ' назад';
        }

        return date('d.m.Y', $ts);
    }

    private function plural(int $n, string $one, string $two, string $five): string
    {
        $n = abs($n) % 100;
        $n1 = $n % 10;
        if ($n > 10 && $n < 20) {
            return $five;
        }
        if ($n1 > 1 && $n1 < 5) {
            return $two;
        }
        if ($n1 === 1) {
            return $one;
        }

        return $five;
    }
}
