<?php

declare(strict_types=1);

use Bitrix\Main\Config\Option;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;

Loc::loadMessages(__FILE__);

class ws_faq extends CModule
{
    public $MODULE_ID = 'ws.faq';

    public function __construct()
    {
        require __DIR__ . '/version.php';

        $this->MODULE_VERSION = $arModuleVersion['VERSION'];
        $this->MODULE_VERSION_DATE = $arModuleVersion['VERSION_DATE'];
        $this->MODULE_NAME = Loc::getMessage('WS_FAQ_NAME');
        $this->MODULE_DESCRIPTION = Loc::getMessage('WS_FAQ_DESCRIPTION');
        $this->PARTNER_NAME = 'Ws';
    }

    public function DoInstall(): void
    {
        if ($GLOBALS['USER']->IsAdmin()) {
            $this->InstallDB();
        }
    }

    public function DoUninstall(): void
    {
        if ($GLOBALS['USER']->IsAdmin()) {
            $this->UnInstallDB();
        }
    }

    public function InstallDB(): bool
    {
        $result = $this->installMigrations();
        if (!$result->isSuccess()) {
            $GLOBALS['APPLICATION']->ThrowException(implode('<br>', $result->getErrorMessages()));
            return false;
        }

        ModuleManager::registerModule($this->MODULE_ID);

        return true;
    }

    public function UnInstallDB(bool $dropTables = true): bool
    {
        $result = $this->uninstallMigrations($dropTables);
        if (!$result->isSuccess()) {
            $GLOBALS['APPLICATION']->ThrowException(implode('<br>', $result->getErrorMessages()));
            return false;
        }

        Option::delete($this->MODULE_ID);
        ModuleManager::unRegisterModule($this->MODULE_ID);

        return true;
    }
}
