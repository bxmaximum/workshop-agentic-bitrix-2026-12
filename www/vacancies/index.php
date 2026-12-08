<?
/**
 * Раздел "Вакансии". Своя обёртка вместо шаблона сайта — так сделали в 2017,
 * когда раздел жил на поддомене и шаблон сайта туда не подходил.
 */
require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_before.php");
?><!DOCTYPE html>
<html lang="ru">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><? $APPLICATION->ShowTitle() ?></title>
	<? $APPLICATION->ShowHead() ?>
	<style>
		body { margin: 0; background: #fff; }
		.page { max-width: 1100px; margin: 0 auto; padding: 24px 20px 48px; }
		.page-header { display: flex; align-items: center; gap: 16px; padding: 12px 0 20px; border-bottom: 1px solid #e5e7eb; margin-bottom: 20px; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
		.page-header .logo { font-weight: 700; font-size: 18px; color: #111827; text-decoration: none; }
		.page-header nav a { color: #6b7280; text-decoration: none; margin-left: 16px; font-size: 14px; }
		.page-footer { margin-top: 48px; padding-top: 16px; border-top: 1px solid #e5e7eb; color: #9ca3af; font-size: 13px; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
	</style>
</head>
<body>
<? $APPLICATION->ShowPanel() ?>
<div class="page">
	<div class="page-header">
		<a class="logo" href="/">Компания</a>
		<nav><a href="/vacancies/">Вакансии</a><a href="/vacancies/?hot=Y">Горячие</a><a href="/vacancies/?fav=Y">Избранное</a></nav>
	</div>
	<?
	$APPLICATION->IncludeComponent(
		"legacy:vacancies",
		".default",
		array(
			"IBLOCK_TYPE" => "legacy",
			"IBLOCK_ID" => "",
			"PAGE_SIZE" => "5",
			"DEFAULT_SORT" => "date",
			"BASE_URL" => "/vacancies/",
			"SHOW_POPULAR" => "Y",
			"POPULAR_COUNT" => "5",
			"RELATED_COUNT" => "3",
			"SHOW_FORM" => "Y",
			"FORM_EMAIL_TO" => "hr@example.com",
			"FORM_EVENT_NAME" => "LEGACY_VACANCY_RESPONSE",
			"FORM_TIMEOUT" => "60",
			"CACHE_TIME" => "3600",
			"CACHE_TYPE" => "A",
		),
		false
	);
	?>
	<div class="page-footer">© Компания, 2017–<?= date("Y") ?>. Раздел вакансий.</div>
</div>
<?
require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/epilog_after.php");
?></body>
</html>
