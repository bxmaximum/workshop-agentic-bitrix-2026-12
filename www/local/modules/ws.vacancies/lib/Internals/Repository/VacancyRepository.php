<?php

declare(strict_types=1);

namespace Ws\Vacancies\Internals\Repository;

use Bitrix\Iblock\Elements\ElementVacancyTable;
use Bitrix\Iblock\IblockTable;
use Bitrix\Iblock\PropertyEnumerationTable;
use Bitrix\Iblock\PropertyTable;
use Bitrix\Iblock\SectionTable;
use Bitrix\Main\Loader;
use Bitrix\Main\ORM\Entity;
use Bitrix\Main\ORM\Fields\ExpressionField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\Relations\Reference;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Query\Filter\ConditionTree;
use Bitrix\Main\ORM\Query\Join;
use Bitrix\Main\ORM\Query\Query;
use Bitrix\Main\Type\DateTime;
use Ws\Vacancies\Internals\Model\LegacyVacancyStatTable;
use Ws\Vacancies\Public\Dto\SectionDto;
use Ws\Vacancies\Public\Dto\VacancyDto;
use Ws\Vacancies\Public\Dto\VacancyFilterDto;

final class VacancyRepository
{
    private const IBLOCK_CODE = 'VACANCIES';
    private const IBLOCK_TYPE = 'legacy';

    /** @var array<string, int> */
    private array $iblockIdCache = [];

    /** @var array<string, array<int, array{ID: int, VALUE: string, XML_ID: string, SORT: int}>> */
    private array $enumCache = [];

    private ?int $tagsPropertyId = null;

    /** @var class-string<\Bitrix\Main\ORM\Data\DataManager>|null */
    private ?string $multiValueDataClass = null;

    public function __construct()
    {
        Loader::requireModule('iblock');
    }

    public function getIblockId(string $code = self::IBLOCK_CODE): int
    {
        if (isset($this->iblockIdCache[$code])) {
            return $this->iblockIdCache[$code];
        }

        $row = IblockTable::getList([
            'select' => ['ID'],
            'filter' => ['=CODE' => $code, '=IBLOCK_TYPE_ID' => self::IBLOCK_TYPE],
            'limit' => 1,
        ])->fetch();

        if (!$row) {
            $row = IblockTable::getList([
                'select' => ['ID'],
                'filter' => ['=CODE' => $code],
                'limit' => 1,
            ])->fetch();
        }

        $id = $row ? (int)$row['ID'] : 0;
        $this->iblockIdCache[$code] = $id;

        return $id;
    }

    /**
     * @return array<int, array{ID: int, VALUE: string, XML_ID: string, SORT: int}>
     */
    public function getEnumList(int $iblockId, string $propertyCode): array
    {
        $cacheKey = $iblockId . ':' . $propertyCode;
        if (isset($this->enumCache[$cacheKey])) {
            return $this->enumCache[$cacheKey];
        }

        $prop = PropertyTable::getList([
            'select' => ['ID'],
            'filter' => ['=IBLOCK_ID' => $iblockId, '=CODE' => $propertyCode],
            'limit' => 1,
        ])->fetch();

        if (!$prop) {
            return $this->enumCache[$cacheKey] = [];
        }

        $result = [];
        $rows = PropertyEnumerationTable::getList([
            'select' => ['ID', 'VALUE', 'XML_ID', 'SORT'],
            'filter' => ['=PROPERTY_ID' => (int)$prop['ID']],
            'order' => ['SORT' => 'ASC', 'VALUE' => 'ASC'],
        ]);
        while ($row = $rows->fetch()) {
            $id = (int)$row['ID'];
            $result[$id] = [
                'ID' => $id,
                'VALUE' => (string)$row['VALUE'],
                'XML_ID' => (string)$row['XML_ID'],
                'SORT' => (int)$row['SORT'],
            ];
        }

        return $this->enumCache[$cacheKey] = $result;
    }

