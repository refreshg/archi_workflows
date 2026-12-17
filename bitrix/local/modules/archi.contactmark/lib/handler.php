<?php
// ARCHI — კონტაქტის ნიშანი: აქვს თუ არა პირადი ნომერი და მეილი (2026-12-17, ანასტასიას მოთხოვნა).
//
// ერთი და იგივე კლიენტი ხშირად რამდენიმე კონტაქტადაა შენახული. კონტაქტის არჩევის სიაში (BX.UI.Dropdown — დილი, ლიდი,
// თიქეთი, ყველა ფაიფლაინი) და კლიენტის ბარათზე (/crm/contact/details/ID/) ჩნდება ნიშანი:
//   „პ/ნ“          — შევსებულია მხოლოდ პირადი ნომერი;
//   „პ/ნ + მეილი“  — შევსებულია პირადი ნომერიც და მეილიც;
//   „პასპორტი“ / „პასპორტი + მეილი“ — იგივე, როცა პირადი ნომერი ცარიელია და პასპორტის ნომერია შევსებული.
// თუ არც პირადი ნომერია და არც პასპორტი, ნიშანი არ ჩანს. თვითონ ნომერი ბრაუზერში არ იგზავნება — მხოლოდ „აქვს / არ აქვს“.
// ბირთვის ფაილებს და მონაცემებს არ ვცვლით. Uninstall-ის შემდეგ ნიშანი ქრება.
//
// ვინ ხედავს — ოფცია archi.contactmark / users: „*“ = ყველა, ან ID-ები მძიმით („1“ = ტესტი); ცარიელი = არავინ.

namespace Archi\ContactMark;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\Page\Asset;

class Handler
{
    const PN_FIELD = 'UF_CRM_1585637624945'; // კონტაქტი: პირადი ნომერი
    const PS_FIELD = 'UF_CRM_1753701866075'; // კონტაქტი: პასპორტის ნომერი
    const MIN_LEN = 5;                       // „-“, „0“ და მსგავსი ჩანაწერი ნომრად არ ითვლება
    const MAX_IDS = 100;

    public static function userAllowed($userId)
    {
        $users = trim((string)Option::get('archi.contactmark', 'users', ''));
        if ($users === '*') {
            return true;
        }
        return $users !== '' && in_array((int)$userId, array_map('intval', explode(',', $users)), true);
    }

