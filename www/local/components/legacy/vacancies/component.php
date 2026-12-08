<?
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();

/**
 * Компонент раздела "Вакансии" (шаг 2 рефакторинга: выборки через VacancyService / ORM инфоблока).
 *
 * @var CBitrixComponent $this
 * @var array $arParams
 * @var array $arResult
 * @var CMain $APPLICATION
 * @var CUser $USER
 */

global $APPLICATION, $USER;

require_once($_SERVER["DOCUMENT_ROOT"] . "/local/php_interface/include/legacy_helpers.php");

if (!\Bitrix\Main\Loader::includeModule("iblock") || !\Bitrix\Main\Loader::includeModule("ws.vacancies")) {
	ShowError(GetMessage("LEGACY_VACANCIES_ERR_NO_MODULE"));
	return;
}

$locator = \Bitrix\Main\DI\ServiceLocator::getInstance();
/** @var \Ws\Vacancies\Public\Service\VacancyService $vacancyService */
$vacancyService = $locator->get(\Ws\Vacancies\Public\Service\VacancyService::class);
/** @var \Ws\Vacancies\Public\Service\StatService $statService */
$statService = $locator->get(\Ws\Vacancies\Public\Service\StatService::class);
/** @var \Ws\Vacancies\Public\Service\ResponseService $responseService */
$responseService = $locator->get(\Ws\Vacancies\Public\Service\ResponseService::class);

// ------------------------------------------------------------------
// Параметры
// ------------------------------------------------------------------

$arParams["IBLOCK_ID"] = isset($arParams["IBLOCK_ID"]) ? intval($arParams["IBLOCK_ID"]) : 0;
if ($arParams["IBLOCK_ID"] <= 0) {
	$arParams["IBLOCK_ID"] = $vacancyService->getIblockId();
}
if ($arParams["IBLOCK_ID"] <= 0) {
	ShowError(GetMessage("LEGACY_VACANCIES_ERR_NO_IBLOCK"));
	return;
}

$arParams["PAGE_SIZE"] = isset($arParams["PAGE_SIZE"]) ? intval($arParams["PAGE_SIZE"]) : 0;
if ($arParams["PAGE_SIZE"] <= 0) {
	$arParams["PAGE_SIZE"] = 5;
}
if ($arParams["PAGE_SIZE"] > 50) {
	$arParams["PAGE_SIZE"] = 50;
}

$arParams["POPULAR_COUNT"] = isset($arParams["POPULAR_COUNT"]) ? intval($arParams["POPULAR_COUNT"]) : 0;
if ($arParams["POPULAR_COUNT"] <= 0) {
	$arParams["POPULAR_COUNT"] = 5;
}

$arParams["RELATED_COUNT"] = isset($arParams["RELATED_COUNT"]) ? intval($arParams["RELATED_COUNT"]) : 0;
if ($arParams["RELATED_COUNT"] <= 0) {
	$arParams["RELATED_COUNT"] = 3;
}

$arParams["FORM_TIMEOUT"] = isset($arParams["FORM_TIMEOUT"]) ? intval($arParams["FORM_TIMEOUT"]) : 60;
if ($arParams["FORM_TIMEOUT"] < 0) {
	$arParams["FORM_TIMEOUT"] = 0;
}

$arParams["SHOW_POPULAR"] = (isset($arParams["SHOW_POPULAR"]) && $arParams["SHOW_POPULAR"] == "N") ? "N" : "Y";
$arParams["SHOW_FORM"] = (isset($arParams["SHOW_FORM"]) && $arParams["SHOW_FORM"] == "N") ? "N" : "Y";

$arParams["BASE_URL"] = isset($arParams["BASE_URL"]) ? trim($arParams["BASE_URL"]) : "";
if (strlen($arParams["BASE_URL"]) <= 0) {
	$arParams["BASE_URL"] = "/vacancies/";
}

$arParams["DEFAULT_SORT"] = isset($arParams["DEFAULT_SORT"]) ? trim($arParams["DEFAULT_SORT"]) : "date";
if (!in_array($arParams["DEFAULT_SORT"], array("date", "salary", "views", "name"))) {
	$arParams["DEFAULT_SORT"] = "date";
}