    /**
     * @return array<int, SectionDto>
     */
    public function getActiveSectionsWithCounts(int $iblockId): array
    {
        $counts = [];
        $countQuery = ElementVacancyTable::query()
            ->setSelect(['IBLOCK_SECTION_ID', 'CNT'])
            ->registerRuntimeField(new ExpressionField('CNT', 'COUNT(*)'))
            ->where('IBLOCK_ID', $iblockId)
            ->where('ACTIVE', 'Y')
            ->where($this->buildActiveDateFilter())
            ->addGroup('IBLOCK_SECTION_ID');

        $countRows = $countQuery->exec();
        while ($row = $countRows->fetch()) {
            $counts[(int)$row['IBLOCK_SECTION_ID']] = (int)$row['CNT'];
        }

        $sections = [];
        $rows = SectionTable::getList([
            'select' => ['ID', 'NAME', 'CODE', 'SORT'],
            'filter' => [
                '=IBLOCK_ID' => $iblockId,
                '=ACTIVE' => 'Y',
                '=GLOBAL_ACTIVE' => 'Y',
            ],
            'order' => ['SORT' => 'ASC', 'NAME' => 'ASC'],
        ]);
        while ($row = $rows->fetch()) {
            $id = (int)$row['ID'];
            $sections[$id] = new SectionDto(
                id: $id,
                name: (string)$row['NAME'],
                code: (string)$row['CODE'],
                count: $counts[$id] ?? 0,
            );
        }

        return $sections;
    }

    public function existsActive(int $id, bool $checkActiveDate = false): bool
    {
        if ($id <= 0) {
            return false;
        }

        $query = ElementVacancyTable::query()
            ->setSelect(['ID'])
            ->where('ID', $id)
            ->where('ACTIVE', 'Y')
            ->setLimit(1);

        if ($checkActiveDate) {
            $query->where($this->buildActiveDateFilter());
        }

        return (bool)$query->exec()->fetch();
    }

    public function findActive(?int $id = null, ?string $code = null): ?VacancyDto
    {
        $query = $this->createBaseQuery()
            ->where('ACTIVE', 'Y')
            ->where($this->buildActiveDateFilter())
            ->setLimit(1);

        if ($id !== null && $id > 0) {
            $query->where('ID', $id);
        } elseif ($code !== null && $code !== '') {
            $query->where('CODE', $code);
        } else {
            return null;
        }

        $row = $query->exec()->fetch();
        if (!$row) {
            return null;
        }

        $tagsMap = $this->fetchTagsMap([(int)$row['ID']]);

        return $this->hydrateRow($row, $tagsMap[(int)$row['ID']] ?? []);
    }

    public function findByIdRaw(int $id): ?VacancyDto
    {
        if ($id <= 0) {
            return null;
        }

        $row = $this->createBaseQuery()
            ->where('ID', $id)
            ->setLimit(1)
            ->exec()
            ->fetch();

        if (!$row) {
            return null;
        }

        $tagsMap = $this->fetchTagsMap([(int)$row['ID']]);

        return $this->hydrateRow($row, $tagsMap[(int)$row['ID']] ?? []);
    }

    /**
     * @return array{items: list<VacancyDto>, total: int, pages: int, page: int}
     */
    public function findList(VacancyFilterDto $filter): array
    {
        $where = $this->buildListFilter($filter);

        $total = (int)ElementVacancyTable::query()
            ->where($where)
            ->queryCountTotal();

        $pageSize = max(1, min(50, $filter->pageSize));
        $pages = $total > 0 ? (int)ceil($total / $pageSize) : 1;
        // Сохраняем баг №7: page больше максимума зажимается к последней странице
        $page = min(max(1, $filter->page), $pages);

        $listQuery = $this->createBaseQuery()
            ->where($where);

        if ($filter->sort === 'views') {
            // Фикс бага №1 + находка ревью (cp-10): глобальная сортировка в SQL до LIMIT/OFFSET;
            // LEFT JOIN + IFNULL(STAT.VIEWS, 0) уравнивает вакансию без строки статистики с 0 просмотров.
            $listQuery
                ->registerRuntimeField(
                    new Reference(
                        'STAT',
                        LegacyVacancyStatTable::class,
                        Join::on('this.ID', 'ref.VACANCY_ID'),
                        ['join_type' => Join::TYPE_LEFT],
                    )
                )
                ->registerRuntimeField(
                    new ExpressionField('VIEWS_SORT', 'IFNULL(%s, 0)', ['STAT.VIEWS'])
                );
            $order = ['VIEWS_SORT' => 'DESC', 'ID' => 'DESC'];
        } else {
            $order = match ($filter->sort) {
                'salary' => ['SALARY_FROM.VALUE' => 'DESC', 'ID' => 'DESC'],
                'name' => ['NAME' => 'ASC', 'ID' => 'DESC'],
                default => ['ACTIVE_FROM' => 'DESC', 'ID' => 'DESC'],
            };
        }

        $rows = $listQuery
            ->setOrder($order)
            ->setLimit($pageSize)
            ->setOffset(($page - 1) * $pageSize)
            ->exec()
            ->fetchAll();

        $ids = array_map(static fn (array $r): int => (int)$r['ID'], $rows);
        $tagsMap = $this->fetchTagsMap($ids);

        $items = [];
        foreach ($rows as $row) {
            $items[] = $this->hydrateRow($row, $tagsMap[(int)$row['ID']] ?? []);
        }

        return [
            'items' => $items,
            'total' => $total,
            'pages' => $pages,
            'page' => $page,
        ];
    }