    // array(contactId => 'pn' | 'pn_mail' | 'ps' | 'ps_mail') — მხოლოდ იმ კონტაქტებზე, რომლებსაც მომხმარებელი ხედავს
    public static function marks(array $ids)
    {
        global $USER;
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $ids), function ($v) { return $v > 0; }))), 0, self::MAX_IDS);
        if (!$ids || !self::userAllowed($USER->GetID()) || !Loader::includeModule('crm')) {
            return array();
        }
        $visible = array();
        $res = \CCrmContact::GetListEx(array(), array('@ID' => $ids), false, false, array('ID'));
        while ($row = $res->Fetch()) {
            $visible[] = (int)$row['ID'];
        }
        if (!$visible) {
            return array();
        }
        $list = implode(',', $visible);
        $db = \Bitrix\Main\Application::getConnection();
        $marks = array();
        $res = $db->query('SELECT VALUE_ID, ' . self::PN_FIELD . ' PN, ' . self::PS_FIELD . ' PS FROM b_uts_crm_contact WHERE VALUE_ID IN (' . $list . ')');
        while ($row = $res->fetch()) {
            if (self::filled($row['PN'])) {
                $marks[(int)$row['VALUE_ID']] = 'pn';
            } elseif (self::filled($row['PS'])) {
                $marks[(int)$row['VALUE_ID']] = 'ps';
            }
        }
        if ($marks) {
            $res = $db->query("SELECT DISTINCT ELEMENT_ID FROM b_crm_field_multi WHERE ENTITY_ID = 'CONTACT' AND TYPE_ID = 'EMAIL'"
                . ' AND ELEMENT_ID IN (' . implode(',', array_keys($marks)) . ") AND VALUE LIKE '%@%'");
            while ($row = $res->fetch()) {
                $marks[(int)$row['ELEMENT_ID']] .= '_mail';
            }
        }
        return $marks;
    }

    private static function filled($value)
    {
        return mb_strlen(preg_replace('/[^\p{L}\p{N}]+/u', '', (string)$value)) >= self::MIN_LEN;
    }

    public static function onProlog()
    {
        try {
            if ((defined('ADMIN_SECTION') && ADMIN_SECTION === true) || defined('PUBLIC_AJAX_MODE')) {
                return;
            }
            global $USER;
            if (!is_object($USER) || !$USER->IsAuthorized() || !self::userAllowed($USER->GetID())) {
                return;
            }
            $request = \Bitrix\Main\Context::getCurrent()->getRequest();
            if ($request->isAjaxRequest()) {
                return;
            }
            $contactId = 0;
            if (preg_match('#^/crm/contact/details/(\d+)/#', (string)$request->getRequestedPage(), $m)) {
                $contactId = (int)$m[1];
            }
            Asset::getInstance()->addString('<style>' . self::css() . '</style><script>window.ARCHI_CONTACTMARK={contactId:' . $contactId . '};' . self::js() . '</script>');
        } catch (\Throwable $e) {
            error_log('[archi.contactmark] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        }
    }

    private static function css()
    {
        return '.archi-cmark{display:inline-block;margin-left:8px;padding:0 8px;border-radius:9px;font:600 11px/18px "Open Sans",Arial,sans-serif;vertical-align:middle;white-space:nowrap;color:#fff}'
            . '.archi-cmark-pn,.archi-cmark-ps{background:#2f80d1}.archi-cmark-pn_mail,.archi-cmark-ps_mail{background:#2e9e4f}'
            . '.archi-cmark-page{font-size:13px;line-height:24px;border-radius:12px;padding:0 12px;margin:0 10px}';
    }

    private static function js()
    {
        return <<<'JS'
(function () {
    var C = window.ARCHI_CONTACTMARK; if (!C || C.ready) { return; } C.ready = true;
    var TEXT = {pn: 'პ/ნ', pn_mail: 'პ/ნ + მეილი', ps: 'პასპორტი', ps_mail: 'პასპორტი + მეილი'};
    var HINT = {
        pn: 'კონტაქტს აქვს პირადი ნომერი, მეილი არ აქვს', pn_mail: 'კონტაქტს აქვს პირადი ნომერიც და მეილიც',
        ps: 'კონტაქტს აქვს პასპორტის ნომერი, მეილი არ აქვს', ps_mail: 'კონტაქტს აქვს პასპორტის ნომერიც და მეილიც'
    };

    function badge(kind, extra) {
        var s = document.createElement('span');
        s.className = 'archi-cmark archi-cmark-' + kind + (extra || '');
        s.textContent = TEXT[kind]; s.title = HINT[kind];
        return s;
    }
    function load(ids, cb) {
        BX.ajax.runAction('archi:contactmark.mark.get', {data: {ids: ids}}).then(function (r) { cb((r.data && r.data.marks) || {}); }, function () {});
    }
    function contactId(item) {
        if (!item || typeof item !== 'object') { return 0; }
        var t = item.type || item.typeName || item.entityTypeName || (item.attributes && item.attributes.type) || '';
        return String(t).toUpperCase() === 'CONTACT' ? (parseInt(item.id || item.entityId, 10) || 0) : 0;
    }

    // სიის დახატვის შემდეგ ნიშანი ემატება თითო კონტაქტის სახელს
    function decorate(dd) {
        var items = (dd.getItems && dd.getItems()) || [], ids = [];
        if (!items.forEach) { return; }
        items.forEach(function (it) { var id = contactId(it); if (id) { ids.push(id); } });
        if (!ids.length) { return; }
        load(ids, function (marks) {
            items.forEach(function (it) {
                var kind = marks[contactId(it)], name = it && it.node && it.node.querySelector('.ui-dropdown-item-name');
                if (TEXT[kind] && name && !name.querySelector('.archi-cmark')) { name.appendChild(badge(kind)); }
            });
        });
    }
    function patch() {
        var D = window.BX && BX.UI && BX.UI.Dropdown, p = D && D.prototype;
        if (!p || p.archiContactMark || typeof p.renderItemsToInnerContainer !== 'function') { return; }
        p.archiContactMark = true;
        var orig = p.renderItemsToInnerContainer;
        p.renderItemsToInnerContainer = function () {
            var r = orig.apply(this, arguments);
            try { decorate(this); } catch (e) {}
            return r;
        };
    }
    // BX.UI.Dropdown შეიძლება გვიან ჩაიტვირთოს — ვამოწმებთ, როცა მომხმარებელი ველში შედის ან წერს
    document.addEventListener('focusin', patch, true);
    document.addEventListener('input', patch, true);

    // კლიენტის ბარათი
    function page() {
        load([C.contactId], function (marks) {
            var old = document.querySelector('.archi-cmark-page'); if (old) { old.parentNode.removeChild(old); }
            var kind = marks[C.contactId], t = document.getElementById('pagetitle');
            if (!TEXT[kind] || !t) { return; }
            var box = t.closest('.ui-toolbar-title-item-box') || t;
            if (box !== t) { box.appendChild(badge(kind, ' archi-cmark-page')); } else { t.parentNode.insertBefore(badge(kind, ' archi-cmark-page'), t.nextSibling); }
        });
    }
    function start() {
        patch();
        if (C.contactId && window.BX) {
            page();
            if (BX.addCustomEvent) { BX.addCustomEvent(window, 'onCrmEntityUpdate', function () { setTimeout(page, 500); }); }
        }
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', start); } else { start(); }
})();
JS;
    }
}
