<?php

declare(strict_types=1);

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\Application;
use Bitrix\Main\Context;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Ws\Vacancies\Internals\Presenter\VacancyPresenter;
use Ws\Vacancies\Public\Dto\VacancyDto;
use Ws\Vacancies\Public\Dto\VacancyFilterDto;
use Ws\Vacancies\Public\Dto\VacancyResponseInputDto;
use Ws\Vacancies\Public\Service\FavoriteService;
use Ws\Vacancies\Public\Service\ResponseService;
use Ws\Vacancies\Public\Service\SidebarService;
use Ws\Vacancies\Public\Service\StatService;
use Ws\Vacancies\Public\Service\VacancyService;

Loc::loadMessages(__FILE__);

final class LegacyVacanciesComponent extends CBitrixComponent
{
    private const ALLOWED_SORTS = ['date', 'salary', 'views', 'name'];
    private const CACHE_TAG_LIST = 'ws_vacancies';
    private const CACHE_TAG_ITEM_PREFIX = 'ws_vacancies_item_';

    private VacancyService $vacancyService;
    private StatService $statService;
    private ResponseService $responseService;
    private FavoriteService $favoriteService;
    private SidebarService $sidebarService;
    private VacancyPresenter $presenter;

    public function onPrepareComponentParams($arParams): array
    {
        $arParams['IBLOCK_ID'] = isset($arParams['IBLOCK_ID']) ? (int)$arParams['IBLOCK_ID'] : 0;

        $pageSize = isset($arParams['PAGE_SIZE']) ? (int)$arParams['PAGE_SIZE'] : 5;
        $arParams['PAGE_SIZE'] = $pageSize <= 0 ? 5 : min(50, $pageSize);

        $popularCount = isset($arParams['POPULAR_COUNT']) ? (int)$arParams['POPULAR_COUNT'] : 5;
        $arParams['POPULAR_COUNT'] = $popularCount <= 0 ? 5 : $popularCount;

        $relatedCount = isset($arParams['RELATED_COUNT']) ? (int)$arParams['RELATED_COUNT'] : 3;
        $arParams['RELATED_COUNT'] = $relatedCount <= 0 ? 3 : $relatedCount;

        $timeout = isset($arParams['FORM_TIMEOUT']) ? (int)$arParams['FORM_TIMEOUT'] : 60;
        $arParams['FORM_TIMEOUT'] = max(0, $timeout);

        $arParams['SHOW_POPULAR'] = (isset($arParams['SHOW_POPULAR']) && $arParams['SHOW_POPULAR'] === 'N') ? 'N' : 'Y';
        $arParams['SHOW_FORM'] = (isset($arParams['SHOW_FORM']) && $arParams['SHOW_FORM'] === 'N') ? 'N' : 'Y';

        $baseUrl = isset($arParams['BASE_URL']) ? trim((string)$arParams['BASE_URL']) : '';
        $arParams['BASE_URL'] = $baseUrl !== '' ? $baseUrl : '/vacancies/';

        $defaultSort = isset($arParams['DEFAULT_SORT']) ? trim((string)$arParams['DEFAULT_SORT']) : 'date';
        $arParams['DEFAULT_SORT'] = in_array($defaultSort, self::ALLOWED_SORTS, true) ? $defaultSort : 'date';

        $eventName = isset($arParams['FORM_EVENT_NAME']) ? trim((string)$arParams['FORM_EVENT_NAME']) : '';
        $arParams['FORM_EVENT_NAME'] = $eventName !== '' ? $eventName : 'LEGACY_VACANCY_RESPONSE';
        $arParams['FORM_EMAIL_TO'] = isset($arParams['FORM_EMAIL_TO']) ? trim((string)$arParams['FORM_EMAIL_TO']) : '';

        $arParams['CACHE_TIME'] = max(0, (int)($arParams['CACHE_TIME'] ?? 3600));
        $arParams['CACHE_TYPE'] = (string)($arParams['CACHE_TYPE'] ?? 'A');

        return $arParams;
    }