    /**
     * Сохраняем баг №3: при нехватке похожих в разделе добираем из чужих разделов по CITY.
     *
     * @return list<VacancyDto>
     */
    public function findRelated(int $vacancyId, int $sectionId, int $cityId, int $limit): array
    {
        $items = [];
        $exclude = [$vacancyId];

        if ($sectionId > 0) {
            $rows = $this->createBaseQuery()
                ->where('ACTIVE', 'Y')
                ->where($this->buildActiveDateFilter())
                ->where('IBLOCK_SECTION_ID', $sectionId)
                ->whereNotIn('ID', $exclude)
                ->setOrder(['ACTIVE_FROM' => 'DESC', 'ID' => 'DESC'])
                ->setLimit($limit)
                ->exec()
                ->fetchAll();

            foreach ($rows as $row) {
                $exclude[] = (int)$row['ID'];
                $items[] = $this->hydrateRow($row, []);
            }
        }

        if (count($items) < $limit && $cityId > 0) {
            $rows = $this->createBaseQuery()
                ->where('ACTIVE', 'Y')
                ->where($this->buildActiveDateFilter())
                ->where('CITY.VALUE', $cityId)
                ->whereNotIn('ID', $exclude)
                ->setOrder(['ACTIVE_FROM' => 'DESC', 'ID' => 'DESC'])
                ->setLimit($limit - count($items))
                ->exec()
                ->fetchAll();

            foreach ($rows as $row) {
                $items[] = $this->hydrateRow($row, []);
            }
        }

        return $items;
    }

    /**
     * @param array<int, int> $idToViews VACANCY_ID => VIEWS
     * @return list<VacancyDto>
     */
    public function findActiveByPopularOrder(array $idToViews, int $limit, int $excludeId = 0): array
    {
        $ids = array_values(array_filter(
            array_map('intval', array_keys($idToViews)),
            static fn (int $id): bool => $id > 0 && $id !== $excludeId,
        ));

        if ($ids === []) {
            return [];
        }

        $rows = $this->createBaseQuery()
            ->whereIn('ID', $ids)
            ->where('ACTIVE', 'Y')
            ->exec()
            ->fetchAll();

        $byId = [];
        foreach ($rows as $row) {
            $byId[(int)$row['ID']] = $row;
        }

        $result = [];
        foreach ($idToViews as $popularId => $views) {
            $popularId = (int)$popularId;
            if ($popularId === $excludeId || !isset($byId[$popularId])) {
                continue;
            }
            $dto = $this->hydrateRow($byId[$popularId], [], (int)$views);
            $result[] = $dto;
            if (count($result) >= $limit) {
                break;
            }
        }

        return $result;
    }

