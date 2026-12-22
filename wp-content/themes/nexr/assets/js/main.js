/* NexR-thema: mobiel menu, header-status en rustige scroll-animaties. */
(function () {
	'use strict';

	var header = document.getElementById('nx-header');
	var toggle = document.querySelector('.nx-nav-toggle');
	var nav = document.getElementById('nx-primary-nav');
	var mq = window.matchMedia('(max-width: 1080px)');

	function setOpen(open, returnFocus) {
		if (!toggle || !nav) return;
		toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
		toggle.querySelector('.nx-nav-toggle__label').textContent = open ? 'Sluiten' : 'Menu';
		nav.classList.toggle('is-open', open);
		document.body.classList.toggle('nx-nav-open', open);
		if (open) {
			var first = nav.querySelector('a');
			if (first) first.focus();
		} else if (returnFocus) {
			toggle.focus();
		}
	}

	if (toggle && nav) {
		toggle.addEventListener('click', function () {
			setOpen(toggle.getAttribute('aria-expanded') !== 'true', false);
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') setOpen(false, true);
		});
		// Focus binnen het open menu houden (Tab-lus) op mobiel.
		nav.addEventListener('keydown', function (e) {
			if (e.key !== 'Tab' || !mq.matches || toggle.getAttribute('aria-expanded') !== 'true') return;
			var items = nav.querySelectorAll('a, button');
			var last = items[items.length - 1];
			if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); toggle.focus(); }
		});
		toggle.addEventListener('keydown', function (e) {
			if (e.key === 'Tab' && !e.shiftKey && toggle.getAttribute('aria-expanded') === 'true') {
				var first = nav.querySelector('a');
				if (first) { e.preventDefault(); first.focus(); }
			}
		});
		mq.addEventListener('change', function () { setOpen(false, false); });
	}

	// Header krijgt een lijn zodra je scrolt.
	if (header) {
		var onScroll = function () { header.classList.toggle('is-scrolled', window.scrollY > 8); };
		onScroll();
		window.addEventListener('scroll', onScroll, { passive: true });
	}

	// Inschuiven bij scrollen (CSS slaat dit over bij "minder beweging").
	var reveal = document.querySelectorAll('.nx-reveal');
	if (reveal.length && 'IntersectionObserver' in window) {
		var io = new IntersectionObserver(function (entries) {
			entries.forEach(function (entry) {
				if (entry.isIntersecting) {
					entry.target.classList.add('is-visible');
					io.unobserve(entry.target);
				}
			});
		}, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });
		reveal.forEach(function (el) { io.observe(el); });
	} else {
		reveal.forEach(function (el) { el.classList.add('is-visible'); });
	}
})();

/*
 * Meetbare acties (verbeterronde dec. 2026).
 * Zet alleen events in window.dataLayer; dit script verstuurt zelf niets en bevat geen persoonsgegevens.
 * Een tagmanager met toestemmingsbeheer kan ze later na opt-in doorsturen (zie docs/meten-en-verbeteren).
 *   nexr_cta_click  : klik op een knop of tekstlink in de pagina (tekst, doelpad, paginapad)
 *   nexr_conversion : bedankpagina na een geslaagde, opgeslagen inzending (formuliertype)
 */
(function () {
	'use strict';
	var dl = window.dataLayer = window.dataLayer || [];
	var path = function (href) {
		try { var u = new URL(href, location.href); return u.origin === location.origin ? u.pathname + u.hash : u.hostname; } catch (e) { return ''; }
	};
	// Alleen na een echte, opgeslagen inzending (de formulierafhandeling zet dan nx_r in de URL), niet bij een los bezoek of spam.
	if (window.nexrConversion && /[?&]nx_r=/.test(location.search)) {
		dl.push({ event: 'nexr_conversion', form_type: window.nexrConversion, page_path: location.pathname });
	}
	document.addEventListener('click', function (e) {
		var a = e.target.closest && e.target.closest('main a.elementor-button, main .nx-textlink-w a, main a.nx-btn, main .nx-booklet a, main .nx-post-cta a');
		if (!a) { return; }
		dl.push({
			event: 'nexr_cta_click',
			cta_text: (a.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 80),
			cta_target: path(a.getAttribute('href') || ''),
			page_path: location.pathname
		});
	});
})();

