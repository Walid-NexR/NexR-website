/* NexR Core – progressieve verbetering van formulieren: directe, toegankelijke foutmeldingen. Zonder JS valideert de server. */
(function () {
	'use strict';

	function fieldWrap(el) {
		return el.closest('.nx-field');
	}

	function labelText(el) {
		var wrap = fieldWrap(el);
		var label = wrap && wrap.querySelector('.nx-field__label');
		return label ? label.textContent.replace('*', '').trim() : 'dit veld';
	}

	function messageFor(el) {
		var v = el.validity;
		if (el.type === 'checkbox' && v.valueMissing) return 'Vink dit vakje aan om verder te gaan.';
		if (v.valueMissing) {
			if (el.tagName === 'SELECT') return 'Maak een keuze bij "' + labelText(el) + '".';
			if (el.type === 'email') return 'Vul je e-mailadres in.';
			return 'Vul "' + labelText(el) + '" in.';
		}
		if (v.typeMismatch && el.type === 'email') return 'Vul een geldig e-mailadres in, bijvoorbeeld naam@organisatie.nl.';
		if (v.typeMismatch && el.type === 'url') return 'Vul een geldig webadres in dat begint met https://.';
		if (v.tooLong) return 'Deze tekst is te lang.';
		return '';
	}

	function setError(el, msg) {
		var wrap = fieldWrap(el);
		if (!wrap) return;
		var err = wrap.querySelector('.nx-field__error');
		if (msg) {
			el.setAttribute('aria-invalid', 'true');
			wrap.classList.add('has-error');
			if (err) { err.textContent = msg; err.hidden = false; }
		} else {
			el.removeAttribute('aria-invalid');
			wrap.classList.remove('has-error');
			if (err) { err.textContent = ''; err.hidden = true; }
		}
	}

	function validateForm(form) {
		var errors = [];
		form.querySelectorAll('input, select, textarea').forEach(function (el) {
			if (el.type === 'hidden' || el.name === 'nx_hp' || el.type === 'radio') return;
			var msg = messageFor(el);
			setError(el, msg);
			if (msg) errors.push({ el: el, msg: msg });
		});
		return errors;
	}

	function showSummary(form, errors) {
		var box = form.querySelector('.nx-form__summary');
		if (!box) return;
		box.innerHTML = '';
		var p = document.createElement('p');
		p.className = 'nx-form__summary-title';
		p.textContent = errors.length > 1 ? 'Controleer de volgende velden:' : 'Controleer het volgende veld:';
		var ul = document.createElement('ul');
		errors.forEach(function (e) {
			var li = document.createElement('li');
			var a = document.createElement('a');
			a.href = '#' + e.el.id;
			a.textContent = e.msg;
			a.addEventListener('click', function (ev) { ev.preventDefault(); e.el.focus(); });
			li.appendChild(a);
			ul.appendChild(li);
		});
		box.appendChild(p);
		box.appendChild(ul);
		box.hidden = false;
		box.focus();
	}

	document.querySelectorAll('form[data-nx-form]').forEach(function (form) {
		form.addEventListener('submit', function (ev) {
			var errors = validateForm(form);
			if (errors.length) {
				ev.preventDefault();
				showSummary(form, errors);
				return;
			}
			var btn = form.querySelector('button[type="submit"]');
			if (btn) { btn.setAttribute('aria-busy', 'true'); btn.disabled = true; }
		});
		// Fout verdwijnt zodra het veld goed is ingevuld.
		form.addEventListener('change', function (ev) {
			var el = ev.target;
			if (el.getAttribute('aria-invalid') === 'true') setError(el, messageFor(el));
		});
		// Server-side fout: focus op de samenvatting.
		var box = form.querySelector('.nx-form__summary');
		if (box && !box.hidden) { box.focus(); }
	});

	// Opnieuw tonen vanuit de back-forward-cache: knop weer actief.
	window.addEventListener('pageshow', function () {
		document.querySelectorAll('form[data-nx-form] button[type="submit"]').forEach(function (b) { b.disabled = false; b.removeAttribute('aria-busy'); });
	});
})();
