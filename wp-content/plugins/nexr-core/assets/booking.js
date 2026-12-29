/* NexR Core – online agenda pas laden na een klik van de bezoeker. */
(function () {
	'use strict';
	document.querySelectorAll('[data-nx-booking]').forEach(function (box) {
		var btn = box.querySelector('[data-nx-booking-open]');
		var frame = box.querySelector('.nx-booking__frame');
		btn.addEventListener('click', function (e) {
			if (e.ctrlKey || e.metaKey || e.shiftKey) return;
			e.preventDefault();
			var f = document.createElement('iframe');
			f.src = box.getAttribute('data-nx-booking');
			f.title = 'Online agenda: kies een datum en tijd';
			frame.appendChild(f);
			frame.hidden = false;
			box.querySelector('.nx-booking__alt').hidden = false;
			box.querySelector('.nx-booking__intro').hidden = true;
			frame.focus();
		});
	});
})();
