<?php
// ARCHI — პორტალის საახალწლო გაფორმება (1.0.0, 2026-12-08).
//
// ყველა გვერდზე (ადმინ-პანელის, სლაიდერების და AJAX-ის გარდა) ამატებს:
//   • ნელ თოვლს (canvas, დაწკაპუნებას არ უშლის ხელს),
//   • ზედა კიდეზე მოციმციმე ნათურების გირლანდას,
//   • მარცხენა მენიუს კუთხეში („Bitrix24“-ის გვერდით) თოვლის ბაბუას, რომელიც 30 წამში ერთხელ, 16 წამით ამოიხედავს და ხელს აქნევს (1.1.0),
//   (1.0.1: მთვლელი ღილაკი ამოღებულია მომხმარებლის თხოვნით.)
//
// მხოლოდ ვიზუალია: მონაცემებს და სხვის კოდს არ ეხება. DATE_FROM..DATE_TO-ს გარეთ თავისით გამორთულია.
// ტესტ-რეჟიმი: მოდულის პარამეტრი only_users (მძიმით გამოყოფილი ID-ები). ცარიელი = ყველა თანამშრომელი.
// თოვლის ბაბუა ცალკე: santa_users („*“ = ყველა, ID-ები = ტესტი, ცარიელი = გამორთული).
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
            $santa = trim((string)Option::get('archi.newyear', 'santa_users', ''));
            $santaOn = $santa === '*' || ($santa !== '' && in_array((int)$USER->GetID(), array_map('intval', explode(',', $santa)), true));
            Asset::getInstance()->addString('<style>' . self::css() . ($santaOn ? self::santaCss() : '') . '</style><script>' . self::script() . ($santaOn ? self::santaScript() : '') . '</script>');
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

    private static function santaCss()
    {
        return <<<'CSS'

#archi-ny-santa{position:absolute;left:133px;bottom:0;width:107px;height:58px;overflow:hidden;pointer-events:none}
#archi-ny-santa svg{position:absolute;left:0;bottom:0;width:100px;height:58px;overflow:visible;transform-origin:50% 100%;animation:archi-ny-peek 16s infinite cubic-bezier(.4,0,.2,1)}
#archi-ny-santa .arm{transform-box:fill-box;transform-origin:35% 100%;animation:archi-ny-wave 16s infinite ease-in-out}
#archi-ny-santa .tail{transform-box:fill-box;transform-origin:10% 10%;animation:archi-ny-tail 3.2s infinite ease-in-out}
#archi-ny-santa .eyes{transform-box:fill-box;transform-origin:50% 50%;animation:archi-ny-eyes 4s infinite}
@keyframes archi-ny-peek{0%,3%{transform:translateY(62px) rotate(0)}9%{transform:translateY(26px) rotate(-3deg)}14%{transform:translateY(26px) rotate(3deg)}20%,84%{transform:translateY(0) rotate(0)}50%{transform:translateY(1px) rotate(-3deg)}68%{transform:translateY(1px) rotate(3deg)}92%,100%{transform:translateY(62px) rotate(0)}}
@keyframes archi-ny-wave{0%,24%,46%,58%,80%,100%{transform:rotate(0)}27%,33%,39%,61%,67%,73%{transform:rotate(22deg)}30%,36%,42%,64%,70%,76%{transform:rotate(-12deg)}}
@keyframes archi-ny-tail{0%,100%{transform:rotate(-5deg)}50%{transform:rotate(9deg)}}
@keyframes archi-ny-eyes{0%,92%,100%{transform:scaleY(1)}96%{transform:scaleY(.1)}}
@media (prefers-reduced-motion:reduce){#archi-ny-santa svg,#archi-ny-santa svg *{animation:none!important}}
@media print{#archi-ny-santa{display:none!important}}
CSS;
    }

    private static function santaScript()
    {
        return <<<'JS'

(function () {
    if (window.top !== window || window.__archiSanta) { return; }
    window.__archiSanta = true;
    var SVG = '<svg viewBox="0 0 150 87" aria-hidden="true"><defs><linearGradient id="anyR" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ff5a52"/><stop offset="1" stop-color="#c81e2b"/></linearGradient><linearGradient id="anyB" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fff"/><stop offset="1" stop-color="#d9e6f5"/></linearGradient><radialGradient id="anyF" cx=".5" cy=".4" r=".7"><stop offset="0" stop-color="#ffe0c7"/><stop offset="1" stop-color="#f3b48d"/></radialGradient></defs><path d="M22 90c2-16 17-22 43-22s41 6 43 22z" fill="url(#anyR)"/><g class="arm"><path d="M100 88c2-13 7-22 14-29l11 7c-5 8-8 14-9 24z" fill="url(#anyR)"/><path d="M111 60l14 9 4-7-14-9z" fill="#fff" stroke="#d5e2f0" stroke-width=".8"/><path d="M117 52c-3-5-2-12 3-15 3-2 6 0 7 3 3-3 8-3 10 1 3 6-1 15-8 20z" fill="#2fa866"/><path d="M116 50c-4-1-6-5-4-8 2-2 5-1 7 2z" fill="#2fa866"/></g><path d="M36 48c-5 20 6 41 29 41s34-21 29-41z" fill="url(#anyB)"/><ellipse cx="65" cy="46" rx="25" ry="19" fill="url(#anyF)"/><path d="M38 45c-4 12-1 27 9 36 5 4 11 6 18 6s13-2 18-6c10-9 13-24 9-36-2 8-6 11-12 11-6-1-10-2-15-2s-9 1-15 2c-6 0-10-3-12-11z" fill="url(#anyB)"/><path d="M46 70q4 8 11 11M84 70q-4 8-11 11M65 72v10" stroke="#c3d4e8" stroke-width="1.4" fill="none" stroke-linecap="round"/><ellipse cx="49" cy="50" rx="5" ry="3.4" fill="#ff8f86" opacity=".65"/><ellipse cx="81" cy="50" rx="5" ry="3.4" fill="#ff8f86" opacity=".65"/><path d="M58 61q7 8 14 0z" fill="#a8323a"/><path d="M65 55c-5-3-14-1-18 5 6 4 14 3 18-1 4 4 12 5 18 1-4-6-13-8-18-5z" fill="#fff" stroke="#d3e0ef" stroke-width=".8"/><ellipse cx="65" cy="51.5" rx="5" ry="4.2" fill="#f2836f"/><ellipse cx="63.4" cy="50" rx="1.6" ry="1.1" fill="#ffd0c4"/><g class="eyes"><ellipse cx="55" cy="43.5" rx="2.6" ry="3.1" fill="#2b2f3a"/><ellipse cx="75" cy="43.5" rx="2.6" ry="3.1" fill="#2b2f3a"/><circle cx="56" cy="42.3" r=".9" fill="#fff"/><circle cx="76" cy="42.3" r=".9" fill="#fff"/></g><path d="M49 38q5-4 10-1M71 37q5-3 10 1" stroke="#fff" stroke-width="3" fill="none" stroke-linecap="round"/><path d="M40 31C42 13 55 6 67 7c10 1 17 5 21 11 2 4 3 8 3 13z" fill="url(#anyR)"/><g class="tail"><path d="M70 7c16-2 28 6 31 21l-9 3C89 20 82 14 70 13z" fill="#d42834"/><circle cx="97" cy="32" r="6.5" fill="url(#anyB)"/></g><rect x="35" y="27" width="60" height="10" rx="5" fill="url(#anyB)" stroke="#d3e0ef" stroke-width=".6"/><path d="M50 14q5-4 11-4" stroke="#ff9b94" stroke-width="2" fill="none" stroke-linecap="round" opacity=".8"/><path d="M22 82c0-6 5-9 10-9s10 4 10 10v5H22z" fill="#2fa866"/></svg>';
    var n = 0;
    function put() {
        var h = document.querySelector('.menu-items-header');
        if (!h) { if (++n < 20) { setTimeout(put, 500); } return; }
        var d = document.createElement('div'); d.id = 'archi-ny-santa'; d.innerHTML = SVG; h.appendChild(d);
        // 16 წამი ჩანს, მერე 14 წამი სრულად გამორთულია (display:none — ანიმაცია ბრაუზერს აღარ ტვირთავს)
        (function cycle() {
            d.style.display = '';
            setTimeout(function () { d.style.display = 'none'; setTimeout(cycle, 14000); }, 15900);
        })();
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', put); } else { put(); }
})();
JS;
    }
}