$arParams["FORM_EVENT_NAME"] = isset($arParams["FORM_EVENT_NAME"]) ? trim($arParams["FORM_EVENT_NAME"]) : "";
if (strlen($arParams["FORM_EVENT_NAME"]) <= 0) {
	$arParams["FORM_EVENT_NAME"] = "LEGACY_VACANCY_RESPONSE";
}
$arParams["FORM_EMAIL_TO"] = isset($arParams["FORM_EMAIL_TO"]) ? trim($arParams["FORM_EMAIL_TO"]) : "";

$IBLOCK_ID = $arParams["IBLOCK_ID"];
$BASE_URL = $arParams["BASE_URL"];

// Одна функция сборки $arItem (вместо трёх копий) с сохранением контракта экранирования GetFields()
$buildItemArray = static function (
	\Ws\Vacancies\Public\Dto\VacancyDto $dto,
	array $sections,
	string $baseUrl,
	bool $escapeTagsForList,
): array {
	$sectionName = "";
	$sectionUrl = "";
	if ($dto->sectionId > 0 && isset($sections[$dto->sectionId])) {
		$sectionName = $sections[$dto->sectionId]["NAME"];
		$sectionUrl = $sections[$dto->sectionId]["URL"];
	} elseif ($dto->sectionName !== "") {
		$sectionName = htmlspecialcharsEx($dto->sectionName);
	}

	$tags = [];
	foreach ($dto->tags as $tag) {
		$tags[] = $escapeTagsForList ? htmlspecialcharsEx($tag) : $tag;
	}

	return [
		"ID" => $dto->id,
		"IBLOCK_ID" => $dto->iblockId,
		"NAME" => htmlspecialcharsEx($dto->name),
		"~NAME" => $dto->name,
		"CODE" => htmlspecialcharsEx($dto->code),
		"~CODE" => $dto->code,
		"IBLOCK_SECTION_ID" => $dto->sectionId,
		"PREVIEW_TEXT" => htmlspecialcharsEx($dto->previewText),
		"~PREVIEW_TEXT" => $dto->previewText,
		"PREVIEW_TEXT_TYPE" => $dto->previewTextType,
		"DETAIL_TEXT" => htmlspecialcharsEx($dto->detailText),
		"~DETAIL_TEXT" => $dto->detailText,
		"DETAIL_TEXT_TYPE" => $dto->detailTextType,
		"ACTIVE_FROM" => $dto->activeFrom,
		"URL" => legacy_vacancy_url(["ID" => $dto->id, "CODE" => $dto->code], $baseUrl),
		"DATE_TEXT" => legacy_days_ago($dto->activeFrom),
		"DATE_FORMATTED" => strlen($dto->activeFrom) > 0 ? FormatDate("d.m.Y", MakeTimeStamp($dto->activeFrom)) : "",
		"CITY" => htmlspecialcharsEx($dto->city),
		"CITY_ID" => $dto->cityId,
		"EXPERIENCE" => htmlspecialcharsEx($dto->experience),
		"SALARY_FROM" => $dto->salaryFrom,
		"SALARY_TO" => $dto->salaryTo,
		"SALARY_TEXT" => legacy_format_salary($dto->salaryFrom, $dto->salaryTo),
		"HOT" => $dto->hot,
		"CONTACT_EMAIL" => htmlspecialcharsEx($dto->contactEmail),
		"TAGS" => $tags,
		"SECTION_NAME" => $sectionName,
		"SECTION_URL" => $sectionUrl,
		"IS_FAVORITE" => legacy_is_favorite($dto->id),
		"VIEWS" => $dto->views,
		"RESPONSES" => $dto->responseCount,
	];
};

$arResult = array(
	"MODE" => "list",
	"IBLOCK_ID" => $IBLOCK_ID,
	"BASE_URL" => $BASE_URL,
	"ITEMS" => array(),
	"ITEM" => array(),
	"RELATED" => array(),
	"POPULAR" => array(),
	"SECTIONS" => array(),
	"CITIES" => array(),
	"EXPERIENCE" => array(),
	"FILTER" => array(),
	"NAV" => array(),
	"FORM" => array("ERRORS" => array(), "VALUES" => array(), "SENT" => false),
	"FAVORITES" => legacy_get_favorites(),
	"ERROR" => "",
);

// ------------------------------------------------------------------
// Разбираем запрос (перевод на $this->request — шаг 3)
// ------------------------------------------------------------------

