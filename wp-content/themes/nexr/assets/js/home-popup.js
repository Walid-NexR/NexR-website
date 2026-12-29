/* Klantervaring-pop-up op de homepage: één keer per bezoek (tabblad), vanaf 75% van de scrollbare hoogte. */
(function () {
	'use strict';
	var pop = document.getElementById('nx-hpop');
	if (!pop) return;
	var KEY = 'nx-hpop', root = document.documentElement, before = null;
	var footer = document.querySelector('.nx-footer');

	// Opslag kan geblokkeerd zijn; dan geldt "één keer" alleen voor deze paginaweergave.
	try { if (sessionStorage.getItem(KEY)) return; } catch (e) {}

	function typing() {
		var a = document.activeElement;
		return !!(a && a.matches('input, select, textarea'));
	}
	function check() {
		var max = root.scrollHeight - window.innerHeight;
		// Niet over een formulier heen verschijnen terwijl iemand iets invult.
		if (max <= 0 || window.scrollY / max < 0.75 || typing()) return;
		window.removeEventListener('scroll', check);
		document.removeEventListener('focusout', later);
		try { sessionStorage.setItem(KEY, '1'); } catch (e) {}
		pop.hidden = false;
		// Velden en links die focus krijgen, scrollen zo tot boven de pop-up.
		var room = (window.innerHeight - pop.getBoundingClientRect().top + 16) + 'px';
		root.style.scrollPaddingBottom = room;
		// Onderaan de pagina blijft ook de footer (nieuwsbrief, privacy) vrij te scrollen.
		if (footer) footer.style.paddingBottom = room;
	}
	function later() { setTimeout(check, 0); }
	function close() {
		var inside = pop.contains(document.activeElement);
		pop.hidden = true;
		root.style.scrollPaddingBottom = '';
		if (footer) footer.style.paddingBottom = '';
		if (inside && before && before.isConnected) before.focus({ preventScroll: true });
	}

	pop.addEventListener('focusin', function (e) {
		if (e.relatedTarget && !pop.contains(e.relatedTarget)) before = e.relatedTarget;
	});
	pop.querySelector('.nx-hpop__close').addEventListener('click', close);
	// Capture: vóór main.js kijken of het mobiele menu open is; Escape sluit dan alleen het menu.
	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' && !pop.hidden && !document.body.classList.contains('nx-nav-open')) close();
	}, true);
	window.addEventListener('scroll', check, { passive: true });
	document.addEventListener('focusout', later);
})();
