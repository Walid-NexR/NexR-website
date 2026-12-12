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
