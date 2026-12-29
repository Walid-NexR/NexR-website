/* NexR Core – boekingsagenda: dag en tijd kiezen, gegevens invullen, bevestigen. */
(function () {
	'use strict';
	var MONTHS = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];
	var DAYS = ['zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag'];
	function pad(n) { return (n < 10 ? '0' : '') + n; }
	function label(iso) { var p = iso.split('-').map(Number); return DAYS[new Date(p[0], p[1] - 1, p[2]).getDay()] + ' ' + p[2] + ' ' + MONTHS[p[1] - 1]; }

	document.querySelectorAll('[data-nx-agenda]').forEach(function (box) {
		var $ = function (s) { return box.querySelector(s); };
		var api = box.getAttribute('data-nx-agenda');
		var demo = box.getAttribute('data-voorbeeld') === '1';
		var now = new Date();
		var first = { y: now.getFullYear(), m: now.getMonth() };
		var cur = { y: first.y, m: first.m };
		var data = {}, key = '', day = '', time = '', tries = 0, request = 0;
		var form = $('form'), pick = $('.nx-agenda__pick'), err = $('.nx-agenda__error'), slots = $('.nx-agenda__slots');

		function fail(msg, alt) { err.textContent = msg; err.hidden = !msg; $('.nx-agenda__alt').hidden = !alt; }

		function load(auto) {
			var id = ++request;
			box.setAttribute('aria-busy', 'true');
			var u = new URL(api, location.href);
			u.searchParams.set('maand', cur.y + '-' + pad(cur.m + 1));
			if (demo) u.searchParams.set('voorbeeld', '1');
			return fetch(u, { credentials: 'omit', cache: 'no-store' }).then(function (r) { if (!r.ok) throw 0; return r.json(); }).then(function (j) {
				if (id !== request) return;
				data = j.dagen || {}; key = j.sleutel;
				// Geen vrije tijden meer deze maand: ga bij het openen door naar de volgende.
				if (auto && !Object.keys(data).length && tries++ < 2) { move(1); return load(true); }
				box.removeAttribute('aria-busy');
				pick.hidden = false;
				draw();
			}).catch(function () {
				if (id !== request) return;
				box.removeAttribute('aria-busy');
				pick.hidden = true;
				fail('De agenda is even niet bereikbaar.', true);
			});
		}

		function move(n) { var d = new Date(cur.y, cur.m + n, 1); cur = { y: d.getFullYear(), m: d.getMonth() }; }

		function draw() {
			var offset = (new Date(cur.y, cur.m, 1).getDay() + 6) % 7, n = new Date(cur.y, cur.m + 1, 0).getDate(), days = $('.nx-agenda__days');
			$('.nx-agenda__nav h3').textContent = MONTHS[cur.m] + ' ' + cur.y;
			$('[data-prev]').disabled = cur.y === first.y && cur.m === first.m;
			$('[data-next]').disabled = (cur.y - first.y) * 12 + cur.m - first.m >= 6;
			days.textContent = '';
			for (var i = 1; i <= n; i++) {
				var iso = cur.y + '-' + pad(cur.m + 1) + '-' + pad(i), b = document.createElement('button');
				b.type = 'button'; b.textContent = i; b.disabled = !data[iso];
				b.setAttribute('aria-label', label(iso) + (data[iso] ? '' : ', geen vrije tijden'));
				b.setAttribute('aria-pressed', String(iso === day));
				b.dataset.day = iso;
				if (i === 1) b.style.gridColumnStart = offset + 1;
				days.appendChild(b);
			}
			times(false);
		}

		function times(focus) {
			var h = $('.nx-agenda__times h3'), list = data[day];
			slots.textContent = '';
			h.textContent = list ? label(day) : (Object.keys(data).length ? 'Kies eerst een dag' : 'Geen vrije tijden in deze maand');
			(list || []).forEach(function (t) {
				var b = document.createElement('button');
				b.type = 'button'; b.textContent = t.replace(':', '.'); b.dataset.time = t;
				slots.appendChild(b);
			});
			if (focus) h.focus({ preventScroll: window.innerWidth > 767 });
		}

		$('[data-prev]').addEventListener('click', function () { day = ''; move(-1); load(); });
		$('[data-next]').addEventListener('click', function () { day = ''; move(1); load(); });
		$('.nx-agenda__days').addEventListener('click', function (e) {
			var b = e.target.closest('button'); if (!b || b.disabled) return;
			day = b.dataset.day; fail('');
			box.querySelectorAll('.nx-agenda__days button').forEach(function (x) { x.setAttribute('aria-pressed', String(x === b)); });
			times(true);
		});
		slots.addEventListener('click', function (e) {
			var b = e.target.closest('button'); if (!b) return;
			time = b.dataset.time; fail('');
			pick.hidden = true; form.hidden = false;
			var h = form.querySelector('h3'); h.textContent = when(); h.focus();
		});
		$('[data-back]').addEventListener('click', function () { form.hidden = true; pick.hidden = false; $('.nx-agenda__times h3').focus(); });

		function when() { var s = label(day) + ' om ' + time.replace(':', '.') + ' uur'; return s.charAt(0).toUpperCase() + s.slice(1); }

		function errors(list) {
			var f = null;
			form.querySelectorAll('input[aria-describedby]').forEach(function (el) {
				var m = list[el.name] || '', p = document.getElementById(el.getAttribute('aria-describedby'));
				p.textContent = m; p.hidden = !m;
				el.closest('.nx-field').classList.toggle('has-error', !!m);
				if (m) { el.setAttribute('aria-invalid', 'true'); f = f || el; } else el.removeAttribute('aria-invalid');
			});
			if (f) f.focus();
			return !!f;
		}

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			fail('');
			var l = {}, btn = form.querySelector('[type=submit]');
			if (!form.naam.value.trim()) l.naam = 'Vul je naam in.';
			if (!form.email.value.trim() || !form.email.validity.valid) l.email = 'Vul een geldig e-mailadres in, bijvoorbeeld naam@organisatie.nl.';
			if (errors(l) || btn.disabled) return;
			var body = { dag: day, tijd: time, sleutel: key, voorbeeld: demo ? '1' : '' };
			new FormData(form).forEach(function (v, k) { body[k] = v; });
			btn.disabled = true; btn.textContent = 'Even geduld…';
			fetch(api, { method: 'POST', credentials: 'omit', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) })
				.then(function (r) { return r.json(); })
				.then(function (j) {
					if (j.gelukt) {
						form.hidden = true;
						$('.nx-agenda__done').hidden = false;
						$('[data-when]').textContent = when() + '.';
						$('.nx-agenda__done h3').focus();
					} else if (j.bezet) {
						form.hidden = true; day = '';
						return load().then(function () { fail(j.fout); });
					} else if (j.fouten) errors(j.fouten);
					else fail(j.fout || 'Het boeken lukt nu niet. Probeer het later opnieuw of bel ons.', true);
				})
				.catch(function () { fail('We weten niet zeker of het boeken is gelukt. Krijg je geen uitnodiging per e-mail? Probeer het dan opnieuw of bel ons.', true); })
				.then(function () { btn.disabled = false; btn.textContent = 'Bevestig de afspraak'; });
		});

		load(true);
	});
})();
