<?php
// ინსტალაცია: Marketplace → Installed solutions → "ARCHI: ბილინგში ავტომატური გადაგზავნა" → Install.
// არეგისტრირებს მხოლოდ მოდულს და ორ handler-ს (crm:OnBeforeCrmDealUpdate, crm:OnAfterCrmDealUpdate).
// Uninstall ზუსტად ამავეს შლის (და მოდულის ერთჯერად აგენტებს, თუ რიგში დარჩა).

use Bitrix\Main\EventManager;
use Bitrix\Main\ModuleManager;

class archi_billingauto extends CModule
{
    public $MODULE_ID = 'archi.billingauto';
    public $MODULE_VERSION;
    public $MODULE_VERSION_DATE;
    public $MODULE_NAME = 'ARCHI: ბილინგში ავტომატური გადაგზავნა';
    public $MODULE_DESCRIPTION = 'Service Leads-ის დილი Key Handover ეტაპზე გადასვლისას ავტომატურად უშვებს პროცესს „billing bina Salele Add 678“ — მხოლოდ მაშინ, როცა პროცესის ყველა პირობა სრულდება.';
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
        $em = EventManager::getInstance();
        $em->registerEventHandlerCompatible('crm', 'OnBeforeCrmDealUpdate', $this->MODULE_ID, 'Archi\\BillingAuto\\Handler', 'onBeforeUpdate');
        $em->registerEventHandlerCompatible('crm', 'OnAfterCrmDealUpdate', $this->MODULE_ID, 'Archi\\BillingAuto\\Handler', 'onAfterUpdate');
        return true;
    }

    public function DoUninstall()
    {
        $em = EventManager::getInstance();
        $em->unRegisterEventHandler('crm', 'OnBeforeCrmDealUpdate', $this->MODULE_ID, 'Archi\\BillingAuto\\Handler', 'onBeforeUpdate');
        $em->unRegisterEventHandler('crm', 'OnAfterCrmDealUpdate', $this->MODULE_ID, 'Archi\\BillingAuto\\Handler', 'onAfterUpdate');
        \CAgent::RemoveModuleAgents($this->MODULE_ID);
        ModuleManager::unRegisterModule($this->MODULE_ID);
        return true;
    }
}
