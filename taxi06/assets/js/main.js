/* TAXI 06 — front-end scripts (no dependencies) */
(function () {
  'use strict';

  /* ---------- Carousel ---------- */
  document.querySelectorAll('[data-carousel]').forEach(function (car) {
    var slides = car.querySelectorAll('.slide');
    if (slides.length < 2) return;
    var dotsWrap = car.querySelector('[data-dots]');
    var idx = 0, timer = null, interval = parseInt(car.dataset.interval || '6000', 10);
    var dots = [];
    slides.forEach(function (_, i) {
      if (!dotsWrap) return;
      var b = document.createElement('button');
      b.setAttribute('aria-label', 'Diapositive ' + (i + 1));
      b.addEventListener('click', function () { go(i); restart(); });
      dotsWrap.appendChild(b); dots.push(b);
    });
    var tabs = car.querySelectorAll('[data-slide-to]');
    tabs.forEach(function (t) { t.addEventListener('click', function () { go(parseInt(t.dataset.slideTo, 10)); restart(); }); });
    function go(n) {
      slides[idx].classList.remove('is-active');
      dots[idx] && dots[idx].classList.remove('is-active');
      tabs[idx] && tabs[idx].classList.remove('is-active');
      idx = (n + slides.length) % slides.length;
      slides[idx].classList.add('is-active');
      dots[idx] && dots[idx].classList.add('is-active');
      if (tabs[idx]) { void tabs[idx].offsetWidth; tabs[idx].classList.add('is-active'); }
    }
    function restart() { clearInterval(timer); timer = setInterval(function () { go(idx + 1); }, interval); }
    var p = car.querySelector('[data-prev]'), nx = car.querySelector('[data-next]');
    p && p.addEventListener('click', function () { go(idx - 1); restart(); });
    nx && nx.addEventListener('click', function () { go(idx + 1); restart(); });
    var sx = null;
    car.addEventListener('touchstart', function (e) { sx = e.touches[0].clientX; }, { passive: true });
    car.addEventListener('touchend', function (e) {
      if (sx === null) return;
      var dx = e.changedTouches[0].clientX - sx;
      if (Math.abs(dx) > 50) { go(idx + (dx < 0 ? 1 : -1)); restart(); }
      sx = null;
    });
    car.addEventListener('mouseenter', function () { clearInterval(timer); });
    car.addEventListener('mouseleave', restart);
    go(0); restart();
  });

  /* ---------- Mobile menu ---------- */
  var toggle = document.querySelector('[data-nav-toggle]');
  var nav = document.querySelector('[data-nav]');
  if (toggle && nav) {
    toggle.addEventListener('click', function () {
      document.body.classList.toggle('nav-open');
    });
  }

  /* ---------- Sticky header ---------- */
  var header = document.querySelector('[data-sticky]');
  function onScroll() {
    if (header) header.classList.toggle('is-scrolled', window.scrollY > 40);
  }
  window.addEventListener('scroll', onScroll, { passive: true }); onScroll();

  /* ---------- Back to top on logo ---------- */
  document.querySelectorAll('[data-top]').forEach(function (a) {
    a.addEventListener('click', function (e) { e.preventDefault(); window.scrollTo({ top: 0, behavior: 'smooth' }); });
  });

  /* ---------- Disabled links (inner pages not online yet) ---------- */
  var toast = document.getElementById('toastDisabled'), tt;
  document.addEventListener('click', function (e) {
    var a = e.target.closest('a[data-disabled]');
    if (!a) return;
    e.preventDefault();
    document.body.classList.remove('nav-open');
    if (toast) {
      toast.classList.add('show'); clearTimeout(tt);
      tt = setTimeout(function () { toast.classList.remove('show'); }, 1800);
    }
  });

  /* ---------- Reveal on scroll ---------- */
  var els = document.querySelectorAll('.reveal');
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); }
      });
    }, { threshold: 0.12 });
    els.forEach(function (el) { io.observe(el); });
  } else { els.forEach(function (el) { el.classList.add('in'); }); }

  /* ---------- Count-up numbers (e.g. "10+", "24/7" stays as is) ---------- */
  document.querySelectorAll('[data-count]').forEach(function (el) {
    var raw = el.dataset.count, m = raw.match(/^(\d+)(\D*)$/);
    if (!m) return;
    var target = parseInt(m[1], 10), suffix = m[2];
    var obs = new IntersectionObserver(function (en) {
      if (!en[0].isIntersecting) return; obs.disconnect();
      var start = null;
      function step(ts) {
        if (!start) start = ts;
        var p = Math.min((ts - start) / 1200, 1);
        el.textContent = Math.round(target * p) + suffix;
        if (p < 1) requestAnimationFrame(step);
      }
      requestAnimationFrame(step);
    });
    obs.observe(el);
  });
})();

/* ---------- v2: carousel counter + progress, booking form ---------- */
(function () {
  'use strict';
  document.querySelectorAll('[data-carousel]').forEach(function (car) {
    var cur = car.querySelector('[data-count-cur]'), bar = car.querySelector('[data-progress]');
    var slides = car.querySelectorAll('.slide');
    if (!cur && !bar) return;
    var interval = parseInt(car.dataset.interval || '6000', 10);
    function update() {
      var i = Array.prototype.findIndex.call(slides, function (s) { return s.classList.contains('is-active'); });
      if (cur) cur.textContent = String(i + 1).padStart(2, '0');
      if (bar) { bar.style.transition = 'none'; bar.style.width = '0'; void bar.offsetWidth; bar.style.transition = 'width ' + interval + 'ms linear'; bar.style.width = '100%'; }
    }
    new MutationObserver(update).observe(car, { subtree: true, attributes: true, attributeFilter: ['class'] });
    update();
  });

  document.querySelectorAll('[data-book-form]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var v = function (n) { var el = f.elements[n]; return el ? el.value.trim() : ''; };
      var err = f.querySelector('[data-book-error]');
      if (!v('nom') || !v('depart') || !v('destination')) { if (err) err.hidden = false; return; }
      if (err) err.hidden = true;
      var lines = ['Demande de taxi', 'Nom : ' + v('nom')];
      if (v('tel')) lines.push('Tél : ' + v('tel'));
      lines.push('Départ : ' + v('depart'), 'Destination : ' + v('destination'));
      if (v('date') || v('heure')) lines.push('Quand : ' + [v('date'), v('heure')].filter(Boolean).join(' à '));
      else lines.push('Quand : dès que possible');
      lines.push('Passagers : ' + v('passagers'));
      if (v('note')) lines.push('Note : ' + v('note'));
      var body = encodeURIComponent(lines.join('\n'));
      var ios = /iPad|iPhone|iPod|Macintosh/.test(navigator.userAgent) && 'ontouchend' in document;
      window.location.href = 'sms:' + f.dataset.number + (ios ? '&' : '?') + 'body=' + body;
    });
  });
})();