    public function executeComponent(): void
    {
        require_once $_SERVER['DOCUMENT_ROOT'] . '/local/php_interface/include/legacy_helpers.php';

        if (!Loader::includeModule('iblock') || !Loader::includeModule('ws.vacancies')) {
            ShowError((string)Loc::getMessage('LEGACY_VACANCIES_ERR_NO_MODULE'));
            return;
        }

        $locator = ServiceLocator::getInstance();
        $this->vacancyService = $locator->get(VacancyService::class);
        $this->statService = $locator->get(StatService::class);
        $this->responseService = $locator->get(ResponseService::class);
        $this->favoriteService = $locator->get(FavoriteService::class);
        $this->sidebarService = $locator->get(SidebarService::class);
        $this->presenter = new VacancyPresenter();

        $iblockId = $this->arParams['IBLOCK_ID'] > 0
            ? (int)$this->arParams['IBLOCK_ID']
            : $this->vacancyService->getIblockId();

        if ($iblockId <= 0) {
            ShowError((string)Loc::getMessage('LEGACY_VACANCIES_ERR_NO_IBLOCK'));
            return;
        }

        $baseUrl = (string)$this->arParams['BASE_URL'];
        $favorites = $this->favoriteService->getIds();

        // Баг №4 сохраняем: регистрозависимые ID и CODE; алиас vacancy
        $elementId = (int)$this->request->get('ID');
        $elementCode = preg_replace('/[^a-z0-9\-_]/i', '', trim((string)$this->request->get('CODE'))) ?? '';
        if ($elementId <= 0 && $this->request->get('vacancy') !== null) {
            $elementId = (int)$this->request->get('vacancy');
        }

        $filterCurrent = $this->parseFilter();
        $isFormPost = $this->request->isPost() && $this->request->getPost('legacy_respond') !== null;
        $isSentBanner = (string)$this->request->get('sent') === 'Y';
        // Персональный фильтр fav=Y, POST формы и ?sent=Y идут мимо кеша.
        $skipCache = $isFormPost || $isSentBanner || $filterCurrent['fav'] === 'Y';

        $cacheId = [
            $iblockId,
            $elementId,
            $elementCode,
            $filterCurrent['section'],
            $filterCurrent['city'],
            $filterCurrent['exp'],
            $filterCurrent['salary'],
            $filterCurrent['hot'],
            $filterCurrent['q'],
            $filterCurrent['sort'],
            $filterCurrent['page'],
        ];

        if ($skipCache) {
            $this->buildResult($iblockId, $elementId, $elementCode, $filterCurrent, $baseUrl, $favorites);
        } elseif ($this->startResultCache((int)$this->arParams['CACHE_TIME'], $cacheId)) {
            $this->buildResult($iblockId, $elementId, $elementCode, $filterCurrent, $baseUrl, []);
            if ($this->arResult['MODE'] === '404') {
                $this->abortResultCache();
            } else {
                // Персональные FORM и IS_FAVORITE не сохраняем в общий кеш.
                unset($this->arResult['FORM'], $this->arResult['FAVORITES']);
                $this->stripFavoriteFlags();
                $this->registerCacheTags();
                $this->endResultCache();
            }
        } else {
            // Cache hit: на детальной обновляем просмотры и живые счётчики.
            $this->refreshDetailStatsOnCacheHit();
        }

        $this->applyFavorites($favorites);
        $this->ensureForm();
        $this->applyHttpStatus();
        $this->applyStoredMeta();
        $this->includeComponentTemplate();
    }