/* Productsimulatie The Predictive Index: tabs, vergrendelde tabs met overlay, toetsenbordbediening. */
(function () {
	'use strict';
	document.querySelectorAll('[data-nx-sim]').forEach(function (sim) {
		var tabs = Array.prototype.slice.call(sim.querySelectorAll('[role="tab"]'));
		var panels = Array.prototype.slice.call(sim.querySelectorAll('[role="tabpanel"]'));
		var layer = sim.querySelector('.nx-sim__lock-layer');
		var content = sim.querySelector('.nx-sim__content');
		var lastLocked = null;

		function closeLock(returnFocus) {
			if (!layer || layer.hidden) return;
			layer.hidden = true;
			sim.classList.remove('is-locked');
			panels.forEach(function (p) { p.removeAttribute('inert'); });
			tabs.forEach(function (t) { if (t.dataset.locked) t.setAttribute('aria-selected', 'false'); });
			if (returnFocus && lastLocked) lastLocked.focus();
		}
		function openLock(tab) {
			lastLocked = tab;
			tabs.forEach(function (t) { t.setAttribute('aria-selected', t === tab ? 'true' : 'false'); t.tabIndex = t === tab ? 0 : -1; });
			sim.classList.add('is-locked');
			panels.forEach(function (p) { p.setAttribute('inert', ''); });
			layer.hidden = false;
			var title = layer.querySelector('.nx-sim__lock-title');
			if (title) title.focus();
		}
		function select(tab) {
			if (tab.dataset.locked) { openLock(tab); return; }
			closeLock(false);
			tabs.forEach(function (t) {
				var on = t === tab;
				t.setAttribute('aria-selected', on ? 'true' : 'false');
				t.tabIndex = on ? 0 : -1;
			});
			panels.forEach(function (p) { p.hidden = p.id !== tab.getAttribute('aria-controls'); });
		}

		tabs.forEach(function (tab, i) {
			tab.addEventListener('click', function () { select(tab); });
			tab.addEventListener('keydown', function (e) {
				var n = null;
				if (e.key === 'ArrowDown' || e.key === 'ArrowRight') n = tabs[(i + 1) % tabs.length];
				else if (e.key === 'ArrowUp' || e.key === 'ArrowLeft') n = tabs[(i - 1 + tabs.length) % tabs.length];
				else if (e.key === 'Home') n = tabs[0];
				else if (e.key === 'End') n = tabs[tabs.length - 1];
				if (!n) return;
				e.preventDefault();
				tabs.forEach(function (t) { t.tabIndex = t === n ? 0 : -1; });
				n.focus();
				if (!n.dataset.locked) select(n);
			});
		});
		if (layer) {
			layer.querySelector('[data-close]').addEventListener('click', function () { closeLock(true); restore(); });
			sim.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !layer.hidden) { closeLock(true); restore(); } });
			content.addEventListener('click', function (e) { if (e.target === layer) { closeLock(true); restore(); } });
		}
		// Na sluiten: het laatst gekozen open onderdeel blijft actief.
		function restore() {
			var visible = panels.filter(function (p) { return !p.hidden; })[0];
			tabs.forEach(function (t) {
				var on = visible && t.getAttribute('aria-controls') === visible.id;
				t.setAttribute('aria-selected', on ? 'true' : 'false');
				if (on) t.tabIndex = 0; else if (t !== lastLocked) t.tabIndex = -1;
			});
			if (lastLocked) lastLocked.tabIndex = -1;
			if (visible) { var vt = tabs.filter(function (t) { return t.getAttribute('aria-controls') === visible.id; })[0]; if (vt) { vt.tabIndex = 0; vt.focus(); } }
		}
	});
})();

/* Cijfers: rustige telleranimatie wanneer ze in beeld komen (niet bij beperkte beweging). */
(function () {
	'use strict';
	var els = document.querySelectorAll('.nx-stat__value[data-count]');
	if (!els.length || !('IntersectionObserver' in window)) return;
	if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
	var fmt = function (n) { return Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.'); };
	var io = new IntersectionObserver(function (entries) {
		entries.forEach(function (en) {
			if (!en.isIntersecting) return;
			io.unobserve(en.target);
			var el = en.target, end = +el.dataset.count, suf = el.dataset.suffix || '', t0 = null, dur = 1600;
			function step(ts) {
				if (!t0) t0 = ts;
				var p = Math.min(1, (ts - t0) / dur), e = 1 - Math.pow(1 - p, 3);
				el.textContent = fmt(end * e) + suf;
				if (p < 1) requestAnimationFrame(step);
			}
			el.textContent = '0' + suf;
			requestAnimationFrame(step);
		});
	}, { threshold: 0.4 });
	els.forEach(function (el) { io.observe(el); });
})();

/* Simulatie op smalle schermen: grafieken beginnen gecentreerd, zodat de stippen direct in beeld zijn. */
(function () {
	'use strict';
	function center() {
		document.querySelectorAll('.nx-pisim__scroll').forEach(function (s) {
			if (s.scrollWidth > s.clientWidth && !s.dataset.centered && s.clientWidth) {
				s.scrollLeft = (s.scrollWidth - s.clientWidth) / 2;
				s.dataset.centered = '1';
			}
		});
	}
	center();
	window.addEventListener('load', center);
	document.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('.nx-pisim [role="tab"]')) setTimeout(center, 0); });
	document.addEventListener('keyup', function (e) { if (e.target.closest && e.target.closest('.nx-pisim [role="tab"]')) setTimeout(center, 0); });
})();

/* Van functie tot kandidaat: knop "Volgende stap" en voortgangsbalk. Tabs zelf lopen via [data-nx-sim]. */
(function () {
	'use strict';
	document.querySelectorAll('.nx-pih').forEach(function (box) {
		var tabs = Array.prototype.slice.call(box.querySelectorAll('[role="tab"]'));
		var bar = box.querySelector('.nx-pih__progress');
		function sync() {
			var i = tabs.findIndex(function (t) { return t.getAttribute('aria-selected') === 'true'; });
			if (bar) bar.style.setProperty('--pih-step', Math.max(i, 0));
			box.style.setProperty('--pih-step', Math.max(i, 0));
			var t = tabs[i];
			var list = t && t.parentNode;
			if (list && list.scrollWidth > list.clientWidth) list.scrollTo({ left: t.offsetLeft - 16, behavior: 'smooth' });
		}
		tabs.forEach(function (t) { new MutationObserver(sync).observe(t, { attributes: true, attributeFilter: ['aria-selected'] }); });
		box.addEventListener('click', function (e) {
			var n = e.target.closest('[data-pih-next]');
			if (!n) return;
			var i = tabs.findIndex(function (t) { return t.getAttribute('aria-selected') === 'true'; });
			var next = tabs[Math.min(i + 1, tabs.length - 1)];
			next.click();
			next.focus({ preventScroll: true });
			var top = box.getBoundingClientRect().top + window.scrollY - 110;
			if (window.scrollY > top) window.scrollTo({ top: top, behavior: 'smooth' });
		});
		sync();
	});
})();
