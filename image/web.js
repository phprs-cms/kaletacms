/* Kaleta - site script for visitors. No libraries; everything is an optional enhancement, the site works without JavaScript too.
 * The mobile menu, dialogs and expanding are handled by HTML and CSS (popover, <details>), not by this script. */
(function () {
	'use strict';

	// query parameter of the address; the former Czech name still works (links that were sent or bookmarked before the rename)
	var param = function (name, former) { var q = new URLSearchParams(location.search); return q.has(name) ? q.get(name) : q.get(former); };
	var subscribed = function () { return param('subscription', 'odber') === 'ok'; };

	/* ---------- transition between pages (View Transitions are driven only by the template CSS): when the browser interrupts
	   or skips it (fast clicking through, the new page does not allow the transition), that is fine – no unhandled error in the console ---------- */

	var settle = function (e) {
		if (!e.viewTransition) { return; }
		// all three promises reject when the browser aborts the transition ("Transition was aborted because of invalid state",
		// 3.12 UX310-28: after a form was sent) – updateCallbackDone was left unhandled before
		[e.viewTransition.ready, e.viewTransition.finished, e.viewTransition.updateCallbackDone].forEach(function (p) {
			if (p) { p.catch(function () { /* transition skipped */ }); }
		});
		return e.viewTransition;
	};
	window.addEventListener('pageswap', function (e) {
		var transition = settle(e);
		// 3.23.1 (N-U16): the administration (the editor's pill leads to the builder) never takes part in page transitions – Chrome
		// would start one here and abort it on the admin page with an unhandled "ViewTransition opt-in disabled"
		var next = e.activation && e.activation.entry && e.activation.entry.url;
		if (transition && next && /\/admin\.php$/.test(new URL(next, location.href).pathname)) { transition.skipTransition(); }
		// 4.1.7: nor does the answer of a form, a booking or a pre-order – aborted there, the error came before pagereveal could catch it
		else if (transition && next && /[?&](?:form|booking|preorder)=[^#]*&result=/.test(next)) { transition.skipTransition(); }
	});
	window.addEventListener('pagereveal', function (e) {
		var transition = settle(e);
		// the answer of a form (?form=…&result=…) is the same page again after a POST – no transition, which the browser
		// often aborts there anyway
		if (transition && param('form', 'formular') !== null && param('result', 'vysledek') !== null) { transition.skipTransition(); }
	});

	/* ---------- texts: English in the code, the translation for the language version is sent by Front\Seo::head() in the data-texty attribute of the <script> tag ---------- */

	var texts = {};
	try {
		var htmlTag = document.currentScript || document.querySelector('script[data-texty]');
		texts = JSON.parse((htmlTag && htmlTag.getAttribute('data-texty')) || '{}') || {};
	} catch (e) { texts = {}; }
	/* without the attribute (a custom template loads the script differently) the texts stay English */
	function T(text) { return typeof texts[text] === 'string' && texts[text] !== '' ? texts[text] : text; }
	function E(value) { return String(value).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/'/g, '&#39;'); }
	function A(text) { return E(T(text)); }
	/* a right-to-left page (<html dir="rtl">, Arabic): the arrow keys and swipes follow the reading direction, and numbers keep
	   the Western digits the server writes */
	var rtl = document.documentElement.dir === 'rtl';
	var forward = rtl ? 'ArrowLeft' : 'ArrowRight', backward = rtl ? 'ArrowRight' : 'ArrowLeft';
	var locale = function (fallback) { var lang = document.documentElement.lang || fallback; return rtl && lang ? lang + '-u-nu-latn' : lang; };
	/* an address the script makes a link from: only http(s) or an address on the site, never javascript: or data: (3.3.2);
	   anything else is '' – the link is left out */
	function safeUrl(value) {
		var url;
		try { url = new URL(String(value || ''), location.href); } catch (e) { return ''; }
		return value && (url.protocol === 'https:' || url.protocol === 'http:') ? url.href : '';
	}

	/* ---------- photo viewer: photo galleries and single images in the text ---------- */

	var modal = null, photos = [], position = 0;

	function show(i) {
		position = (i + photos.length) % photos.length;
		var source = photos[position];
		modal.querySelector('img').src = source.getAttribute('src');
		modal.querySelector('img').alt = source.alt;
		var description = source.alt || ((source.closest('figure') || document).querySelector('figcaption') || {}).textContent || '';
		modal.querySelector('p').textContent = (photos.length > 1 ? (position + 1) + ' / ' + photos.length + (description ? ' · ' : '') : '') + description;
	}

	function open(list, index) {
		if (!modal) {
			modal = document.createElement('dialog');
			modal.className = 'ka-prohlizecka';
			modal.innerHTML = '<img alt=""><p aria-live="polite"></p><button type="button" data-krok="-1" aria-label="' + A('Previous photo') + '">‹</button>'
				+ '<button type="button" data-krok="1" aria-label="' + A('Next photo') + '">›</button><button type="button" data-zavrit aria-label="' + A('Close') + '">×</button>';
			document.body.appendChild(modal);
			modal.addEventListener('click', function (e) {
				var step = e.target.getAttribute('data-krok');
				if (step) { show(position + parseInt(step, 10)); } else if (e.target.tagName !== 'IMG') { modal.close(); }
			});
			modal.addEventListener('keydown', function (e) {
				if (e.key === backward) { show(position - 1); }
				if (e.key === forward) { show(position + 1); }
			});
			var start = null;
			modal.addEventListener('touchstart', function (e) { start = e.changedTouches[0].clientX; }, { passive: true });
			modal.addEventListener('touchend', function (e) {
				var offset = e.changedTouches[0].clientX - start;
				if (Math.abs(offset) > 50 && photos.length > 1) { show(position + ((offset < 0) !== rtl ? 1 : -1)); }
			}, { passive: true });
		}
		photos = list;
		modal.querySelectorAll('[data-krok]').forEach(function (b) { b.hidden = photos.length < 2; });
		show(index);
		modal.showModal();
	}

	/* whether a click opens this image – the one test for the mouse, the keyboard and the attributes below. An image inside a
	   link or another control belongs to that control; in an editor and on the builder's canvas an image is content, never a button.
	   The canvas is the address together with the marks the server gives only to a signed-in editor: ?editor=1 alone is a public page */
	var PHOTOS = '.text, .perex, figure.galerie, .ka-galerie', canvas = param('editor', 'editor') === '1' && !!document.querySelector('[data-ka-id]');
	function isPhoto(img) {
		return !canvas && img.tagName === 'IMG' && !!img.closest(PHOTOS) && !img.closest('a, button, summary, label, [contenteditable]');
	}

	function openPhoto(e) {
		var img = e.target;
		if (!isPhoto(img)) { return; }
		e.preventDefault(); // the space bar would scroll the page
		var gallery = img.closest('figure.galerie, .ka-galerie');
		var list = Array.prototype.slice.call((gallery || img.closest('.text, .perex')).querySelectorAll(gallery ? 'img' : 'figure:not(.galerie) img'));
		if (list.indexOf(img) === -1) { list = [img]; }
		open(list, list.indexOf(img));
	}
	document.addEventListener('click', openPhoto);

	/* 4.0.5: the same from the keyboard – a photo is reached with Tab and opened with Enter or the space bar; the closed
	   dialog gives the focus back to it by itself. Without this script the images stay plain images */
	document.addEventListener('keydown', function (e) {
		if ((e.key === 'Enter' || e.key === ' ') && !e.repeat && !e.ctrlKey && !e.metaKey && !e.altKey) { openPhoto(e); }
	});
	function markPhotos() {
		document.querySelectorAll(PHOTOS).forEach(function (place) {
			place.querySelectorAll('img').forEach(function (img) {
				if (!isPhoto(img)) { return; }
				img.tabIndex = 0;
				img.setAttribute('role', 'button');
				img.setAttribute('aria-label', img.alt.trim() ? T('Enlarge photo: %s').replace('%s', function () { return img.alt; }) : T('Enlarge photo'));
			});
		});
	}
	markPhotos();
	document.addEventListener('kaleta:seznam', markPhotos); // a collection list swapped without a reload

	/* ---------- submenus (3.6): a disclosure per submenu. Core\Menu::html gives every submenu parent a button with
	   aria-controls (a group is the button, a linked item has a toggle next to its link); here it gets aria-expanded and opens
	   and closes by click, Enter or Space – on a touch screen too, where hover does not exist. A mouse still opens a panel on
	   hover (CSS, only under (hover: hover)). Esc closes it and returns focus to its button (WCAG 1.4.13); focus or a click
	   leaving it closes it. In the phone menu (an open popover) the submenus are an accordion: closed, the group with the
	   current page open. Without this script the CSS opens submenus on hover and focus and the phone menu shows them all. ---------- */

	var submenuToggles = document.querySelectorAll('li.podmenu > button[aria-controls]');
	function setExpanded(button, open) { button.setAttribute('aria-expanded', open ? 'true' : 'false'); }
	function inPhoneMenu(element) {
		var sheet = element.closest('[popover]');
		return !!(sheet && sheet.matches(':popover-open'));
	}
	/* every open submenu outside the phone menu closes, except the one holding the clicked element */
	function closeSubmenus(target) {
		submenuToggles.forEach(function (b) {
			if (b.getAttribute('aria-expanded') === 'true' && !b.parentNode.contains(target) && !inPhoneMenu(b)) { setExpanded(b, false); }
		});
	}
	submenuToggles.forEach(function (b) { setExpanded(b, false); });
	document.querySelectorAll('[popover]').forEach(function (sheet) {
		if (!sheet.querySelector('li.podmenu > button[aria-controls]')) { return; }
		sheet.addEventListener('toggle', function (e) {
			sheet.querySelectorAll('li.podmenu > button[aria-controls]').forEach(function (b) {
				setExpanded(b, e.newState === 'open' && b.parentNode.classList.contains('aktivni'));
			});
		});
	});
	document.addEventListener('click', function (e) {
		var button = e.target.closest && e.target.closest('li.podmenu > button[aria-controls]');
		closeSubmenus(e.target);
		if (!button) { return; }
		var li = button.parentNode, open = button.getAttribute('aria-expanded') !== 'true';
		setExpanded(button, open);
		// closing a panel the mouse keeps open by hover
		li.classList.toggle('zavreno', !open && li.matches(':hover'));
	});
	document.addEventListener('keydown', function (e) {
		if (e.key !== 'Escape') { return; }
		var li = e.target.closest && e.target.closest('li.podmenu');
		if (li && !inPhoneMenu(li)) {
			var button = li.querySelector(':scope > button[aria-controls]');
			li.classList.add('zavreno');
			if (button) {
				setExpanded(button, false);
				if (button !== e.target) { button.focus(); }
			}
		}
		// a panel opened only by mouse hover
		document.querySelectorAll('li.podmenu:hover').forEach(function (h) { if (!inPhoneMenu(h)) { h.classList.add('zavreno'); } });
	});
	document.addEventListener('focusout', function (e) {
		var li = e.target.closest && e.target.closest('li.podmenu');
		if (!li || li.contains(e.relatedTarget)) { return; }
		li.classList.remove('zavreno');
		// keyboard focus moved on (not a click into the page – that is the click handler's)
		var button = li.querySelector(':scope > button[aria-controls]');
		if (button && e.relatedTarget && !inPhoneMenu(li)) { setExpanded(button, false); }
	});
	document.addEventListener('mouseout', function (e) {
		var li = e.target.closest && e.target.closest('li.podmenu.zavreno');
		if (li && !li.contains(e.relatedTarget)) { li.classList.remove('zavreno'); }
	});

	/* ---------- sharing a news item: system sharing (phone) and copying the link ---------- */

	document.querySelectorAll('[data-sdilet]').forEach(function (tl) {
		if (!navigator.share) { return; }
		tl.hidden = false;
		tl.addEventListener('click', function () {
			navigator.share({ title: tl.getAttribute('data-titulek'), url: tl.getAttribute('data-adresa') }).catch(function () { /* the visitor closed sharing */ });
		});
	});
	document.addEventListener('click', function (e) {
		var tl = e.target.closest && e.target.closest('[data-kopirovat]');
		if (!tl || !navigator.clipboard) { return; }
		var previous = tl.textContent;
		navigator.clipboard.writeText(tl.getAttribute('data-kopirovat')).then(function () {
			tl.textContent = tl.getAttribute('data-hotovo');
			setTimeout(function () { tl.textContent = previous; }, 2000);
		});
	});

	/* ---------- tabs (ARIA tabs): without the script all panels are visible ---------- */

	document.querySelectorAll('[data-zalozky]').forEach(function (z) {
		var cards = Array.prototype.slice.call(z.querySelectorAll('[role="tab"]'));
		function switchTo(card, focusTarget) {
			cards.forEach(function (k) {
				var picked = k === card;
				k.setAttribute('aria-selected', picked ? 'true' : 'false');
				k.tabIndex = picked ? 0 : -1;
				document.getElementById(k.getAttribute('aria-controls')).hidden = !picked;
			});
			if (focusTarget) { card.focus(); }
		}
		cards.forEach(function (k, i) {
			k.addEventListener('click', function () { switchTo(k, false); });
			k.addEventListener('keydown', function (e) {
				var additional = e.key === forward ? i + 1 : e.key === backward ? i - 1 : { Home: 0, End: cards.length - 1 }[e.key];
				if (additional === undefined) { return; }
				e.preventDefault();
				switchTo(cards[(additional + cards.length) % cards.length], true);
			});
		});
		z.setAttribute('data-zapnuto', '');
		if (cards.length) { switchTo(cards[0], false); }
	});

	/* ---------- carousel: arrows scroll the strip by the width of the visible slides ---------- */

	document.querySelectorAll('[data-karusel]').forEach(function (k) {
		var strip = k.querySelector('.ka-karusel-pas');
		var arrows = k.querySelectorAll('[data-krok]');
		// in a right-to-left strip scrollLeft runs from 0 to negative values and "next" scrolls to the left
		function state() {
			arrows[0].disabled = Math.abs(strip.scrollLeft) <= 2;
			arrows[1].disabled = Math.abs(strip.scrollLeft) + strip.clientWidth >= strip.scrollWidth - 2;
		}
		arrows.forEach(function (b) {
			b.addEventListener('click', function () { strip.scrollBy({ left: parseInt(b.getAttribute('data-krok'), 10) * strip.clientWidth * (rtl ? -1 : 1), behavior: 'smooth' }); });
		});
		strip.addEventListener('scroll', state, { passive: true });
		k.setAttribute('data-zapnuto', '');
		state();
	});

	/* ---------- before and after: the range input moves the divider (the clip of the after image); without the script both photos stand side by side ---------- */

	document.querySelectorAll('[data-pred-po]').forEach(function (s) {
		var control = s.querySelector('input[type="range"]');
		if (!control) { return; }
		var move = function () { s.style.setProperty('--ka-delic', control.value + '%'); };
		control.addEventListener('input', move);
		s.setAttribute('data-zapnuto', '');
		move();
	});

	/* ---------- pop-ups: a #popup-<address> link opens one ---------- */

	// an opened popup gets focus (a screen reader announces it, the keyboard continues inside); on close, focus returns where it came from
	// 4.1.7: Tab stays in a window that covers the page (a popover has no such rule of its own, unlike <dialog>); a bar or a panel
	// leaves the page usable, so Tab goes on from it
	var keepTab = function (e) {
		if (e.key !== 'Tab' || e.altKey || e.ctrlKey || e.metaKey) { return; }
		var stops = Array.prototype.filter.call(e.currentTarget.querySelectorAll('a[href], button, input, select, textarea, summary, iframe, video[controls], audio[controls], [tabindex]'), function (el) {
			return el.tabIndex >= 0 && !el.matches(':disabled') && el.checkVisibility({ visibilityProperty: true });
		});
		if (!stops.length) { return; }
		var edge = e.shiftKey ? stops[0] : stops[stops.length - 1], at = document.activeElement;
		// a group of radio buttons is one stop
		if (at !== edge && !(at.type === 'radio' && edge.type === 'radio' && at.name === edge.name && at.form === edge.form)) { return; }
		e.preventDefault();
		(e.shiftKey ? stops[stops.length - 1] : stops[0]).focus();
	};
	var openModal = function (modal) {
		if (!modal.showPopover || modal.matches(':popover-open')) { return; }
		var fromUrl = document.activeElement;
		modal.showPopover();
		var target = modal.querySelector('h1, h2, h3, input, select, textarea, a[href], button:not(.ka-popup-zavrit)') || modal.querySelector('button');
		if (target) { if (!target.matches('a, button, input, select, textarea')) { target.setAttribute('tabindex', '-1'); } target.focus(); }
		if (modal.matches('.ka-popup--okno, .ka-popup--cela')) { modal.addEventListener('keydown', keepTab); }
		modal.addEventListener('toggle', function revert(e) {
			if (e.newState !== 'closed') { return; }
			modal.removeEventListener('toggle', revert);
			modal.removeEventListener('keydown', keepTab);
			// "toggle" comes a moment after the closing: whoever has pressed Tab meanwhile (or clicked elsewhere) is not pulled back
			var at = document.activeElement;
			if (at && at !== document.body && !modal.contains(at)) { return; }
			if (fromUrl && fromUrl.focus && document.contains(fromUrl)) { fromUrl.focus(); }
		});
	};
	document.addEventListener('click', function (e) {
		var link = e.target.closest && e.target.closest('a[href^="#"]');
		var modal = link && link.getAttribute('href').length > 1 && document.getElementById(link.getAttribute('href').slice(1));
		if (!modal || !modal.hasAttribute('popover') || !modal.showPopover) { return; }
		e.preventDefault();
		openModal(modal);
	});
	// a URL with the anchor of a popup or of an element in it (return after a form submit or subscription) opens the popup right away, so the confirmation is visible
	if (location.hash.length > 1) {
		var anchor = document.getElementById(decodeURIComponent(location.hash.slice(1)));
		var inModal = anchor && anchor.closest('[popover]');
		if (inModal) { openModal(inModal); }
	}
	/* ---------- popups (Builder\Popups): trigger, browser rules, frequency and counters – no cookies ---------- */

	var popups = document.querySelectorAll('.ka-popup[data-popup]');
	if (popups.length) {
		var session = function () { try { return sessionStorage; } catch (error) { return null; } };
		var persistent = function () { try { return localStorage; } catch (error) { return null; } };
		var read = function (u, k) { try { return u ? u.getItem(k) : null; } catch (error) { return null; } };
		var write = function (u, k, v) { try { if (u) { u.setItem(k, v); } } catch (error) { /* private mode */ } };
		// visit: page count, campaign and where it came from (the first page of the visit) – only in the visitor's sessionStorage
		var pageCount = (parseInt(read(session(), 'ka-stranek'), 10) || 0) + 1;
		write(session(), 'ka-stranek', String(pageCount));
		if (read(session(), 'ka-kampan') === null) {
			var utm = [];
			new URLSearchParams(location.search).forEach(function (v, k) { if (k.indexOf('utm_') === 0) { utm.push(v); } });
			write(session(), 'ka-kampan', utm.join(' ').toLowerCase());
			var fromUrl = '';
			try { fromUrl = document.referrer && new URL(document.referrer).host !== location.host ? new URL(document.referrer).host : ''; } catch (error) { /* invalid URL */ }
			write(session(), 'ka-odkud', fromUrl.toLowerCase());
		}
		var phone = window.matchMedia('(max-width: 767px)').matches;
		var report = function (modal, event) {
			if (!modal.getAttribute('data-pocitadlo')) { return; } // signed-in administrator – not counted
			var data = new FormData();
			data.append('id', modal.getAttribute('data-popup'));
			data.append('udalost', event);
			try { navigator.sendBeacon(modal.getAttribute('data-pocitadlo'), data); } catch (error) { /* no counter */ }
		};
		var cookiesSeen = function () { var l = document.getElementById('cookies-lista'); return l && !l.hidden; };

		popups.forEach(function (modal) {
			var id = modal.getAttribute('data-popup');
			var key = 'ka-popup-' + id;
			var frequency = modal.getAttribute('data-cetnost');
			var dialog = modal.classList.contains('ka-popup--okno') || modal.classList.contains('ka-popup--cela');
			var conversion = false;
			var openItems = false;

			// conversion: return after a form submit or a subscription in the popup (the anchor in the URL points inside the popup)
			var target = location.hash.length > 1 && document.getElementById(decodeURIComponent(location.hash.slice(1)));
			if (target && modal.contains(target) && (modal.querySelector('[data-odeslano]') || subscribed())) {
				conversion = true;
				report(modal, 'konverze');
				track({ event: 'popup_conversion', popup_id: modal.getAttribute('data-popup'), popup_name: modal.getAttribute('aria-label') || '' });
				write(persistent(), key + '-odeslano', '1');
			}
			modal.addEventListener('toggle', function (e) {
				if (e.newState === 'open') {
					openItems = true;
					if (!conversion) { report(modal, 'zobrazeni'); } // a popup opened for the thank-you after a submit is not counted again
					if (frequency === 'relace' || frequency === 'odeslani') { write(session(), key, '1'); }
					if (frequency === 'dni') { write(persistent(), key, String(Date.now())); }
				} else if (openItems) {
					openItems = false;
					if (!conversion) { report(modal, 'zavreni'); }
					if (frequency === 'zavreni') { write(persistent(), key, 'zavreno'); }
				}
			});
			var open = function () {
				// nothing else opens over an open popup; a bar or a panel does not block the popup
				if (!modal.showPopover || modal.matches(':popover-open') || document.querySelector('.ka-popup--okno:popover-open, .ka-popup--cela:popover-open, dialog[open]')) { return false; }
				if (dialog) { openModal(modal); } else { modal.showPopover(); }
				return true;
			};
			if (modal.hasAttribute('data-otevrit')) { open(); return; } // draft preview

			// browser rules: device, campaign, where the visitor came from
			var device = modal.getAttribute('data-zarizeni');
			if ((device === 'telefon' && !phone) || (device === 'pocitac' && phone)) { return; }
			var search = function (attribute, sessionKey) {
				var wanted = (modal.getAttribute(attribute) || '').toLowerCase();
				return wanted === '' || (read(session(), sessionKey) || '').indexOf(wanted) !== -1;
			};
			if (!search('data-utm', 'ka-kampan') || !search('data-odkud', 'ka-odkud')) { return; }
			// frequency: when the popup does not show by itself again
			var was = read(persistent(), key);
			if ((frequency === 'relace' && read(session(), key)) || (frequency === 'odeslani' && (read(session(), key) || read(persistent(), key + '-odeslano')))
				|| (frequency === 'zavreni' && was === 'zavreno')
				|| (frequency === 'dni' && was && Date.now() - parseInt(was, 10) < (parseInt(modal.getAttribute('data-dni'), 10) || 1) * 864e5)) { return; }

			var done = false;
			var run = function () {
				if (done) { return; }
				// the popup does not cover the cookie bar: it waits until the visitor deals with it
				if (cookiesSeen()) {
					var l = document.getElementById('cookies-lista');
					new MutationObserver(function (z, observer) { if (l.hidden) { observer.disconnect(); run(); } }).observe(l, { attributes: true, attributeFilter: ['hidden'] });
					return;
				}
				// nor does it close a menu the visitor is using right now (a popover on a phone): it waits until they close it
				var menu = document.querySelector('.ka-nav [popover]:popover-open');
				if (menu) {
					menu.addEventListener('toggle', function delay(e) {
						if (e.newState !== 'closed') { return; }
						menu.removeEventListener('toggle', delay);
						setTimeout(run, 400);
					});
					return;
				}
				done = open();
			};
			var value = parseInt(modal.getAttribute('data-hodnota'), 10) || 0;
			switch (modal.getAttribute('data-spoustec')) {
			case 'cas':
				setTimeout(run, value * 1000);
				break;
			case 'posun':
				var offset = function () {
					var path = document.documentElement.scrollHeight - window.innerHeight;
					if (path <= 0 || window.scrollY / path * 100 >= value) { window.removeEventListener('scroll', offset); run(); }
				};
				window.addEventListener('scroll', offset, { passive: true });
				break;
			case 'odchod':
				document.addEventListener('mouseout', function (e) { if (!e.relatedTarget && e.clientY <= 0) { run(); } });
				break;
			case 'necinnost':
				var timer;
				var retry = function () { clearTimeout(timer); timer = setTimeout(run, Math.max(1, value) * 1000); };
				['mousemove', 'keydown', 'scroll', 'touchstart'].forEach(function (u) { window.addEventListener(u, retry, { passive: true }); });
				retry();
				break;
			case 'stranky':
				if (pageCount >= Math.max(1, value)) { setTimeout(run, 1500); }
				break;
			default: // click – a #popup-<slug> link opens it (links to popups are handled above)
			}
		});
		// Esc also closes a panel and a bar (popover="manual" does not close by itself)
		document.addEventListener('keydown', function (e) {
			if (e.key !== 'Escape') { return; }
			document.querySelectorAll('.ka-popup[popover="manual"]:popover-open').forEach(function (o) { o.hidePopover(); });
		});
	}

	/* ---------- background video of a section (4.0.9): a pause button in the corner (WCAG 2.2.2), and the calm mode of the
	   accessibility toolbar (class ka-klid on <html>) stops it – the CSS of the section hides it then, as for reduced motion ---------- */

	var rootClasses = document.documentElement.classList;
	var stillMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
	document.querySelectorAll('video.ka-video-pozadi').forEach(function (video) {
		var paused = false; // the visitor's own choice on this page
		var toggle = document.createElement('button');
		toggle.type = 'button';
		toggle.className = 'ka-video-pauza';
		var show = function () {
			toggle.setAttribute('aria-label', T(paused ? 'Play background video' : 'Pause background video'));
			toggle.innerHTML = paused
				? '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>'
				: '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="currentColor"><path d="M7 5h4v14H7zM13 5h4v14h-4z"/></svg>';
		};
		var sync = function () {
			if (paused || stillMotion.matches || rootClasses.contains('ka-klid')) { video.pause(); } else { var p = video.play(); if (p) { p.catch(function () { /* the browser keeps it stopped */ }); } }
		};
		toggle.addEventListener('click', function () { paused = !paused; show(); sync(); });
		show();
		video.insertAdjacentElement('afterend', toggle);
		if (window.MutationObserver) { new MutationObserver(sync).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] }); }
		sync();
	});

	/* ---------- counter and countdown ---------- */

	var calm = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var numbers = new Intl.NumberFormat(locale('cs'));
	// counter: the number is final in the HTML (it stays visible until it appears), on first appearing on screen it counts up once from zero
	document.querySelectorAll('[data-pocitadlo]').forEach(function (c) {
		var target = parseInt(c.getAttribute('data-pocitadlo'), 10);
		if (calm || !target || !('IntersectionObserver' in window)) { return; }
		var observer = new IntersectionObserver(function (records) {
			if (!records[0].isIntersecting) { return; }
			observer.disconnect();
			var start = null;
			var step = function (t) {
				start = start || t;
				var share = Math.min(1, (t - start) / 1400);
				c.textContent = numbers.format(Math.round(target * (1 - Math.pow(1 - share, 3))));
				if (share < 1) { requestAnimationFrame(step); }
			};
			requestAnimationFrame(step);
		}, { threshold: 0.3 });
		observer.observe(c);
	});
	// countdown: the server printed the state at render time (the page may come from a cache), here it is recalculated every second
	document.querySelectorAll('[data-odpocet]').forEach(function (o) {
		var target = Date.parse(o.getAttribute('data-odpocet'));
		var parts = {};
		o.querySelectorAll('[data-cast]').forEach(function (d) { parts[d.getAttribute('data-cast')] = d; });
		var two = function (n) { return (n < 10 ? '0' : '') + n; };
		var tick = function () {
			var remaining = Math.floor((target - Date.now()) / 1000);
			if (remaining <= 0) {
				var end = document.createElement('p');
				end.className = 'ka-odpocet-konec';
				end.textContent = o.getAttribute('data-konec');
				o.replaceWith(end);
				return;
			}
			parts.d.textContent = Math.floor(remaining / 86400);
			parts.h.textContent = two(Math.floor(remaining % 86400 / 3600));
			parts.m.textContent = two(Math.floor(remaining % 3600 / 60));
			parts.s.textContent = two(remaining % 60);
			setTimeout(tick, 1000 - Date.now() % 1000);
		};
		if (!isNaN(target) && parts.s) { tick(); }
	});

	/* ---------- the data layer (Google Tag Manager, GA4): Kaleta pushes conversion events only when the site has one ---------- */
	function track(data) { if (Array.isArray(window.dataLayer)) { window.dataLayer.push(data); } }

	/* ---------- reCAPTCHA v3 (2.6): the token is fetched when the form is sent, then the form goes on as usual ---------- */
	document.querySelectorAll('input[data-recaptcha]').forEach(function (input) {
		var f = input.form;
		if (!f) { return; }
		f.addEventListener('submit', function (e) {
			if (input.value || typeof window.grecaptcha === 'undefined') { return; } // without the script the server answers with a message
			e.preventDefault();
			e.stopImmediatePropagation();
			window.grecaptcha.ready(function () {
				window.grecaptcha.execute(input.getAttribute('data-recaptcha'), { action: 'submit' }).then(function (token) {
					input.value = token;
					if (f.requestSubmit) { f.requestSubmit(); } else { f.submit(); }
				});
			});
		}, true);
	});

	/* ---------- forms: after an error restore the filled-in values, after a submit report a conversion ---------- */

	// 3.47: a file over the form's limit (data-max-bytes) or files over the server's limit of the whole form (data-max-post,
	// less 64 kB for the other fields) – the browser's own validation stops the submit and says why, nothing is uploaded.
	// 3.47 review F6: the limit of one file is never above the server's (Form::attachmentLimit), so one file is judged by it
	// alone – the "together" rule and its reserve count only when several files are chosen. 3.50.1 (D4): bound to every form
	// with the limits (Form::limitAttributes), also the whistleblowing report, whose values are never kept (no data-formular)
	document.querySelectorAll('form[data-file-too-large]').forEach(function (f) {
		f.addEventListener('change', function (e) {
			if (!e.target || e.target.type !== 'file') { return; }
			var maxPost = parseInt(f.getAttribute('data-max-post') || '0', 10);
			var total = 0, chosen = 0, last = null;
			f.querySelectorAll('input[type=file][data-max-bytes]').forEach(function (input) {
				var limit = parseInt(input.getAttribute('data-max-bytes'), 10), tooLarge = false;
				Array.prototype.forEach.call(input.files || [], function (file) { total += file.size; chosen++; tooLarge = tooLarge || file.size > limit; });
				input.setCustomValidity(tooLarge ? f.getAttribute('data-file-too-large') || '' : '');
				if (!tooLarge && input.files && input.files.length) { last = input; }
			});
			if (maxPost > 0 && last && chosen > 1 && total > maxPost - 65536) { last.setCustomValidity(f.getAttribute('data-files-too-large') || ''); }
			if (!e.target.checkValidity()) { e.target.reportValidity(); }
		});
	});
	// the values are kept only by the visitor's browser (sessionStorage) and disappear after a successful submit; nothing is written to the URL
	// 4.1.0: the same for the Pre-order (its key starts with ka-formular- too, so a sent order clears it like a sent form)
	function keepValues(f, key, kept) {
		var wait = f.querySelector('input[data-cekat]');
		f.addEventListener('submit', function (e) {
			if (e.defaultPrevented) { return; } // a booking without a chosen time is not sent
			var values = {};
			Array.prototype.forEach.call(f.elements, function (p) {
				if (!kept.test(p.name)) { return; }
				if (/\[\]$/.test(p.name)) { if (p.checked) { values[p.name] = (values[p.name] || []).concat(p.value); } } // a group of options to tick: all the ticked ones (4.1.7)
				else if (p.type === 'checkbox' || p.type === 'radio') { if (p.checked) { values[p.name] = p.value; } } else { values[p.name] = p.value; }
			});
			try { sessionStorage.setItem(key, JSON.stringify(values)); } catch (error) { /* private mode */ }
			// the bot protection rejects a form submitted a few seconds after the page loads (with autofill even a person
			// can manage that) – instead of an error, the submit is delayed by the remaining time
			// counted from the server's first response (the page was created before it), not from clicking the link
			var navigation = performance.getEntriesByType ? performance.getEntriesByType('navigation')[0] : null;
			var remaining = wait ? parseInt(wait.getAttribute('data-cekat'), 10) * 1000 + 250 - (performance.now() - (navigation ? navigation.responseStart : 0)) : 0;
			if (remaining > 0) {
				e.preventDefault();
				var button = f.querySelector('[type=submit]');
				if (button) { button.disabled = true; button.setAttribute('aria-busy', 'true'); }
				setTimeout(function () { f.submit(); }, remaining);
			}
		});
		if (!f.hasAttribute('data-obnovit')) { return; }
		var storedForm = null;
		try { storedForm = JSON.parse(sessionStorage.getItem(key) || 'null'); } catch (error) { /* nothing */ }
		if (!storedForm) { return; }
		Array.prototype.forEach.call(f.elements, function (p) {
			if (!(p.name in storedForm) || p.disabled) { return; } // a pickup time that has filled up in the meantime is not chosen again
			if (p.type === 'checkbox' || p.type === 'radio') { p.checked = [].concat(storedForm[p.name]).indexOf(p.value) !== -1; } else { p.value = storedForm[p.name]; }
			var day = p.checked ? p.closest('details') : null;
			if (day) { day.open = true; }
		});
	}
	document.querySelectorAll('form[data-formular]').forEach(function (f) {
		keepValues(f, 'ka-formular-' + f.getAttribute('data-formular'), /^(p\d+(\[\])?|ka_news|ka_pool)$/);
	});
	document.querySelectorAll('form[data-predobjednavka]').forEach(function (f) {
		keepValues(f, 'ka-formular-predobjednavka-' + f.getAttribute('data-predobjednavka'), /^(items\[\d+\]|slot|jmeno|telefon|email|poznamka|platba)$/);
	});
	// 4.1.7: the booking too – not the time (it is the one just refused) and not the consent; the block of the booking form below
	// runs later, so it draws the calendar of the kept service
	document.querySelectorAll('form[data-rezervace]').forEach(function (f) {
		keepValues(f, 'ka-formular-rezervace-' + f.getAttribute('data-rezervace'), /^(service|staff|jmeno|telefon|email|poznamka)$/);
	});
	// 4.1.7: Back after sending brings the page from the browser's memory as it was left – with the button keepValues() switched off
	window.addEventListener('pageshow', function (e) {
		if (!e.persisted) { return; }
		document.querySelectorAll('form [type=submit][aria-busy]').forEach(function (b) { b.disabled = false; b.removeAttribute('aria-busy'); });
	});
	// 4.1.7: after an error the visitor continues at the wrong field, or at the message when no field is marked. The address of
	// the answer has the anchor of the form and browsers ignore autofocus then, so the script moves there once the page has
	// loaded – unless the visitor already is in a field (a pop-up moves the focus into itself when it opens, that does not count)
	var continueAtError = function () {
		var refused = document.querySelector('form[data-obnovit]'), at = document.activeElement;
		if (!refused || (at && at !== document.body && !at.closest('[popover]'))) { return; }
		var target = refused.querySelector('[aria-invalid="true"]') || refused.querySelector('[role="alert"]');
		if (!target) { return; }
		if (target.matches('[role="alert"]')) { target.setAttribute('tabindex', '-1'); target.style.outline = 'none'; } // a text, not a control
		target.focus();
	};
	// two frames later: going to the anchor, the browser takes the focus off again in the first frame after the load
	window.addEventListener('load', function () { requestAnimationFrame(function () { requestAnimationFrame(continueAtError); }); });
	var sent = param('sent', 'odeslano');
	Array.prototype.map.call(document.querySelectorAll('[data-odeslano]'), function (h) { return h.getAttribute('data-odeslano'); }).concat(sent ? [sent] : []).forEach(function (name) {
		try { Object.keys(sessionStorage).forEach(function (k) { if (k.indexOf('ka-formular-') === 0) { sessionStorage.removeItem(k); } }); } catch (error) { /* nothing */ }
		// conversion tracking: a custom script listens for the event, Google Tag Manager gets an entry in dataLayer
		window.dispatchEvent(new CustomEvent('kaleta:odeslano', { detail: { formular: name } }));
		track({ event: 'kaleta_formular_odeslan', formular: name }); // the event name of 1.x, kept for existing containers
		track({ event: 'generate_lead', form_name: name });
	});
	if (subscribed()) { track({ event: 'sign_up', method: 'newsletter' }); }

	/* ---------- multi-step forms, conditions and the price estimate (2.12, Builder\Elements\Form): without the script every
	   step and every field is shown, and the server checks the answers and computes the estimate itself ---------- */

	function answersOf(form, name) {
		var values = [];
		form.querySelectorAll('[name="' + name + '"], [name="' + name + '[]"]').forEach(function (el) {
			if (el.disabled) { return; } // a field hidden by its own condition answers nothing
			if (el.type === 'checkbox' || el.type === 'radio') { if (el.checked) { values.push(el.value); } } else if (el.value !== '') { values.push(el.value); }
		});
		return values;
	}
	function refreshForm(form) {
		// in document order, so a field hidden by an earlier condition also hides the fields that depend on it
		form.querySelectorAll('[data-kdyz]').forEach(function (box) {
			var values = answersOf(form, box.getAttribute('data-kdyz')), expected = box.getAttribute('data-kdyz-hodnota');
			var show = expected === '*' ? values.length > 0 : values.indexOf(expected) !== -1;
			box.hidden = !show;
			box.querySelectorAll('input, select, textarea').forEach(function (el) { el.disabled = !show; });
		});
		form.querySelectorAll('[data-odhad]').forEach(function (box) {
			var total = parseFloat(box.getAttribute('data-zaklad')) || 0;
			form.querySelectorAll('option[data-cena]').forEach(function (o) { if (o.selected && !o.parentNode.disabled) { total += parseFloat(o.getAttribute('data-cena')); } });
			form.querySelectorAll('input[data-cena]').forEach(function (el) { if (el.checked && !el.disabled) { total += parseFloat(el.getAttribute('data-cena')); } });
			form.querySelectorAll('input[data-cena-za]').forEach(function (el) {
				var n = parseFloat(el.value.replace(',', '.'));
				if (!el.disabled && !isNaN(n)) { total += n * parseFloat(el.getAttribute('data-cena-za')); }
			});
			var currency = box.getAttribute('data-mena');
			box.querySelector('output').textContent = new Intl.NumberFormat(locale(undefined), { maximumFractionDigits: total % 1 ? 2 : 0 }).format(total) + (currency ? '\u00a0' + currency : '');
		});
	}
	document.querySelectorAll('form[data-formular]').forEach(function (form) {
		if (form.querySelector('[data-kdyz], [data-odhad]')) {
			form.addEventListener('input', function () { refreshForm(form); });
			form.addEventListener('change', function () { refreshForm(form); });
			refreshForm(form);
		}
		var wrapper = form.querySelector('[data-kroky]');
		if (!wrapper) { return; }
		var steps = Array.prototype.slice.call(wrapper.children).filter(function (el) { return el.classList.contains('ka-krok'); });
		var submit = form.querySelector('button[type=submit]'), submitRow = submit ? submit.closest('.ka-pole') : null;
		var nav = document.createElement('p');
		nav.className = 'ka-kroky-navigace';
		nav.innerHTML = '<span aria-live="polite"></span><button type="button" class="ka-tlacitko ka-tlacitko--obrys">' + A('Back') + '</button><button type="button" class="ka-tlacitko ka-tlacitko--primarni">' + A('Next') + '</button>';
		wrapper.after(nav);
		var back = nav.children[1], next = nav.children[2], current = 0;
		steps.forEach(function (step, i) { if (step.querySelector('[aria-invalid="true"]')) { current = i; } }); // after an error: the step with the marked field
		function show(i) {
			current = i;
			steps.forEach(function (step, j) { step.hidden = j !== i; });
			nav.firstChild.textContent = T('Step') + ' ' + (i + 1) + ' / ' + steps.length;
			back.hidden = i === 0;
			next.hidden = i === steps.length - 1;
			if (submitRow) { submitRow.hidden = i !== steps.length - 1; }
		}
		next.addEventListener('click', function () {
			var invalid = Array.prototype.filter.call(steps[current].querySelectorAll('input, select, textarea'), function (el) { return !el.disabled && !el.checkValidity(); })[0];
			if (invalid) { invalid.reportValidity(); return; }
			show(current + 1);
			var first = steps[current].querySelector('input:not([disabled]), select:not([disabled]), textarea:not([disabled])');
			if (first) { first.focus(); }
		});
		back.addEventListener('click', function () { show(current - 1); });
		// 4.1.7: Enter (Go on a phone keyboard) in a field of an earlier step means Next – the hidden Send button is still the
		// form's default one, so it would send an unfinished enquiry, or do nothing when a later step has a required field
		form.addEventListener('keydown', function (e) {
			if (e.key !== 'Enter' || e.isComposing || current === steps.length - 1 || !e.target.matches('input:not([type="file"], [type="button"], [type="submit"])')) { return; }
			e.preventDefault();
			next.click();
		});
		show(current);
	});

	/* ---------- conversion events for Google Tag Manager (2.6): calls, e-mails and downloads; only when the site has a data layer.
	   Contact clicks (2.12): a click on a phone number, an e-mail address or a WhatsApp link is a lead for the site's own statistics
	   too – a beacon with the type and the page path goes to POST /conversion (Core\Conversions) without cookies or identifiers; the
	   server counts it once per visitor, page and type a day. Only when the statistics are on: Front\Seo::head() then puts the
	   endpoint into the data-konverze attribute of this <script> tag. ---------- */
	var clicksTag = document.currentScript || document.querySelector('script[data-konverze]');
	var clicksEndpoint = clicksTag && clicksTag.getAttribute('data-konverze');
	document.addEventListener('click', function (e) {
		var a = e.target.closest && e.target.closest('a[href]');
		if (!a) { return; }
		var href = a.getAttribute('href') || '';
		var type = /^tel:/i.test(href) ? 'tel' : /^mailto:/i.test(href) ? 'mailto' : /^(?:https?:\/\/(?:wa\.me|api\.whatsapp\.com)\/|whatsapp:)/i.test(href) ? 'whatsapp' : '';
		if (type && clicksEndpoint && navigator.sendBeacon && !navigator.webdriver) {
			var beacon = new URLSearchParams();
			beacon.set('type', type);
			beacon.set('path', location.pathname);
			try { navigator.sendBeacon(clicksEndpoint, beacon); } catch (error) { /* no counter */ }
		}
		if (!Array.isArray(window.dataLayer)) { return; }
		if (type === 'tel') { track({ event: 'click_phone', link_url: href }); return; }
		if (type === 'mailto') { track({ event: 'click_email', link_url: href }); return; }
		var file = /\.(pdf|zip|docx?|xlsx?|pptx?|odt|ods|csv|txt|rar|7z|dmg|exe|epub|mp3|mp4)(?:[?#]|$)/i.exec(a.pathname || '');
		if (file) { track({ event: 'file_download', file_name: (a.pathname.split('/').pop() || ''), file_extension: file[1].toLowerCase(), link_url: a.href }); }
	});

	/* ---------- a third-party player is embedded only after a click ---------- */

	document.addEventListener('click', function (e) {
		var tl = e.target.closest && e.target.closest('[data-vlozit]');
		if (!tl) { return; }
		// only services the site embeds itself (YouTube without cookies, Vimeo, Google map, the Embed element's services –
		// Builder\Elements\Embed::SERVICES) – never another URL nor javascript:
		var address = tl.getAttribute('data-vlozit') || '';
		if (!/^https:\/\/(www\.youtube-nocookie\.com\/embed\/|player\.vimeo\.com\/video\/|maps\.google\.com\/maps\?|calendly\.com\/|calendar\.google\.com\/calendar\/appointments\/schedules\/|docs\.google\.com\/forms\/d\/e\/|forms\.office\.com\/Pages\/ResponsePage\.aspx\?|tally\.so\/embed\/|form\.typeform\.com\/to\/|airtable\.com\/embed\/|open\.spotify\.com\/embed\/|w\.soundcloud\.com\/player\/\?)/.test(address)) { return; }
		var border = document.createElement('iframe');
		border.src = address;
		border.title = tl.getAttribute('data-titulek') || '';
		border.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
		border.allowFullscreen = true;
		border.loading = 'lazy';
		tl.replaceWith(border);
	});
	// color scheme switcher (views/front/tema.php): the choice is remembered in the browser, the template head applies it before rendering
	(function () {
		var options = document.querySelectorAll('[data-tema-volba]');
		if (!options.length) { return; }
		var root = document.documentElement;
		function mark(v) {
			document.querySelectorAll('.ka-tema').forEach(function (n) { n.setAttribute('data-volba', v); });
			options.forEach(function (b) { b.setAttribute('aria-pressed', String(b.getAttribute('data-tema-volba') === v)); });
		}
		var storedValue = null;
		try { storedValue = localStorage.getItem('ka-tema'); } catch (e) { /* storage unavailable */ }
		var defaults = (document.querySelector('.ka-tema') || root).getAttribute('data-tema-vychozi') || 'auto';
		mark(storedValue === 'auto' || storedValue === 'svetly' || storedValue === 'tmavy' ? storedValue : defaults);
		document.addEventListener('click', function (e) {
			var b = e.target.closest && e.target.closest('[data-tema-volba]');
			if (!b) { return; }
			var v = b.getAttribute('data-tema-volba');
			if (v === 'auto') { root.removeAttribute('data-tema'); } else { root.setAttribute('data-tema', v); }
			try { localStorage.setItem('ka-tema', v); } catch (err) { /* the choice applies to this page only */ }
			mark(v);
			// the colour of the browser's toolbar (Front\SiteIdentity::themeColor): the same line is in the head script of views/front/base.php
			document.querySelectorAll('meta[data-tema-barvy]').forEach(function (m, i) { m.content = m.getAttribute('data-tema-barvy').split(' ')[v === 'auto' ? i : v === 'tmavy' ? 1 : 0]; });
			var offer = b.closest('[popover]');
			if (offer && offer.matches(':popover-open')) { offer.hidePopover(); }
		});
	})();

	/* ---------- collection lists: filters and pages without reloading the page (2.10). The links work without JavaScript too
	   (they carry ?f-<id>= / ?s-<id>=); here only the list is fetched and swapped, the address changes, Back works ---------- */

	/* 3.31.2 (N99): the list is only ever fetched from this very page – the same origin and the same path, only the query
	   differs (that is all a filter or page link changes). Any other address is an ordinary link: the browser follows it and
	   nothing from it is put into this page. The same origin alone would not do – an uploaded file is on it too. */
	function ownPage(url) {
		try {
			var u = new URL(url, location.href);
			return u.origin === location.origin && u.pathname.replace(/\/+$/, '') === location.pathname.replace(/\/+$/, '');
		} catch (e) { return false; }
	}

	function swapList(wrapper, url, link) {
		if (!ownPage(url)) { location.href = url; return; }
		var id = wrapper.getAttribute('data-kolekce');
		wrapper.setAttribute('aria-busy', 'true');
		fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'kaleta-list' } }).then(function (r) {
			// a redirect elsewhere, or an answer that is not a page: nothing of it is used
			if (!r.ok || !ownPage(r.url) || !/^text\/html\b/i.test(r.headers.get('Content-Type') || '')) { throw new Error('HTTP ' + r.status); }
			return r.text();
		}).then(function (html) {
			var fresh = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-kolekce="' + id + '"]');
			if (!fresh) { throw new Error('no list'); }
			// 4.1.7: the focus stays in the pager or the filter that was used; a visitor who is elsewhere meanwhile is left there
			var at = document.activeElement, used = wrapper.contains(at) ? at : (link && (!at || at === document.body) ? link : null);
			var group = used && used.closest('.ka-kolekce-filtry, .ka-kolekce-strany');
			wrapper.replaceWith(fresh);
			document.dispatchEvent(new CustomEvent('kaleta:seznam')); // new cards: the comparison marks its boxes again
			if (link) {
				// the first address is marked too, so Back to it brings its items back (4.1.7)
				if (!(history.state && history.state.kolekce)) { history.replaceState({ kolekce: id }, ''); }
				history.pushState({ kolekce: id }, '', url);
			}
			var current = group && fresh.querySelector('.' + group.className + ' [aria-current]');
			if (current) { current.focus({ preventScroll: true }); }
		}).catch(function () { location.href = url; }); // anything unexpected: the ordinary page load
	}

	document.addEventListener('click', function (e) {
		var link = e.target.closest && e.target.closest('[data-kolekce] .ka-kolekce-filtry a, [data-kolekce] .ka-kolekce-strany a');
		if (!link || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || e.button !== 0 || !window.fetch || !window.DOMParser) { return; }
		if (!ownPage(link.href)) { return; } // not a link of this list: left to the browser
		e.preventDefault();
		swapList(link.closest('[data-kolekce]'), link.href, link);
	});
	window.addEventListener('popstate', function (e) {
		// every list of the page: the state says which one the visitor used to get here, not which one differs from what is shown (4.1.7)
		if (e.state && e.state.kolekce) { document.querySelectorAll('[data-kolekce]').forEach(function (wrapper) { swapList(wrapper, location.href, null); }); }
	});

	/* ---------- store locator (2.11, Builder\Elements\StoreLocator): the list is complete without the script; here a search box filters it as
	   you type, "Nearest to me" asks for the position only after the click (nothing is sent anywhere) and sorts by distance, and a Leaflet map
	   with OpenStreetMap tiles loads only after a click – until then no third party is contacted. Texts come translated in data attributes ---------- */

	document.querySelectorAll('[data-pobocky]').forEach(function (locator) {
		var list = locator.querySelector('.ka-pobocky-seznam');
		var items = list ? Array.prototype.slice.call(list.children) : [];
		var message = locator.querySelector('[data-zprava]');
		var controls = locator.querySelector('.ka-pobocky-ovladani');
		if (!list || !controls) { return; }
		controls.hidden = false;
		function say(text) { if (message) { message.textContent = text || ''; } }
		function position(li) {
			var lat = parseFloat(li.getAttribute('data-lat')), lng = parseFloat(li.getAttribute('data-lng'));
			return isNaN(lat) || isNaN(lng) ? null : [lat, lng];
		}

		var search = locator.querySelector('[data-hledat]');
		var empty = locator.querySelector('[data-prazdne]');
		if (search) {
			// 4.1.7: accents do not matter, like in the site search – "zlin" finds Zlín
			var fold = function (text) { return text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/ł/g, 'l'); };
			var texts = new Map(items.map(function (li) { return [li, fold(li.getAttribute('data-text') || '')]; }));
			search.addEventListener('input', function () {
				var needle = fold(search.value.trim()), shown = 0;
				items.forEach(function (li) {
					var hit = needle === '' || texts.get(li).indexOf(needle) !== -1;
					li.hidden = !hit;
					if (hit) { shown++; }
				});
				if (empty) { empty.hidden = shown > 0; }
			});
		}

		var nearest = locator.querySelector('[data-nejblizsi]');
		if (nearest && !navigator.geolocation) { nearest.hidden = true; }
		if (nearest && navigator.geolocation) {
			// great-circle distance in km (haversine) – precise enough to order branches by
			var distance = function (a, b) {
				var r = Math.PI / 180, dLat = (b[0] - a[0]) * r, dLng = (b[1] - a[1]) * r;
				var h = Math.sin(dLat / 2) * Math.sin(dLat / 2) + Math.cos(a[0] * r) * Math.cos(b[0] * r) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
				return 6371 * 2 * Math.atan2(Math.sqrt(h), Math.sqrt(1 - h));
			};
			nearest.addEventListener('click', function () {
				nearest.disabled = true;
				say('');
				navigator.geolocation.getCurrentPosition(function (here) {
					nearest.disabled = false;
					var me = [here.coords.latitude, here.coords.longitude];
					var format = new Intl.NumberFormat(locale(undefined), { minimumFractionDigits: 1, maximumFractionDigits: 1 });
					var sorted = items.map(function (li) {
						var at = position(li), km = at ? distance(me, at) : Infinity;
						var out = li.querySelector('[data-vzdalenost]');
						if (out) { out.textContent = at ? format.format(km) + ' km' : ''; }
						return { li: li, km: km };
					}).sort(function (a, b) { return a.km - b.km; });
					sorted.forEach(function (s) { list.appendChild(s.li); }); // branches without a location stay at the end
					items = sorted.map(function (s) { return s.li; });
					say(locator.getAttribute('data-text-serazeno'));
				}, function (error) {
					nearest.disabled = false;
					say(locator.getAttribute(error.code === 1 ? 'data-text-odmitnuto' : 'data-text-chyba'));
				}, { timeout: 15000, maximumAge: 300000 });
			});
		}

		var mapButton = locator.querySelector('[data-mapa]');
		var mapBox = locator.querySelector('.ka-pobocky-mapa');
		var panel = locator.classList.contains('ka-pobocky--panel');
		var map = null, markers = [];
		// Leaflet only from the site's own copy (StoreLocator::LEAFLET_PATH): a script from anywhere else would run with the
		// site's rights (3.3.2)
		var base = '';
		try {
			var leaflet = new URL(locator.getAttribute('data-leaflet') || '', location.href);
			base = leaflet.origin === location.origin && /\/image\/vendor\/leaflet\/$/.test(leaflet.pathname) && !leaflet.search && !leaflet.hash ? leaflet.href : '';
		} catch (e) { base = ''; }
		if (!base && mapButton) { mapButton.hidden = true; }
		// 3.18.2: the markers follow the search, and in the side panel a branch and its marker point at each other
		var current = function (li) {
			items.forEach(function (other) { if (other !== li) { other.removeAttribute('aria-current'); } });
			if (li) { li.setAttribute('aria-current', 'true'); }
		};
		var syncMarkers = function () {
			if (!map) { return; }
			markers.forEach(function (m) { if (m.li.hidden) { map.removeLayer(m.marker); } else if (!map.hasLayer(m.marker)) { m.marker.addTo(map); } });
		};
		if (search) { search.addEventListener('input', syncMarkers); }
		var showOnMap = function (li) {
			var m = markers.filter(function (x) { return x.li === li; })[0];
			if (!map || !m) { return; }
			current(li);
			map.setView(m.marker.getLatLng(), Math.max(map.getZoom(), 14));
			m.marker.openPopup();
		};
		if (base && mapBox) {
			var loaded = function (id, make) { // one Leaflet on the page even with several locators
				var existing = document.getElementById(id);
				if (existing) { return existing; }
				var tag = make();
				tag.id = id;
				document.head.appendChild(tag);
				return tag;
			};
			var draw = function () {
				// Leaflet's own attribution control writes HTML: the credit is our own control instead, its text set as text in a
				// fixed link (3.3.2); an older cached page sends the credit as HTML – the inert parser keeps just its text
				map = window.L.map(mapBox, { scrollWheelZoom: panel, attributionControl: false });
				window.L.Icon.Default.imagePath = base + 'images/';
				var credit = new DOMParser().parseFromString(locator.getAttribute('data-atribuce') || '', 'text/html').body.textContent.trim() || '© OpenStreetMap';
				new (window.L.Control.extend({ options: { position: 'bottomright' }, onAdd: function () {
					var box = document.createElement('div'), link = document.createElement('a');
					box.className = 'leaflet-control-attribution leaflet-control';
					link.href = 'https://www.openstreetmap.org/copyright';
					link.textContent = credit;
					box.appendChild(link);
					return box;
				} }))().addTo(map);
				window.L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19 }).addTo(map);
				// 3.18.2: a pin in the site colour (CSS .ka-pobocky-pin, --ka-pobocky-pin) instead of Leaflet's blue picture
				var pin = window.L.divIcon({ className: 'ka-pobocky-pin', iconSize: [28, 40], iconAnchor: [14, 40], popupAnchor: [0, -36],
					html: '<svg viewBox="0 0 28 40" aria-hidden="true"><path fill="currentColor" d="M14 0C6.3 0 0 6.1 0 13.7 0 24 14 40 14 40s14-16 14-26.3C28 6.1 21.7 0 14 0z"/><circle cx="14" cy="14" r="5" fill="#fff"/></svg>' });
				var bounds = [];
				items.forEach(function (li) {
					var at = position(li);
					if (!at) { return; }
					var popup = document.createElement('div');
					Array.prototype.forEach.call(li.children, function (part) {
						if (!part.hasAttribute('data-vzdalenost') && !part.classList.contains('ka-pobocky-na-mape')) { popup.appendChild(part.cloneNode(true)); }
					});
					var marker = window.L.marker(at, { icon: pin, title: (li.querySelector('.ka-pobocky-nazev') || li).textContent.trim() }).addTo(map).bindPopup(popup);
					marker.on('click', function () {
						current(li);
						if (panel) { list.scrollTo({ top: li.offsetTop - list.offsetTop - 8, behavior: 'smooth' }); }
					});
					markers.push({ li: li, marker: marker });
					bounds.push(at);
					if (panel) {
						var go = document.createElement('button');
						go.type = 'button';
						go.className = 'ka-pobocky-na-mape';
						go.textContent = locator.getAttribute('data-text-na-mape') || '';
						go.addEventListener('click', function (e) { e.stopPropagation(); showOnMap(li); });
						li.appendChild(go);
						li.addEventListener('click', function (e) { if (!e.target.closest('a, button')) { showOnMap(li); } });
					}
				});
				if (bounds.length) { map.fitBounds(bounds, { padding: [24, 24], maxZoom: 15 }); } else { map.setView([50, 15], 4); }
				syncMarkers();
			};
			var start = function () {
				if (mapButton) { mapButton.disabled = true; }
				loaded('ka-leaflet-css', function () { var l = document.createElement('link'); l.rel = 'stylesheet'; l.href = base + 'leaflet.css'; return l; });
				var script = loaded('ka-leaflet-js', function () { var s = document.createElement('script'); s.src = base + 'leaflet.js'; s.defer = true; return s; });
				var ready = function () {
					// the button and its note may sit in the map's place (the side panel): Leaflet gets an empty box
					while (mapBox.firstChild) { mapBox.removeChild(mapBox.firstChild); }
					mapBox.hidden = false;
					if (mapButton) { mapButton.hidden = true; }
					draw();
					if (mapButton) { mapBox.focus(); } // Leaflet makes the container focusable; the keyboard moves the map from here
				};
				if (window.L) { ready(); } else { script.addEventListener('load', ready); }
				script.addEventListener('error', function () { if (mapButton) { mapButton.disabled = false; } say(locator.getAttribute('data-text-chyba')); });
			};
			if (locator.hasAttribute('data-mapa-hned')) { start(); } else if (mapButton) { mapButton.addEventListener('click', start); }
		}
	});

	/* ---------- the enquiry basket and comparing products (2.11, Builder\Products): kept only in this browser (localStorage, no
	   cookies). Add to enquiry works without the script too – it opens the enquiry page with the product. The server checks
	   every basket line against the products when the form is sent. ---------- */

	var BASKET = 'kaleta-poptavka', COMPARE = 'kaleta-porovnani';
	function load(key, empty) { try { var v = JSON.parse(localStorage.getItem(key) || 'null'); return v && typeof v === 'object' ? v : empty; } catch (e) { return empty; } }
	function store(key, value) { try { localStorage.setItem(key, JSON.stringify(value)); } catch (e) { /* storage blocked: the basket lasts for this page */ } }
	var basket = load(BASKET, { lines: [], page: '' }), compare = load(COMPARE, { c: '', url: '', items: [] });
	if (!Array.isArray(basket.lines)) { basket.lines = []; }
	if (!Array.isArray(compare.items)) { compare.items = []; }

	function addLine(line) {
		var same = basket.lines.filter(function (l) { return l.c === line.c && l.i === line.i && (l.v || '') === (line.v || ''); })[0];
		if (same) { same.q = Math.min(9999, same.q + line.q); } else if (basket.lines.length < 50) { basket.lines.push(line); }
		store(BASKET, basket);
	}

	document.addEventListener('submit', function (e) {
		var form = e.target.closest && e.target.closest('form[data-produkt]');
		if (!form) { return; }
		var product;
		try { product = JSON.parse(form.getAttribute('data-produkt')); } catch (err) { return; }
		e.preventDefault();
		var variant = form.querySelector('[name=variant], [name=varianta]'), quantity = form.querySelector('[name=quantity], [name=mnozstvi]'); // a page cached before 3.9 has the old names
		addLine({ c: product.c, i: product.i, n: product.n, v: variant ? variant.value : '', q: Math.max(1, Math.min(9999, parseInt(quantity ? quantity.value : '1', 10) || 1)) });
		basket.page = safeUrl(form.getAttribute('data-kosik')) || basket.page;
		store(BASKET, basket);
		var status = form.querySelector('.ka-do-poptavky-stav');
		var page = safeUrl(basket.page);
		if (status) { status.innerHTML = A('Added to the enquiry.') + (page ? ' <a href="' + E(page) + '">' + A('Show the enquiry') + '</a>' : ''); }
		renderBasket();
		renderBar();
	});

	function markCompared() {
		document.querySelectorAll('form[data-produkt] [data-porovnat]').forEach(function (box) {
			var product = JSON.parse(box.form.getAttribute('data-produkt'));
			box.checked = compare.c === product.c && compare.items.some(function (it) { return it.i === product.i; });
		});
	}
	document.addEventListener('change', function (e) {
		var box = e.target.closest && e.target.closest('form[data-produkt] [data-porovnat]');
		if (!box) { return; }
		var product = JSON.parse(box.form.getAttribute('data-produkt'));
		if (compare.c !== product.c) { compare = { c: product.c, url: safeUrl(box.form.getAttribute('data-porovnani')), items: [] }; } // one collection at a time
		compare.items = compare.items.filter(function (it) { return it.i !== product.i; });
		if (box.checked && compare.items.length >= 4) {
			box.checked = false;
			var status = box.form.querySelector('.ka-do-poptavky-stav');
			if (status) { status.textContent = T('You can compare up to four products.'); }
		} else if (box.checked) {
			compare.items.push({ i: product.i, n: product.n });
		}
		store(COMPARE, compare);
		renderBar();
	});
	document.addEventListener('kaleta:seznam', markCompared);

	/* the floating bar: the enquiry (when it is not on this page) and the comparison */
	function renderBar() {
		var old = document.querySelector('.ka-lista-porovnani');
		if (old) { old.remove(); }
		var parts = [];
		// the addresses come from localStorage, which an older version or another page could have filled: checked again (3.3.2)
		var page = safeUrl(basket.page), compareUrl = safeUrl(compare.url);
		if (basket.lines.length && page && !document.querySelector('[data-kosik-pole]')) {
			parts.push('<a href="' + E(page) + '">' + A('Enquiry') + ' (' + basket.lines.length + ')</a>');
		}
		if (compare.items.length && compareUrl) {
			parts.push('<a href="' + E(compareUrl + '?i=' + compare.items.map(function (it) { return encodeURIComponent(it.i); }).join(',')) + '">' + A('Compare') + ' (' + compare.items.length + ')</a> <button type="button">' + A('Clear') + '</button>');
		}
		if (!parts.length) { return; }
		var bar = document.createElement('div');
		bar.className = 'ka-lista-porovnani';
		bar.innerHTML = parts.join(' · ');
		var clear = bar.querySelector('button');
		if (clear) { clear.addEventListener('click', function () { compare.items = []; store(COMPARE, compare); markCompared(); renderBar(); }); }
		document.body.appendChild(bar);
	}

	/* the basket field of a form: the lines with a quantity and Remove; the hidden field carries them as JSON */
	function renderBasket() {
		document.querySelectorAll('[data-kosik-pole]').forEach(function (field) {
			var wrapper = field.closest('.ka-kosik-pole'), list = wrapper.querySelector('[data-kosik-seznam]'), empty = wrapper.querySelector('.ka-kosik-prazdny');
			list.innerHTML = '';
			basket.lines.forEach(function (line, index) {
				var li = document.createElement('li');
				li.innerHTML = '<span></span><label>' + A('Quantity') + ' <input type="number" min="1" max="9999" inputmode="numeric"></label> <button type="button">' + A('Remove') + '</button>';
				li.querySelector('span').textContent = line.n + (line.v ? ' – ' + line.v : '');
				var input = li.querySelector('input');
				input.value = line.q;
				input.addEventListener('change', function () { line.q = Math.max(1, Math.min(9999, parseInt(input.value, 10) || 1)); input.value = line.q; store(BASKET, basket); sync(); });
				li.querySelector('button').addEventListener('click', function () { basket.lines.splice(index, 1); store(BASKET, basket); renderBasket(); });
				list.appendChild(li);
			});
			if (empty) { empty.hidden = basket.lines.length > 0; }
			sync();
			function sync() { field.value = JSON.stringify(basket.lines.map(function (l) { return { c: l.c, i: l.i, v: l.v || '', q: l.q }; })); }
		});
	}

	if (document.querySelector('[data-kosik-odeslan]')) { basket.lines = []; store(BASKET, basket); } // the enquiry was sent
	document.querySelectorAll('[data-kosik-pole]').forEach(function (field) {
		// a product opened without the script (?product=…) joins the basket
		try { JSON.parse(field.value || '[]').forEach(function (l) { if (!basket.lines.some(function (b) { return b.c === l.c && b.i === l.i && (b.v || '') === (l.v || ''); })) { addLine({ c: l.c, i: l.i, n: l.n || l.i, v: l.v, q: l.q }); } }); } catch (err) { /* nothing */ }
		basket.page = location.pathname + '#poptavka';
		store(BASKET, basket);
	});
	renderBasket();
	markCompared();
	renderBar();
})();

