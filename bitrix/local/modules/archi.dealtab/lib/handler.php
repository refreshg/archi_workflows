<?php
// ARCHI — გარე აპლიკაციის ჩანართი დილის ბარათზე მხოლოდ არჩეულ ფაიფლაინებში (2026-12-04).
//
// Bitrix-ის CRM_DEAL_DETAIL_TAB ჩანართი ყველა ფაიფლაინის დილზე ჩნდება — ფაიფლაინით შეზღუდვა თვითონ არ აქვს
// (onEntityDetailsTabsInitialized ივენთი REST ჩანართების დამატებამდე ეშვება, ამიტომ იქიდან ვერ მოიხსნება).
// ეს მოდული დილის ბარათის გვერდზე (/crm/deal/details/ID/), თუ დილი ნებადართულ ფაიფლაინში არ არის,
// უმატებს პატარა CSS + სკრიპტს, რომელიც ამ აპლიკაციის ჩანართის ღილაკს მენიუდან (და „მეტი“-დან) აქრობს.
// ნებადართულ ფაიფლაინში ჩანართის ღილაკს „პროდუქტების მართვის“ ღილაკის გვერდით (მის შემდეგ) გადადგამს. სხვის კოდს არ ეხება; Uninstall-ის შემდეგ ჩანართი ყველგან გამოჩნდება.

namespace Archi\DealTab;

use Bitrix\Main\Loader;
use Bitrix\Main\Page\Asset;

class Handler
{
    // აპლიკაციის ID (b_rest_app) => ფაიფლაინები, სადაც მისი ჩანართი ჩანს
    const APP_CATEGORIES = array(
        39 => array(0), // „ხელშეკრულებები“ (legal) — მხოლოდ Sales
        40 => array(0), // „Archi Sales (test)“ — მხოლოდ Sales (1.3.0)
    );

    // სატესტო აპლიკაცია => მხოლოდ ეს დილები. ტესტის დასრულების შემდეგ ჩანაწერი აქედან წაიშლება და ჩანართი მთელ ფაიფლაინზე გაიხსნება.
    const APP_DEALS = array(
        40 => array(1536905),
    );

    const PLACEMENT = 'CRM_DEAL_DETAIL_TAB';

    // ნებადართულ ფაიფლაინში ჩანართის ღილაკი ამ ჩანართის („პროდუქტების მართვა“) გვერდით გადაიდგმება
    const AFTER_TAB = 'products_management';

    // ამ დილზე დასამალი ჩანართების id-ები (tab_rest_N)
    public static function hiddenTabs($dealId)
    {
        $t = self::tabsFor($dealId);
        return $t['hide'];
    }

    // array('hide' => დასამალი, 'show' => საჩვენებელი ჩანართების id-ები) ამ დილისთვის
    public static function tabsFor($dealId)
    {
        $none = array('hide' => array(), 'show' => array());
        if (!Loader::includeModule('rest') || !Loader::includeModule('crm')) {
            return $none;
        }
        $byApp = array();
        foreach (\Bitrix\Rest\PlacementTable::getHandlersList(self::PLACEMENT, true) as $h) {
            if (isset(self::APP_CATEGORIES[(int)$h['APP_ID']])) {
                $byApp[(int)$h['APP_ID']][] = 'tab_rest_' . (int)$h['ID'];
            }
        }
        if (!$byApp) {
            return $none;
        }
        $dealId = (int)$dealId;
        $category = null; // ახალი (ჯერ შეუნახავი) დილი — ჩანართი იმალება
        if ($dealId > 0) {
            $category = (int)\CCrmDeal::GetCategoryID($dealId);
        }
        $hide = array();
        $show = array();
        foreach ($byApp as $appId => $tabs) {
            $dealAllowed = !isset(self::APP_DEALS[$appId]) || in_array($dealId, self::APP_DEALS[$appId], true);
            if ($category === null || !$dealAllowed || !in_array($category, self::APP_CATEGORIES[$appId], true)) {
                $hide = array_merge($hide, $tabs);
            } else {
                $show = array_merge($show, $tabs);
            }
        }
        return array('hide' => $hide, 'show' => $show);
    }