$ELEMENT_ID = isset($_REQUEST["ID"]) ? intval($_REQUEST["ID"]) : 0;
$ELEMENT_CODE = isset($_REQUEST["CODE"]) ? trim((string)$_REQUEST["CODE"]) : "";
$ELEMENT_CODE = preg_replace("/[^a-z0-9\-_]/i", "", $ELEMENT_CODE);

if ($ELEMENT_ID <= 0 && isset($_REQUEST["vacancy"])) {
	$ELEMENT_ID = intval($_REQUEST["vacancy"]);
}

$arFilterCurrent = array(
	"city" => isset($_REQUEST["city"]) ? intval($_REQUEST["city"]) : 0,
	"section" => isset($_REQUEST["section"]) ? intval($_REQUEST["section"]) : 0,
	"exp" => isset($_REQUEST["exp"]) ? intval($_REQUEST["exp"]) : 0,
	"salary" => isset($_REQUEST["salary"]) ? intval($_REQUEST["salary"]) : 0,
	"q" => isset($_REQUEST["q"]) ? legacy_clean($_REQUEST["q"], 100) : "",
	"hot" => (isset($_REQUEST["hot"]) && $_REQUEST["hot"] == "Y") ? "Y" : "",
	"fav" => (isset($_REQUEST["fav"]) && $_REQUEST["fav"] == "Y") ? "Y" : "",
	"sort" => isset($_REQUEST["sort"]) ? trim((string)$_REQUEST["sort"]) : "",
	"page" => isset($_REQUEST["page"]) ? intval($_REQUEST["page"]) : 1,
);
if (!in_array($arFilterCurrent["sort"], array("date", "salary", "views", "name"))) {
	$arFilterCurrent["sort"] = $arParams["DEFAULT_SORT"];
}
if ($arFilterCurrent["page"] <= 0) {
	$arFilterCurrent["page"] = 1;
}
$arResult["FILTER"] = $arFilterCurrent;

// ------------------------------------------------------------------
// Справочники для фильтра (ORM через VacancyService)
// ------------------------------------------------------------------

$arResult["CITIES"] = $vacancyService->getCities($IBLOCK_ID);
$arResult["EXPERIENCE"] = $vacancyService->getExperienceList($IBLOCK_ID);

foreach ($vacancyService->getSectionsWithCounts($IBLOCK_ID) as $sectionDto) {
	$arResult["SECTIONS"][$sectionDto->id] = array(
		"ID" => $sectionDto->id,
		"NAME" => htmlspecialcharsEx($sectionDto->name),
		"CODE" => htmlspecialcharsEx($sectionDto->code),
		"COUNT" => $sectionDto->count,
		"URL" => legacy_build_url($BASE_URL, array(), array("section" => $sectionDto->id)),
		"SELECTED" => ($arFilterCurrent["section"] == $sectionDto->id),
	);
}

// ==================================================================
// ДЕТАЛЬНАЯ СТРАНИЦА
// ==================================================================