/* ---------- language versions: on the first visit the version in the browser's language, then always the visitor's choice ----------
 * No cookies – the choice is in localStorage. Redirects only on entering the site (not while browsing), only to a page that has
 * a translation in that language (hreflang links in the head; <meta name="ka-versions"> on a page whose translations search
 * engines do not get), and never search engine bots. A click in the language switcher changes the choice. */
(function () {
	var alternatives = [].map.call(document.querySelectorAll('link[rel="alternate"][hreflang]:not([hreflang="x-default"])'), function (l) { return [l.getAttribute('hreflang'), l.href]; });
	var versions = document.querySelector('meta[name="ka-versions"]');
	if (versions) { try { alternatives = Object.entries(JSON.parse(versions.content)); } catch (e) { /* unreadable – the links stay */ } }
	if (alternatives.length < 2 || navigator.webdriver || /bot|crawl|spider|slurp|facebookexternalhit|preview|lighthouse|headless/i.test(navigator.userAgent)) { return; }
	var save = function (language) { try { localStorage.setItem('ka-jazyk', language); } catch (e) { /* storage unavailable – nothing */ } };
	document.addEventListener('click', function (e) {
		var link = e.target.closest && e.target.closest('.ka-jazyky a[hreflang], .ka-jazyky-vyber a[hreflang]');
		if (link) { save(link.getAttribute('hreflang')); }
	});
	var storedItem = null;
	try { storedItem = localStorage.getItem('ka-jazyk'); } catch (e) { return; }
	if (storedItem) { return; }
	var version = {};
	alternatives.forEach(function (a) { version[a[0].toLowerCase().slice(0, 2)] = a[1]; });
	var current = (document.documentElement.lang || '').toLowerCase().slice(0, 2);
	var wanted = null;
	(navigator.languages && navigator.languages.length ? navigator.languages : [navigator.language || '']).some(function (j) {
		j = String(j).toLowerCase().slice(0, 2);
		if (version[j]) { wanted = j; return true; }
		return false;
	});
	save(wanted || current);
	var fromSite = document.referrer !== '' && document.referrer.indexOf(location.origin + '/') === 0;
	if (wanted && wanted !== current && !fromSite) { location.replace(version[wanted]); }
})();

