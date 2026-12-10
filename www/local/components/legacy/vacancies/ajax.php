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
use Ws\Vacancies\Public\Dto\VacancyResponseInputDto;
use Ws\Vacancies\Public\Service\FavoriteService;
use Ws\Vacancies\Public\Service\ResponseService;
use Ws\Vacancies\Public\Service\StatService;
use Ws\Vacancies\Public\Service\VacancyService;

require_once $_SERVER['DOCUMENT_ROOT'] . '/local/php_interface/include/legacy_helpers.php';

$GLOBALS['APPLICATION']->RestartBuffer();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$request = Context::getCurrent()->getRequest();
$action = trim((string)($request->get('action') ?? ''));
$result = ['success' => false];

if (!Loader::includeModule('ws.vacancies')) {
    $result['error'] = 'Модуль вакансий не установлен';
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
    die();
}

$locator = ServiceLocator::getInstance();
$vacancyService = $locator->get(VacancyService::class);
$favoriteService = $locator->get(FavoriteService::class);
$statService = $locator->get(StatService::class);
$responseService = $locator->get(ResponseService::class);

switch ($action) {
    case 'favorite':
        if (!$request->isPost() || !check_bitrix_sessid()) {
            $result['error'] = 'Сессия устарела, обновите страницу';
            break;
        }
        $id = (int)($request->getPost('id') ?? $request->get('id') ?? 0);
        if ($id <= 0) {
            $result['error'] = 'Не указана вакансия';
            break;
        }
        if (!$vacancyService->existsActive($id)) {
            $result['error'] = 'Вакансия не найдена';
            break;
        }
        $result['success'] = true;
        $result['favorite'] = $favoriteService->toggle($id);
        $result['count'] = $favoriteService->count();
        break;

    case 'favorites':
        $result['success'] = true;
        $result['items'] = $favoriteService->getIds();
        break;

    case 'views':
        $id = (int)($request->get('id') ?? 0);
        if ($id <= 0) {
            $result['error'] = 'Не указана вакансия';
            break;
        }
        $result['success'] = true;
        $result['views'] = $statService->getViews($id);
        $result['responses'] = $statService->getResponseCount($id);
        break;

    case 'respond':
        if (!$request->isPost()) {
            $result['error'] = 'Только POST';
            break;
        }
        if (!check_bitrix_sessid()) {
            $result['error'] = 'Сессия устарела, обновите страницу';
            break;
        }

        $vacancyId = (int)($request->getPost('vacancy_id') ?? 0);
        $name = legacy_clean($request->getPost('name') ?? '', 100);
        $email = legacy_clean($request->getPost('email') ?? '', 100);
        $phone = legacy_clean($request->getPost('phone') ?? '', 30);
        $message = legacy_clean_text($request->getPost('message') ?? '', 2000);

        $validation = $responseService->validate($name, $email, $phone, $message, 60);
        $errors = [];
        foreach ($validation->getErrors() as $error) {
            $errors[(string)$error->getCode()] = $error->getMessage();
        }

        $vacancyDto = $vacancyId > 0 ? $vacancyService->findActive(id: $vacancyId) : null;
        if ($vacancyDto === null) {
            $errors['vacancy'] = 'Вакансия не найдена или закрыта';
        }

        if ($errors !== []) {
            $result['errors'] = $errors;
            $result['error'] = implode('; ', $errors);
            break;
        }

        $ip = (string)($request->getRemoteAddress() ?? '');
        $userId = (int)CurrentUser::get()->getId();

        $createResult = $responseService->create(new VacancyResponseInputDto(
            vacancyId: $vacancyDto->id,
            userId: $userId,
            name: $name,
            email: $email,
            phone: $phone,
            message: $message,
            ip: $ip,
        ));
        if (!$createResult->isSuccess()) {
            $result['error'] = 'Не удалось сохранить отклик';
            legacy_log('ajax response insert failed', ['vacancy' => $vacancyId, 'email' => $email]);
            break;
        }

        $responseId = (int)($createResult->getData()['ID'] ?? 0);
        $responseService->markSent();
        if (defined('BX_COMP_MANAGED_CACHE')) {
            $taggedCache = Application::getInstance()->getTaggedCache();
            $taggedCache->clearByTag('ws_vacancies');
            $taggedCache->clearByTag('ws_vacancies_item_' . $vacancyDto->id);
        }

        $host = (string)Context::getCurrent()->getServer()->getHttpHost();
        CEvent::Send('LEGACY_VACANCY_RESPONSE', SITE_ID, [
            'VACANCY_ID' => $vacancyDto->id,
            'VACANCY_NAME' => $vacancyDto->name,
            'VACANCY_URL' => 'http://' . $host . legacy_vacancy_url(['ID' => $vacancyDto->id, 'CODE' => $vacancyDto->code]),
            'NAME' => $name,
            'EMAIL' => $email,
            'PHONE' => $phone,
            'MESSAGE' => $message,
            'EMAIL_TO' => '',
            'RESPONSE_ID' => $responseId,
        ]);

        $result['success'] = true;
        $result['message'] = 'Спасибо! Отклик отправлен.';
        break;

    default:
        $result['error'] = 'Неизвестное действие';
        break;
}

echo json_encode($result, JSON_UNESCAPED_UNICODE);
die();
