/*!
 * Form Portal - JavaScript embed (auto-resizing iframe).
 * Usage:
 *   <script src="https://example.com/form/embed.js" data-form="ticket-registration" data-height="900"></script>
 *   or place <div data-fb-form="ticket-registration"></div> anywhere and include the script once.
 */
(function () {
    'use strict';
    var script = document.currentScript || (function () { var s = document.getElementsByTagName('script'); return s[s.length - 1]; })();
    var base = script.src.replace(/\/embed\.js(\?.*)?$/, '');

    function makeFrame(slug, height, isTabs) {
        var f = document.createElement('iframe');
        f.src = base + (isTabs ? '/tabs.php' : '/public.php') + '?slug=' + encodeURIComponent(slug) + '&embed=1';
        f.title = slug.replace(/-/g, ' ');
        f.setAttribute('loading', 'lazy');
        f.setAttribute('frameborder', '0');
        f.setAttribute('scrolling', 'no');
        f.setAttribute('data-fb-slug', slug);
        f.style.cssText = 'width:100%;max-width:100%;border:0;display:block;overflow:hidden;height:' + (parseInt(height, 10) || 900) + 'px;';
        return f;
    }

    var targets = document.querySelectorAll('[data-fb-form], [data-fb-tabs]');
    for (var i = 0; i < targets.length; i++) {
        if (targets[i].getAttribute('data-fb-mounted')) { continue; }
        targets[i].setAttribute('data-fb-mounted', '1');
        var isT = targets[i].hasAttribute('data-fb-tabs');
        targets[i].appendChild(makeFrame(targets[i].getAttribute(isT ? 'data-fb-tabs' : 'data-fb-form'), targets[i].getAttribute('data-height'), isT));
    }
    if (script.getAttribute('data-form')) {
        script.parentNode.insertBefore(makeFrame(script.getAttribute('data-form'), script.getAttribute('data-height')), script.nextSibling);
    }
    if (script.getAttribute('data-tabs')) {
        script.parentNode.insertBefore(makeFrame(script.getAttribute('data-tabs'), script.getAttribute('data-height'), true), script.nextSibling);
    }

    if (!window.__fbEmbedListener) {
        window.__fbEmbedListener = true;
        window.addEventListener('message', function (e) {
            var d = e.data || {};
            if (!d.slug || (!d.fbFormHeight && d.fbFormScroll === undefined)) { return; }
            var frames = document.querySelectorAll('iframe[data-fb-slug], iframe[src*="/embed/"], iframe[src*="/tabs-embed/"], iframe[src*="embed=1"]');
            for (var j = 0; j < frames.length; j++) {
                if (frames[j].contentWindow !== e.source) { continue; }
                if (d.fbFormHeight) {
                    var nh = Math.max(200, Math.min(20000, parseInt(d.fbFormHeight, 10) || 0));
                    var cur = parseInt(frames[j].style.height, 10) || frames[j].offsetHeight;
                    if (Math.abs(nh - cur) > 2) { frames[j].style.height = nh + 'px'; } // no padding added = no grow loop
                }
                if (d.fbFormScroll !== undefined) {
                    var top = frames[j].getBoundingClientRect().top + window.pageYOffset + d.fbFormScroll - 20;
                    if (top < window.pageYOffset) { window.scrollTo({ top: top, behavior: 'smooth' }); }
                }
            }
        });
    }
})();