    /**
     * @param array<string, mixed> $filterCurrent
     * @param list<int> $favorites
     */
    private function buildResult(
        int $iblockId,
        int $elementId,
        string $elementCode,
        array $filterCurrent,
        string $baseUrl,
        array $favorites,
    ): void {
        $sections = $this->presenter->presentSections(
            $this->vacancyService->getSectionsWithCounts($iblockId),
            $baseUrl,
            (int)$filterCurrent['section'],
        );

        $this->arResult = [
            'MODE' => 'list',
            'IBLOCK_ID' => $iblockId,
            'BASE_URL' => $baseUrl,
            'ITEMS' => [],
            'ITEM' => [],
            'RELATED' => [],
            'POPULAR' => [],
            'SECTIONS' => $sections,
            'CITIES' => $this->vacancyService->getCities($iblockId),
            'EXPERIENCE' => $this->vacancyService->getExperienceList($iblockId),
            'FILTER' => $filterCurrent,
            'FILTER_ACTIVE' => $this->isFilterActive($filterCurrent),
            'NAV' => [],
            'SORT_URLS' => [],
            'RESET_URL' => $baseUrl,
            'FORM' => ['ERRORS' => [], 'VALUES' => [], 'SENT' => false],
            'FAVORITES' => $favorites,
            'WEEK_COUNT' => 0,
            'WEEK_SUMMARY' => ['count' => 0, 'vacancies' => 0],
            'ERROR' => '',
            'META' => [
                'TITLE' => '',
                'DESCRIPTION' => '',
                'KEYWORDS' => '',
                'CHAIN' => [],
            ],
        ];

        if ($elementId > 0 || $elementCode !== '') {
            $this->executeDetail($elementId, $elementCode, $baseUrl, $sections, $favorites);
            return;
        }

        $this->executeList($filterCurrent, $baseUrl, $sections, $favorites);
    }

    /**
     * @param array<int, array<string, mixed>> $sections
     * @param list<int> $favorites
     */
    private function executeDetail(
        int $elementId,
        string $elementCode,
        string $baseUrl,
        array $sections,
        array $favorites,
    ): void {
        $this->arResult['MODE'] = 'detail';

        // Баг №5 сохраняем: приоритет ID над CODE
        $vacancyDto = $elementId > 0
            ? $this->vacancyService->findActive(id: $elementId)
            : $this->vacancyService->findActive(code: $elementCode);

        if ($vacancyDto === null) {
            $this->arResult['MODE'] = '404';
            $this->arResult['ERROR'] = (string)Loc::getMessage('LEGACY_VACANCIES_ERR_NOT_FOUND');
            $this->arResult['META']['TITLE'] = $this->arResult['ERROR'];
            return;
        }

        $itemArray = $this->presenter->presentItem(
            $vacancyDto,
            $sections,
            $baseUrl,
            in_array($vacancyDto->id, $favorites, true),
            false,
        );

        // Форма отклика (фикс бага №11: проверка check_bitrix_sessid внутри handleFormSubmit)
        if ($this->arParams['SHOW_FORM'] === 'Y' && $this->request->isPost() && $this->request->getPost('legacy_respond') !== null) {
            $this->handleFormSubmit($vacancyDto, $itemArray);
        }

        // Баг №13 сохраняем: каждый GET увеличивает просмотры
        if (!$this->request->isPost()) {
            $this->statService->registerView($vacancyDto->id);
        }

        $itemArray['VIEWS'] = $this->statService->getViews($vacancyDto->id);
        $itemArray['VIEWS_FORMATTED'] = $this->presenter->formatNumber((int)$itemArray['VIEWS']);
        $itemArray['RESPONSES'] = $this->statService->getResponseCount($vacancyDto->id);
        $this->arResult['WEEK_COUNT'] = $this->statService->getWeekResponseCount($vacancyDto->id);

        $sidebar = $this->sidebarService->getForDetail(
            $vacancyDto,
            (int)$this->arParams['RELATED_COUNT'],
            $this->arParams['SHOW_POPULAR'] === 'Y',
            (int)$this->arParams['POPULAR_COUNT'],
        );

        foreach ($sidebar['related'] as $relatedDto) {
            $this->arResult['RELATED'][] = $this->presenter->presentItem(
                $relatedDto,
                $sections,
                $baseUrl,
                in_array($relatedDto->id, $favorites, true),
                false,
            );
        }
        foreach ($sidebar['popular'] as $popularDto) {
            $this->arResult['POPULAR'][] = $this->presenter->presentItem(
                $popularDto,
                $sections,
                $baseUrl,
                in_array($popularDto->id, $favorites, true),
                false,
            );
        }

        $this->arResult['ITEM'] = $itemArray;

        // Баг №17 сохраняем: title детальной с зарплатой в скобках
        $title = (string)$itemArray['NAME'];
        if ($itemArray['SALARY_TEXT'] !== '' && $itemArray['SALARY_TEXT'] !== 'по договорённости') {
            $title .= ' (' . $itemArray['SALARY_TEXT'] . ')';
        }

        $description = trim(strip_tags((string)$itemArray['~PREVIEW_TEXT']));
        if (mb_strlen($description) > 160) {
            $description = mb_substr($description, 0, 157) . '...';
        }

        $chain = [[(string)Loc::getMessage('LEGACY_VACANCIES_TITLE_LIST'), $baseUrl]];
        if ($itemArray['SECTION_NAME'] !== '' && $itemArray['SECTION_URL'] !== '') {
            $chain[] = [(string)$itemArray['SECTION_NAME'], (string)$itemArray['SECTION_URL']];
        }
        $chain[] = [(string)$itemArray['NAME'], ''];

        $this->arResult['META'] = [
            'TITLE' => $title,
            'DESCRIPTION' => $description,
            'KEYWORDS' => implode(', ', $itemArray['TAGS']),
            'CHAIN' => $chain,
        ];
    }