    private function createBaseQuery(): Query
    {
        return ElementVacancyTable::query()
            ->setSelect([
                'ID',
                'IBLOCK_ID',
                'NAME',
                'CODE',
                'IBLOCK_SECTION_ID',
                'SECTION_NAME' => 'IBLOCK_SECTION.NAME',
                'PREVIEW_TEXT',
                'PREVIEW_TEXT_TYPE',
                'DETAIL_TEXT',
                'DETAIL_TEXT_TYPE',
                'ACTIVE_FROM',
                'CITY_ID' => 'CITY.VALUE',
                'CITY_NAME' => 'CITY.ITEM.VALUE',
                'EXP_ID' => 'EXPERIENCE.VALUE',
                'EXP_NAME' => 'EXPERIENCE.ITEM.VALUE',
                'SALARY_FROM_VAL' => 'SALARY_FROM.VALUE',
                'SALARY_TO_VAL' => 'SALARY_TO.VALUE',
                'HOT_VAL' => 'HOT.VALUE',
                'CONTACT_EMAIL_VAL' => 'CONTACT_EMAIL.VALUE',
            ]);
    }

    private function buildActiveDateFilter(): ConditionTree
    {
        $now = new DateTime();

        return Query::filter()
            ->where(
                Query::filter()->logic('or')
                    ->whereNull('ACTIVE_FROM')
                    ->where('ACTIVE_FROM', '<=', $now)
            )
            ->where(
                Query::filter()->logic('or')
                    ->whereNull('ACTIVE_TO')
                    ->where('ACTIVE_TO', '>=', $now)
            );
    }

    private function buildListFilter(VacancyFilterDto $filter): ConditionTree
    {
        $where = Query::filter()
            ->where('ACTIVE', 'Y')
            ->where($this->buildActiveDateFilter());

        if ($filter->city > 0) {
            $where->where('CITY.VALUE', $filter->city);
        }
        if ($filter->section > 0) {
            $where->where('IBLOCK_SECTION_ID', $filter->section);
        }
        if ($filter->exp > 0) {
            $where->where('EXPERIENCE.VALUE', $filter->exp);
        }
        if ($filter->salary > 0) {
            // Сохраняем баг №8: фильтр только по SALARY_FROM, SALARY_TO игнорируется
            $where->where('SALARY_FROM.VALUE', '>=', $filter->salary);
        }
        if ($filter->hot) {
            $where->whereNotNull('HOT.VALUE')->where('HOT.VALUE', '!=', '');
        }
        if ($filter->fav) {
            $favIds = $filter->favoriteIds !== [] ? $filter->favoriteIds : [0];
            $where->whereIn('ID', $favIds);
        }
        if ($filter->q !== '') {
            // Сохраняем баг №9: поиск по NAME, PREVIEW_TEXT и множественному TAGS без размножения строк
            $tagMatchIds = $this->findIdsByTagLike($filter->q);
            $qTree = Query::filter()->logic('or')
                ->whereLike('NAME', '%' . $filter->q . '%')
                ->whereLike('PREVIEW_TEXT', '%' . $filter->q . '%');

            if ($tagMatchIds !== []) {
                $qTree->whereIn('ID', $tagMatchIds);
            }

            $where->where($qTree);
        }

        return $where;
    }

    /**
     * Поиск ID элементов по множественному свойству TAGS через таблицу множественных свойств инфоблока
     * (в ElementTable есть одноимённая скалярная колонка TAGS, затеняющая PropertyReference).
     *
     * @return list<int>
     */
    private function findIdsByTagLike(string $q): array
    {
        $propId = $this->getTagsPropertyId();
        if ($propId <= 0) {
            return [];
        }

        $dataClass = $this->getMultiValueDataClass();
        $rows = $dataClass::query()
            ->setSelect(['IBLOCK_ELEMENT_ID'])
            ->where('IBLOCK_PROPERTY_ID', $propId)
            ->whereLike('VALUE', '%' . $q . '%')
            ->addGroup('IBLOCK_ELEMENT_ID')
            ->exec()
            ->fetchAll();

        return array_map(static fn (array $r): int => (int)$r['IBLOCK_ELEMENT_ID'], $rows);
    }