    public static function onProlog()
    {
        try {
            if (defined('ADMIN_SECTION') && ADMIN_SECTION === true) {
                return;
            }
            global $USER;
            if (!is_object($USER) || !$USER->IsAuthorized()) {
                return;
            }
            $page = (string)\Bitrix\Main\Context::getCurrent()->getRequest()->getRequestedPage();
            if (!preg_match('#^/crm/deal/details/(\d+)/#', $page, $m)) {
                return;
            }
            $tabs = self::tabsFor((int)$m[1]);
            $hide = $tabs['hide'];
            if ($tabs['show']) {
                $move = json_encode(array('ids' => array_values($tabs['show']), 'after' => self::AFTER_TAB), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                Asset::getInstance()->addString('<script>window.ARCHI_DEALTAB_MOVE=' . $move . ';' . self::moveJs() . '</script>');
                // ჩარჩო სტანდარტულად 600px-ია — ვზრდით თითქმის ეკრანის სიმაღლემდე (1.2.0)
                $tall = '';
                foreach ($tabs['show'] as $id) {
                    $tall .= '[data-tab-id="' . $id . '"] iframe{height:calc(100vh - 60px)!important;min-height:600px!important}';
                }
                Asset::getInstance()->addString('<style>' . $tall . '</style>');
            }
            if (!$hide) {
                return;
            }
            $css = '';
            foreach ($hide as $id) {
                $css .= '.main-buttons-item[data-id="' . $id . '"]{display:none!important}';
            }
            $cfg = json_encode(array_values($hide), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            Asset::getInstance()->addString('<style>' . $css . '</style>');
            Asset::getInstance()->addString('<script>window.ARCHI_DEALTAB_HIDE=' . $cfg . ';' . self::js() . '</script>');
        } catch (\Throwable $e) {
            error_log('[archi.dealtab] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        }
    }

    // ჩანართის ღილაკი გადაიდგმება „პროდუქტების მართვის“ ღილაკის შემდეგ (თუ უკვე იქ არ დგას), შემდეგ მენიუ თავიდან ითვლის სიგანეს.
    private static function moveJs()
    {
        return <<<'JS'
(function () {
    var C = window.ARCHI_DEALTAB_MOVE; if (!C || !C.ids || !C.ids.length) { return; }
    function place() {
        var anchor = document.querySelector('.main-buttons-item[data-id="' + C.after + '"]');
        if (!anchor || !anchor.parentNode) { return false; }
        var moved = false, prev = anchor;
        for (var i = 0; i < C.ids.length; i++) {
            var el = anchor.parentNode.querySelector('.main-buttons-item[data-id="' + C.ids[i] + '"]');
            if (!el) { return false; }
            if (prev.nextElementSibling !== el) { anchor.parentNode.insertBefore(el, prev.nextElementSibling); moved = true; }
            prev = el;
        }
        if (moved) { try { window.dispatchEvent(new Event('resize')); } catch (e) {} }
        return true;
    }
    function start() {
        var n = 0, t = setInterval(function () { if (place() || ++n > 40) { clearInterval(t); } }, 250);
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', start); } else { start(); }
})();
JS;
    }

    // ღილაკს DOM-იდან ვშლით: მხოლოდ CSS-ით დამალული პუნქტი „მეტი“ მენიუში მაინც გამოჩნდებოდა.
    private static function js()
    {
        return <<<'JS'
(function () {
    var ids = window.ARCHI_DEALTAB_HIDE || []; if (!ids.length) { return; }
    function sweep() {
        for (var i = 0; i < ids.length; i++) {
            var list = document.querySelectorAll('.main-buttons-item[data-id="' + ids[i] + '"]');
            for (var j = 0; j < list.length; j++) { if (list[j].parentNode) { list[j].parentNode.removeChild(list[j]); } }
        }
    }
    function start() {
        sweep();
        var n = 0, t = setInterval(function () { sweep(); if (++n > 40) { clearInterval(t); } }, 250);
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', start); } else { start(); }
})();
JS;
    }
}
