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
