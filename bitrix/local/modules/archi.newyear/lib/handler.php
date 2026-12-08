<?php
// ARCHI — პორტალის საახალწლო გაფორმება (1.0.0, 2026-12-08).
//
// ყველა გვერდზე (ადმინ-პანელის, სლაიდერების და AJAX-ის გარდა) ამატებს:
//   • ნელ თოვლს (canvas, დაწკაპუნებას არ უშლის ხელს),
//   • ზედა კიდეზე მოციმციმე ნათურების გირლანდას,
//   (1.0.1: მთვლელი ღილაკი ამოღებულია მომხმარებლის თხოვნით.)
//
// მხოლოდ ვიზუალია: მონაცემებს და სხვის კოდს არ ეხება. DATE_FROM..DATE_TO-ს გარეთ თავისით გამორთულია.
// ტესტ-რეჟიმი: მოდულის პარამეტრი only_users (მძიმით გამოყოფილი ID-ები). ცარიელი = ყველა თანამშრომელი.
// Uninstall აბრუნებს ყველაფერს.

namespace Archi\NewYear;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Page\Asset;

class Handler
{
    const DATE_FROM = '2026-12-01';
    const DATE_TO = '2027-01-14';      // ძველით ახალი წლის ჩათვლით

    public static function onProlog()
    {
        try {
            if (defined('ADMIN_SECTION') && ADMIN_SECTION === true) {
                return;
            }
            $today = date('Y-m-d');
            if ($today < self::DATE_FROM || $today > self::DATE_TO) {
                return;
            }
            global $USER;
            if (!is_object($USER) || !$USER->IsAuthorized()) {
                return;
            }
            $request = \Bitrix\Main\Context::getCurrent()->getRequest();
            if ($request->isAjaxRequest() || $request->isPost() || $request->get('IFRAME') === 'Y') {
                return;
            }
            $page = (string)$request->getRequestedPage();
            foreach (array('/bitrix/', '/rest/', '/mobile/', '/desktop_app/', '/local/', '/pub/', '/online/', '/upload/') as $skip) {
                if (strpos($page, $skip) === 0) {
                    return;
                }
            }
            $only = trim((string)Option::get('archi.newyear', 'only_users', ''));
            if ($only !== '' && !in_array((int)$USER->GetID(), array_map('intval', explode(',', $only)), true)) {
                return;
            }
            Asset::getInstance()->addString('<style>' . self::css() . '</style><script>' . self::script() . '</script>');
        } catch (\Throwable $e) {
            error_log('[archi.newyear] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        }
    }

    private static function css()
    {
        return <<<'CSS'
#archi-ny-snow{position:fixed;left:0;top:0;width:100%;height:100%;pointer-events:none;z-index:99990}
#archi-ny-garland{position:fixed;left:0;top:0;width:100%;height:34px;pointer-events:none;z-index:99991;overflow:hidden}
#archi-ny-garland svg{position:absolute;left:0;top:0}
#archi-ny-garland i{position:absolute;width:7px;height:10px;border-radius:50% 50% 50% 50%/40% 40% 60% 60%;animation:archi-ny-blink 2.4s infinite ease-in-out}
#archi-ny-garland i:before{content:"";position:absolute;left:1.5px;top:-3px;width:4px;height:3px;background:#3d4b45;border-radius:1px}
@keyframes archi-ny-blink{0%,100%{opacity:1;filter:brightness(1.25)}50%{opacity:.35;filter:brightness(.8)}}
@media (prefers-reduced-motion:reduce){#archi-ny-garland i{animation:none}}
@media print{#archi-ny-snow,#archi-ny-garland{display:none!important}}
CSS;
    }

    private static function script()
    {
        return <<<'JS'
(function () {
    if (window.top !== window || window.__archiNY) { return; }
    window.__archiNY = true;
    var COLORS = ['#ff4d4d', '#ffd23f', '#3ddc84', '#4da6ff', '#ff8ad8'];
    var canvas, ctx, flakes = [], raf = 0, garland, last = 0;
    var calm = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;


    function buildGarland() {
        if (!garland) { return; }
        var w = window.innerWidth, step = 46, n = Math.ceil(w / step), d = 'M0 3', html = '', i;
        for (i = 0; i < n; i++) { d += ' Q' + (i * step + step / 2) + ' 13 ' + ((i + 1) * step) + ' 3'; }
        html = '<svg width="' + (n * step) + '" height="30"><path d="' + d + '" fill="none" stroke="#3d4b45" stroke-width="1.5"/></svg>';
        for (i = 0; i < n; i++) {
            var c = COLORS[i % COLORS.length];
            html += '<i style="left:' + (i * step + step / 2 - 3.5) + 'px;top:10px;background:' + c + ';box-shadow:0 0 7px 1px ' + c +
                ';animation-delay:' + ((i % 5) * 0.45).toFixed(2) + 's"></i>';
        }
        garland.innerHTML = html;
    }

    function resize() {
        if (canvas) { canvas.width = window.innerWidth; canvas.height = window.innerHeight; }
        buildGarland();
    }

    function newFlake(top) {
        return { x: Math.random() * window.innerWidth, y: top ? -20 : Math.random() * window.innerHeight,
            s: 10 + Math.random() * 14, v: 0.35 + Math.random() * 0.9, a: Math.random() * 6.28, w: 0.3 + Math.random() * 0.7,
            g: ['❄', '❅', '❆', '•'][Math.floor(Math.random() * 4)], o: 0.45 + Math.random() * 0.45 };
    }

    function frame(t) {
        raf = requestAnimationFrame(frame);
        if (t - last < 33) { return; }
        last = t;
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        for (var i = 0; i < flakes.length; i++) {
            var f = flakes[i];
            f.y += f.v; f.a += 0.012; f.x += Math.sin(f.a) * f.w;
            if (f.y > canvas.height + 20) { flakes[i] = f = newFlake(true); }
            ctx.font = f.s + 'px sans-serif';
            ctx.fillStyle = 'rgba(140,190,245,' + f.o + ')';
            ctx.fillText(f.g, f.x, f.y);
        }
    }

    function start() {
        if (!canvas) {
            canvas = document.createElement('canvas'); canvas.id = 'archi-ny-snow'; document.body.appendChild(canvas);
            ctx = canvas.getContext('2d');
            garland = document.createElement('div'); garland.id = 'archi-ny-garland'; document.body.appendChild(garland);
        }
        canvas.style.display = ''; garland.style.display = '';
        resize();
        if (!calm && !raf) {
            flakes = []; for (var i = 0; i < 40; i++) { flakes.push(newFlake(false)); }
            raf = requestAnimationFrame(frame);
        }
    }

    function stop() {
        if (raf) { cancelAnimationFrame(raf); raf = 0; }
        if (canvas) { canvas.style.display = 'none'; garland.style.display = 'none'; }
    }

    function init() {
        if (!document.body) { return setTimeout(init, 100); }
        window.addEventListener('resize', resize);
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) { if (raf) { cancelAnimationFrame(raf); raf = 0; } }
            else if (!calm && canvas && !raf) { raf = requestAnimationFrame(frame); }
        });
        start();
    }

    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
JS;
    }
}
