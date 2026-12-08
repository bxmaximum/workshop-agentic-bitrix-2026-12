<?php

declare(strict_types=1);

use Bitrix\Main\Config\Option;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;

Loc::loadMessages(__FILE__);

class ws_vacancies extends CModule
{
    public $MODULE_ID = 'ws.vacancies';

    public function __construct()
    {
        require __DIR__ . '/version.php';

        $this->MODULE_VERSION = (string)($arModuleVersion['VERSION'] ?? '1.0.0');
        $this->MODULE_VERSION_DATE = (string)($arModuleVersion['VERSION_DATE'] ?? '2026-12-08 00:00:00');
        $this->MODULE_NAME = Loc::getMessage('WS_VACANCIES_NAME') ?: 'Вакансии';
        $this->MODULE_DESCRIPTION = Loc::getMessage('WS_VACANCIES_DESCRIPTION') ?: 'Модуль раздела вакансий';
        $this->PARTNER_NAME = 'Ws';
    }

    public function DoInstall(): void
    {
        if (!$GLOBALS['USER']->IsAdmin()) {
            return;
        }

        // Таблицы legacy_vacancy_stat и legacy_vacancy_response уже существуют в БД с данными HR — не пересоздаём.
        ModuleManager::registerModule($this->MODULE_ID);
    }

    public function DoUninstall(): void
    {
        if (!$GLOBALS['USER']->IsAdmin()) {
            return;
        }

        // Таблицы legacy_vacancy_* принадлежат историческим данным — при удалении модуля не удаляем.
        Option::delete($this->MODULE_ID);
        ModuleManager::unRegisterModule($this->MODULE_ID);
    }
}