    /**
     * @param array<string, mixed> $itemArray
     */
    private function handleFormSubmit(VacancyDto $vacancyDto, array $itemArray): void
    {
        $name = legacy_clean($this->request->getPost('name') ?? '', 100);
        $email = legacy_clean($this->request->getPost('email') ?? '', 100);
        $phone = legacy_clean($this->request->getPost('phone') ?? '', 30);
        $message = legacy_clean_text($this->request->getPost('message') ?? '', 2000);

        $this->arResult['FORM']['VALUES'] = [
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'message' => $message,
        ];

        if (!check_bitrix_sessid()) {
            $this->arResult['FORM']['ERRORS'] = [
                'csrf' => (string)Loc::getMessage('LEGACY_VACANCIES_FORM_ERR_CSRF'),
            ];
            return;
        }

        $validation = $this->responseService->validate(
            name: $name,
            email: $email,
            phone: $phone,
            message: $message,
            timeoutSeconds: (int)$this->arParams['FORM_TIMEOUT'],
        );

        $errors = [];
        $langMap = [
            'name' => 'LEGACY_VACANCIES_FORM_ERR_NAME',
            'email' => 'LEGACY_VACANCIES_FORM_ERR_EMAIL',
            'phone' => 'LEGACY_VACANCIES_FORM_ERR_PHONE',
            'message' => 'LEGACY_VACANCIES_FORM_ERR_MESSAGE',
            'timeout' => 'LEGACY_VACANCIES_FORM_ERR_TIMEOUT',
        ];
        foreach ($validation->getErrors() as $error) {
            $code = (string)$error->getCode();
            $errors[$code] = isset($langMap[$code])
                ? (string)Loc::getMessage($langMap[$code])
                : $error->getMessage();
        }

        if ($errors === []) {
            $userId = (int)CurrentUser::get()->getId();
            $ip = (string)($this->request->getRemoteAddress() ?? '');
            $createResult = $this->responseService->create(new VacancyResponseInputDto(
                vacancyId: $vacancyDto->id,
                userId: $userId,
                name: $name,
                email: $email,
                phone: $phone,
                message: $message,
                ip: $ip,
            ));

            if (!$createResult->isSuccess()) {
                $errors['db'] = (string)Loc::getMessage('LEGACY_VACANCIES_FORM_ERR_DB');
                legacy_log('response insert failed', ['vacancy' => $vacancyDto->id, 'email' => $email]);
            } else {
                $responseId = (int)($createResult->getData()['ID'] ?? 0);
                $this->responseService->markSent();
                $this->invalidateCacheTags($vacancyDto->id);

                $host = (string)Context::getCurrent()->getServer()->getHttpHost();
                $eventFields = [
                    'VACANCY_ID' => $vacancyDto->id,
                    'VACANCY_NAME' => $vacancyDto->name,
                    'VACANCY_URL' => 'http://' . $host . $itemArray['URL'],
                    'NAME' => $name,
                    'EMAIL' => $email,
                    'PHONE' => $phone,
                    'MESSAGE' => $message,
                    'EMAIL_TO' => (string)$this->arParams['FORM_EMAIL_TO'],
                    'RESPONSE_ID' => $responseId,
                ];
                if (!CEvent::Send((string)$this->arParams['FORM_EVENT_NAME'], SITE_ID, $eventFields)) {
                    legacy_log('CEvent::Send returned false for ' . $this->arParams['FORM_EVENT_NAME'], $eventFields);
                }

                LocalRedirect((string)$itemArray['URL'] . '&sent=Y');
            }
        }

        $this->arResult['FORM']['ERRORS'] = $errors;
    }