/* ---------- online booking (3.0, Builder\Elements\Booking): the plain select of the next free times becomes a small month
 * calendar of days with free times (/_booking/days) and the times of the chosen day (/_booking/slots); the people are
 * filtered by the chosen service. Without the script the server-rendered select works on its own. ---------- */
(function () {
	var forms = document.querySelectorAll('form[data-rezervace]');
	if (!forms.length) { return; }
	var texts = {};
	try { var tag = document.querySelector('script[data-texty]'); texts = JSON.parse((tag && tag.getAttribute('data-texty')) || '{}') || {}; } catch (e) { texts = {}; }
	function T(text) { return typeof texts[text] === 'string' && texts[text] !== '' ? texts[text] : text; }
	var lang = document.documentElement.lang ? document.documentElement.lang + (document.documentElement.dir === 'rtl' ? '-u-nu-latn' : '') : undefined; // Western digits, as the server writes them
	function pad(n) { return (n < 10 ? '0' : '') + n; }
	function ymd(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
	function load(url, params, done) {
		var query = Object.keys(params).map(function (k) { return k + '=' + encodeURIComponent(params[k]); }).join('&');
		fetch(url + '?' + query, { credentials: 'same-origin' }).then(function (r) { return r.ok ? r.json() : null; }).then(done).catch(function () { done(null); });
	}
	forms.forEach(function (form) {
		var calendar = form.querySelector('[data-kalendar]'), times = form.querySelector('[data-casy]'), chosen = form.querySelector('[data-vybrano]'), plain = form.querySelector('[data-bez-skriptu]'), slot = form.querySelector('select[name="slot"]');
		if (!calendar || !times || !chosen || !slot) { return; }
		// 4.1.7: "Show free times" goes away: hidden, it stays the form's default button and Enter in a field sends the visitor's
		// details in the address instead of booking; disabled, it would stop Enter altogether
		if (plain) { plain.hidden = true; plain.querySelectorAll('button').forEach(function (b) { b.remove(); }); }
		var contact = form.querySelector('[data-krok="kontakt"]');
		if (contact) { contact.disabled = false; } // without the script it waits for the chosen service (Booking::render)
		calendar.hidden = false;
		slot.required = false; // the script fills it in; the server checks it anyway
		var today = new Date(); today.setHours(0, 0, 0, 0);
		var month = new Date(today.getFullYear(), today.getMonth(), 1), day = null, freeDays = [], monthRequest = 0, timesRequest = 0; // own counters: an answer for the times must not make the month's answer look stale (3.2.2)
		var mayJump = true, jumpTicket = 0, jumped = false; // 4.0.10: the first month drawn may move one month on when no day of the current month is free (a month's last afternoon); jumped = the script (not the visitor) moved it
		function service() { var el = form.querySelector('input[name="service"]:checked, input[name="sluzba"]:checked'); return el ? el.value : ''; }
		function staff() { var el = form.querySelector('input[name="staff"]:checked, input[name="osoba"]:checked') || form.querySelector('input[name="staff"][type="hidden"], input[name="osoba"][type="hidden"]'); return el ? el.value : '0'; }
		function filterStaff() {
			var s = service();
			form.querySelectorAll('label[data-sluzby]').forEach(function (label) {
				var fits = !s || label.getAttribute('data-sluzby').split(',').indexOf(s) !== -1, input = label.querySelector('input');
				label.hidden = !fits;
				if (!fits && input && input.checked) { var anyone = form.querySelector('input[name="staff"][value="0"], input[name="osoba"][value="0"]'); if (anyone) { anyone.checked = true; } }
			});
		}
		// 4.1.7: for a screen reader – one line that is always in the page, so a change of its text is announced
		var status = form.querySelector('[data-zprava]');
		function announce(text) { if (status) { status.textContent = text; } }
		var arrow = ''; // the month arrow just used: the calendar is drawn again without it, so the focus goes back to the new one
		function move(by) {
			arrow = by < 0 ? 'previous' : 'next';
			jumped = false; month = new Date(month.getFullYear(), month.getMonth() + by, 1); renderMonth();
		}
		function setSlot(value, label) {
			slot.innerHTML = '';
			if (value) { var option = document.createElement('option'); option.value = value; option.textContent = label; option.selected = true; slot.appendChild(option); }
			chosen.hidden = !value;
			chosen.textContent = value ? T('Chosen time: %s').replace('%s', label) : '';
			announce(chosen.textContent);
		}
		function button(text, onClick, attributes) {
			var b = document.createElement('button'); b.type = 'button'; b.textContent = text;
			Object.keys(attributes || {}).forEach(function (k) { b.setAttribute(k, attributes[k]); });
			b.addEventListener('click', onClick);
			return b;
		}
		function note(box, text) { // a message in an empty calendar or time list – as text (3.18.2)
			var p = document.createElement('p'); p.className = 'ka-rezervace-prazdne'; p.textContent = text;
			box.textContent = ''; box.appendChild(p);
		}
		function renderMonth() {
			var s = service();
			timesRequest++; // times still loading for the previous month or service are dropped
			times.hidden = true; times.innerHTML = '';
			if (!s) { note(calendar, T('Choose a service first.')); return; }
			var ticket = ++monthRequest, key = month.getFullYear() + '-' + pad(month.getMonth() + 1);
			note(calendar, T('Loading…'));
			load(form.getAttribute('data-dny'), { service: s, staff: staff(), month: key }, function (data) {
				if (ticket !== monthRequest) { return; }
				freeDays = data && data.days ? data.days : [];
				var current = new Date(today.getFullYear(), today.getMonth(), 1), empty = !!(data && Array.isArray(data.days) && !data.days.length); // a real answer with no day: a failed or refused request (429) is not "nothing free"
				if (mayJump && empty && month.getTime() === current.getTime()) { mayJump = false; jumped = true; month = new Date(month.getFullYear(), month.getMonth() + 1, 1); renderMonth(); jumpTicket = monthRequest; return; } // one step only
				if (ticket === jumpTicket && empty) { month = current; jumped = false; } // nothing free next month either (no staff, a short horizon): show this month again, its answer was empty too – no new request
				mayJump = false; jumpTicket = 0;
				calendar.innerHTML = '';
				var head = document.createElement('div'); head.className = 'ka-rezervace-mesic';
				var previous = button('‹', function () { move(-1); }, { 'aria-label': T('Previous month') });
				previous.disabled = month <= new Date(today.getFullYear(), today.getMonth(), 1);
				var next = button('›', function () { move(1); }, { 'aria-label': T('Next month') });
				next.disabled = month >= new Date(today.getFullYear(), today.getMonth() + 12, 1);
				var title = document.createElement('span'); title.textContent = new Intl.DateTimeFormat(lang, { month: 'long', year: 'numeric' }).format(month);
				head.appendChild(previous); head.appendChild(title); head.appendChild(next);
				calendar.appendChild(head);
				var grid = document.createElement('div'); grid.className = 'ka-rezervace-dny'; grid.setAttribute('role', 'group');
				for (var w = 0; w < 7; w++) { // Monday first
					var name = document.createElement('span'); name.textContent = new Intl.DateTimeFormat(lang, { weekday: 'short' }).format(new Date(2024, 0, 1 + w)); grid.appendChild(name);
				}
				var offset = (month.getDay() + 6) % 7;
				for (var i = 0; i < offset; i++) { grid.appendChild(document.createElement('span')); }
				var last = new Date(month.getFullYear(), month.getMonth() + 1, 0).getDate();
				for (var d = 1; d <= last; d++) {
					var date = new Date(month.getFullYear(), month.getMonth(), d), value = ymd(date);
					var cell = button(String(d), function (e) { pickDay(e.currentTarget); }, { 'data-den': value, 'aria-pressed': day === value ? 'true' : 'false', 'aria-label': new Intl.DateTimeFormat(lang, { dateStyle: 'full' }).format(date) });
					cell.disabled = freeDays.indexOf(value) === -1;
					grid.appendChild(cell);
				}
				calendar.appendChild(grid);
				if (arrow && (!document.activeElement || document.activeElement === document.body)) { // not from a visitor who went on meanwhile
					((arrow === 'next' ? next.disabled : !previous.disabled) ? previous : next).focus({ preventScroll: true });
				}
				arrow = '';
			});
		}
		/* picking a day marks it in the month already shown (no reload of the month) and loads its free times */
		function pickDay(cell) {
			day = cell.getAttribute('data-den');
			setSlot('', '');
			calendar.querySelectorAll('button[data-den]').forEach(function (b) { b.setAttribute('aria-pressed', b === cell ? 'true' : 'false'); });
			loadTimes();
		}
		function loadTimes() {
			if (!day) { return; }
			var ticket = ++timesRequest;
			times.hidden = false; note(times, T('Loading…'));
			load(form.getAttribute('data-sloty'), { service: service(), staff: staff(), day: day }, function (data) {
				if (ticket !== timesRequest) { return; } // another day was picked meanwhile
				times.innerHTML = '';
				var slots = data && data.slots ? data.slots : [];
				if (!slots.length) { note(times, T('No free times on this day.')); announce(T('No free times on this day.')); return; }
				announce(T('Free times: %s').replace('%s', slots.length));
				var label = new Intl.DateTimeFormat(lang, { dateStyle: 'medium' }).format(new Date(day + 'T12:00:00'));
				slots.forEach(function (time) {
					times.appendChild(button(time, function (e) {
						times.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-pressed', 'false'); });
						e.currentTarget.setAttribute('aria-pressed', 'true');
						setSlot(day + ' ' + time, label + ' ' + time);
					}, { 'aria-pressed': 'false' }));
				});
			});
		}
		var submit = form.querySelector('button[data-zadost]');
		function syncButton() { // a service that needs confirmation is requested, not booked
			var el = form.querySelector('input[name="service"]:checked, input[name="sluzba"]:checked');
			if (submit) { submit.textContent = el && el.hasAttribute('data-potvrzeni') ? submit.getAttribute('data-zadost') : submit.getAttribute('data-rezervovat'); }
		}
		form.querySelectorAll('input[name="service"], input[name="staff"], input[name="sluzba"], input[name="osoba"]').forEach(function (input) {
			input.addEventListener('change', function () {
				syncButton(); filterStaff(); day = null; setSlot('', '');
				var current = new Date(today.getFullYear(), today.getMonth(), 1);
				if (jumped || month.getTime() === current.getTime()) { jumped = false; mayJump = true; month = current; } // the month the script chose fits the old service or person only, and this month may be empty for the new one too: start from this month, one jump allowed – a month the visitor chose with the arrows stays
				renderMonth();
			});
		});
		form.addEventListener('submit', function (e) {
			if (!slot.value) { e.preventDefault(); calendar.scrollIntoView({ block: 'center' }); var first = times.querySelector('button') || calendar.querySelector('button:not(:disabled)'); if (first) { first.focus(); } }
		}, true); // before keepValues() above, which neither keeps nor delays a form that is not sent
		syncButton(); // a service kept from a refused booking may need a confirmation
		filterStaff();
		setSlot('', '');
		renderMonth();
	});
})();

// Pre-order (4.1.0, Builder\Elements\Preorder): the food adds up as the visitor types the portions; the form works without it
(function () {
	document.querySelectorAll('form[data-predobjednavka]').forEach(function (form) {
		var total = form.querySelector('[data-predobjednavka-souhrn] output');
		if (!total) {
			return;
		}
		var summary = form.querySelector('[data-predobjednavka-souhrn]');
		var currency = summary.getAttribute('data-mena') || '';
		// the same form as Core\Preorders::money() on the server: no decimals for a whole amount, else two; the separators
		// of format_count() for the language; a non-breaking space before the currency
		var language = (document.documentElement.lang || '').slice(0, 2).toLowerCase();
		var separators = /^(en|ar|he)$/.test(language) ? ['.', ','] : (language === 'de' ? [',', '.'] : [',', '\u00a0']);
		function money(amount) {
			var parts = amount.toFixed(Math.abs(amount - Math.round(amount)) < 0.005 ? 0 : 2).split('.');
			return parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, separators[1]) + (parts[1] ? separators[0] + parts[1] : '') + (currency ? '\u00a0' + currency : '');
		}
		function sum() {
			var food = 0;
			form.querySelectorAll('input[data-cena]').forEach(function (input) {
				var portions = parseInt(input.value, 10);
				if (portions > 0) {
					food += portions * parseFloat(input.getAttribute('data-cena'));
				}
			});
			total.textContent = money(Math.round(food * 100) / 100);
		}
		summary.querySelectorAll('[hidden]').forEach(function (el) { el.hidden = false; }); // without the script the total would stay at 0
		form.addEventListener('input', sum);
		sum();
	});
})();
