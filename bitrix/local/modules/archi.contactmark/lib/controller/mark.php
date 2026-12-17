<?php
// AJAX: BX.ajax.runAction('archi:contactmark.mark.get', …) — მხოლოდ კითხულობს; სტანდარტული ფილტრები: ავტორიზაცია + CSRF.

namespace Archi\ContactMark\Controller;

use Archi\ContactMark\Handler;
use Bitrix\Main\Engine\Controller;

class Mark extends Controller
{
    public function getAction(array $ids = array())
    {
        return array('marks' => (object)Handler::marks($ids));
    }
}