    /**
     * @param array<string, mixed> $filterCurrent
     * @param array<int, array<string, mixed>> $sections
     * @param list<int> $favorites
     */
    private function executeList(array $filterCurrent, string $baseUrl, array $sections, array $favorites): void
    {
        $listDto = $this->vacancyService->getList(new VacancyFilterDto(
            city: (int)$filterCurrent['city'],
            section: (int)$filterCurrent['section'],
            exp: (int)$filterCurrent['exp'],
            salary: (int)$filterCurrent['salary'],
            q: (string)$filterCurrent['q'],
            hot: $filterCurrent['hot'] === 'Y',
            fav: $filterCurrent['fav'] === 'Y',
            favoriteIds: $favorites,
            sort: (string)$filterCurrent['sort'],
            page: (int)$filterCurrent['page'],
            pageSize: (int)$this->arParams['PAGE_SIZE'],
        ));

        foreach ($listDto->items as $itemDto) {
            $this->arResult['ITEMS'][] = $this->presenter->presentItem(
                $itemDto,
                $sections,
                $baseUrl,
                in_array($itemDto->id, $favorites, true),
                true,
            );
        }

        $urlParams = $filterCurrent;
        unset($urlParams['page']);
        if ($urlParams['sort'] === $this->arParams['DEFAULT_SORT']) {
            unset($urlParams['sort']);
        }

        $urls = [];
        for ($i = 1; $i <= $listDto->pages; $i++) {
            $urls[$i] = $this->presenter->buildUrl($baseUrl, $urlParams, ['page' => ($i > 1 ? $i : '')]);
        }

        $this->arResult['NAV'] = [
            'PAGE' => $listDto->page,
            'PAGES' => $listDto->pages,
            'TOTAL' => $listDto->total,
            'PAGE_SIZE' => $listDto->pageSize,
            'PREV_URL' => $listDto->page > 1 ? $urls[$listDto->page - 1] : '',
            'NEXT_URL' => $listDto->page < $listDto->pages ? $urls[$listDto->page + 1] : '',
            'URLS' => $urls,
        ];

        foreach (self::ALLOWED_SORTS as $sortCode) {
            $this->arResult['SORT_URLS'][$sortCode] = $this->presenter->buildUrl(
                $baseUrl,
                $urlParams,
                ['sort' => ($sortCode === $this->arParams['DEFAULT_SORT'] ? '' : $sortCode), 'page' => ''],
            );
        }

        $sidebar = $this->sidebarService->getForList(
            $this->arParams['SHOW_POPULAR'] === 'Y',
            (int)$this->arParams['POPULAR_COUNT'],
        );
        foreach ($sidebar['popular'] as $popularDto) {
            $this->arResult['POPULAR'][] = $this->presenter->presentItem(
                $popularDto,
                $sections,
                $baseUrl,
                in_array($popularDto->id, $favorites, true),
                false,
            );
        }
        $this->arResult['WEEK_SUMMARY'] = $sidebar['weekSummary'];

        $title = (string)Loc::getMessage('LEGACY_VACANCIES_TITLE_LIST');
        if ($filterCurrent['section'] > 0 && isset($sections[$filterCurrent['section']])) {
            $title .= ': ' . $sections[$filterCurrent['section']]['NAME'];
        }
        if ($filterCurrent['city'] > 0 && isset($this->arResult['CITIES'][$filterCurrent['city']])) {
            $title .= ' — ' . $this->arResult['CITIES'][$filterCurrent['city']];
        }
        if ($listDto->page > 1) {
            $title .= ', страница ' . $listDto->page;
        }

        // Баг №17 сохраняем: description списка из первых 5 названий
        $names = [];
        foreach ($this->arResult['ITEMS'] as $item) {
            $names[] = (string)$item['~NAME'];
        }
        $description = $names !== [] ? 'Вакансии: ' . implode(', ', array_slice($names, 0, 5)) : '';

        $this->arResult['META'] = [
            'TITLE' => $title,
            'DESCRIPTION' => $description,
            'KEYWORDS' => '',
            'CHAIN' => [[(string)Loc::getMessage('LEGACY_VACANCIES_TITLE_LIST'), $baseUrl]],
        ];
    }

