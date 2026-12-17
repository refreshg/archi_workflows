<?php
// ARCHI: კონტაქტის ნიშანი „პ/ნ“ / „პ/ნ + მეილი“. არეგისტრირებს ერთ handler-ს (main:OnProlog).
// Uninstall ზუსტად ამავეს შლის. მონაცემთა ბაზაში არაფერს ქმნის.

use Bitrix\Main\EventManager;
use Bitrix\Main\ModuleManager;

class archi_contactmark extends CModule
{
    public $MODULE_ID = 'archi.contactmark';
    public $MODULE_VERSION;
    public $MODULE_VERSION_DATE;
    public $MODULE_NAME = 'ARCHI: კონტაქტის ნიშანი (პირადი ნომერი, მეილი)';
    public $MODULE_DESCRIPTION = 'კონტაქტის არჩევისას და კლიენტის ბარათზე აჩვენებს, აქვს თუ არა კონტაქტს პირადი ნომერი და მეილი. მონაცემებს არ ცვლის.';
    public $PARTNER_NAME = 'ARCHI';
    public $PARTNER_URI = 'https://crm.archi.ge';

    public function __construct()
    {
        $arModuleVersion = array();
        include __DIR__ . '/version.php';
        $this->MODULE_VERSION = $arModuleVersion['VERSION'];
        $this->MODULE_VERSION_DATE = $arModuleVersion['VERSION_DATE'];
    }

    public function DoInstall()
    {
        ModuleManager::registerModule($this->MODULE_ID);
        EventManager::getInstance()->registerEventHandler('main', 'OnProlog', $this->MODULE_ID, 'Archi\\ContactMark\\Handler', 'onProlog');
        return true;
    }

    public function DoUninstall()
    {
        EventManager::getInstance()->unRegisterEventHandler('main', 'OnProlog', $this->MODULE_ID, 'Archi\\ContactMark\\Handler', 'onProlog');
        ModuleManager::unRegisterModule($this->MODULE_ID);
        return true;
    }
}
