/*
 * Ozman motion: one layer for every storefront and the free market, so pages feel alive without each page's own
 * code changing. Built on GSAP (ScrollTrigger, SplitText) and Lenis, vendored under /vendor.
 *
 * - Cards in any grid or row (3+ siblings that look alike) rise into view as you scroll, a few at a time.
 * - The page's first big heading comes in word by word (words, not letters: Arabic letters must stay joined).
 * - Numbers with data-count count up when they appear.
 * - Adding to the cart: the product's picture flies to the cart.
 * - On a desktop mouse: smooth scrolling (Lenis) and a slight tilt on product pictures.
 *
 * Nobody waits for it and nothing breaks without it: content is never hidden before the script runs, people who
 * turned motion off in their system get none, and phones that look weak get the light version (no smooth scroll,
 * no tilt, shorter animations). A page can opt out with <body data-motion="off">.
 */
(function () {
  'use strict';
  var doc = document;
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (reduce || doc.body.getAttribute('data-motion') === 'off' || !window.gsap) return;

  var gsap = window.gsap;
  var nav = navigator;
  var lite = (nav.hardwareConcurrency && nav.hardwareConcurrency <= 4) || (nav.deviceMemory && nav.deviceMemory <= 3)
    || (nav.connection && nav.connection.saveData);
  var finePointer = window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches;
  if (window.ScrollTrigger) gsap.registerPlugin(window.ScrollTrigger);
  if (window.SplitText) gsap.registerPlugin(window.SplitText);
  doc.documentElement.classList.add('oz-motion');

  // Never animate inside these: open panels, dialogs, the cart, forms being filled.
  var SKIP = '.cart, [role=dialog], dialog, [aria-modal=true], .modal, nav, header, footer, form, .oz-no-motion, [data-motion=off]';
  var DUR = lite ? 0.45 : 0.7;

  // ---- Smooth scroll (desktop mouse only) ----
  var lenis = null;
  if (finePointer && !lite && window.Lenis) {
    try {
      lenis = new window.Lenis({
        lerp: 0.11,
        // Scrolling inside a panel, a list or a dialog stays native.
        prevent: function (node) { return !!(node && node.closest && node.closest(SKIP + ', [data-lenis-prevent], .cart-items, select, textarea')); },
      });
      if (window.ScrollTrigger) lenis.on('scroll', window.ScrollTrigger.update);
      gsap.ticker.add(function (time) { lenis.raf(time * 1000); });
      gsap.ticker.lagSmoothing(0);
    } catch (e) { lenis = null; }
  }

  // ---- Cards rise into view ----
  var seen = new WeakSet();
  function signature(el) {
    var cls = (el.getAttribute('class') || '').trim().split(/\s+/)[0] || '';
    return el.tagName + '.' + cls;
  }
  function looksLikeCard(el) {
    var r = el.getBoundingClientRect();
    return r.width >= 90 && r.height >= 70 && r.width <= window.innerWidth * 0.98;
  }
  function inView(el) {
    var r = el.getBoundingClientRect();
    return r.top < window.innerHeight * 0.92 && r.bottom > 0;
  }
  function collect(root) {
    var found = [];
    var parents = (root || doc.body).querySelectorAll('*');
    for (var i = 0; i < parents.length && found.length < 600; i++) {
      var p = parents[i];
      var kids = p.children;
      if (kids.length < 3 || (p.closest && p.closest(SKIP))) continue;
      var groups = {};
      for (var k = 0; k < kids.length; k++) {
        var sig = signature(kids[k]);
        (groups[sig] = groups[sig] || []).push(kids[k]);
      }
      for (var g in groups) {
        var list = groups[g];
        if (list.length < 3 || /^(SCRIPT|STYLE|OPTION|BR|SPAN|A\.|SVG)/.test(g)) continue;
        for (var j = 0; j < list.length; j++) {
          var el = list[j];
          if (!seen.has(el) && looksLikeCard(el)) { seen.add(el); found.push(el); }
        }
      }
    }
    return found;
  }
  function reveal(els) {
    // Only what is still below the fold waits for the scroll; what's on screen now just stays (no flash).
    var later = els.filter(function (el) { return !inView(el); });
    if (!later.length || !window.ScrollTrigger) return 0;
    gsap.set(later, { autoAlpha: 0, y: lite ? 18 : 34, scale: lite ? 1 : 0.97 });
    window.ScrollTrigger.batch(later, {
      start: 'top 92%',
      once: true,
      onEnter: function (batch) {
        gsap.to(batch, { autoAlpha: 1, y: 0, scale: 1, duration: DUR, ease: 'power3.out', stagger: lite ? 0.04 : 0.07, overwrite: true, clearProps: 'transform,opacity,visibility' });
      },
    });
    return later.length;
  }
  function scan(root) {
    try { return reveal(collect(root)); } catch (e) { return 0; /* motion is a nicety; never break the page */ }
  }

  // ---- The first big heading, word by word ----
  function heading() {
    if (!window.SplitText) return;
    var h = doc.querySelector('main h1, .hero h1, h1');
    if (!h || h.closest(SKIP) || !inView(h) || h.textContent.trim().length > 90) return;
    try {
      var split = new window.SplitText(h, { type: 'words', wordsClass: 'oz-word' });
      gsap.from(split.words, { autoAlpha: 0, y: lite ? 12 : 26, rotateX: lite ? 0 : -35, duration: DUR, ease: 'power3.out', stagger: 0.06,
        onComplete: function () { split.revert(); } });
    } catch (e) {}
  }

  // ---- Numbers count up ----
  function counters() {
    doc.querySelectorAll('[data-count]').forEach(function (el) {
      if (seen.has(el)) return;
      seen.add(el);
      var to = parseFloat(el.getAttribute('data-count'));
      if (!isFinite(to)) return;
      var obj = { v: 0 };
      var go = function () { gsap.to(obj, { v: to, duration: lite ? 0.8 : 1.4, ease: 'power2.out', onUpdate: function () { el.textContent = Math.round(obj.v).toLocaleString('ar-EG'); } }); };
      if (window.ScrollTrigger) window.ScrollTrigger.create({ trigger: el, start: 'top 95%', once: true, onEnter: go }); else go();
    });
  }

  // ---- Into the cart: the picture flies to the cart ----
  var ADD = /(أضف|ضيف|اضف|للسلة|السلة|add to cart|הוסף|לסל)/i;
  function cartTarget() {
    var c = doc.querySelectorAll('#cartCount, .cart-count, .mobile-cart, [data-cart-target], .cart-fab, [aria-label*="السلة"], [aria-label*="cart" i]');
    for (var i = 0; i < c.length; i++) { var r = c[i].getBoundingClientRect(); if (r.width && r.height && r.bottom > 0 && r.top < window.innerHeight) return c[i]; }
    return null;
  }
  doc.addEventListener('click', function (e) {
    var btn = e.target.closest && e.target.closest('button, a');
    if (!btn || btn.closest('.cart') || !ADD.test((btn.textContent || '') + ' ' + (btn.getAttribute('aria-label') || '') + ' ' + (btn.className || ''))) return;
    var card = btn.closest('article, li, .card, [class*="card"], [class*="item"], [class*="product"]');
    fly(card && card.querySelector('img, canvas'), cartTarget());
  }, true);

  // Pages with their own add buttons (the outfit builder) call this: OzMotion.fly(picture, cartButton).
  function fly(img, target) {
    if (!img || !target) return;
    var from = img.getBoundingClientRect(), to = target.getBoundingClientRect();
    if (!from.width) return;
    var ghost = doc.createElement('div');
    ghost.className = 'oz-flyer';
    ghost.setAttribute('aria-hidden', 'true');
    if (img.tagName === 'IMG' && img.currentSrc) ghost.style.backgroundImage = 'url("' + img.currentSrc.replace(/"/g, '%22') + '")';
    var size = Math.min(from.width, from.height, 120);
    Object.assign(ghost.style, { left: from.left + from.width / 2 - size / 2 + 'px', top: from.top + from.height / 2 - size / 2 + 'px', width: size + 'px', height: size + 'px' });
    doc.body.appendChild(ghost);
    var dx = to.left + to.width / 2 - (from.left + from.width / 2), dy = to.top + to.height / 2 - (from.top + from.height / 2);
    gsap.timeline({ onComplete: function () { ghost.remove(); gsap.fromTo(target, { scale: 1.35 }, { scale: 1, duration: 0.5, ease: 'elastic.out(1, 0.45)' }); } })
      .to(ghost, { duration: lite ? 0.55 : 0.8, x: dx, ease: 'power1.inOut' }, 0)
      .to(ghost, { duration: lite ? 0.55 : 0.8, y: dy, ease: 'back.in(1.6)' }, 0)
      .to(ghost, { duration: lite ? 0.55 : 0.8, scale: 0.18, borderRadius: '50%', opacity: 0.85, ease: 'power2.in' }, 0);
  }

  // ---- A slight tilt on product pictures (desktop mouse) ----
  if (finePointer && !lite) {
    doc.addEventListener('pointermove', function (e) {
      var card = e.target.closest && e.target.closest('[data-oz-tilt], article, [class*="card"]');
      if (!card || card.closest(SKIP) || !seen.has(card)) return;
      var r = card.getBoundingClientRect();
      var rx = ((e.clientY - r.top) / r.height - 0.5) * -6, ry = ((e.clientX - r.left) / r.width - 0.5) * 8;
      gsap.to(card, { rotateX: rx, rotateY: ry, transformPerspective: 800, duration: 0.4, ease: 'power2.out' });
      if (!card._ozTilt) {
        card._ozTilt = true;
        card.addEventListener('pointerleave', function () { gsap.to(card, { rotateX: 0, rotateY: 0, duration: 0.6, ease: 'power3.out' }); });
      }
    }, { passive: true });
  }

  // ---- Start, and keep up with cards the page adds later (menus, filters, infinite lists) ----
  function start() {
    heading();
    scan();
    counters();
    var pending = null;
    new MutationObserver(function (records) {
      // Only new elements matter: a ticking timer or a changed price (text only) is ignored.
      var added = records.some(function (r) {
        for (var i = 0; i < r.addedNodes.length; i++) { var n = r.addedNodes[i]; if (n.nodeType === 1 && !n.classList.contains('oz-flyer')) return true; }
        return false;
      });
      if (!added || pending) return;
      pending = setTimeout(function () {
        pending = null;
        var fresh = scan();
        counters();
        if (fresh && window.ScrollTrigger) window.ScrollTrigger.refresh();
      }, 200);
    }).observe(doc.body, { childList: true, subtree: true });
  }
  if (doc.readyState === 'complete') start(); else window.addEventListener('load', start);
  window.OzMotion = { lenis: lenis, scan: scan, fly: fly, lite: !!lite };
})();