    private function registerCacheTags(): void
    {
        if (!defined('BX_COMP_MANAGED_CACHE')) {
            return;
        }

        $taggedCache = Application::getInstance()->getTaggedCache();
        $taggedCache->registerTag(self::CACHE_TAG_LIST);
        if (($this->arResult['MODE'] ?? '') === 'detail' && !empty($this->arResult['ITEM']['ID'])) {
            $taggedCache->registerTag(self::CACHE_TAG_ITEM_PREFIX . (int)$this->arResult['ITEM']['ID']);
        }
    }

    private function invalidateCacheTags(int $vacancyId): void
    {
        if (!defined('BX_COMP_MANAGED_CACHE')) {
            return;
        }

        $taggedCache = Application::getInstance()->getTaggedCache();
        $taggedCache->clearByTag(self::CACHE_TAG_LIST);
        if ($vacancyId > 0) {
            $taggedCache->clearByTag(self::CACHE_TAG_ITEM_PREFIX . $vacancyId);
        }
    }

    private function stripFavoriteFlags(): void
    {
        foreach (['ITEMS', 'RELATED', 'POPULAR'] as $key) {
            if (!empty($this->arResult[$key]) && is_array($this->arResult[$key])) {
                foreach ($this->arResult[$key] as &$row) {
                    $row['IS_FAVORITE'] = false;
                }
                unset($row);
            }
        }
        if (!empty($this->arResult['ITEM']) && is_array($this->arResult['ITEM'])) {
            $this->arResult['ITEM']['IS_FAVORITE'] = false;
        }
    }

    /**
     * @param list<int> $favorites
     */
    private function applyFavorites(array $favorites): void
    {
        $favMap = array_fill_keys($favorites, true);
        $this->arResult['FAVORITES'] = $favorites;

        foreach (['ITEMS', 'RELATED', 'POPULAR'] as $key) {
            if (!empty($this->arResult[$key]) && is_array($this->arResult[$key])) {
                foreach ($this->arResult[$key] as &$row) {
                    $row['IS_FAVORITE'] = isset($favMap[(int)($row['ID'] ?? 0)]);
                }
                unset($row);
            }
        }
        if (!empty($this->arResult['ITEM']) && is_array($this->arResult['ITEM'])) {
            $this->arResult['ITEM']['IS_FAVORITE'] = isset($favMap[(int)($this->arResult['ITEM']['ID'] ?? 0)]);
        }
    }