if ($ELEMENT_ID > 0 || strlen($ELEMENT_CODE) > 0) {

	$arResult["MODE"] = "detail";

	// Баг №5 сохраняем: приоритет ID над CODE
	$vacancyDto = $ELEMENT_ID > 0
		? $vacancyService->findActive(id: $ELEMENT_ID)
		: $vacancyService->findActive(code: $ELEMENT_CODE);

	if (!$vacancyDto) {
		$arResult["MODE"] = "404";
		$arResult["ERROR"] = GetMessage("LEGACY_VACANCIES_ERR_NOT_FOUND");
		$APPLICATION->SetTitle(GetMessage("LEGACY_VACANCIES_ERR_NOT_FOUND"));
		@define("ERROR_404", "Y");
		CHTTP::SetStatus("404 Not Found");
		$this->IncludeComponentTemplate();
		return;
	}

	$arItem = $buildItemArray($vacancyDto, $arResult["SECTIONS"], $BASE_URL, false);

	// --- форма отклика ---
	if ($arParams["SHOW_FORM"] == "Y" && $_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["legacy_respond"])) {
		$name = isset($_POST["name"]) ? legacy_clean($_POST["name"], 100) : "";
		$email = isset($_POST["email"]) ? legacy_clean($_POST["email"], 100) : "";
		$phone = isset($_POST["phone"]) ? legacy_clean($_POST["phone"], 30) : "";
		$message = isset($_POST["message"]) ? legacy_clean_text($_POST["message"], 2000) : "";

		$arResult["FORM"]["VALUES"] = array(
			"name" => $name,
			"email" => $email,
			"phone" => $phone,
			"message" => $message,
		);

		$arErrors = array();
		if (strlen($name) < 2) {
			$arErrors["name"] = GetMessage("LEGACY_VACANCIES_FORM_ERR_NAME");
		}
		if (!legacy_check_email($email)) {
			$arErrors["email"] = GetMessage("LEGACY_VACANCIES_FORM_ERR_EMAIL");
		}
		if (strlen($phone) > 0 && !legacy_check_phone($phone)) {
			$arErrors["phone"] = GetMessage("LEGACY_VACANCIES_FORM_ERR_PHONE");
		}
		if (mb_strlen($message) < 10) {
			$arErrors["message"] = GetMessage("LEGACY_VACANCIES_FORM_ERR_MESSAGE");
		}
		if (
			$arParams["FORM_TIMEOUT"] > 0
			&& isset($_SESSION["LEGACY_LAST_RESPONSE"])
			&& (time() - intval($_SESSION["LEGACY_LAST_RESPONSE"])) < $arParams["FORM_TIMEOUT"]
		) {
			$arErrors["timeout"] = GetMessage("LEGACY_VACANCIES_FORM_ERR_TIMEOUT");
		}

		if (empty($arErrors)) {
			$ip = isset($_SERVER["REMOTE_ADDR"]) ? $_SERVER["REMOTE_ADDR"] : "";
			$userId = $USER->IsAuthorized() ? intval($USER->GetID()) : 0;

			$createResult = $responseService->create(new \Ws\Vacancies\Public\Dto\VacancyResponseInputDto(
				vacancyId: intval($arItem["ID"]),
				userId: $userId,
				name: $name,
				email: $email,
				phone: $phone,
				message: $message,
				ip: $ip,
			));
			if (!$createResult->isSuccess()) {
				$arErrors["db"] = GetMessage("LEGACY_VACANCIES_FORM_ERR_DB");
				legacy_log("response insert failed", array("vacancy" => $arItem["ID"], "email" => $email));
			} else {
				$responseId = intval($createResult->getData()["ID"] ?? 0);
				$_SESSION["LEGACY_LAST_RESPONSE"] = time();

				$arEventFields = array(
					"VACANCY_ID" => $arItem["ID"],
					"VACANCY_NAME" => $arItem["~NAME"],
					"VACANCY_URL" => "http://" . $_SERVER["HTTP_HOST"] . $arItem["URL"],
					"NAME" => $name,
					"EMAIL" => $email,
					"PHONE" => $phone,
					"MESSAGE" => $message,
					"EMAIL_TO" => $arParams["FORM_EMAIL_TO"],
					"RESPONSE_ID" => $responseId,
				);
				$sendResult = CEvent::Send($arParams["FORM_EVENT_NAME"], SITE_ID, $arEventFields);
				if (!$sendResult) {
					legacy_log("CEvent::Send returned false for " . $arParams["FORM_EVENT_NAME"], $arEventFields);
				}

				LocalRedirect($arItem["URL"] . "&sent=Y");
			}
		}

		$arResult["FORM"]["ERRORS"] = $arErrors;
	}

	if (isset($_REQUEST["sent"]) && $_REQUEST["sent"] == "Y") {
		$arResult["FORM"]["SENT"] = true;
	}

	if ($_SERVER["REQUEST_METHOD"] != "POST") {
		$statService->registerView($vacancyDto->id);
	}
	$arItem["VIEWS"] = $statService->getViews($vacancyDto->id);

	foreach ($vacancyService->getRelated($vacancyDto, $arParams["RELATED_COUNT"]) as $relatedDto) {
		$arResult["RELATED"][] = $buildItemArray($relatedDto, $arResult["SECTIONS"], $BASE_URL, false);
	}

	$arResult["ITEM"] = $arItem;

	$APPLICATION->SetTitle(str_replace("#NAME#", $arItem["NAME"], GetMessage("LEGACY_VACANCIES_TITLE_DETAIL")));
	$APPLICATION->AddChainItem(GetMessage("LEGACY_VACANCIES_TITLE_LIST"), $BASE_URL);
	if (strlen((string)$arItem["SECTION_NAME"]) > 0 && strlen((string)$arItem["SECTION_URL"]) > 0) {
		$APPLICATION->AddChainItem($arItem["SECTION_NAME"], $arItem["SECTION_URL"]);
	}
	$APPLICATION->AddChainItem($arItem["NAME"]);

	if ($arParams["SHOW_POPULAR"] == "Y") {
		foreach ($vacancyService->getPopular($arParams["POPULAR_COUNT"], $vacancyDto->id) as $popularDto) {
			$arResult["POPULAR"][] = $buildItemArray($popularDto, $arResult["SECTIONS"], $BASE_URL, false);
		}
	}

	$this->IncludeComponentTemplate();
	return;
}