    /**
     * Пакетная загрузка множественного свойства TAGS одним запросом (без N+1).
     *
     * @param list<int> $ids
     * @return array<int, list<string>>
     */
    private function fetchTagsMap(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $map = array_fill_keys($ids, []);
        $propId = $this->getTagsPropertyId();
        if ($propId <= 0) {
            return $map;
        }

        $dataClass = $this->getMultiValueDataClass();
        $rows = $dataClass::query()
            ->setSelect(['IBLOCK_ELEMENT_ID', 'VALUE'])
            ->where('IBLOCK_PROPERTY_ID', $propId)
            ->whereIn('IBLOCK_ELEMENT_ID', $ids)
            ->setOrder(['ID' => 'ASC'])
            ->exec();

        while ($row = $rows->fetch()) {
            $tag = trim((string)($row['VALUE'] ?? ''));
            if ($tag !== '') {
                $map[(int)$row['IBLOCK_ELEMENT_ID']][] = $tag;
            }
        }

        return $map;
    }

    private function getTagsPropertyId(): int
    {
        if ($this->tagsPropertyId !== null) {
            return $this->tagsPropertyId;
        }

        $iblockId = $this->getIblockId();
        $prop = PropertyTable::getList([
            'select' => ['ID'],
            'filter' => ['=IBLOCK_ID' => $iblockId, '=CODE' => 'TAGS'],
            'limit' => 1,
        ])->fetch();

        return $this->tagsPropertyId = $prop ? (int)$prop['ID'] : 0;
    }

    /**
     * @return class-string<\Bitrix\Main\ORM\Data\DataManager>
     */
    private function getMultiValueDataClass(): string
    {
        if ($this->multiValueDataClass !== null) {
            return $this->multiValueDataClass;
        }

        $entityMeta = ElementVacancyTable::getEntity();
        $tableName = $entityMeta->getMultiValueTableName();
        $entityName = 'WsVacanciesMultiProp' . $entityMeta->getIblock()->getId();

        $entity = Entity::isExists($entityName)
            ? Entity::getInstance($entityName)
            : Entity::compileEntity($entityName, [
                (new IntegerField('ID'))->configurePrimary()->configureAutocomplete(),
                (new IntegerField('IBLOCK_ELEMENT_ID'))->configureRequired(),
                (new IntegerField('IBLOCK_PROPERTY_ID'))->configureRequired(),
                (new StringField('VALUE'))->configureNullable(),
            ], ['table_name' => $tableName]);

        /** @var class-string<\Bitrix\Main\ORM\Data\DataManager> $dataClass */
        $dataClass = $entity->getDataClass();

        return $this->multiValueDataClass = $dataClass;
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string> $tags
     */
    private function hydrateRow(array $row, array $tags, int $views = 0, int $responseCount = 0): VacancyDto
    {
        $activeFrom = $row['ACTIVE_FROM'] instanceof DateTime
            ? $row['ACTIVE_FROM']->toString()
            : (string)($row['ACTIVE_FROM'] ?? '');

        return new VacancyDto(
            id: (int)$row['ID'],
            iblockId: (int)$row['IBLOCK_ID'],
            name: (string)($row['NAME'] ?? ''),
            code: (string)($row['CODE'] ?? ''),
            sectionId: (int)($row['IBLOCK_SECTION_ID'] ?? 0),
            sectionName: (string)($row['SECTION_NAME'] ?? ''),
            previewText: (string)($row['PREVIEW_TEXT'] ?? ''),
            previewTextType: strtolower((string)($row['PREVIEW_TEXT_TYPE'] ?? 'text')),
            detailText: (string)($row['DETAIL_TEXT'] ?? ''),
            detailTextType: strtolower((string)($row['DETAIL_TEXT_TYPE'] ?? 'text')),
            activeFrom: $activeFrom,
            cityId: (int)($row['CITY_ID'] ?? 0),
            city: (string)($row['CITY_NAME'] ?? ''),
            experienceId: (int)($row['EXP_ID'] ?? 0),
            experience: (string)($row['EXP_NAME'] ?? ''),
            salaryFrom: (int)($row['SALARY_FROM_VAL'] ?? 0),
            salaryTo: (int)($row['SALARY_TO_VAL'] ?? 0),
            hot: trim((string)($row['HOT_VAL'] ?? '')) !== '',
            contactEmail: (string)($row['CONTACT_EMAIL_VAL'] ?? ''),
            tags: $tags,
            views: $views,
            responseCount: $responseCount,
        );
    }
}