    private function refreshDetailStatsOnCacheHit(): void
    {
        if (($this->arResult['MODE'] ?? '') !== 'detail' || empty($this->arResult['ITEM']['ID'])) {
            return;
        }

        $itemId = (int)$this->arResult['ITEM']['ID'];
        if (!$this->request->isPost()) {
            $this->statService->registerView($itemId);
        }

        $views = $this->statService->getViews($itemId);
        $this->arResult['ITEM']['VIEWS'] = $views;
        $this->arResult['ITEM']['VIEWS_FORMATTED'] = $this->presenter->formatNumber($views);
        $this->arResult['ITEM']['RESPONSES'] = $this->statService->getResponseCount($itemId);
        $this->arResult['WEEK_COUNT'] = $this->statService->getWeekResponseCount($itemId);
    }

    private function ensureForm(): void
    {
        if (!isset($this->arResult['FORM']) || !is_array($this->arResult['FORM'])) {
            $this->arResult['FORM'] = ['ERRORS' => [], 'VALUES' => [], 'SENT' => false];
        }

        if (($this->arResult['MODE'] ?? '') !== 'detail') {
            return;
        }

        if ($this->arResult['FORM']['VALUES'] === []) {
            $currentUser = CurrentUser::get();
            if ($currentUser->getId() > 0) {
                $this->arResult['FORM']['VALUES'] = [
                    'name' => (string)$currentUser->getFullName(),
                    'email' => (string)$currentUser->getEmail(),
                    'phone' => '',
                    'message' => '',
                ];
            }
        }

        // Баг №12 сохраняем: прямой GET ?sent=Y показывает успех
        if ((string)$this->request->get('sent') === 'Y') {
            $this->arResult['FORM']['SENT'] = true;
        }
    }

    private function applyHttpStatus(): void
    {
        if (($this->arResult['MODE'] ?? '') !== '404') {
            return;
        }

        @define('ERROR_404', 'Y');
        CHTTP::SetStatus('404 Not Found');
    }

    private function applyStoredMeta(): void
    {
        $meta = $this->arResult['META'] ?? [];
        if (!is_array($meta) || $meta === []) {
            return;
        }

        $app = $GLOBALS['APPLICATION'];
        if (!empty($meta['TITLE'])) {
            $app->SetTitle((string)$meta['TITLE']);
        }
        if (!empty($meta['DESCRIPTION'])) {
            $app->SetPageProperty('description', (string)$meta['DESCRIPTION']);
        }
        if (!empty($meta['KEYWORDS'])) {
            $app->SetPageProperty('keywords', (string)$meta['KEYWORDS']);
        }
        if (!empty($meta['CHAIN']) && is_array($meta['CHAIN'])) {
            foreach ($meta['CHAIN'] as $crumb) {
                $name = (string)($crumb[0] ?? '');
                $url = (string)($crumb[1] ?? '');
                if ($name !== '') {
                    $app->AddChainItem($name, $url);
                }
            }
        }
    }

    /**
     * @return array{city: int, section: int, exp: int, salary: int, q: string, hot: string, fav: string, sort: string, page: int}
     */
    private function parseFilter(): array
    {
        $sort = trim((string)$this->request->get('sort'));
        if (!in_array($sort, self::ALLOWED_SORTS, true)) {
            $sort = (string)$this->arParams['DEFAULT_SORT'];
        }

        $page = (int)$this->request->get('page');
        if ($page <= 0) {
            $page = 1;
        }

        return [
            'city' => (int)$this->request->get('city'),
            'section' => (int)$this->request->get('section'),
            'exp' => (int)$this->request->get('exp'),
            'salary' => (int)$this->request->get('salary'),
            'q' => legacy_clean($this->request->get('q') ?? '', 100),
            'hot' => (string)$this->request->get('hot') === 'Y' ? 'Y' : '',
            'fav' => (string)$this->request->get('fav') === 'Y' ? 'Y' : '',
            'sort' => $sort,
            'page' => $page,
        ];
    }

    /**
     * @param array<string, mixed> $filter
     */
    private function isFilterActive(array $filter): bool
    {
        foreach ($filter as $k => $v) {
            if ($k === 'page' || $k === 'sort') {
                continue;
            }
            if ($v !== '' && $v !== 0 && $v !== null) {
                return true;
            }
        }

        return $filter['sort'] !== $this->arParams['DEFAULT_SORT'];
    }
}