// ==================================================================
// СПИСОК (через VacancyService поверх ElementVacancyTable, без N+1)
// ==================================================================

$listDto = $vacancyService->getList(new \Ws\Vacancies\Public\Dto\VacancyFilterDto(
	city: $arFilterCurrent["city"],
	section: $arFilterCurrent["section"],
	exp: $arFilterCurrent["exp"],
	salary: $arFilterCurrent["salary"],
	q: $arFilterCurrent["q"],
	hot: $arFilterCurrent["hot"] === "Y",
	fav: $arFilterCurrent["fav"] === "Y",
	favoriteIds: array_map("intval", $arResult["FAVORITES"]),
	sort: $arFilterCurrent["sort"],
	page: $arFilterCurrent["page"],
	pageSize: $arParams["PAGE_SIZE"],
));

foreach ($listDto->items as $itemDto) {
	$arResult["ITEMS"][] = $buildItemArray($itemDto, $arResult["SECTIONS"], $BASE_URL, true);
}

$iTotal = $listDto->total;
$iPages = $listDto->pages;
$iPage = $listDto->page;

$arNav = array(
	"PAGE" => $iPage,
	"PAGES" => $iPages,
	"TOTAL" => $iTotal,
	"PAGE_SIZE" => $arParams["PAGE_SIZE"],
	"PREV_URL" => "",
	"NEXT_URL" => "",
	"URLS" => array(),
);
$arUrlParams = $arFilterCurrent;
unset($arUrlParams["page"]);
if ($arUrlParams["sort"] == $arParams["DEFAULT_SORT"]) {
	unset($arUrlParams["sort"]);
}
for ($i = 1; $i <= $iPages; $i++) {
	$arNav["URLS"][$i] = legacy_build_url($BASE_URL, $arUrlParams, array("page" => ($i > 1 ? $i : "")));
}
if ($iPage > 1) {
	$arNav["PREV_URL"] = $arNav["URLS"][$iPage - 1];
}
if ($iPage < $iPages) {
	$arNav["NEXT_URL"] = $arNav["URLS"][$iPage + 1];
}
$arResult["NAV"] = $arNav;

$arResult["SORT_URLS"] = array();
foreach (array("date", "salary", "views", "name") as $sortCode) {
	$arResult["SORT_URLS"][$sortCode] = legacy_build_url($BASE_URL, $arUrlParams, array("sort" => ($sortCode == $arParams["DEFAULT_SORT"] ? "" : $sortCode), "page" => ""));
}
$arResult["RESET_URL"] = $BASE_URL;

if ($arParams["SHOW_POPULAR"] == "Y") {
	foreach ($vacancyService->getPopular($arParams["POPULAR_COUNT"]) as $popularDto) {
		$arResult["POPULAR"][] = $buildItemArray($popularDto, $arResult["SECTIONS"], $BASE_URL, false);
	}
}

$title = GetMessage("LEGACY_VACANCIES_TITLE_LIST");
if ($arFilterCurrent["section"] > 0 && isset($arResult["SECTIONS"][$arFilterCurrent["section"]])) {
	$title .= ": " . $arResult["SECTIONS"][$arFilterCurrent["section"]]["NAME"];
}
if ($arFilterCurrent["city"] > 0 && isset($arResult["CITIES"][$arFilterCurrent["city"]])) {
	$title .= " — " . $arResult["CITIES"][$arFilterCurrent["city"]];
}
if ($iPage > 1) {
	$title .= ", страница " . $iPage;
}
$APPLICATION->SetTitle($title);
$APPLICATION->AddChainItem(GetMessage("LEGACY_VACANCIES_TITLE_LIST"), $BASE_URL);

$this->IncludeComponentTemplate();
