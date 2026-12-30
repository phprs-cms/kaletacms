/* Kaleta - admin odds and ends. No libraries, no build step. */

(function () {
	'use strict';

	// translation of admin script texts: the window.KALETA_PREKLAD dictionary comes from image/jazyky/admin-<code>.js (Czech too); English is the source and has none
	window.T = function (s) { return (window.KALETA_PREKLAD || {})[s] || s; };
	var T = window.T;

	// 3.53 (A5): is a query long enough to search – two characters (code points, not UTF-16 units), or one Chinese,
	// Japanese or Korean character; the server decides the same way (Core\Search::longEnough)
	var longEnough = function (q) {
		return Array.from(q).length >= 2 || /^[\p{Script=Han}\p{Script=Hangul}\p{Script=Hiragana}\p{Script=Katakana}]$/u.test(q);
	};

	// 4.1.7: an address from data (the quick search, the moved fields) as the script may go to it: only http(s) of this same
	// origin, and only its path, query and fragment – never javascript:, another site or a protocol-relative "//host"
	// (leading slashes are folded into one); '' for anything else
	var sameOriginUrl = function (address) {
		var url = null;
		if (typeof address !== 'string' || address === '') { return ''; }
		try { url = new URL(address, location.href); } catch (e) { return ''; }
		return url.origin === location.origin && (url.protocol === 'https:' || url.protocol === 'http:') ? url.pathname.replace(/^\/+/, '/') + url.search + url.hash : '';
	};

	// date and time like date() in PHP, in the site's time zone (<html data-pasmo>): Czech 25. 9. 2026 09:31, English 25 Sep 2026 09:31, Spanish 25/09/2026 09:31
	window.kaletaCas = function (time, timeOnly) {
		var c = {};
		var format = function (timeZone) {
			new Intl.DateTimeFormat('en-GB', { timeZone: timeZone, year: 'numeric', month: 'numeric', day: 'numeric', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })
				.formatToParts(new Date(time)).forEach(function (p) { c[p.type] = p.value; });
		};
		try { format(document.documentElement.getAttribute('data-pasmo') || undefined); } catch (e) { format(undefined); }
		var parseOpeningHours = c.hour + ':' + c.minute;
		if (timeOnly) { return parseOpeningHours; }
		var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
		var lang = document.documentElement.lang, pad = function (n) { return ('0' + n).slice(-2); };
		return (lang === 'en' ? c.day + ' ' + months[c.month - 1] + ' ' + c.year : lang === 'es' ? pad(c.day) + '/' + pad(c.month) + '/' + c.year : c.day + '. ' + c.month + '. ' + c.year) + ' ' + parseOpeningHours;
	};

	// Select all (2.14): a checkbox with data-vybrat-vse="<form id>" ticks every row checkbox that belongs to that form.
	document.addEventListener('change', function (e) {
		var all = e.target;
		if (!all.hasAttribute || !all.hasAttribute('data-vybrat-vse')) { return; }
		document.querySelectorAll('input[type="checkbox"][form="' + all.getAttribute('data-vybrat-vse') + '"]').forEach(function (box) { box.checked = all.checked; });
	});

	// Search over cards (3.3, Blueprints): input[data-filtr-karet="#container"] hides the [data-filtr-karta] whose text does not
	// contain every word typed, a [data-filtr-skupina] without a visible card, and shows [data-filtr-prazdne] when nothing is left.
	document.addEventListener('input', function (e) {
		var input = e.target;
		if (!input.hasAttribute || !input.hasAttribute('data-filtr-karet')) { return; }
		var box = document.querySelector(input.getAttribute('data-filtr-karet'));
		if (!box) { return; }
		var words = input.value.toLocaleLowerCase().split(/\s+/).filter(Boolean), any = false;
		box.querySelectorAll('[data-filtr-karta]').forEach(function (card) {
			var text = card.textContent.toLocaleLowerCase();
			card.hidden = !words.every(function (w) { return text.indexOf(w) !== -1; });
			any = any || !card.hidden;
		});
		box.querySelectorAll('[data-filtr-skupina]').forEach(function (group) { group.hidden = !group.querySelector('[data-filtr-karta]:not([hidden])'); });
		var empty = box.querySelector('[data-filtr-prazdne]');
		if (empty) { empty.hidden = any; }
	});

	// Confirmation of irreversible actions: data-potvrdit="text" on a form or a button.
	// 4.3.1: data-confirm-unsaved="text" on a button that reloads the page without saving the form – asks only when the form has unsaved changes.
	// A custom dialog instead of window.confirm(), which embedded browsers (e.g. in apps) silently suppress.
	var confirmDialog = null;
	document.addEventListener('submit', function (e) {
		var form = e.target, button = e.submitter;
		// 4.3.3: a bulk action may ask its own question – data-potvrdit on the chosen <option> of the select "provest"
		var choice = form.querySelector('select[name="provest"] option[data-potvrdit]:checked');
		var text = (button && button.getAttribute('data-potvrdit')) || (choice && choice.getAttribute('data-potvrdit')) || form.getAttribute('data-potvrdit')
			|| (button && form.kaletaChanged && button.getAttribute('data-confirm-unsaved'));
		if (!text || form.potvrzeno) { return; }
		// 4.1.7: an action on the selected rows with nothing ticked needs no confirmation – the server says that nothing is selected
		if (((button && button.hasAttribute('data-needs-selection')) || form.hasAttribute('data-needs-selection'))
			&& !Array.prototype.some.call(form.elements, function (p) { return p.type === 'checkbox' && p.checked && (p.name === 'oznacene[]' || p.name === 'smaz[]'); })) { return; }
		e.preventDefault();
		if (!confirmDialog) {
			confirmDialog = document.createElement('dialog');
			confirmDialog.className = 'potvrzeni';
			confirmDialog.innerHTML = '<p></p><div><button type="button" class="tl" data-ano>' + T('Yes, do it') + '</button> <button type="button" class="navigace" data-ne>' + T('Cancel') + '</button></div>';
			document.body.appendChild(confirmDialog);
			confirmDialog.querySelector('[data-ne]').addEventListener('click', function () { confirmDialog.close(); });
		}
		confirmDialog.querySelector('p').textContent = text;
		// the confirming button says what it does ("Delete", "Disconnect") and is red for a dangerous action (3.1.1)
		var yes = confirmDialog.querySelector('[data-ano]'), label = choice ? choice.textContent.trim() : button && button.tagName === 'BUTTON' ? button.textContent.trim() : '';
		yes.textContent = label !== '' && label.length <= 40 ? label : T('Yes, do it');
		yes.classList.toggle('tl-nebezpecne', !!(button && button.classList.contains('nebezpecne')));
		confirmDialog.querySelector('[data-ano]').onclick = function () {
			confirmDialog.close();
			form.potvrzeno = true;
			if (form.requestSubmit) { form.requestSubmit(button || undefined); } else { form.submit(); }
			form.potvrzeno = false;
		};
		// 4.2: an action from a row menu (⋯) – the dialog closes the menu, so Cancel gives the focus back to its ⋯ button
		var menu = button && button.closest('[popover][id]');
		confirmDialog.onclose = menu ? function () {
			var invoker = document.querySelector('[popovertarget="' + menu.id + '"]');
			if (invoker) { invoker.focus(); }
		} : null;
		confirmDialog.showModal();
		confirmDialog.querySelector('[data-ne]').focus();
	});

	// 4.1.7: the sign-in may have ended while a form was being filled in (a computer asleep over lunch, a sign-out in another
	// tab). After a while without a word from the server the page asks for the form token before it sends the form: signed in,
	// the form goes with the valid token; signed out, it stays as it is with what was typed, and the person signs in in a new tab.
	// Registered after the confirmation and before the unsaved-changes guard: a form that waits here keeps its changes marked.
	var tokenChecked = Date.now(), tokenTrusted = 15 * 60 * 1000, signedOutDialog = null;
	var refreshToken = function () { // → 'valid', 'signed-out', or 'unknown' (offline, a server error)
		return fetch('admin.php?action=token', { credentials: 'same-origin' }).then(function (r) {
			return r.text().then(function (body) {
				var j = null;
				try { j = JSON.parse(body); } catch (e) { /* the sign-in page */ }
				// 4.1.7 review: a page opened by another account (it signed out, somebody else signed in in this browser) never
				// takes the token of the account signed in now – what it would send would be saved under that person's name
				var pageUser = ((document.getElementById('paleta') || document.body).getAttribute('data-paleta-prihlaseni') || '').split(':')[0];
				if (j && typeof j.csrf === 'string' && pageUser !== '' && String(j.user) !== pageUser) { tokenChecked = 0; return 'signed-out'; }
				if (j && typeof j.csrf === 'string') {
					tokenChecked = Date.now();
					document.querySelectorAll('input[name="_csrf"]').forEach(function (field) { field.value = j.csrf; });
					document.querySelectorAll('[data-csrf]').forEach(function (el) { el.setAttribute('data-csrf', j.csrf); });
					return 'valid';
				}
				if (r.status < 500 && /<form/i.test(body)) { tokenChecked = 0; return 'signed-out'; }
				return 'unknown';
			});
		}).catch(function () { return 'unknown'; });
	};
	var showSignedOut = function () {
		if (!signedOutDialog) {
			signedOutDialog = document.createElement('dialog');
			signedOutDialog.className = 'potvrzeni';
			signedOutDialog.setAttribute('data-signed-out-dialog', '');
			signedOutDialog.innerHTML = '<p></p><div><a class="tl" href="admin.php" target="_blank" rel="noopener"></a> <button type="button" class="navigace"></button></div>';
			signedOutDialog.querySelector('p').textContent = T('You have been signed out. Sign in in a new tab, then come back here and save again – what you typed stays on this page.');
			signedOutDialog.querySelector('a').textContent = T('Sign in in a new tab');
			signedOutDialog.querySelector('button').textContent = T('Back to the form');
			signedOutDialog.querySelector('button').addEventListener('click', function () { signedOutDialog.close(); });
			document.body.appendChild(signedOutDialog);
		}
		signedOutDialog.showModal();
	};
	// 4.6.1: a form with something typed in it (kaletaChanged, the guarded forms below) and a request to Claude (data-check-sign-in)
	// ask every time – what was typed would be lost.
	document.addEventListener('submit', function (e) {
		var form = e.target, button = e.submitter;
		if (e.defaultPrevented || form.kaletaTokenValid || !form.requestSubmit || (form.getAttribute('method') || '').toLowerCase() !== 'post'
			|| !form.querySelector('input[name="_csrf"]') || (Date.now() - tokenChecked < tokenTrusted && !form.kaletaChanged && !form.hasAttribute('data-check-sign-in'))) { return; }
		e.preventDefault();
		if (form.kaletaTokenAsked) { return; } // a second press while the server is being asked
		form.kaletaTokenAsked = true;
		refreshToken().then(function (state) {
			form.kaletaTokenAsked = false;
			if (state === 'signed-out') { showSignedOut(); return; }
			// the form passes the listeners once more, its confirmation already given
			form.kaletaTokenValid = form.potvrzeno = true;
			form.requestSubmit(button && button.form === form ? button : undefined);
			form.kaletaTokenValid = form.potvrzeno = false;
		});
	});

	// Light / dark mode (the default follows the system, the choice is remembered in the browser; tema.js sets it before rendering)
	var schemeButton = document.querySelector('[data-tema-prepinac]');
	if (schemeButton) {
		schemeButton.addEventListener('click', function () {
			var root = document.documentElement;
			var dark = root.getAttribute('data-tema') ? root.getAttribute('data-tema') === 'tmavy' : window.matchMedia('(prefers-color-scheme: dark)').matches;
			root.setAttribute('data-tema', dark ? 'svetly' : 'tmavy');
			try { localStorage.setItem('kaleta-tema', dark ? 'svetly' : 'tmavy'); } catch (e) { /* nothing */ }
		});
	}

	// The bar has room for a line or two (4.5.0): a name of the screen it cuts stands whole at the top of the content. A reader
	// has it in the heading already.
	var heading = document.querySelector('.horni-lista h1'), content = document.getElementById('obsah');
	if (heading && content && !content.querySelector('[data-request-screen]')) { // 4.6.1: a request says its title in its details
		var whole = document.createElement('p');
		whole.className = 'nazev-cely'; whole.dir = 'auto'; whole.setAttribute('aria-hidden', 'true');
		whole.textContent = heading.textContent;
		var fitHeading = function () {
			var cut = heading.scrollHeight > heading.clientHeight + 1;
			if (cut !== whole.isConnected) { if (cut) { content.prepend(whole); } else { whole.remove(); } }
		};
		fitHeading();
		window.addEventListener('resize', fitHeading);
		document.fonts.ready.then(fitHeading);
	}

	// The menu on a phone (4.5.0: a sheet over the page): the focus goes in, the page behind cannot be reached; Esc, the close
	// button, a tap beside it, the search and a window made wider close it and give the focus back to the Menu button
	var toggle = document.querySelector('.menu-prepinac'), sidebar = document.querySelector('.menu-obal');
	if (toggle && sidebar) {
		var sheetClose = sidebar.querySelector('.menu-zavrit');
		var showMenu = function (open) {
			document.body.classList.toggle('menu-otevrene', open);
			toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
			document.querySelectorAll('.preskocit,.horni-lista,.obsah').forEach(function (el) { el.inert = open; });
			(open ? sheetClose : toggle).focus();
		};
		toggle.addEventListener('click', function () { showMenu(true); });
		document.addEventListener('click', function (e) {
			if (document.body.classList.contains('menu-otevrene') && !toggle.contains(e.target) && (!sidebar.contains(e.target) || e.target.closest('.menu-zavrit, [data-paleta]'))) { showMenu(false); }
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && document.body.classList.contains('menu-otevrene')) { showMenu(false); }
		});
		window.matchMedia('(min-width: 861px)').addEventListener('change', function () {
			if (document.body.classList.contains('menu-otevrene')) { showMenu(false); }
		});
	}

	// A tab bar that scrolls sideways on a phone (2.17, image/editor.css): the active tab is scrolled into view, and with
	// in-page tabs the newly chosen one follows
	function showActiveTab(bar) {
		var active = bar.querySelector('a.aktivni, [role="tab"][aria-selected="true"]');
		if (active && bar.scrollWidth > bar.clientWidth) {
			var a = active.getBoundingClientRect(), b = bar.getBoundingClientRect();
			bar.scrollLeft += (a.left - b.left) - (b.width - a.width) / 2;
		}
	}
	function markEdges(bar) {
		bar.classList.toggle('posunuto', bar.scrollLeft > 2);
		bar.classList.toggle('na-konci', bar.scrollLeft > 2 && bar.scrollLeft + bar.clientWidth >= bar.scrollWidth - 2);
	}
	document.querySelectorAll('.zalozky').forEach(function (bar) {
		showActiveTab(bar);
		markEdges(bar);
		bar.addEventListener('scroll', function () { markEdges(bar); }, { passive: true });
		bar.addEventListener('click', function () { setTimeout(function () { showActiveTab(bar); }, 0); });
	});

	// Tabs within one page ("Vzhled webu", Site appearance): arrows, Home and End; after saving the last tab comes back; a field that
	// fails the browser's validation shows its tab. Without the script all panels are visible one below another.
	document.querySelectorAll('[data-zalozky]').forEach(function (wrapper) {
		var buttons = Array.prototype.slice.call(wrapper.querySelectorAll('[role="tab"]'));
		var panels = buttons.map(function (t) { return document.getElementById(t.getAttribute('aria-controls')); });
		var shouldSave = wrapper.querySelector('.vzhled-ulozit');
		var key = 'ka-zalozka' + location.search;
		var show = function (i, focusTarget) {
			buttons.forEach(function (t, j) {
				t.setAttribute('aria-selected', i === j ? 'true' : 'false');
				t.tabIndex = i === j ? 0 : -1;
				if (panels[j]) { panels[j].hidden = i !== j; }
			});
			if (shouldSave) { shouldSave.hidden = !wrapper.querySelector('.vzhled-formular').contains(panels[i]); } // import and export have their own buttons
			if (focusTarget) { buttons[i].focus(); }
			try { sessionStorage.setItem(key, buttons[i].id); } catch (error) { /* private mode */ }
		};
		buttons.forEach(function (t, i) {
			t.addEventListener('click', function () { show(i, false); });
			t.addEventListener('keydown', function (e) {
				var target = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: buttons.length - 1 }[e.key];
				if (target === undefined) { return; }
				e.preventDefault();
				show((target + buttons.length) % buttons.length, true);
			});
		});
		wrapper.addEventListener('invalid', function (e) {
			var i = panels.indexOf(e.target.closest('[role="tabpanel"]'));
			if (i >= 0) { show(i, false); }
		}, true);
		var storedValue = null;
		try { storedValue = sessionStorage.getItem(key); } catch (error) { /* private mode */ }
		show(Math.max(0, buttons.findIndex(function (t) { return t.id === storedValue; })), false);
	});

	// "Vzhled webu" (Site appearance): presets and a live preview of the real home page. The token CSS is computed by the server (action nahled) – the single computation in PHP.
	var appearance = document.querySelector('[data-vzhled]');
	if (appearance) {
		var preview = document.querySelector('[data-nahled]'), frame2 = document.querySelector('[data-ramec]');
		var device = 'pocitac', timer = null, lastCss = '';
		var insertCss = function () {
			var doc = preview.contentDocument;
			if (!doc || !doc.head || lastCss === '') { return; }
			var style = doc.getElementById('ka-vzhled-nahled');
			if (!style) { style = doc.createElement('style'); style.id = 'ka-vzhled-nahled'; doc.head.appendChild(style); }
			style.textContent = lastCss;
		};
		var recalculate = function () {
			var data = new FormData(appearance);
			fetch(appearance.getAttribute('data-nahled-url'), { method: 'POST', body: data, credentials: 'same-origin' })
				.then(function (r) { return r.json(); })
				.then(function (j) {
					lastCss = j.css;
					insertCss();
					var list = function (items) {
						return items.map(function (k) {
							var li = document.createElement('li');
							li.className = k.ok ? 'ok' : 'spatne';
							li.innerHTML = '<span></span><strong></strong>';
							li.firstChild.textContent = k.popis;
							li.lastChild.textContent = T('%s:1').replace('%s', k.pomer.toLocaleString(document.documentElement.lang || 'cs', { minimumFractionDigits: 1, maximumFractionDigits: 1 }));
							return li.outerHTML;
						}).join('');
					};
					appearance.querySelector('[data-kontrasty]').innerHTML = list(j.kontrasty);
					appearance.querySelector('[data-kontrasty-tmave]').innerHTML = list(j.kontrasty_tmave);
					// dark primary and secondary left on "automatic" (3.6) show the colour the server derived
					appearance.querySelectorAll('[data-tmava-barva]').forEach(function (field) {
						var auto = appearance.querySelector('[name="ds[tmave_auto][]"][value="' + field.getAttribute('data-tmava-barva') + '"]');
						if (auto && auto.checked && j.tmave[field.getAttribute('data-tmava-barva')]) {
							field.value = j.tmave[field.getAttribute('data-tmava-barva')];
							field.parentNode.querySelector('[data-hex]').textContent = field.value;
						}
					});
				})
				.catch(function () {});
		};
		var change = function (e) {
			if (e && e.target && e.target.type === 'color') { e.target.parentNode.querySelector('[data-hex]').textContent = e.target.value; }
			// picking a dark primary or secondary colour by hand turns its "automatic" off
			if (e && e.target && e.target.hasAttribute('data-tmava-barva')) {
				var auto = appearance.querySelector('[name="ds[tmave_auto][]"][value="' + e.target.getAttribute('data-tmava-barva') + '"]');
				if (auto) { auto.checked = false; }
			}
			appearance.querySelector('[data-neulozeno]').hidden = false;
			clearTimeout(timer);
			timer = setTimeout(recalculate, 180);
		};
		appearance.addEventListener('input', change);
		appearance.addEventListener('change', change);
		preview.addEventListener('load', insertCss);
		// a preset fills in the form (sizes are in px in the form, in rem in the design system)
		appearance.querySelectorAll('[data-predvolba]').forEach(function (tl) {
			tl.addEventListener('click', function () {
				var ds = JSON.parse(tl.getAttribute('data-predvolba'));
				Object.keys(ds).forEach(function (key) {
					if (typeof ds[key] === 'object') {
						Object.keys(ds[key]).forEach(function (b) {
							var field = appearance.elements['ds[' + key + '][' + b + ']'];
							if (field) { field.value = ds[key][b]; field.parentNode.querySelector('[data-hex]').textContent = ds[key][b]; }
						});
						return;
					}
					var field = appearance.elements['ds[' + key + ']'];
					if (!field) { return; }
					var value = ['zaklad_min', 'zaklad_max', 'sirka', 'sirka_textu'].indexOf(key) !== -1 ? Math.round(ds[key] * 16) : ds[key];
					if (field instanceof RadioNodeList) { field.value = String(value); return; }
					if (field.tagName === 'SELECT') {
						Array.prototype.forEach.call(field.options, function (o) { if (Math.abs(parseFloat(o.value) - value) < 0.001 || o.value === String(value)) { field.value = o.value; } });
						return;
					}
					field.value = value;
				});
				// like a manual change: recomputes the preview and the form will guard against leaving without saving
				appearance.dispatchEvent(new Event('input', { bubbles: true }));
			});
		});
		// desktop renders at 1280 px wide and is scaled down into the frame, so the site's real breakpoints apply
		var dimension = function () {
			var width = device === 'mobil' ? 390 : 1280, available = frame2.clientWidth, scale = Math.min(1, available / width);
			preview.style.width = width + 'px';
			preview.style.height = (frame2.clientHeight / scale) + 'px';
			preview.style.transform = 'scale(' + scale + ')';
			preview.style.left = Math.max(0, (available - width * scale) / 2) + 'px';
		};
		document.querySelectorAll('[data-zarizeni]').forEach(function (tl) {
			tl.addEventListener('click', function () {
				device = tl.getAttribute('data-zarizeni');
				document.querySelectorAll('[data-zarizeni]').forEach(function (b) { b.setAttribute('aria-pressed', b === tl ? 'true' : 'false'); });
				dimension();
			});
		});
		if (window.ResizeObserver) { new ResizeObserver(dimension).observe(frame2); }
		dimension();
	}

	// General: an option with data-prepni="sekce:1" shows (or :0 hides) the form part marked data-sekce="sekce"
	document.querySelectorAll('[data-prepni]').forEach(function (choice) {
		choice.addEventListener('change', function () {
			var p = choice.getAttribute('data-prepni').split(':');
			document.querySelectorAll('[data-sekce="' + p[0] + '"]').forEach(function (s) { s.hidden = p[1] !== '1'; });
		});
	});

	// Settings → Mail (3.9): choosing a mail service fills the SMTP server, port and encryption from its option and shows
	// its hint (what the user name and the password are); the user name and the password fields are never touched
	document.querySelectorAll('select[data-smtp-sluzba]').forEach(function (service) {
		var form = service.form, region = form.querySelector('select[data-smtp-region]');
		var fill = function () {
			var option = service.options[service.selectedIndex];
			if (!option || !option.hasAttribute('data-host')) { return; }
			var host = option.getAttribute('data-host');
			if (service.value === 'ses' && region) { host = host.replace(/^email-smtp\.[^.]+\./, 'email-smtp.' + region.value + '.'); }
			form.querySelector('#smtp_host').value = host;
			form.querySelector('#smtp_port').value = option.getAttribute('data-port');
			form.querySelector('#smtp_encryption').value = option.getAttribute('data-sifrovani');
		};
		service.addEventListener('change', function () {
			form.querySelectorAll('[data-smtp-tip]').forEach(function (tip) { tip.hidden = tip.getAttribute('data-smtp-tip') !== service.value; });
			fill();
		});
		if (region) { region.addEventListener('change', fill); }
	});

	// General: a form with data-prepinac="pole" shows only rows whose data-pro contains the selected value of the field
	document.querySelectorAll('form[data-prepinac]').forEach(function (form) {
		var displayName = form.getAttribute('data-prepinac');
		var switchTo = function () {
			var chosen = form.querySelector('[name="' + displayName + '"]:checked') || form.querySelector('select[name="' + displayName + '"]');
			form.querySelectorAll('[data-pro]').forEach(function (row) { row.hidden = !chosen || row.getAttribute('data-pro').split(' ').indexOf(chosen.value) === -1; });
		};
		form.addEventListener('change', function (e) { if (e.target.name === displayName) { switchTo(); } });
		switchTo();
	});

	// A listing as cards on a phone: a cell gets the column label from the header (CSS shows it only in a narrow window). The table
	// roles are added explicitly – otherwise browsers drop them with display: block and a screen reader would lose the columns.
	document.querySelectorAll('table.vypis').forEach(function (tab) {
		if (!tab.tHead || !tab.tHead.rows.length) { return; }
		var headers = Array.prototype.map.call(tab.tHead.rows[0].cells, function (th) { th.setAttribute('role', 'columnheader'); return th.textContent.trim(); });
		tab.classList.add('vypis-karty');
		tab.setAttribute('role', 'table');
		Array.prototype.forEach.call(tab.querySelectorAll('thead, tbody'), function (group) { group.setAttribute('role', 'rowgroup'); });
		Array.prototype.forEach.call(tab.rows, function (tr) { tr.setAttribute('role', 'row'); });
		Array.prototype.forEach.call(tab.tBodies, function (body) {
			Array.prototype.forEach.call(body.rows, function (tr) {
				Array.prototype.forEach.call(tr.cells, function (td, i) {
					td.setAttribute('role', td.tagName === 'TH' ? 'rowheader' : 'cell');
					if (headers[i]) { td.setAttribute('data-popisek', headers[i]); }
				});
			});
		});
	});

	// 3.32 (U46): a table wrapper that scrolls sideways (a wide table at 1024 px) can be reached and scrolled with the keyboard –
	// it becomes a focusable region named after its heading; one that fits is left alone (no extra stop for the Tab key)
	var scrollers = document.querySelectorAll('.tab-obal');
	var markScrollers = function () {
		Array.prototype.forEach.call(scrollers, function (box) {
			if (box.scrollWidth > box.clientWidth + 1) {
				if (!box.hasAttribute('tabindex')) { // a wrapper with its own tabindex keeps it
					var heading = null, el = box;
					while (el && !heading) {
						var prev = el.previousElementSibling;
						while (prev && !/^H[2-4]$/.test(prev.tagName)) { prev = prev.previousElementSibling; }
						heading = prev;
						el = el.parentElement;
						if (el && el.tagName === 'MAIN') { break; }
					}
					box.setAttribute('tabindex', '0');
					box.setAttribute('role', 'region');
					box.setAttribute('aria-label', heading ? heading.textContent.trim() : T('Table'));
				}
			} else if (box.getAttribute('tabindex') === '0' && box.getAttribute('role') === 'region') {
				box.removeAttribute('tabindex'); box.removeAttribute('role'); box.removeAttribute('aria-label');
			}
		});
	};
	if (scrollers.length) {
		markScrollers();
		window.addEventListener('resize', function () { clearTimeout(markScrollers.t); markScrollers.t = setTimeout(markScrollers, 150); });
	}

	// Warning before leaving a form with unsaved changes: form.formular gets the browser's own question when the page is left;
	// 3.44 (U63) form[data-unsaved] (the quote editor, the price grid, the pipeline stages) also asks in the admin's dialog when a
	// link on the page is followed – Stay, Leave without saving, and Save and go on where the link says how (data-unsaved-page
	// in the price grid: saves and opens that page). A submit that goes through (not stopped by a confirmation or a check) ends it.
	// 4.1.7: data-unsaved="name name" guards only the fields named (a reply, not what happens after it); data-keep-text="<record>"
	// also keeps their text in this tab (sessionStorage, of this account and sign-in) – another form of the page reloads it (the
	// owner, a reminder) and the text comes back. iOS never asks before leaving, so there it is the only protection. The text goes
	// when its form is sent, when the person leaves without saving, and with the sign-out (image/tema.js).
	var typedKey = 'kaleta-rozepsane';
	var typedWho = (document.getElementById('paleta') || document.body).getAttribute('data-paleta-prihlaseni') || '';
	var typedTexts = function () {
		try {
			var stored = JSON.parse(sessionStorage.getItem(typedKey) || '{}') || {};
			return typedWho !== '' && stored.who === typedWho && stored.texts ? stored.texts : {};
		} catch (e) { return {}; }
	};
	var keepTyped = function (form, texts) { // null = forget; form.kaletaKept: the text is safe, another form may reload the page
		var all = typedTexts();
		form.kaletaKept = false;
		if (typedWho === '') { return; }
		if (texts) { all[form.getAttribute('data-keep-text')] = texts; } else { delete all[form.getAttribute('data-keep-text')]; }
		try { sessionStorage.setItem(typedKey, JSON.stringify({ who: typedWho, texts: all })); form.kaletaKept = !!texts; } catch (e) { /* private mode, full */ }
	};
	window.addEventListener('storage', function (e) {
		if (e.key === typedKey && e.newValue !== null) { try { sessionStorage.removeItem(typedKey); } catch (error) { /* private mode */ } }
	});
	// 4.1.7 review: the text counts as kept only while this tab really holds it – the sign-in page of another tab wipes it, and a
	// new sign-in reads it as another person's; then the page asks before it reloads, as without the keeping
	var stillKept = function (form) {
		if (!form.kaletaKept) { return false; }
		var stored = typedTexts()[form.getAttribute('data-keep-text')] || {};
		return (form.getAttribute('data-unsaved') || '').split(' ').filter(Boolean).every(function (name) {
			var field = form.elements[name];
			return !field || field.value === '' || stored[name] === field.value;
		});
	};
	// 4.2.0: a field the person has to see opens the closed <details> around it – also a field the browser refuses on submit,
	// which it could not focus there (the subject of a reply among its folded options)
	var unfold = function (el) { for (var box = el.closest('details'); box; box = box.parentElement.closest('details')) { box.open = true; } };
	document.addEventListener('invalid', function (e) { unfold(e.target); }, true);
	var guardedForms = Array.prototype.slice.call(document.querySelectorAll('form.formular, form[data-unsaved]'));
	var unsavedDialog = null;
	guardedForms.forEach(function (form) {
		var guarded = (form.getAttribute('data-unsaved') || '').split(' ').filter(Boolean);
		var mark = function (e) {
			if (e && guarded.length && guarded.indexOf(e.target.name) === -1) { return; }
			form.kaletaChanged = true;
			if (form.hasAttribute('data-unsaved')) { form.setAttribute('data-unsaved-changed', ''); }
		};
		form.addEventListener('input', mark);
		form.addEventListener('change', mark);
		if (form.hasAttribute('data-keep-text')) {
			var kept = form.hasAttribute('data-keep-chosen') ? {} : typedTexts()[form.getAttribute('data-keep-text')] || {}; // chosen: the server filled in what the person just picked
			guarded.forEach(function (name) {
				var field = form.elements[name];
				if (field && typeof kept[name] === 'string' && kept[name] !== '' && kept[name] !== field.value) {
					field.value = kept[name]; form.kaletaKept = true; mark();
					unfold(field); // 4.2.0: a half-written note is seen, not hidden in its closed block
				}
			});
			form.addEventListener('input', function (e) {
				if (guarded.indexOf(e.target.name) === -1) { return; }
				var texts = {}, typed = false;
				guarded.forEach(function (name) {
					texts[name] = form.elements[name].value;
					typed = typed || texts[name] !== form.elements[name].defaultValue;
				});
				keepTyped(form, typed ? texts : null);
			});
		}
		if (form.hasAttribute('data-unsaved-changed')) { mark(); } // the server sent the form back with what was typed (4.0.7, the texts of a page)
		// 4.0.1: fields that belong to the form by form="…" from outside it (the Order column of collection items)
		Array.prototype.forEach.call(form.elements, function (field) {
			if (!form.contains(field)) { field.addEventListener('input', mark); field.addEventListener('change', mark); }
		});
	});
	// 4.7.0: a new page on a narrow screen, where the builder has no room (the width of .jen-telefon): a text page is
	// preselected and a ready-made layout goes on to "Texts of this page"
	var newPage = document.querySelector('[data-nova-stranka]');
	if (newPage) {
		var narrow = window.matchMedia('(max-width: 719.98px)');
		var narrowField = document.createElement('input');
		narrowField.type = 'hidden';
		narrowField.name = 'uzka_obrazovka';
		newPage.append(narrowField);
		var layout = document.getElementById('start-layout');
		var words = Array.prototype.map.call(newPage.form.querySelectorAll('[data-na-telefonu]'), function (el) { return [el, el.textContent, el.getAttribute('data-na-telefonu')]; });
		var fitScreen = function () {
			narrowField.value = narrow.matches ? '1' : '';
			words.forEach(function (w) { w[0].textContent = narrow.matches && (w[0].localName !== 'button' || layout.checked) ? w[2] : w[1]; });
		};
		if (narrow.matches && newPage.getAttribute('data-nova-stranka') === 'nova') { document.getElementById('start-text').checked = true; }
		newPage.form.addEventListener('change', fitScreen);
		newPage.form.addEventListener('submit', fitScreen); // a restored draft may hold the value of another device
		narrow.addEventListener('change', fitScreen);
		fitScreen();
	}
	if (guardedForms.length) {
		// registered after the confirmation dialog's listener: a submit it (or another check) stopped keeps the changes marked
		document.addEventListener('submit', function (e) {
			if (e.defaultPrevented) { return; }
			if (e.target.kaletaChanged) { e.target.kaletaChanged = false; e.target.removeAttribute('data-unsaved-changed'); }
			if (e.target.hasAttribute('data-keep-text')) { keepTyped(e.target, null); }
			guardedForms.forEach(function (f) { if (stillKept(f)) { f.kaletaChanged = false; } }); // it comes back with the page
		});
		window.addEventListener('beforeunload', function (e) {
			if (guardedForms.some(function (f) { return f.kaletaChanged; })) { e.preventDefault(); e.returnValue = ''; }
		});
		document.addEventListener('click', function (e) {
			var link = e.target.closest && e.target.closest('a[href]');
			if (!link || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || link.target === '_blank' || link.hasAttribute('download')) { return; }
			var href = link.getAttribute('href');
			if (href.charAt(0) === '#' || /^(mailto|tel|javascript):/i.test(href)) { return; }
			var form = guardedForms.filter(function (f) { return f.kaletaChanged && f.hasAttribute('data-unsaved'); })[0];
			if (!form) { return; }
			e.preventDefault();
			if (!unsavedDialog) {
				unsavedDialog = document.createElement('dialog');
				unsavedDialog.className = 'potvrzeni';
				unsavedDialog.setAttribute('data-unsaved-dialog', '');
				unsavedDialog.innerHTML = '<p></p><div><button type="button" class="tl" data-unsaved-save></button> <button type="button" class="navigace nebezpecne" data-unsaved-leave></button> <button type="button" class="navigace" data-unsaved-stay></button></div>';
				unsavedDialog.querySelector('p').textContent = T('You have changes that are not saved yet.');
				unsavedDialog.querySelector('[data-unsaved-leave]').textContent = T('Leave without saving');
				unsavedDialog.querySelector('[data-unsaved-stay]').textContent = T('Stay on the page');
				unsavedDialog.querySelector('[data-unsaved-stay]').addEventListener('click', function () { unsavedDialog.close(); });
				document.body.appendChild(unsavedDialog);
			}
			var save = unsavedDialog.querySelector('[data-unsaved-save]'), page = link.getAttribute('data-unsaved-page');
			save.hidden = !page;
			save.textContent = T('Save and open page %s').replace('%s', page || '');
			save.onclick = function () {
				unsavedDialog.close();
				var field = form.querySelector('input[name="page"]');
				if (!field) { field = document.createElement('input'); field.type = 'hidden'; field.name = 'page'; form.appendChild(field); }
				field.value = page;
				if (form.requestSubmit) { form.requestSubmit(); } else { form.submit(); }
			};
			unsavedDialog.querySelector('[data-unsaved-leave]').onclick = function () {
				unsavedDialog.close();
				guardedForms.forEach(function (f) { f.kaletaChanged = false; if (f.kaletaKept) { keepTyped(f, null); } });
				window.location.href = link.href;
			};
			unsavedDialog.showModal();
			(page ? save : unsavedDialog.querySelector('[data-unsaved-stay]')).focus();
		});
	}
	/* ---------- small handlers instead of inline scripts (the admin has a Content-Security-Policy without 'unsafe-inline') ---------- */

	// data-aktivni-kdyz="pole=hodnota": fields inside the block are enabled only when the form field has the given value
	// (the number of days only for the frequency „jednou za N dní“ (once every N days), the page selection only for
	// „jen na vybraných místech“ (only in selected places))
	var dependent = document.querySelectorAll('[data-aktivni-kdyz]');
	var refreshDependent = function () {
		dependent.forEach(function (block) {
			var condition = block.getAttribute('data-aktivni-kdyz').split('=');
			var field = block.closest('form') && block.closest('form').elements[condition[0]];
			// checkbox: a value only when it is checked („zobrazit=“ = unchecked)
			var value = field && field.type === 'checkbox' ? (field.checked ? field.value : '') : (field ? field.value : '');
			var isEnabled = !field || value === condition[1];
			block.querySelectorAll('input, select, textarea').forEach(function (i) { i.disabled = !isEnabled; });
			block.classList.toggle('neaktivni', !isEnabled);
		});
	};
	if (dependent.length) { document.addEventListener('change', refreshDependent); refreshDependent(); }

	// the header of a numeric column is aligned like the numbers below it (td.cislo cells in the first row)
	document.querySelectorAll('table.vypis').forEach(function (table) {
		var row = table.tBodies[0] && table.tBodies[0].rows[0];
		var header = table.tHead && table.tHead.rows[0];
		if (!row || !header || row.cells.length !== header.cells.length) { return; }
		Array.prototype.forEach.call(row.cells, function (cell, i) { if (cell.classList.contains('cislo')) { header.cells[i].classList.add('cislo'); } });
	});

	document.addEventListener('change', function (e) {
		var element = e.target;
		if (element.hasAttribute && element.hasAttribute('data-odeslat-pri-zmene') && element.form) { element.form.submit(); }
		if (element.hasAttribute && element.hasAttribute('data-ukaz-heslo')) {
			var password = document.getElementById(element.getAttribute('data-ukaz-heslo'));
			if (password) { password.type = element.checked ? 'text' : 'password'; }
		}
	});
	document.addEventListener('click', function (e) {
		if (e.target.closest && e.target.closest('[data-neklikat]')) { e.preventDefault(); }
	});
	// E-mail signature of a person (Collections, 2.10): the button copies the formatted signature and its plain text together,
	// so the mail client pastes the rich one; without the Clipboard API the preview is selected and copied the old way
	var signatureButton = document.querySelector('[data-kopirovat-podpis]');
	if (signatureButton) {
		signatureButton.addEventListener('click', function () {
			var preview = document.querySelector('[data-podpis-nahled]');
			var plain = document.querySelector('[data-podpis-text]');
			var html = preview.innerHTML, text = plain ? plain.value : preview.innerText;
			var done = function () { signatureButton.textContent = T('Copied'); };
			var select = function () {
				var range = document.createRange(); range.selectNodeContents(preview);
				var selection = window.getSelection(); selection.removeAllRanges(); selection.addRange(range);
				var copied = false;
				try { copied = document.execCommand('copy'); } catch (e) { /* nothing */ }
				if (copied) { selection.removeAllRanges(); done(); } else { signatureButton.textContent = T('Selected – press Ctrl+C (⌘C) to copy'); }
			};
			if (navigator.clipboard && window.ClipboardItem) {
				navigator.clipboard.write([new ClipboardItem({ 'text/html': new Blob([html], { type: 'text/html' }), 'text/plain': new Blob([text], { type: 'text/plain' }) })]).then(done, select);
			} else { select(); }
		});
	}
	// an address to hand over (the screen mode address, 2.11): a button with data-kopirovat="#id" copies the text of that element;
	// for a text field (a social post draft, 2.13) its current value, edits included
	document.querySelectorAll('[data-kopirovat]').forEach(function (button) {
		button.addEventListener('click', function () {
			var source = document.querySelector(button.getAttribute('data-kopirovat'));
			if (!source) { return; }
			var text = (/^(TEXTAREA|INPUT)$/.test(source.tagName) ? source.value : source.textContent).trim();
			var done = function () { button.textContent = T('Copied'); };
			var select = function () { // without the Clipboard API the address is selected for Ctrl+C
				var range = document.createRange(); range.selectNodeContents(source);
				var selection = window.getSelection(); selection.removeAllRanges(); selection.addRange(range);
				button.textContent = T('Selected – press Ctrl+C (⌘C) to copy');
			};
			if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(text).then(done, select); } else { select(); }
		});
	});
	// a schedule shows only the day field of its cadence (3.1.1): the weekday for weekly, the day of the month for monthly
	var cadence = document.getElementById('cadence');
	if (cadence) {
		var showDays = function () { document.querySelectorAll('[data-kadence]').forEach(function (row) { row.hidden = row.getAttribute('data-kadence') !== cadence.value; }); };
		cadence.addEventListener('change', showDays); showDays();
	}
	// the sidebar keeps the current section in view (3.1.1): on a short screen the lower groups are below the fold
	var menuList = document.getElementById('menu'), activeItem = document.querySelector('#menu li.aktivni');
	if (menuList && activeItem && menuList.scrollHeight > menuList.clientHeight) {
		var below = activeItem.getBoundingClientRect().bottom - menuList.getBoundingClientRect().bottom;
		if (below > 0) { menuList.scrollTop += below + 48; }
	}
	// "Ask Claude" on the dashboard (3.1): an example request fills the box (to be changed before sending); the link
	// beside the button copies the text with the site's address without saving it and opens Claude in a new tab
	var askText = document.getElementById('ask-claude-text');
	if (askText) {
		document.querySelectorAll('[data-ask-claude-example]').forEach(function (example) {
			example.addEventListener('click', function () {
				askText.value = example.textContent.trim();
				askText.focus();
				askText.setSelectionRange(askText.value.length, askText.value.length);
			});
		});
		var askFiles = askText.form.querySelector('input[type="file"]'), askChosen = askText.form.querySelector('.ask-claude-vybrane');
		var showFiles = function () { askChosen.textContent = Array.prototype.map.call(askFiles.files, function (file) { return file.name; }).join(', '); };
		askFiles.addEventListener('change', showFiles); showFiles(); // the browser may keep the choice after Back
		var askCopy = document.querySelector('[data-ask-claude-copy]');
		if (askCopy && navigator.clipboard && navigator.clipboard.writeText) {
			askCopy.addEventListener('click', function () {
				if (askText.value.trim() === '') { return; }
				navigator.clipboard.writeText(askCopy.getAttribute('data-prompt').replace('{text}', askText.value.trim())).then(function () {
					askCopy.textContent = askCopy.getAttribute('data-copied');
				}, function () { /* the link still opens Claude */ });
			});
		}
	}
	// 4.6.0: the form of a new request says above the text what it is about – as chosen or pasted below it
	var reqAbout = document.getElementById('req-about');
	if (reqAbout) {
		var reqName = document.getElementById('req-about-name'), reqUrl = reqAbout.form.elements.about_url, reqText = reqAbout.form.elements.text;
		var showAbout = function () {
			var name = reqUrl.value.trim() || (reqAbout.value === '' ? '' : reqAbout.selectedOptions[0].textContent);
			reqName.hidden = name === '';
			reqName.querySelector('strong').textContent = name;
		};
		reqAbout.addEventListener('change', showAbout);
		reqUrl.addEventListener('input', showAbout);
		showAbout(); // the browser may keep the choice after Back
		if (reqText.autofocus) { reqText.setSelectionRange(reqText.value.length, reqText.value.length); }
	}
	// 4.3.3: "Open Claude with request #1" copies the sentence shown under it; when the clipboard is refused, the sentence is selected
	document.querySelectorAll('[data-open-claude]').forEach(function (link) {
		link.addEventListener('click', function () {
			var sentence = document.querySelector(link.getAttribute('data-open-claude'));
			if (!sentence) { return; }
			var select = function () {
				var range = document.createRange(); range.selectNodeContents(sentence);
				var selection = window.getSelection(); selection.removeAllRanges(); selection.addRange(range);
			};
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(sentence.textContent.trim()).then(function () { link.textContent = link.getAttribute('data-copied'); }, select);
			} else { select(); }
		});
	});
	// imports in batches: the progress form submits itself (each submission is one batch) until the work is done
	// 3.44 (U71): My work → Summary shows the chosen period at once (the Show button stays for use without JavaScript)
	var summaryPeriod = document.querySelector('form[data-team-summary-period] select[name="period"]');
	if (summaryPeriod) { summaryPeriod.addEventListener('change', function () { if (summaryPeriod.form.requestSubmit) { summaryPeriod.form.requestSubmit(); } else { summaryPeriod.form.submit(); } }); }
	var autoSubmit = document.querySelector('form[data-auto-odeslat]');
	if (autoSubmit) { setTimeout(function () { autoSubmit.requestSubmit ? autoSubmit.requestSubmit() : autoSubmit.submit(); }, parseInt(autoSubmit.getAttribute('data-auto-odeslat'), 10) || 1200); }
	/* ---------- command palette: Ctrl/⌘+K – sections, quick actions and (3.52, A4) every kind of record, searched on the server ---------- */

	// 4.1.2 (N177): someone signed out in another tab (image/tema.js on the sign-in page) – this tab forgets "Recently opened" too
	var popupRecentKey = 'kaleta-paleta-posledni';
	window.addEventListener('storage', function (e) {
		if (e.key === popupRecentKey && e.newValue !== null) { try { sessionStorage.removeItem(popupRecentKey); } catch (error) { /* private mode */ } }
	});
	var palette = document.getElementById('paleta');
	if (palette && typeof palette.showModal === 'function') {
		var popupFields = palette.querySelector('.paleta-pole');
		var popupList = palette.querySelector('.paleta-seznam');
		// the combobox roles only with the script that makes them true (without it the field is a plain text field)
		popupFields.setAttribute('role', 'combobox');
		popupFields.setAttribute('aria-expanded', 'true');
		popupFields.setAttribute('aria-autocomplete', 'list');
		var popupCommands = [];
		try { popupCommands = JSON.parse(document.getElementById('paleta-data').textContent) || []; } catch (e) {}
		var popupSearchUrl = palette.getAttribute('data-paleta-hledat') || ''; // admin.php?action=palette_search (Admin\Palette::search)
		var popupGroups = []; // the groups of the server's answer to popupAnswered
		var popupAnswered = '';
		var popupState = ''; // '' | 'searching' | 'error'
		var popupShown = []; // the rows as listed, in order (the selectable ones)
		var popupSelected = 0;
		var popupAskUrl = palette.getAttribute('data-paleta-ask') || ''; // 4.6.0: the form of a new request; '' = this person has no requests
		var popupSelectedUrl = ''; // 3.52 (A5): the selection stays on its row when the answer comes, Enter never opens another one
		var popupMoved = false; // the person moved the selection (arrows, mouse) since the last letter
		var popupTimer = null;
		var popupAbort = null;
		// 4.3: in the builder a page opens in its builder (b; Shift+Enter: its settings) and image/stavitel.js saves the draft before
		// the page is left; the value is the page open in the builder ({n, u, b}, {} = a site part, a component…)
		var popupBuilder = null;
		try { popupBuilder = JSON.parse(palette.getAttribute('data-paleta-builder') || 'null'); } catch (e) {}
		var popupAddress = function (p, settings) { return sameOriginUrl(popupBuilder && p.b && !settings ? p.b : p.u); };
		var popupGo = function (go) {
			if (popupBuilder) {
				palette.close();
				if (!document.dispatchEvent(new CustomEvent('kaleta:leave', { cancelable: true, detail: go }))) { return; } // the builder goes when the draft is saved
			}
			go();
		};
		var popupSignIn = palette.getAttribute('data-paleta-prihlaseni') || ''; // "<user id>:<start of the sign-in>" (Core\Auth's login_at)
		var removeDiacritics = function (t) { return String(t).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };

		// how well a name fits the search – the same as Admin\Palette::rank(): 0 the same, 1 the start, 2 the start of a word, 3 anywhere
		var popupRank = function (name, q) {
			var n = removeDiacritics(name).replace(/[^a-z0-9]+/g, ' ').trim();
			var w = removeDiacritics(q).replace(/[^a-z0-9]+/g, ' ').trim();
			if (w === '' || n === '') { return 3; }
			return n === w ? 0 : (n.indexOf(w) === 0 ? 1 : ((' ' + n).indexOf(' ' + w) !== -1 ? 2 : 3));
		};
		// 3.52 (A5): the last records and screens opened from the palette – in this browser only, never on the server; 4.1.2 (N177): in
		// this tab only (sessionStorage) and gone with the sign-out (image/tema.js): the names and e-mails must not outlive the session;
		// 3.52 review: only of this account and sign-in ({who, list}) – another person or a new sign-in never sees them
		var popupRecent = function () {
			try {
				var stored = JSON.parse(sessionStorage.getItem(popupRecentKey) || '{}') || {};
				if (popupSignIn === '' || stored.who !== popupSignIn) {
					if (popupSignIn !== '' && sessionStorage.getItem(popupRecentKey) !== null) { sessionStorage.removeItem(popupRecentKey); } // of someone else: forgotten
					return [];
				}
				var list = stored.list;
				return Array.isArray(list) ? list.filter(function (p) { return p && typeof p.n === 'string' && typeof p.u === 'string' && p.u.charAt(0) === '/' && sameOriginUrl(p.u) !== ''; }).slice(0, 8) : [];
			} catch (e) { return []; }
		};
		var popupRemember = function (p) {
			if (p.p || p.more) { return; } // a command that creates something, "+ N more"
			try {
				var list = popupRecent().filter(function (r) { return r.u !== p.u; });
				list.unshift({ n: p.n, u: p.u, s: p.s || '', b: p.b || '' });
				if (popupSignIn !== '') { sessionStorage.setItem(popupRecentKey, JSON.stringify({ who: popupSignIn, list: list.slice(0, 8) })); }
			} catch (e) {}
		};

		// the sections of the list: the commands that match (sections, actions, settings – with their keywords), then the groups of the server
		var popupSections = function () {
			var q = popupFields.value.trim();
			var words = removeDiacritics(q).split(/\s+/).filter(Boolean);
			if (q === '') {
				var recent = popupRecent();
				if (popupBuilder) { // 4.3: the pages first – the one before this is one Enter away
					var parts = popupCommands.filter(function (p) { return p.c; });
					return [{ heading: T('Recent pages'), items: recent.filter(function (r) { return r.b && r.u !== popupBuilder.u; }) }, { heading: parts.length ? parts[0].s : '', items: parts },
						{ heading: T('Sections'), items: popupCommands.filter(function (p) { return !p.c; }).slice(0, 9) }];
				}
				return (recent.length ? [{ heading: T('Recently opened'), items: recent }] : []).concat([{ heading: '', items: popupCommands.slice(0, 9) }]);
			}
			var commands = popupCommands.filter(function (p) {
				var whereParts = removeDiacritics(p.n + ' ' + p.s + ' ' + (p.k || ''));
				return words.every(function (s) { return whereParts.indexOf(s) !== -1; });
			}).map(function (p, i) { return { p: p, r: popupRank(p.n, q), i: i }; }).sort(function (a, b) { return a.r - b.r || a.i - b.i; });
			var sections = [{ heading: '', items: commands.slice(0, 7).map(function (c) { return c.p; }), best: commands.length ? commands[0].r : 3 }];
			if (popupAnswered === q) {
				popupGroups.forEach(function (g) {
					var items = (g.items || []).map(function (r) { return { n: r.title, u: r.url, s: r.note || '', b: r.builder || '' }; });
					if (g.more && g.total > items.length) { items.push({ n: T('+ %s more').replace('%s', g.total - items.length), u: g.more, s: g.label, more: true }); }
					sections.push({ heading: g.label, items: items, best: items.length ? popupRank(items[0].n, q) : 3 });
				});
			}
			// 3.52 (A5): the exact name and the start of a name first – the server sends its groups in that order already
			return sections.map(function (s, i) { s.i = i; return s; }).sort(function (a, b) { return a.best - b.best || a.i - b.i; });
		};
		var popupSelect = function (i, scroll) {
			popupSelected = Math.min(i, popupShown.length - 1); // -1 = none
			Array.prototype.forEach.call(popupList.querySelectorAll('[role="option"]'), function (option, j) { option.setAttribute('aria-selected', j === popupSelected ? 'true' : 'false'); });
			var item = popupShown[popupSelected];
			popupSelectedUrl = item ? item.u : '';
			if (item) { popupFields.setAttribute('aria-activedescendant', 'paleta-moznost-' + popupSelected); } else { popupFields.removeAttribute('aria-activedescendant'); }
			var option = document.getElementById('paleta-moznost-' + popupSelected);
			if (scroll && option && option.scrollIntoView) { option.scrollIntoView({ block: 'nearest' }); }
		};
		var popupNote = function (text) {
			var li = document.createElement('li');
			li.className = 'paleta-nic';
			li.setAttribute('role', 'presentation');
			li.textContent = text;
			popupList.appendChild(li);
		};
		var popupRow = function (p) {
			var i = popupShown.length, address = popupAddress(p);
			if (address === '') { return; } // 4.1.7: never a link out of the site or a script
			popupShown.push(p);
			// 3.52: the link itself is the option (axe nested-interactive: an option holds no link); the row is only layout
			var li = document.createElement('li');
			li.setAttribute('role', 'presentation');
			var a = document.createElement('a');
			a.id = 'paleta-moznost-' + i;
			a.setAttribute('role', 'option');
			a.href = address;
			a.tabIndex = -1;
			a.textContent = p.n;
			a.addEventListener('click', function (e) {
				if (p.ask) { e.preventDefault(); popupAsk(p); return; }
				if (p.p) { e.preventDefault(); popupPost(p.u); return; } // 3.45: "New quote" is a POST
				if (popupBuilder && !(e.ctrlKey || e.metaKey || e.shiftKey || e.altKey)) {
					e.preventDefault();
					popupGo(function () { popupRemember(p); window.location.href = address; });
					return;
				}
				popupRemember(p);
			});
			if (p.ask) { // the whole text goes on, the row shows what fits on its line
				var line = document.createElement('span');
				line.textContent = p.n;
				a.className = 'paleta-ask';
				a.replaceChildren(palette.querySelector('template').content.cloneNode(true), line);
			} else {
				var s = document.createElement('small');
				s.textContent = (p.s || '') + (popupBuilder && p.b ? (p.s ? ' · ' : '') + T('open in the builder') : '');
				a.appendChild(s);
			}
			li.appendChild(a);
			// 3.52 (A5): pointing at a row only moves the selection – the list is not drawn again under the mouse. 4.6.0: a mouse that
			// did not move is no choice – Chrome sends mousemove also when a row appears under it
			li.addEventListener('mousemove', function (e) { if (popupSelected !== i && (e.movementX || e.movementY)) { popupMoved = true; popupSelect(i, false); } });
			popupList.appendChild(li);
		};
		var popupRender = function () {
			popupShown = [];
			popupList.textContent = '';
			popupSections().forEach(function (section) {
				if (section.heading && section.items.length) {
					var head = document.createElement('li');
					head.className = 'paleta-skupina';
					head.setAttribute('role', 'presentation');
					head.textContent = section.heading;
					popupList.appendChild(head);
				}
				section.items.forEach(popupRow);
			});
			var found = popupShown.length, q = popupFields.value.trim();
			if (popupState === 'searching') {
				popupNote(T('Searching…'));
			} else if (popupState === 'error') {
				popupNote(T('Search is not available – reload the page.'));
			} else if (found === 0) {
				popupNote(T('Nothing like that here.'));
			}
			// 4.6.0: last, whatever was found – the typed text as a request to Claude; a POST, so the text is in no address
			if (popupAskUrl !== '' && q !== '') { popupRow({ n: T('Ask Claude: %s').replace('%s', function () { return q; }), u: popupAskUrl, p: 1, ask: q }); }
			var index = -1;
			popupShown.forEach(function (p, i) { if (index === -1 && popupSelectedUrl !== '' && p.u === popupSelectedUrl) { index = i; } });
			// 4.3: a name that starts with the search beats a weaker match selected before the answer came: "contact" and Enter opens Contact
			if (index > 0 && !popupMoved) {
				var rank = popupRank(popupShown[0].n, q);
				if (q !== '' && rank < 2 && rank < popupRank(popupShown[index].n, q)) { index = 0; }
			}
			// 4.6.0: Enter asks Claude by itself only when the search has answered and found nothing
			popupSelect(index === -1 && (found > 0 || (popupState === '' && popupAnswered === q)) ? 0 : index, true);
		};
		// 3.45 (U70): a command that creates something (p: 1 in the palette data) goes as a POST form with the form token
		var popupPost = function (url, text) {
			var form = document.createElement('form');
			form.method = 'post';
			form.action = sameOriginUrl(url);
			var token = document.createElement('input');
			token.type = 'hidden';
			token.name = '_csrf';
			token.value = palette.getAttribute('data-csrf') || '';
			form.appendChild(token);
			if (text) {
				var field = document.createElement('input');
				field.type = 'hidden';
				field.name = 'text';
				field.value = text;
				form.appendChild(field);
			}
			popupGo(function () { document.body.appendChild(form); form.submit(); });
		};
		// 4.6.0: "Ask Claude" asks first whether the person is still signed in – signed out, the window stays open with the text
		var popupAsking = false;
		var popupAsk = function (p) {
			if (popupAsking) { return; }
			popupAsking = true;
			refreshToken().then(function (state) {
				popupAsking = false;
				if (!palette.open || popupFields.value.trim() !== p.ask) { return; } // closed or rewritten meanwhile
				if (state === 'signed-out') { showSignedOut(); return; }
				if (state === 'unknown') { popupState = 'error'; popupRender(); return; }
				popupPost(p.u, p.ask);
			});
		};
		// one request for every kind of record; a newer word cancels the older request (AbortController)
		var popupFetch = function (q) {
			if (popupAbort) { popupAbort.abort(); }
			popupAbort = typeof AbortController === 'function' ? new AbortController() : null;
			fetch(popupSearchUrl + '&q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { Accept: 'application/json' }, signal: popupAbort ? popupAbort.signal : undefined })
				.then(function (r) { if (!r.ok) { throw new Error('search'); } return r.json(); }) // signed out: the sign-in page is no JSON
				.then(function (d) {
					if (popupFields.value.trim() !== q) { return; } // typing continued in the meantime
					popupGroups = Array.isArray(d.groups) ? d.groups : [];
					popupAnswered = q;
					popupState = '';
					popupRender();
				}).catch(function (e) {
					if ((e && e.name === 'AbortError') || popupFields.value.trim() !== q) { return; }
					popupState = 'error';
					popupRender();
				});
		};
		if (popupBuilder && popupBuilder.b) { popupRemember(popupBuilder); }
		var popupOpen = function () {
			if (palette.open) { return; }
			popupFields.value = '';
			popupGroups = [];
			popupAnswered = '';
			popupState = '';
			popupSelectedUrl = '';
			popupRender();
			palette.showModal();
			popupFields.focus();
		};

		document.addEventListener('keydown', function (e) {
			if ((e.ctrlKey || e.metaKey) && !e.altKey && (e.key === 'k' || e.key === 'K')) {
				e.preventDefault();
				if (popupBuilder && document.querySelector('dialog:modal:not(#paleta)')) { return; } // a dialog of the builder is open
				if (palette.open) { palette.close(); } else { popupOpen(); }
			}
		});
		document.addEventListener('click', function (e) {
			if (e.target.closest && e.target.closest('[data-paleta]')) { popupOpen(); }
			if (e.target === palette) { palette.close(); } // click outside the dialog
		});
		popupFields.addEventListener('input', function () {
			clearTimeout(popupTimer);
			if (popupAbort) { popupAbort.abort(); popupAbort = null; }
			popupSelectedUrl = '';
			popupMoved = false;
			var q = popupFields.value.trim();
			popupState = longEnough(q) && popupSearchUrl !== '' ? 'searching' : ''; // 3.52 (A5): "Searching…", never an early "Nothing like that here."
			popupRender();
			if (popupState === 'searching') {
				popupTimer = setTimeout(function () { popupFetch(q); }, 200);
			}
		});
		popupFields.addEventListener('keydown', function (e) {
			var count = popupShown.length;
			if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
				e.preventDefault();
				popupMoved = true;
				popupSelect(count === 0 ? -1 : (e.key === 'ArrowDown' ? popupSelected + 1 : (popupSelected < 1 ? count : popupSelected) - 1) % count, true);
			} else if (e.key === 'Enter') {
				e.preventDefault();
				var chosen = popupShown[popupSelected];
				if (!chosen) { return; }
				if (chosen.ask) { popupAsk(chosen); return; }
				if (chosen.p) { popupPost(chosen.u); return; }
				var address = popupAddress(chosen, e.shiftKey);
				popupGo(function () { popupRemember(chosen); window.location.href = address; });
			}
		});
		// show ⌘K on a Mac
		if (/Mac|iPhone|iPad/.test(navigator.platform || '')) {
			Array.prototype.forEach.call(document.querySelectorAll('[data-paleta] kbd'), function (k) { k.textContent = '⌘K'; });
		}
	}
	// Dropdown menus (<details data-zavrit-mimo>): closed by a tap outside and by the Esc key
	document.addEventListener('click', function (e) {
		Array.prototype.forEach.call(document.querySelectorAll('details[data-zavrit-mimo][open]'), function (d) {
			if (!d.contains(e.target)) { d.open = false; }
		});
	});
	document.addEventListener('keydown', function (e) {
		if (e.key !== 'Escape') { return; }
		Array.prototype.forEach.call(document.querySelectorAll('details[data-zavrit-mimo][open]'), function (d) {
			d.open = false;
			d.querySelector('summary').focus();
		});
	});
	// 4.0.9: Ctrl+S (⌘S on a Mac) in a News item or a collection item presses its "Save and continue" ([data-save-shortcut]) –
	// only while the focus is inside that form (its text editor included) and no dialog is open. requestSubmit with the button
	// runs the form's own submit handlers (the editor writes its text back, the confirmation and unsaved-changes guards).
	// A disabled button (a published news item its author cannot save) leaves the key to the browser. Once the form has gone
	// (a submit no check stopped – registered after the confirmation and unsaved-changes listeners), a second press waits for
	// the page: on a slower server it would send a new item twice; the back-forward cache brings the form back ready again.
	document.addEventListener('submit', function (e) {
		if (!e.defaultPrevented && e.target.querySelector && e.target.querySelector('button[data-save-shortcut]')) { e.target.kaletaSaving = true; }
	});
	window.addEventListener('pageshow', function () {
		document.querySelectorAll('form').forEach(function (f) { f.kaletaSaving = false; });
	});
	document.addEventListener('keydown', function (e) {
		if (!(e.ctrlKey || e.metaKey) || e.altKey || e.shiftKey || e.isComposing || String(e.key || '').toLowerCase() !== 's') { return; }
		var active = document.activeElement;
		if (!active || active === document.body || document.querySelector('dialog[open]')) { return; }
		var button = Array.prototype.filter.call(document.querySelectorAll('button[data-save-shortcut]'), function (b) {
			return b.form && (b.form.contains(active) || active.form === b.form);
		})[0];
		if (!button || button.disabled) { return; }
		e.preventDefault();
		if (e.repeat || button.form.kaletaSaving) { return; } // a held key or a second press sends the form once
		if (button.form.requestSubmit) { button.form.requestSubmit(button); } else { button.click(); }
	});
	// Media: crop focal point – a tap in the preview sets both fields (in percent)
	document.querySelectorAll('[data-ohnisko]').forEach(function (box) {
		var formEl = box.closest('form');
		box.addEventListener('click', function (e) {
			var r = box.getBoundingClientRect();
			var x = Math.round((e.clientX - r.left) / r.width * 100);
			var y = Math.round((e.clientY - r.top) / r.height * 100);
			formEl.elements.ohnisko_x.value = x;
			formEl.elements.ohnisko_y.value = y;
			box.querySelector('.ohnisko-bod').style.left = x + '%';
			box.querySelector('.ohnisko-bod').style.top = y + '%';
		});
	});
	// Media: image description (alt) right in the grid – saved on leaving the field, without reloading the page
	document.querySelectorAll('[data-popis-media]').forEach(function (field) {
		var previous = field.value;
		var token = document.querySelector('input[name="_csrf"]');
		field.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); field.blur(); } });
		field.addEventListener('change', function () {
			var data = new FormData();
			data.append('_csrf', token ? token.value : '');
			data.append('ido', field.getAttribute('data-popis-media'));
			data.append('popis', field.value);
			field.classList.remove('ulozeno', 'chyba');
			fetch(field.getAttribute('data-adresa'), { method: 'POST', body: data, credentials: 'same-origin' })
				.then(function (r) { return r.json(); })
				.then(function (j) { if (!j.ok) { throw new Error(j.chyba); } previous = field.value; field.classList.add('ulozeno'); })
				.catch(function () { field.value = previous; field.classList.add('chyba'); });
		});
	});
	// the sign-in is kept alive while the admin is open (otherwise after inactivity a form submit would fail and unsaved text would be lost)
	if (document.querySelector('form[method="post"]')) {
		setInterval(function () {
			if (document.visibilityState === 'visible') { refreshToken(); }
		}, 10 * 60 * 1000);
	}
	// a success message confirmed the save: unsaved copies of submitted forms (image/editor.js) are no longer needed
	if (document.querySelector('.hlaska-ok')) {
		try {
			Object.keys(localStorage).filter(function (k) { return k.indexOf('kaleta-koncept:') === 0; }).forEach(function (k) {
				var d = JSON.parse(localStorage.getItem(k) || 'null');
				if (d && d.odeslano && Date.now() - d.odeslano < 15 * 60 * 1000) { localStorage.removeItem(k); }
			});
		} catch (e) { /* storage unavailable */ }
	}

	// tooltips of charts and figures (data-tip): immediately on mouse hover, on keyboard focus and after a tap on a touch screen
	var tip = null, tipTarget = null;
	function showTip(el) {
		tipTarget = el;
		if (!tip) {
			tip = document.createElement('div');
			tip.className = 'tip';
			tip.setAttribute('role', 'tooltip');
			document.body.appendChild(tip);
		}
		tip.textContent = el.getAttribute('data-tip');
		tip.hidden = false;
		var r = (el.querySelector('[data-tip-kotva]') || el).getBoundingClientRect(); // chart bar: the tooltip above its height
		var x = Math.min(Math.max(r.left + r.width / 2, tip.offsetWidth / 2 + 8), window.innerWidth - tip.offsetWidth / 2 - 8);
		tip.style.left = x + 'px';
		tip.style.top = Math.max(r.top - 8, tip.offsetHeight + 8) + 'px';
	}
	function hideTip() { tipTarget = null; if (tip) { tip.hidden = true; } }
	document.addEventListener('pointerover', function (e) { var el = e.target.closest && e.target.closest('[data-tip]'); if (el) { showTip(el); } });
	document.addEventListener('pointerout', function (e) { var el = e.target.closest && e.target.closest('[data-tip]'); if (el && !el.contains(e.relatedTarget)) { hideTip(); } });
	document.addEventListener('focusin', function (e) { var el = e.target.closest && e.target.closest('[data-tip]'); if (el) { showTip(el); } });
	document.addEventListener('focusout', hideTip);
	window.addEventListener('scroll', function () { if (tipTarget) { showTip(tipTarget); } }, { passive: true }); // when the page scrolls, the tooltip moves with the element

	// 3.23 (C12): Settings → General was split into tabs; a link to a field that moved (tab=general#additional_languages,
	// a bookmark or a note from before) goes on to the field's tab – data-pole-jinde is {element id: address of its tab}.
	// 3.31 (code scanning #44): only to an address of this same origin (sameOriginUrl)
	var movedFields = document.querySelector('[data-pole-jinde]');
	if (movedFields && location.hash.length > 1) {
		var movedId = '', movedTo = '';
		try { movedId = decodeURIComponent(location.hash.slice(1)); movedTo = sameOriginUrl(JSON.parse(movedFields.getAttribute('data-pole-jinde'))[movedId]); } catch (e) { movedTo = ''; }
		if (movedTo !== '' && !document.getElementById(movedId)) { location.replace(movedTo.split('#')[0] + '#' + encodeURIComponent(movedId)); }
	}
	// 3.47 (U68): My account in tabs – an old link with a fragment (#claude, #two-factor, #passkeys…) arrives on my details
	// without a tab; data-account-tabs is {fragment: address of its tab}. Same origin only, as above.
	var accountTabs = document.querySelector('[data-account-tabs]');
	if (accountTabs && location.hash.length > 1 && !/[?&]tab=/.test(location.search)) {
		var accountId = '', accountTo = '';
		try { accountId = decodeURIComponent(location.hash.slice(1)); accountTo = sameOriginUrl(JSON.parse(accountTabs.getAttribute('data-account-tabs'))[accountId]); } catch (e) { accountTo = ''; }
		if (accountTo !== '' && !document.getElementById(accountId)) { location.replace(accountTo.split('#')[0] + '#' + encodeURIComponent(accountId)); }
	}
	// 3.54: a link to a folded section (Features#newsletter from Integrations and Subscribers, the card links #newsletter and
	// #asistent) opens the <details> the fragment names – a closed one would only scroll to its one-line summary
	var openFragment = function () {
		var target = null;
		if (location.hash.length < 2) { return; }
		try { target = document.getElementById(decodeURIComponent(location.hash.slice(1))); } catch (e) { target = null; }
		if (target && target.tagName === 'DETAILS' && !target.open) {
			target.open = true;
			target.scrollIntoView({ block: 'start' });
		}
	};
	openFragment();
	window.addEventListener('hashchange', openFragment);
	// 3.47 (U68): the first day of an absence is the earliest last day – input[data-date-min-for] names the id of the last day,
	// which gets the minimum and, when it is empty or earlier, the same day
	document.addEventListener('change', function (e) {
		var from = e.target.closest && e.target.closest('input[data-date-min-for]');
		var to = from ? document.getElementById(from.getAttribute('data-date-min-for')) : null;
		if (!to || from.value === '') { return; }
		to.min = from.value;
		if (to.value === '' || to.value < from.value) { to.value = from.value; }
	});
	// 3.26: "@" in a comment offers the colleagues who may open the record – textarea[data-mentions] carries them as JSON
	// [{id, user, name}] (only those the server would accept; it checks again). Typing "@ja" lists the matches under the
	// field (by name or sign-in name, without diacritics); arrows move, Enter or Tab inserts "@signin-name ", Esc closes the
	// list only. Delegated, so the builder's Team tab (fields drawn by image/stavitel.js) gets it too.
	var mentionList = null, mentionField = null, mentionActive = -1, mentionCount = 0;
	var fold = function (s) { return String(s).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); };
	function mentionQuery(field) {
		var before = field.value.slice(0, field.selectionStart);
		var m = /(^|[^\p{L}\p{N}._@-])@([a-zA-Z0-9._-]{0,40})$/u.exec(before);
		return m && field.selectionStart === field.selectionEnd ? { q: m[2], from: before.length - m[2].length - 1 } : null;
	}
	function mentionClose() {
		if (mentionList) { mentionList.hidden = true; mentionList.textContent = ''; }
		if (mentionField) { mentionField.removeAttribute('aria-activedescendant'); }
		mentionActive = -1;
	}
	function mentionMark(i) {
		var all = mentionList ? mentionList.querySelectorAll('[role=option]') : [];
		mentionActive = all.length ? (i + all.length) % all.length : -1;
		Array.prototype.forEach.call(all, function (o, j) { o.classList.toggle('aktivni', j === mentionActive); o.setAttribute('aria-selected', j === mentionActive ? 'true' : 'false'); });
		if (mentionActive >= 0) { mentionField.setAttribute('aria-activedescendant', all[mentionActive].id); }
	}
	function mentionPick(o) {
		var field = mentionField, found = mentionQuery(field);
		if (!found) { mentionClose(); return; }
		var insert = '@' + o.getAttribute('data-user') + ' ';
		field.value = field.value.slice(0, found.from) + insert + field.value.slice(field.selectionStart);
		field.selectionStart = field.selectionEnd = found.from + insert.length;
		mentionClose();
		field.focus();
	}
	function mentionShow(field) {
		var found = mentionQuery(field), people = [];
		try { people = JSON.parse(field.getAttribute('data-mentions') || '[]'); } catch (e) { people = []; }
		if (!found || !people.length) { mentionClose(); return; }
		if (mentionField !== field || !mentionList || mentionList.previousElementSibling !== field) {
			if (mentionList) { mentionList.remove(); }
			mentionField = field;
			mentionList = document.createElement('div');
			mentionList.className = 'zminky-navrhy';
			mentionList.id = 'zminky-navrhy-' + (++mentionCount);
			mentionList.setAttribute('role', 'listbox');
			mentionList.setAttribute('aria-label', T('People to mention'));
			field.setAttribute('aria-autocomplete', 'list');
			field.setAttribute('aria-controls', mentionList.id);
			field.insertAdjacentElement('afterend', mentionList);
		}
		var q = fold(found.q);
		var hits = people.filter(function (p) { return q === '' || fold(p.user).indexOf(q) === 0 || fold(p.name).split(/\s+/).some(function (w) { return w.indexOf(q) === 0; }); }).slice(0, 8);
		mentionList.textContent = '';
		hits.forEach(function (p, i) {
			var o = document.createElement('div');
			o.setAttribute('role', 'option');
			o.id = mentionList.id + '-' + i;
			o.setAttribute('data-user', p.user);
			o.appendChild(document.createElement('span')).textContent = p.name;
			o.appendChild(document.createElement('small')).textContent = '@' + p.user;
			o.addEventListener('mousedown', function (e) { e.preventDefault(); }); // the field keeps the focus
			o.addEventListener('click', function () { mentionPick(o); });
			mentionList.appendChild(o);
		});
		mentionList.hidden = !hits.length;
		mentionMark(hits.length ? 0 : -1);
	}
	document.addEventListener('input', function (e) {
		if (e.target.matches && e.target.matches('textarea[data-mentions]')) { mentionShow(e.target); }
	});
	document.addEventListener('keydown', function (e) {
		if (!mentionList || mentionList.hidden || e.target !== mentionField) { return; }
		if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
			e.preventDefault();
			mentionMark(mentionActive + (e.key === 'ArrowDown' ? 1 : -1));
		} else if ((e.key === 'Enter' || e.key === 'Tab') && mentionActive >= 0) {
			e.preventDefault();
			mentionPick(mentionList.querySelectorAll('[role=option]')[mentionActive]);
		} else if (e.key === 'Escape') {
			e.preventDefault(); // the first Esc closes the list, a second one the dialog
			e.stopPropagation();
			mentionClose();
		}
	}, true);
	document.addEventListener('focusout', function (e) { if (e.target === mentionField) { mentionClose(); } });
	/* ---------- 3.31, 3.47 (U65): the boards – drag and drop and the keyboard on top of the move forms that work without them ---------- */
	// One behaviour for the Pipeline ([data-pipeline-board]) and the board of a position in Applications ([data-applications-board]).
	// Each card has its own form (a select + Move). Here: a card is dragged to a column, or its handle is picked up with Space,
	// the arrows choose the column and Space drops it (Esc cancels); the move is posted as JSON and the card and the counts
	// follow; every step is announced in the live region. A column that needs a reason (a lost deal, a rejected application):
	// the card's own form then shows the reason select (set to that column) and the person finishes with Move. With a mouse
	// the select and Move fold behind ⋯ for a lighter card; on a touch screen and without JavaScript the form stays open.
	// cfg: column (selector of a column), columnKey (its attribute with the key), card, form, field (the select's name and the
	// key of the JSON answer), reasonField, needsReason(col), label, count, cards, empty (selectors inside a column), announce
	// (selector of the live region), guideId (the instructions the handle points to), texts, after(card, json, col) (optional).
	function boardBehaviour(board, cfg) {
		var boardSay = document.querySelector(cfg.announce);
		var boardLine = cfg.message ? document.querySelector(cfg.message) : null; // 3.48 B (U30): the same words, visible
		var say = function (text) {
			if (boardLine) { boardLine.textContent = text; boardLine.hidden = false; }
			if (!boardSay) { return; }
			boardSay.textContent = '';
			setTimeout(function () { boardSay.textContent = text; }, 50); // emptied first, so the same message twice is read twice
		};
		var boardColumns = function () { return Array.prototype.slice.call(board.querySelectorAll(cfg.column)); };
		var columnName = function (col) { var l = col.querySelector(cfg.label); return l ? l.textContent : col.getAttribute(cfg.columnKey); };
		var cardTitle = function (card) { var h = card.querySelector('h3'); return h ? h.textContent.trim() : ''; };
		var recount = function () {
			boardColumns().forEach(function (col) {
				var cards = col.querySelectorAll(cfg.card);
				var count = col.querySelector(cfg.count);
				// 3.47 review F2: a column the server cut (Applications: BOARD_MAX cards) keeps the ones it leaves out in data-board-more
				if (count) { count.textContent = String(cards.length + (parseInt(count.getAttribute('data-board-more') || '0', 10) || 0)); }
				var empty = col.querySelector(cfg.empty);
				if (empty) { empty.hidden = cards.length > 0; }
			});
		};
		var setColumn = function (card, key, current) {
			var select = card.querySelector('select[name="' + cfg.field + '"]');
			if (!select) { return; }
			select.value = key;
			if (current) {
				Array.prototype.forEach.call(select.options, function (o) { if (o.value === key) { o.setAttribute('data-current', ''); } else { o.removeAttribute('data-current'); } });
			}
		};
		var place = function (card, col) {
			var from = card.closest(cfg.column);
			if (!col || from === col) { say(cfg.texts.stays.replace('%s', columnName(from))); return; }
			if (cfg.needsReason(col)) {
				// 3.48 B (U30): one server-rendered popover asks for the reason – Move sends it, Cancel leaves the card
				var pop = cfg.popover ? document.querySelector(cfg.popover) : null;
				if (pop && pop.showPopover && pop.hasAttribute('popover')) { // never a chip that carries the same attribute
					pending = { card: card, col: col };
					var popTitle = pop.querySelector('[data-board-pop-title]');
					if (popTitle) { popTitle.textContent = cfg.texts.reason.replace('%s', cardTitle(card)); }
					var popSelect = pop.querySelector('select');
					if (popSelect) { popSelect.selectedIndex = 0; }
					pop.showPopover();
					if (popSelect) { popSelect.focus(); }
					say(cfg.texts.reason.replace('%s', cardTitle(card)));
					return;
				}
				// the card's own form asks for the reason, Move finishes
				setColumn(card, col.getAttribute(cfg.columnKey), false);
				var fold = card.querySelector('details.obchod-vice');
				if (fold) { fold.open = true; } // 3.37: the form behind ⋯ opens with the reason
				var reason = card.querySelector('select[name="' + cfg.reasonField + '"]');
				if (reason) { reason.focus(); }
				say(cfg.texts.reason.replace('%s', cardTitle(card)));
				return;
			}
			send(card, col, '');
		};
		var send = function (card, col, reason) {
			var handle = card.querySelector('.obchod-uchyt');
			var form = card.querySelector(cfg.form);
			var data = new FormData(form);
			data.set(cfg.field, col.getAttribute(cfg.columnKey));
			data.set('format', 'json');
			if (reason) { data.set(cfg.reasonField, reason); } else { data.delete(cfg.reasonField); }
			card.classList.add('obchod-presouva');
			fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
				card.classList.remove('obchod-presouva');
				if (!j.ok) { say(j.chyba || cfg.texts.failed); return; }
				col.querySelector(cfg.cards).prepend(card);
				setColumn(card, j[cfg.field], true);
				if (cfg.after) { cfg.after(card, j, col); }
				recount();
				if (handle) { handle.focus(); }
				say(j.zprava || T('Moved to %s.').replace('%s', columnName(col)));
			}).catch(function () {
				card.classList.remove('obchod-presouva');
				say(cfg.texts.failed);
			});
		};
		// 3.48 B (U30): the reason popover – Move sends the card with the chosen reason; Cancel (popovertargetaction) or Esc leaves it
		var pending = null;
		var reasonPop = cfg.popover ? document.querySelector(cfg.popover) : null;
		if (reasonPop) {
			var popMove = reasonPop.querySelector('[data-board-pop-move]');
			if (popMove) {
				popMove.addEventListener('click', function () {
					var chosen = reasonPop.querySelector('select');
					if (!pending || !chosen || !chosen.value) { if (chosen) { chosen.focus(); } return; }
					var job = pending;
					pending = null;
					reasonPop.hidePopover();
					send(job.card, job.col, chosen.value);
				});
			}
			reasonPop.addEventListener('toggle', function (e) {
				if (e.newState === 'closed' && pending) {
					var card = pending.card;
					pending = null;
					say(cfg.texts.stays.replace('%s', columnName(card.closest(cfg.column))));
					var h = card.querySelector('.obchod-uchyt');
					if (h) { h.focus(); }
				}
			});
		}
		// the mouse: drag a card to a column
		var dragged = null;
		Array.prototype.forEach.call(board.querySelectorAll(cfg.card), function (card) {
			card.setAttribute('draggable', 'true');
			// 3.37: a drag that starts on the title or the customer moves the card, not the link (the card is short now)
			Array.prototype.forEach.call(card.querySelectorAll('a'), function (link) { link.setAttribute('draggable', 'false'); });
			card.addEventListener('dragstart', function (e) {
				if (e.target !== card) { return; }
				dragged = card;
				card.classList.add('obchod-tazena');
				e.dataTransfer.effectAllowed = 'move';
				e.dataTransfer.setData('text/plain', card.id);
			});
			card.addEventListener('dragend', function () {
				card.classList.remove('obchod-tazena');
				dragged = null;
				boardColumns().forEach(function (col) { col.classList.remove('obchody-cil'); });
			});
			// the keyboard: a handle at the top of the card
			var handle = document.createElement('button');
			handle.type = 'button';
			handle.className = 'obchod-uchyt';
			handle.textContent = '⠿';
			handle.setAttribute('aria-label', T('Move “%s”').replace('%s', cardTitle(card)));
			handle.setAttribute('aria-describedby', cfg.guideId);
			handle.setAttribute('aria-pressed', 'false');
			handle.title = T('Drag, or press Space to move with the arrow keys');
			card.insertBefore(handle, card.firstChild);
			// 3.37 (U28): with a mouse the select and Move fold behind ⋯ – a lighter card
			var form = card.querySelector(cfg.form);
			if (form && window.matchMedia && window.matchMedia('(pointer: fine)').matches) {
				var fold = document.createElement('details');
				fold.className = 'obchod-vice';
				var summary = document.createElement('summary');
				summary.textContent = '⋯';
				summary.setAttribute('aria-label', cfg.texts.fold.replace('%s', cardTitle(card)));
				summary.title = cfg.texts.foldTitle;
				fold.appendChild(summary);
				var row = card.querySelector('.obchod-udaje'); // ⋯ ends the line of the card's facts
				if (!row) {
					row = document.createElement('div');
					row.className = 'obchod-udaje';
					form.parentNode.insertBefore(row, form);
				}
				row.appendChild(fold);
				fold.appendChild(form);
			}
		});
		boardColumns().forEach(function (col) {
			col.addEventListener('dragover', function (e) {
				if (!dragged) { return; }
				e.preventDefault();
				e.dataTransfer.dropEffect = 'move';
				col.classList.add('obchody-cil');
			});
			col.addEventListener('dragleave', function (e) { if (!col.contains(e.relatedTarget)) { col.classList.remove('obchody-cil'); } });
			col.addEventListener('drop', function (e) {
				if (!dragged) { return; }
				e.preventDefault();
				col.classList.remove('obchody-cil');
				place(dragged, col);
			});
		});
		var lifted = null;
		var liftedTo = 0;
		var mark = function () { boardColumns().forEach(function (col, i) { col.classList.toggle('obchody-cil', lifted !== null && i === liftedTo); }); };
		var putDown = function () {
			if (lifted) {
				lifted.classList.remove('obchod-zvednuta');
				var h = lifted.querySelector('.obchod-uchyt');
				if (h) { h.setAttribute('aria-pressed', 'false'); }
			}
			lifted = null;
			mark();
		};
		board.addEventListener('keydown', function (e) {
			var handle = e.target.closest && e.target.closest('.obchod-uchyt');
			if (!handle) { return; }
			var card = handle.closest(cfg.card);
			var cols = boardColumns();
			if (e.key === ' ' || e.key === 'Enter') {
				e.preventDefault();
				if (lifted !== card) {
					putDown();
					lifted = card;
					liftedTo = cols.indexOf(card.closest(cfg.column));
					card.classList.add('obchod-zvednuta');
					handle.setAttribute('aria-pressed', 'true');
					mark();
					say(T('Picked up “%s” in %s. Choose a stage with the arrow keys, Space drops it, Esc cancels.').replace('%s', cardTitle(card)).replace('%s', columnName(cols[liftedTo])));
				} else {
					var target = cols[liftedTo];
					putDown();
					place(card, target);
				}
			} else if (lifted === card && ['ArrowRight', 'ArrowDown', 'ArrowLeft', 'ArrowUp'].indexOf(e.key) !== -1) {
				e.preventDefault();
				liftedTo = Math.max(0, Math.min(cols.length - 1, liftedTo + (e.key === 'ArrowRight' || e.key === 'ArrowDown' ? 1 : -1)));
				mark();
				cols[liftedTo].scrollIntoView({ block: 'nearest', inline: 'nearest' });
				say(T('Over %s.').replace('%s', columnName(cols[liftedTo])));
			} else if (lifted === card && e.key === 'Escape') {
				e.preventDefault();
				putDown();
				say(T('Cancelled – “%s” stays where it was.').replace('%s', cardTitle(card)));
			}
		});
		board.addEventListener('focusout', function (e) { if (lifted && e.target.closest && e.target.closest('.obchod-uchyt') && !board.contains(e.relatedTarget)) { putDown(); } });
	}
	var board = document.querySelector('[data-pipeline-board]');
	if (board && window.fetch && window.FormData) {
		// 3.32 (U29): the totals read as the server writes them – Core\Deals::moneyFormat() in data-money (separators, sign before/after)
		var moneyFormat = {};
		try { moneyFormat = JSON.parse(board.getAttribute('data-money') || '{}'); } catch (e) { moneyFormat = {}; }
		var money = function (cents, currency) {
			var whole = Math.floor(cents / 100), rest = cents % 100;
			var text = String(whole).replace(/\B(?=(\d{3})+(?!\d))/g, moneyFormat.thousands || ' ') + (rest ? (moneyFormat.decimal || ',') + String(100 + rest).slice(1) : '');
			var affix = (moneyFormat.affixes && moneyFormat.affixes[currency]) || ['', ' ' + currency];
			return affix[0] + text + affix[1];
		};
		var sums = function () {
			Array.prototype.forEach.call(board.querySelectorAll('section[data-stage]'), function (col) {
				var out = col.querySelector('[data-stage-sums]');
				if (!out) { return; }
				var by = {};
				Array.prototype.forEach.call(col.querySelectorAll('[data-deal]'), function (card) {
					var value = card.getAttribute('data-value'), currency = card.getAttribute('data-currency');
					if (!value || !currency) { return; }
					var parts = value.split('.');
					by[currency] = (by[currency] || 0) + parseInt(parts[0], 10) * 100 + parseInt(((parts[1] || '') + '00').slice(0, 2), 10);
				});
				out.textContent = Object.keys(by).sort().map(function (c) { return money(by[c], c); }).join(' · ');
			});
		};
		boardBehaviour(board, {
			column: 'section[data-stage]', columnKey: 'data-stage', card: '[data-deal]', form: 'form[data-deal-move]', field: 'stage', reasonField: 'lost_reason',
			needsReason: function (col) { return col.getAttribute('data-kind') === 'lost'; },
			label: '[data-stage-label]', count: '[data-stage-count]', cards: '[data-stage-cards]', empty: '[data-stage-empty]', announce: '[data-pipeline-announce]', guideId: 'obchody-navod',
			popover: '[data-pipeline-reason]', message: '[data-pipeline-message]', // 3.48 B (U30)
			texts: { stays: T('The deal stays in %s.'), reason: T('Say why “%s” was lost, then press Move.'), failed: T('The deal could not be moved.'), fold: T('Stage and Move: “%s”'), foldTitle: T('Stage and Move') },
			after: function (card) {
				var days = card.querySelector('[data-deal-days]'); // 3.41: a new stage starts today
				if (days) { // 3.44 (U57): the short chip and its full text for screen readers and on hover
					days.title = T('In this stage since today');
					days.innerHTML = '';
					var shown = document.createElement('span'); shown.setAttribute('aria-hidden', 'true'); shown.textContent = T('today');
					var full = document.createElement('span'); full.className = 'navod-skryte'; full.textContent = days.title;
					days.append(shown, full);
				}
				sums();
			}
		});
	}
	// 3.40, 3.47 (U65): the board of one position in Applications – the same drag and keyboard, the status posted as JSON
	var applicationsBoard = document.querySelector('[data-applications-board]');
	if (applicationsBoard && window.fetch && window.FormData) {
		boardBehaviour(applicationsBoard, {
			column: 'section[data-board-status]', columnKey: 'data-board-status', card: '[data-board-card]', form: 'form[data-board-move]', field: 'status', reasonField: 'reject_reason',
			needsReason: function (col) { return col.hasAttribute('data-board-needs-reason'); },
			label: '[data-board-label]', count: '[data-board-count]', cards: '[data-board-cards]', empty: '[data-board-empty]', announce: '[data-board-announce]', guideId: 'uchazeci-navod',
			popover: '[data-board-reason-pop]', message: '[data-board-message]', // 3.48 B (U30)
			texts: { stays: T('The application stays in %s.'), reason: T('Say why “%s” was rejected, then press Move.'), failed: T('The application could not be moved.'), fold: T('Status and Move: “%s”'), foldTitle: T('Status and Move') },
			// 3.47 review F4: the chips of the old status go with it – "waiting" belongs to New, the reason to Rejected
			after: function (card, j) {
				if (j.status !== 'new') {
					card.classList.remove('obchod-po-terminu');
					Array.prototype.forEach.call(card.querySelectorAll('[data-board-waiting]'), function (chip) { chip.remove(); });
				}
				if (j.status !== 'rejected') {
					Array.prototype.forEach.call(card.querySelectorAll('[data-board-reason]'), function (chip) { chip.remove(); });
					var reason = card.querySelector('select[name="reject_reason"]');
					if (reason) { reason.selectedIndex = 0; }
				}
			}
		});
	}
	// 4.3: the items of a collection are put in order by dragging a handle or with ↑ ↓ Home End on it. The number fields and the
	// form of Save order stay what is sent; without this script the numbers are typed. Rows of one language are one group. When
	// no movable number of a group repeats, the same numbers are dealt out again, so rows on other pages or outside the filter
	// keep their places; repeated numbers become 10, 20, 30… only in a whole list where every row may be moved.
	var orderForm = document.querySelector('form[data-reorder]');
	if (orderForm) {
		var orderGroups = {};
		var orderField = function (row) { return row.querySelector('.cislo-poradi'); };
		var orderNumber = function (row) { // an emptied field keeps the stored number, as on the server
			var field = orderField(row);
			return Number(field ? (field.value === '' ? field.defaultValue : field.value) : row.querySelector('.vypis-poradi').textContent);
		};
		var orderMovable = function (rows) { return rows.filter(orderField); };
		var orderRows = function (key) { // as they stand on the page
			return Array.prototype.filter.call(document.querySelectorAll('tr[data-reorder-group]'), function (row) { return row.getAttribute('data-reorder-group') === key; });
		};
		var orderDistinct = function (rows) {
			return orderMovable(rows).every(function (row) {
				return rows.every(function (other) { return other === row || orderNumber(other) !== orderNumber(row); });
			});
		};
		var orderAllowed = function (rows) {
			return orderDistinct(rows) || (orderForm.getAttribute('data-reorder') === 'whole' && rows.every(orderField));
		};
		var byNumber = function (rows) { return rows.slice().sort(function (a, b) { return orderNumber(a) - orderNumber(b); }); };
		var orderSay = document.createElement('span');
		orderSay.className = 'navod-skryte';
		orderSay.setAttribute('aria-live', 'polite');
		var orderNote = document.createElement('strong');
		orderNote.className = 'poradi-zmena';
		orderNote.textContent = T('Order changed – not saved yet');
		var orderHint = orderForm.querySelector('.napoveda');
		var orderTyped = orderHint.textContent;
		orderForm.insertBefore(orderNote, orderHint);
		orderForm.appendChild(orderSay);
		// the handles, the hint and the unsaved mark follow the numbers, also typed ones
		var orderRefresh = function () {
			var usable = false, blocked = false, changed = false;
			Object.keys(orderGroups).forEach(function (key) {
				var rows = orderRows(key), several = orderMovable(rows).length > 1, allowed = several && orderAllowed(rows);
				usable = usable || allowed;
				blocked = blocked || (several && !allowed);
				orderMovable(rows).forEach(function (row) {
					row.classList.toggle('poradi-tahem', allowed);
					row.querySelector('.poradi-uchyt').hidden = !allowed;
					changed = changed || orderField(row).value !== orderField(row).defaultValue;
				});
			});
			orderHint.textContent = (usable ? T('Drag the rows or press ↑ ↓ on a handle. Save order when you are done.') : orderTyped)
				+ (blocked ? ' ' + (orderForm.getAttribute('data-reorder') === 'filtered' ? T('Clear the filter to reorder.') : T('Some items share a number – give each its own number to reorder them by dragging.')) : '');
			if (!changed) { orderForm.kaletaChanged = false; orderForm.removeAttribute('data-unsaved-changed'); } // moved back
		};
		// the row goes to the place `to` counts from the other movable rows of its group; typed numbers count first
		var orderMove = function (row, to) {
			var rows = orderRows(row.getAttribute('data-reorder-group'));
			if (!orderAllowed(rows)) { return; }
			var distinct = orderDistinct(rows), sorted = byNumber(rows), movable = orderMovable(sorted), from = movable.indexOf(row);
			var numbers = movable.map(function (r, i) { return distinct ? orderNumber(r) : (i + 1) * 10; });
			movable.splice(from, 1);
			var index = Math.max(0, Math.min(movable.length, to(movable, from)));
			movable.splice(index, 0, row);
			if (index !== from) { movable.forEach(function (r, i) { orderField(r).value = numbers[i]; }); }
			var end = rows[rows.length - 1].nextSibling, body = row.parentNode;
			sorted = byNumber(sorted);
			sorted.forEach(function (r) { body.insertBefore(r, end); });
			orderField(row).dispatchEvent(new Event('input', { bubbles: true })); // the guard of unsaved changes, then orderRefresh
			row.querySelector('.poradi-uchyt').focus();
			var numbersSaid = [sorted.indexOf(row) + 1, sorted.length];
			orderSay.textContent = T('%s moved to position %d of %d').replace(/%d/g, function () { return numbersSaid.shift(); }).replace('%s', function () { return orderName(row); });
		};
		var orderName = function (row) { return row.querySelector('.vypis-nazev a').textContent; };
		var orderDrag = null; // { row, handle, id, y, before: the row to stand before, null = the end }
		var orderLine = function () { // where the row would land
			var y = orderDrag.y, rows = orderMovable(orderRows(orderDrag.row.getAttribute('data-reorder-group')));
			document.querySelectorAll('.poradi-pred, .poradi-za').forEach(function (r) { r.classList.remove('poradi-pred', 'poradi-za'); });
			orderDrag.before = rows.filter(function (r) { var box = r.getBoundingClientRect(); return y < box.top + box.height / 2; })[0] || null;
			if (orderDrag.before) { orderDrag.before.classList.add('poradi-pred'); } else { rows[rows.length - 1].classList.add('poradi-za'); }
		};
		var orderScroll = function () { // a long list moves under a row held at the edge of the window
			if (!orderDrag) { return; }
			var step = orderDrag.y < 110 ? -8 : (orderDrag.y > window.innerHeight - 90 ? 8 : 0);
			if (step && orderDrag.moved) { window.scrollBy(0, step); orderLine(); }
			requestAnimationFrame(orderScroll);
		};
		var orderDrop = function (keep) {
			var drag = orderDrag;
			if (!drag) { return; }
			orderDrag = null;
			drag.row.classList.remove('poradi-tazeny');
			document.querySelectorAll('.poradi-pred, .poradi-za').forEach(function (r) { r.classList.remove('poradi-pred', 'poradi-za'); });
			if (!keep || !drag.moved || drag.before === drag.row) { return; }
			orderMove(drag.row, function (others) { return drag.before ? others.indexOf(drag.before) : others.length; });
		};
		Array.prototype.forEach.call(document.querySelectorAll('tr[data-reorder-group]'), function (row) {
			orderGroups[row.getAttribute('data-reorder-group')] = true;
			var field = orderField(row);
			if (!field) { return; }
			var handle = document.createElement('button');
			handle.type = 'button';
			handle.className = 'poradi-uchyt';
			handle.textContent = '⠿';
			handle.setAttribute('aria-label', T('Move “%s”').replace('%s', function () { return orderName(row); }));
			handle.title = T('Drag to reorder, or use the arrow keys');
			field.parentNode.insertBefore(handle, field);
			field.addEventListener('input', orderRefresh);
			field.addEventListener('change', orderRefresh);
			handle.addEventListener('keydown', function (e) {
				if (e.key === 'Escape') { orderDrop(false); return; }
				var to = { ArrowUp: function (o, from) { return from - 1; }, ArrowDown: function (o, from) { return from + 1; }, Home: function () { return 0; }, End: function (o) { return o.length; } }[e.key];
				if (!to || e.altKey || e.ctrlKey || e.metaKey || e.shiftKey) { return; }
				e.preventDefault();
				if (!orderDrag) { orderMove(row, to); }
			});
			handle.addEventListener('pointerdown', function (e) {
				if (e.button !== 0 || orderDrag) { return; }
				e.preventDefault(); // no selection of text; the focus is given here
				handle.focus({ preventScroll: true });
				handle.setPointerCapture(e.pointerId);
				orderDrag = { row: row, id: e.pointerId, y: e.clientY, start: e.clientY, before: row, moved: false };
				requestAnimationFrame(orderScroll);
			});
			handle.addEventListener('pointermove', function (e) {
				if (!orderDrag || orderDrag.id !== e.pointerId) { return; }
				orderDrag.y = e.clientY;
				if (!orderDrag.moved && Math.abs(e.clientY - orderDrag.start) < 4) { return; }
				orderDrag.moved = true;
				row.classList.add('poradi-tazeny');
				orderLine();
			});
			handle.addEventListener('pointerup', function (e) { if (orderDrag && orderDrag.id === e.pointerId) { orderDrop(true); } });
			handle.addEventListener('lostpointercapture', function () { orderDrop(false); });
		});
		orderRefresh();
	}
	// 3.38 B: the quote editor asks the server for the totals as the lines change (Admin\Modules\Quotes::actionTotals) – the
	// arithmetic lives only in Core\Money, never here; Save computes and stores them anyway
	var quoteEditor = document.querySelector('[data-quote-totals]');
	if (quoteEditor) {
		var quoteTimer = null;
		var quoteTotals = function () {
			fetch(quoteEditor.getAttribute('data-quote-totals'), { method: 'POST', body: new FormData(quoteEditor), credentials: 'same-origin' })
				.then(function (r) { return r.json(); })
				.then(function (j) {
					if (j.error || !j.lines) { return; }
					[['[data-quote-sum-net]', j.net], ['[data-quote-sum-vat]', j.vat], ['[data-quote-sum-gross] strong', j.gross]].forEach(function (pair) {
						var el = quoteEditor.querySelector(pair[0]);
						if (el) { el.textContent = pair[1]; }
					});
					quoteEditor.querySelectorAll('[data-quote-line-net]').forEach(function (out, i) { out.textContent = j.lines[i] || ''; });
				})
				.catch(function () { /* the saved totals stay */ });
		};
		var quoteChanged = function (e) {
			if (!e.target.closest || !e.target.closest('[data-quote-lines] tbody, [data-quote-conditions]')) { return; }
			clearTimeout(quoteTimer);
			quoteTimer = setTimeout(quoteTotals, 400);
		};
		quoteEditor.addEventListener('input', quoteChanged);
		quoteEditor.addEventListener('change', quoteChanged);

		// 3.44 (U58): Up, Down and Remove of a line work in place (without them the buttons save and the server moves or drops the
		// line). A moved row keeps the focus on its button and the names say its new number; a removed row stays greyed with
		// Undo until Save, its hidden line_removed[] says so. The totals are asked again.
		var quoteBody = quoteEditor.querySelector('[data-quote-lines] tbody');
		var quoteStatus = quoteEditor.querySelector('[data-quote-line-status]');
		var renumber = function () {
			Array.prototype.forEach.call(quoteBody.rows, function (row, i) {
				row.querySelectorAll('[aria-label]').forEach(function (el) { el.setAttribute('aria-label', el.getAttribute('aria-label').replace(/\d+/, String(i + 1))); });
				row.querySelectorAll('[data-quote-line-number]').forEach(function (el) { el.textContent = el.textContent.replace(/\d+/, String(i + 1)); });
				row.querySelectorAll('[data-quote-move], [data-quote-remove]').forEach(function (b) { b.value = b.value.replace(/^\d+/, String(i)); });
				var up = row.querySelector('[data-quote-move="up"]'), down = row.querySelector('[data-quote-move="down"]');
				if (up) { up.disabled = i === 0; }
				if (down) { down.disabled = i === quoteBody.rows.length - 1; }
			});
		};
		if (quoteBody) {
			quoteBody.addEventListener('click', function (e) {
				var button = e.target.closest('[data-quote-move], [data-quote-remove]');
				if (!button) { return; }
				e.preventDefault();
				var row = button.closest('tr');
				if (button.hasAttribute('data-quote-move')) {
					var up = button.getAttribute('data-quote-move') === 'up';
					var other = up ? row.previousElementSibling : row.nextElementSibling;
					if (!other) { return; }
					quoteBody.insertBefore(row, up ? other : other.nextElementSibling);
					renumber();
					if (button.disabled) { (row.querySelector('[data-quote-move]:not([disabled])') || button).focus(); } else { button.focus(); }
					if (quoteStatus) { quoteStatus.textContent = T('Line moved to position %s.').replace('%s', String(Array.prototype.indexOf.call(quoteBody.rows, row) + 1)); }
				} else {
					var flag = row.querySelector('input[name="line_removed[]"]'), removed = flag.value !== '1';
					flag.value = removed ? '1' : '0';
					row.classList.toggle('nabidka-odebrano', removed);
					button.querySelector('[data-quote-remove-label]').textContent = button.getAttribute(removed ? 'data-undo' : 'data-remove');
					if (quoteStatus) { quoteStatus.textContent = removed ? T('The line is removed when you save.') : T('The line stays.'); }
				}
				quoteEditor.kaletaChanged = true;
				quoteEditor.setAttribute('data-unsaved-changed', '');
				clearTimeout(quoteTimer);
				quoteTimer = setTimeout(quoteTotals, 100);
			});
		}

		// 3.44 (U60): Save and send checks here what the send dialog would refuse – a customer, an e-mail, a line, a price on
		// every line – marks the fields and says it above them; the server refuses the same (Quotes::sendRefusal) as the safety net
		var quoteCheck = quoteEditor.querySelector('[data-quote-send-check]');
		quoteEditor.addEventListener('submit', function (e) {
			if (!quoteCheck) { return; }
			quoteCheck.hidden = true;
			quoteEditor.querySelectorAll('[aria-invalid="true"]').forEach(function (el) { el.removeAttribute('aria-invalid'); el.removeAttribute('aria-describedby'); });
			if (!e.submitter || !e.submitter.hasAttribute('data-quote-send')) { return; }
			var value = function (name) { var el = quoteEditor.elements[name]; return el && el.value ? el.value.trim() : ''; };
			var chosen = ['contact_id', 'company_id'].some(function (name) { var el = quoteEditor.elements[name]; return el && el.value !== '0' && el.value !== (el.getAttribute('data-saved') || '0'); });
			var problems = [], fields = [];
			if (!chosen && value('customer_name') === '' && value('customer_company') === '') { problems.push('customer'); fields.push('customer_name', 'customer_company'); }
			if (!chosen && value('customer_email') === '') { problems.push('email'); fields.push('customer_email'); }
			var rows = quoteBody ? Array.prototype.filter.call(quoteBody.rows, function (r) { return !r.classList.contains('nabidka-odebrano'); }) : [];
			var adding = value('add_product') !== '' || value('add_own') !== '' || value('add_free_name') !== '';
			if (!rows.length && !adding) { problems.push('lines'); }
			var unpriced = rows.filter(function (r) { var p = r.querySelector('input[name="line_price[]"]'); return p && p.value.trim() === ''; });
			if (unpriced.length) { problems.push('prices'); }
			if (!problems.length) { return; }
			e.preventDefault();
			quoteCheck.querySelectorAll('[data-check]').forEach(function (li) { li.hidden = problems.indexOf(li.getAttribute('data-check')) === -1; });
			quoteCheck.hidden = false;
			var marked = fields.map(function (name) { return quoteEditor.elements[name]; }).filter(Boolean);
			unpriced.forEach(function (r) { marked.push(r.querySelector('input[name="line_price[]"]')); });
			marked.forEach(function (el) { el.setAttribute('aria-invalid', 'true'); el.setAttribute('aria-describedby', quoteCheck.id); });
			quoteCheck.scrollIntoView({ block: 'center' });
			(marked[0] || quoteCheck).focus({ preventScroll: true });
		});
	}

	// 3.44 (U61): the send dialog's preview of the e-mail follows the subject and the message as they are typed
	var mailPreview = document.querySelector('[data-quote-mail-preview]');
	if (mailPreview) {
		var sendForm = mailPreview.closest('form');
		var mirror = function () {
			var subject = sendForm && sendForm.elements.subject, message = sendForm && sendForm.elements.message;
			if (subject) { mailPreview.querySelector('[data-quote-mail-subject]').textContent = subject.value.split('{number}').join(mailPreview.getAttribute('data-number')); }
			if (message) { mailPreview.querySelector('[data-quote-mail-message]').textContent = message.value; }
		};
		if (sendForm) { sendForm.addEventListener('input', mirror); }
	}
	/* ---------- 3.49 C: choosing by search – select[data-pick] and input[data-pick] (views/admin/pick.php) ---------- */
	// The form control stays the value carrier and, without this script, the whole control. A select is hidden behind a
	// text field (role="combobox", it takes over the select's id and required) with a listbox under it; the product field
	// (an input with a datalist) keeps its input and loses only the datalist. Under two characters the select's own options
	// (the datalist's) are filtered; from two the search address is asked (&q=…&pick=1) after 200 ms and a stale answer is
	// dropped (the palette's guard). A row outside the options is appended to the select and chosen, then "change" is fired
	// on it – the server, the quote editor and the unsaved-changes guard see nothing new; typing a search changes nothing
	// until a row is chosen. Special options (data-pick-special: "—", "The enquiry's customer") stay at the top with their
	// values. The deal form's details[data-pick-new] ("New customer…") is the last row: it opens and gets the focus.
	// Arrows, Enter (only a chosen row – with a search typed it never sends the form), Escape, Tab; a live region says how
	// many results. pickSources: data-pick => the key of the answer's rows ({id|value, name, note, size?}) – unit 4460 keeps
	// it equal to the values the views write.
	var pickSources = { contacts: 'contacts', companies: 'companies', deals: 'deals', products: 'products', files: 'files' };
	var pickNumber = 0;
	var pickFold = function (t) { return String(t).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
	Array.prototype.forEach.call(document.querySelectorAll('[data-pick]'), function (control) {
		var source = pickSources[control.getAttribute('data-pick')];
		var address = control.getAttribute('data-pick-url');
		var isSelect = control.tagName === 'SELECT';
		if (!source || !address || control.kaletaPick) { return; }
		control.kaletaPick = true;
		pickNumber += 1;
		var datalist = isSelect ? null : control.list;
		var field = isSelect ? document.createElement('input') : control;
		var wrap = document.createElement('span');
		var list = document.createElement('ul');
		var status = document.createElement('span');
		var row = control.closest('.radek, .zaznam-pole');
		var newBox = isSelect && row ? row.querySelector('[data-pick-new]') : null;
		var items = [], active = -1, timer = null, asked = '';
		wrap.className = 'vyber';
		list.className = 'vyber-seznam';
		list.id = 'vyber-' + pickNumber + '-seznam';
		list.setAttribute('role', 'listbox');
		list.hidden = true;
		status.className = 'navod-skryte';
		status.setAttribute('role', 'status');
		control.parentNode.insertBefore(wrap, control);
		if (isSelect) {
			field.type = 'text';
			field.className = 'textpole';
			field.id = control.id;
			control.id = control.id + '-hodnota';
			field.placeholder = T('Type to search');
			field.required = control.required;
			control.required = false;
			control.hidden = true;
			control.tabIndex = -1;
			wrap.appendChild(field);
			wrap.appendChild(control);
		} else {
			control.removeAttribute('list');
			wrap.appendChild(control);
		}
		wrap.appendChild(list);
		wrap.appendChild(status);
		field.setAttribute('role', 'combobox');
		field.setAttribute('autocomplete', 'off');
		field.setAttribute('aria-autocomplete', 'list');
		field.setAttribute('aria-expanded', 'false');
		field.setAttribute('aria-controls', list.id);

		var label = function (option) { return option ? (option.textContent.trim() === '—' ? '' : option.textContent.trim()) : ''; };
		var sync = function () { if (isSelect) { field.value = label(control.options[control.selectedIndex]); } };
		var specials = function () {
			return isSelect ? Array.prototype.filter.call(control.options, function (o) { return o.hasAttribute('data-pick-special'); })
				.map(function (o) { return { value: o.value, name: o.textContent.trim(), note: '' }; }) : [];
		};
		var local = function (q) {
			var words = pickFold(q).split(/\s+/).filter(Boolean);
			var options = isSelect ? Array.prototype.filter.call(control.options, function (o) { return !o.hasAttribute('data-pick-special'); }) : Array.prototype.slice.call(datalist ? datalist.options : []);
			return options.map(function (o) { return isSelect ? { value: o.value, name: o.textContent.trim(), note: '' } : { value: o.value, name: o.textContent.trim() || o.value, note: o.value }; })
				.filter(function (r) { var where = pickFold(r.name + ' ' + r.note); return words.every(function (w) { return where.indexOf(w) !== -1; }); })
				.slice(0, 50);
		};
		var close = function () {
			list.hidden = true;
			active = -1;
			field.setAttribute('aria-expanded', 'false');
			field.removeAttribute('aria-activedescendant');
		};
		var render = function (found) {
			items = specials().concat(found);
			if (newBox) { items.push({ create: true, name: T('New customer…'), note: '' }); }
			active = Math.min(active, items.length - 1);
			list.textContent = '';
			items.forEach(function (item, i) {
				var li = document.createElement('li');
				li.id = list.id + '-' + i;
				li.setAttribute('role', 'option');
				li.setAttribute('aria-selected', i === active ? 'true' : 'false');
				li.textContent = item.name;
				if (item.note) {
					li.appendChild(document.createTextNode(' ')); // the option's name read with a space before the note
					var note = document.createElement('small');
					note.textContent = item.note;
					li.appendChild(note);
				}
				li.addEventListener('mousedown', function (e) { e.preventDefault(); }); // the field keeps the focus
				li.addEventListener('click', function () { choose(item); });
				list.appendChild(li);
			});
			if (active >= 0) {
				field.setAttribute('aria-activedescendant', list.id + '-' + active);
				if (list.children[active].scrollIntoView) { list.children[active].scrollIntoView({ block: 'nearest' }); }
			} else {
				field.removeAttribute('aria-activedescendant');
			}
			list.hidden = items.length === 0;
			field.setAttribute('aria-expanded', items.length ? 'true' : 'false');
			status.textContent = found.length ? T('%d results').replace('%d', String(found.length)) : T('No result');
		};
		var show = function () {
			var q = field.value.trim();
			clearTimeout(timer);
			render(local(q));
			if (!longEnough(q)) { asked = ''; return; }
			asked = q;
			timer = setTimeout(function () {
				fetch(address + (address.indexOf('?') === -1 ? '?' : '&') + 'q=' + encodeURIComponent(q) + '&pick=1', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
					.then(function (r) { return r.ok ? r.json() : null; })
					.then(function (d) {
						if (!d || asked !== q || field.value.trim() !== q || document.activeElement !== field) { return; } // typing went on, or the list was left
						render((d[source] || []).map(function (r) { return { value: String(r.id !== undefined ? r.id : r.value), name: String(r.name || ''), note: String(r.note || ''), bytes: r.size !== undefined ? String(r.size) : '' }; }));
					})
					.catch(function () { /* the options found here stay */ });
			}, 200);
		};
		var choose = function (item) {
			clearTimeout(timer);
			asked = '';
			close();
			if (item.create) {
				var none = Array.prototype.filter.call(control.options, function (o) { return o.hasAttribute('data-pick-special') && o.textContent.trim() === '—'; })[0];
				if (none && control.value !== none.value) { control.value = none.value; control.dispatchEvent(new Event('change', { bubbles: true })); }
				sync();
				newBox.open = true;
				var first = newBox.querySelector('input');
				if (first) { first.focus(); }
				return;
			}
			if (isSelect) {
				var option = Array.prototype.filter.call(control.options, function (o) { return o.value === item.value; })[0];
				if (!option) {
					option = document.createElement('option');
					option.value = item.value;
					option.textContent = item.name;
					if (item.bytes) { option.setAttribute('data-bytes', item.bytes); } // a searched file is measured too (the attachments' check)
					control.appendChild(option);
				}
				var changed = control.value !== item.value;
				control.value = item.value;
				sync();
				if (changed) { control.dispatchEvent(new Event('change', { bubbles: true })); }
			} else {
				field.value = item.value;
				field.dispatchEvent(new Event('change', { bubbles: true }));
			}
		};
		var leave = function () {
			close();
			if (!isSelect) { return; }
			if (field.value.trim() === '') {
				var none = Array.prototype.filter.call(control.options, function (o) { return o.hasAttribute('data-pick-special') && o.textContent.trim() === '—'; })[0];
				if (none && control.value !== none.value) { choose({ value: none.value, name: '' }); return; }
			}
			sync(); // a search left without a choice: the field shows the chosen value again
		};

		if (isSelect) {
			// typing a search is not a change of the form – only the chosen row is (the select's change event)
			['input', 'change'].forEach(function (type) { field.addEventListener(type, function (e) { e.stopPropagation(); }); });
			control.addEventListener('change', sync);
			window.addEventListener('pageshow', function () { if (document.activeElement !== field) { sync(); } }); // back and the back-forward cache: the field follows the select
			sync();
		}
		field.addEventListener('input', function () { active = -1; show(); });
		field.addEventListener('click', function () { if (list.hidden) { show(); } });
		field.addEventListener('focus', function () {
			// on a phone the field goes to the top so the list is not under the keyboard
			if (window.matchMedia && window.matchMedia('(max-width: 767px)').matches && field.scrollIntoView) { field.scrollIntoView({ block: 'start', behavior: 'smooth' }); }
		});
		field.addEventListener('blur', leave);
		field.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
				e.preventDefault();
				if (list.hidden) { active = -1; show(); if (e.altKey) { return; } }
				if (!items.length) { return; }
				active = e.key === 'ArrowDown' ? (active + 1) % items.length : (active <= 0 ? items.length - 1 : active - 1);
				render(items.filter(function (i) { return !i.create; }).slice(specials().length));
			} else if (e.key === 'Enter' && !list.hidden && active >= 0) {
				e.preventDefault();
				choose(items[active]);
			} else if (e.key === 'Enter' && (!list.hidden || (isSelect && field.value.trim() !== label(control.options[control.selectedIndex])))) {
				// a search typed but no row chosen: Enter never sends the surrounding form (review C9) – the list stays or opens
				e.preventDefault();
				if (list.hidden) { show(); }
			} else if (e.key === 'Escape' && !list.hidden) {
				e.preventDefault();
				close();
				sync();
			}
		});
	});

	/* ---------- 4.7.0: the time of day – input[data-time] (Admin\TimeField), always 24-hour ---------- */
	// A text field: the time is typed (14:30, 14.30, 1430, 930, 9 – timeOf reads it like Admin\TimeField::parse) or chosen from
	// a list of all quarter hours. The list opens at the present value and typing only moves it – it never filters. Arrows go
	// to the next quarter hour and write it into the field at once, Escape gives back the value from before them; a typed time
	// is written as HH:MM when the field is left. The form is not sent with something that is no time. kaletaTimeField also serves the fields the
	// builder makes (image/stavitel.js).
	var timeOf = window.kaletaTimeOf = function (typed) {
		var m = /^([01]?\d|2[0-3])(?:[:.]?([0-5]\d)(?::[0-5]\d)?)?$/.exec(typed.trim());
		return m ? (m[1].length < 2 ? '0' : '') + m[1] + ':' + (m[2] || '00') : '';
	};
	var timeNumber = 0;
	var timeField = window.kaletaTimeField = function (field) {
		if (field.kaletaTime) { return; }
		field.kaletaTime = true;
		timeNumber += 1;
		var wrap = field.parentNode, list = document.createElement('ul'), active = -1, before = null; // before = the value the arrows replaced
		list.className = 'vyber-seznam vyber-casy';
		list.id = 'casy-' + timeNumber;
		list.setAttribute('role', 'listbox');
		list.setAttribute('aria-label', T('Times'));
		list.setAttribute('popover', 'manual');
		wrap.appendChild(list);
		field.setAttribute('role', 'combobox');
		field.setAttribute('aria-autocomplete', 'none');
		field.setAttribute('aria-expanded', 'false');
		field.setAttribute('aria-controls', list.id);

		var isOpen = function () { return field.getAttribute('aria-expanded') === 'true'; };
		var minutes = function () { var t = timeOf(field.value); return t ? Number(t.slice(0, 2)) * 60 + Number(t.slice(3)) : -1; };
		var check = function () { field.setCustomValidity(field.value.trim() !== '' && !timeOf(field.value) ? T('Write the time like 14:30, or choose it from the list.') : ''); };
		var place = function () { // under the field, or above it where there is more room; never under the keyboard of a phone
			var box = field.getBoundingClientRect(), seen = window.visualViewport;
			var below = (seen ? seen.offsetTop + seen.height : window.innerHeight) - box.bottom - 8, above = box.top - (seen ? seen.offsetTop : 0) - 8;
			var down = below >= 280 || below >= above;
			list.style.maxHeight = Math.max(88, Math.min(280, down ? below : above)) + 'px';
			list.style.left = Math.max(4, Math.min(box.left, document.documentElement.clientWidth - list.offsetWidth - 4)) + 'px';
			list.style.top = (down ? box.bottom + 4 : box.top - 4 - list.offsetHeight) + 'px';
		};
		var unmark = function () {
			if (list.children[active]) { list.children[active].setAttribute('aria-selected', 'false'); }
			active = -1;
			field.removeAttribute('aria-activedescendant');
		};
		var mark = function (index, chosen) {
			unmark();
			if (chosen) {
				active = index;
				list.children[index].setAttribute('aria-selected', 'true');
				field.setAttribute('aria-activedescendant', list.children[index].id);
			}
			list.scrollTop = list.children[index].offsetTop - (list.clientHeight - list.children[index].offsetHeight) / 2;
		};
		var follow = function () { // the row of the present value; between two quarters, or for an empty field (8:00), it only comes into view
			var m = minutes();
			mark(m < 0 ? 32 : Math.floor(m / 15), m >= 0 && m % 15 === 0);
		};
		var open = function () {
			if (isOpen() || !list.showPopover) { return; }
			if (!list.children.length) {
				for (var i = 0; i < 96; i++) {
					var li = document.createElement('li');
					li.id = list.id + '-' + i;
					li.setAttribute('role', 'option');
					li.setAttribute('aria-selected', 'false');
					li.textContent = ('0' + Math.floor(i / 4)).slice(-2) + ':' + ('0' + (i % 4) * 15).slice(-2);
					list.appendChild(li);
				}
			}
			list.showPopover();
			field.setAttribute('aria-expanded', 'true');
			window.addEventListener('scroll', moved, true);
			(window.visualViewport || window).addEventListener('resize', place);
			place();
			follow();
		};
		var close = function () {
			before = null;
			if (!isOpen()) { return; }
			list.hidePopover();
			unmark();
			field.setAttribute('aria-expanded', 'false');
			window.removeEventListener('scroll', moved, true);
			(window.visualViewport || window).removeEventListener('resize', place);
		};
		var moved = function (e) { if (e.target !== list) { place(); } };
		var set = function (value) {
			if (field.value === value) { return; }
			field.value = value;
			check();
			field.dispatchEvent(new Event('input', { bubbles: true }));
			field.dispatchEvent(new Event('change', { bubbles: true }));
		};
		var finish = function () { set(timeOf(field.value) || field.value.trim()); };

		list.addEventListener('mousedown', function (e) { e.preventDefault(); }); // the field keeps the focus
		list.addEventListener('click', function (e) {
			e.preventDefault(); // inside a <label> the click would go to its field and open the list again
			var li = e.target.closest('li');
			if (li) { close(); set(li.textContent); }
		});
		field.addEventListener('click', function () {
			if (!isOpen()) { field.select(); } // typing replaces the old time; the next click places the cursor
			open();
		});
		if (field.form) { field.form.addEventListener('reset', function () { setTimeout(check, 0); }); } // the values change after the event
		field.addEventListener('input', function (e) {
			check();
			if (e.isTrusted) { before = null; open(); if (minutes() >= 0) { follow(); } else { unmark(); } }
		});
		field.addEventListener('blur', function () { close(); finish(); });
		field.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
				e.preventDefault();
				if (!isOpen()) { open(); return; }
				var m = active >= 0 ? active * 15 : minutes(), down = e.key === 'ArrowDown';
				var next = m < 0 ? 32 : (down ? Math.floor(m / 15) + 1 : Math.ceil(m / 15) - 1);
				next = (next + 96) % 96;
				mark(next, true);
				if (before === null) { before = field.value; }
				set(list.children[next].textContent);
			} else if (e.key === 'Enter' || e.key === 'Tab') {
				if (isOpen() && e.key === 'Enter') { e.preventDefault(); } // the first Enter takes the time, it does not send the form
				close();
				finish();
			} else if (e.key === 'Escape' && isOpen()) {
				e.preventDefault();
				e.stopPropagation(); // the panel around stays
				var old = before;
				close();
				if (old !== null) { set(old); }
			}
		});
		check();
	};
	document.querySelectorAll('input[data-time]').forEach(timeField);

	// 4.7.0: the form of an interview – the field of the chosen type is required (the styles show only that one), and the end in words
	var interviewForm = document.querySelector('[data-interview-form]');
	if (interviewForm) {
		var refreshInterview = function () {
			var f = interviewForm.elements, where = f.where.value, end = interviewForm.querySelector('[data-interview-end]'), start = timeOf(f.time.value);
			f.place.required = where !== 'online';
			f.video_url.required = where !== 'in_person';
			var total = start ? (Number(start.slice(0, 2)) * 60 + Number(start.slice(3)) + Number(f.minutes.value)) % 1440 : 0;
			end.textContent = start ? T('ends at %s').replace('%s', ('0' + Math.floor(total / 60)).slice(-2) + ':' + ('0' + total % 60).slice(-2)) : '';
		};
		interviewForm.addEventListener('input', refreshInterview);
		interviewForm.addEventListener('change', refreshInterview);
		interviewForm.addEventListener('reset', function () { setTimeout(refreshInterview, 0); });
		refreshInterview();
	}

	/* ---------- 3.49: saved reply (part A) ---------- */
	// select[data-saved-reply] (views/admin/enquiries/detail.php): choosing a saved reply asks the address in the attribute
	// (&id=…, GET, read-only) for it filled for this enquiry; the subject is replaced while it is still the default one, the
	// text when it is empty or still the drafted reply the page came with – otherwise the saved text goes after a blank line.
	// The no-script "Insert" (it reloads the page) is hidden.
	Array.prototype.forEach.call(document.querySelectorAll('select[data-saved-reply]'), function (select) {
		var form = document.querySelector('form[data-reply-form]');
		var subject = form && form.elements.subject, text = form && form.elements.text;
		var insert = document.querySelector('[data-saved-reply-insert]');
		if (!subject || !text) { return; }
		if (insert) { insert.hidden = true; }
		select.addEventListener('change', function () {
			if (!select.value) { return; }
			var address = select.getAttribute('data-saved-reply');
			fetch(address + (address.indexOf('?') === -1 ? '?' : '&') + 'id=' + encodeURIComponent(select.value), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
				.then(function (r) { return r.ok ? r.json() : null; })
				.then(function (d) {
					if (!d || typeof d.text !== 'string') { return; }
					if (subject.value === subject.defaultValue && d.subject) { subject.value = d.subject; }
					var current = text.value.trim();
					text.value = current === '' || text.value === text.defaultValue ? d.text : text.value.replace(/\s+$/, '') + '\n\n' + d.text;
					text.dispatchEvent(new Event('input', { bubbles: true }));
					text.focus();
				})
				.catch(function () { /* the person writes the reply themselves */ });
		});
	});

	// 4.2.0: [data-reply-summary], the one line above the folded options of a reply – it names the subject and what happens
	// after sending as they are now, so the options can stay closed
	Array.prototype.forEach.call(document.querySelectorAll('[data-reply-summary]'), function (line) {
		var form = line.closest('form'), options = form.querySelector('[data-reply-options]');
		var update = function () {
			var after = form.querySelector('input[name="after"]:checked');
			line.querySelector('[data-summary="subject"]').textContent = form.elements.subject.value;
			if (after) { line.querySelector('[data-summary="after"]').textContent = after.parentNode.textContent.trim(); }
		};
		form.addEventListener('input', update); // a saved reply fires it too
		options.addEventListener('toggle', update);
		update();
	});

	// [data-attachments] (views/admin/attachments.php, a reply and the quote e-mail): a file chosen in "Add another file"
	// becomes a ticked row (the no-script "Add" is hidden); before the form is sent the files are counted and measured –
	// over data-max-files or data-max-bytes the submit is refused with a message before anything is uploaded, and with
	// files the confirmation names their number (data-attach-confirm, %2$d). The quote's preview lists the ticked files.
	Array.prototype.forEach.call(document.querySelectorAll('[data-attachments]'), function (box) {
		var form = box.closest('form'), list = box.querySelector('[data-attach-list]'), add = box.querySelector('select[data-attach-add]');
		var upload = box.querySelector('input[type="file"]'), error = box.querySelector('[data-attach-error]');
		var maxBytes = parseInt(box.getAttribute('data-max-bytes'), 10) || 0, maxFiles = parseInt(box.getAttribute('data-max-files'), 10) || 0;
		var plain = form ? form.getAttribute('data-potvrdit') : null, preview = form ? form.querySelector('[data-quote-mail-files]') : null;
		var addButton = box.querySelector('[data-attach-add-button]');
		if (!form || !list) { return; }
		if (addButton) { addButton.hidden = true; }
		var ticked = function () { return Array.prototype.filter.call(list.querySelectorAll('input[type="checkbox"]'), function (c) { return c.checked; }); };
		var showPreview = function () {
			if (!preview) { return; }
			var names = ticked().map(function (c) { return c.parentNode.textContent.trim(); });
			Array.prototype.forEach.call(upload ? upload.files : [], function (f) { names.push(f.name); });
			preview.hidden = names.length === 0;
			preview.querySelector('span').textContent = names.join(', ');
		};
		if (add) {
			add.addEventListener('change', function () {
				var value = add.value, option = add.options[add.selectedIndex];
				if (!value) { return; }
				var known = Array.prototype.filter.call(list.querySelectorAll('input[type="checkbox"]'), function (c) { return c.value === value; })[0];
				if (known) {
					known.checked = true;
				} else {
					var li = document.createElement('li'), label = document.createElement('label'), box2 = document.createElement('input');
					box2.type = 'checkbox';
					box2.name = 'internal_files[]';
					box2.value = value;
					box2.checked = true;
					box2.setAttribute('data-bytes', (option && option.getAttribute('data-bytes')) || '0');
					label.appendChild(box2);
					label.appendChild(document.createTextNode(' ' + (option ? option.textContent.trim() : value)));
					li.appendChild(label);
					list.appendChild(li);
				}
				add.value = '';
				add.dispatchEvent(new Event('change', { bubbles: true })); // the choice by search shows the empty field again
				showPreview();
			});
		}
		list.addEventListener('change', showPreview);
		if (upload) { upload.addEventListener('change', showPreview); }
		form.addEventListener('submit', function (e) {
			var files = ticked(), count = files.length, bytes = 0;
			files.forEach(function (c) { bytes += parseInt(c.getAttribute('data-bytes'), 10) || 0; });
			Array.prototype.forEach.call(upload ? upload.files : [], function (f) { count += 1; bytes += f.size; });
			var problem = maxFiles && count > maxFiles ? T('Up to %d files can go with one e-mail.').replace('%d', String(maxFiles))
				: maxBytes && bytes > maxBytes ? T('The attachments are too large together (%1$s, at most %2$s).').replace('%1$s', (bytes / 1048576).toFixed(1) + ' MB').replace('%2$s', (maxBytes / 1048576).toFixed(1) + ' MB') : '';
			if (error) { error.hidden = problem === ''; error.textContent = problem; }
			if (problem) {
				e.preventDefault();
				e.stopImmediatePropagation(); // no confirmation for a form that cannot go
				if (error) { unfold(error); error.scrollIntoView({ block: 'center' }); }
				return;
			}
			if (plain !== null) { form.setAttribute('data-potvrdit', count > 0 ? box.getAttribute('data-attach-confirm').replace('%2$d', String(count)) : plain); }
		});
	});

	/* ---------- 3.49: internal file box (part B) ---------- */
	// The box of a record (views/admin/internal_files/box.php) needs no code of its own: "Link a file" is a choice by search
	// above (data-pick="files", the answer's rows under "files"), and without this script a plain select.

	/* ---------- 4.1.0: pre-orders ---------- */
	// the hand-out shows the amount to charge as the packaging is typed: food + packaging, in the form of
	// Core\Preorders::money() (no decimals for a whole amount, else two); the field starts with the packaging saved ahead
	// and the server's fallback is Core\Preorders::toPay() (the food and that packaging)
	document.querySelectorAll('form[data-preorder-hand]').forEach(function (form) {
		var field = form.querySelector('[name="obaly"]'), out = form.querySelector('output');
		if (!field || !out) { return; }
		var food = parseFloat(form.getAttribute('data-food')) || 0, currency = form.getAttribute('data-currency') || '';
		var language = (document.documentElement.lang || '').slice(0, 2).toLowerCase();
		var separators = /^(en|ar|he)$/.test(language) ? ['.', ','] : (language === 'de' ? [',', '.'] : [',', '\u00a0']);
		function update() {
			var packaging = parseFloat(field.value.replace(/[\s\u00a0]/g, '').replace(',', '.'));
			var amount = Math.round((food + (packaging > 0 ? packaging : 0)) * 100) / 100;
			var parts = amount.toFixed(Math.abs(amount - Math.round(amount)) < 0.005 ? 0 : 2).split('.');
			var strong = document.createElement('strong');
			strong.textContent = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, separators[1]) + (parts[1] ? separators[0] + parts[1] : '') + (currency ? '\u00a0' + currency : '');
			out.replaceChildren(strong);
		}
		field.addEventListener('input', update);
		update();
	});
	// the print view of the day for the kitchen: the Print button (no inline handler under the CSP)
	document.querySelectorAll('[data-tisk]').forEach(function (button) {
		button.addEventListener('click', function () { window.print(); });
	});
	// 4.4.0: a request to Claude – a row of the list of changes shows its draft in the frame, the button counts the ticks, and below
	// 1100 px the conversation and the preview are two tabs. Without the script the same links and the form load the page again.
	var requestScreen = document.querySelector('[data-request-screen]');
	var publishChanges = requestScreen && requestScreen.querySelector('[data-publish-changes]');
	var publishButton = publishChanges && publishChanges.querySelector('[data-publish-button]');
	if (publishButton) {
		var publishNone = publishButton.textContent;
		var countTicks = function () {
			var count = publishChanges.querySelectorAll('input[name="items[]"]:checked').length;
			publishButton.textContent = count === 0 ? publishNone : (count === 1 ? publishButton.getAttribute('data-one') : publishButton.getAttribute('data-many').replace('%d', count));
			publishButton.disabled = count === 0;
		};
		publishChanges.addEventListener('change', countTicks);
		window.addEventListener('pageshow', countTicks); // "back" brings the ticks as they were left
		countTicks();
	}
	var requestFrame = requestScreen && requestScreen.querySelector('[data-preview-frame]');
	if (requestFrame) {
		var previewViews = requestScreen.querySelector('[data-preview-views]');
		var previewRows = Array.prototype.slice.call(requestScreen.querySelectorAll('[data-change-frame]'));
		var previewRow = previewRows.find(function (row) { return row.hasAttribute('aria-current'); });
		var showPreview = function (row, view) {
			previewRow = row;
			previewRows.forEach(function (other) {
				if (other === row) { other.setAttribute('aria-current', 'true'); } else { other.removeAttribute('aria-current'); }
				other.closest('.zmena').toggleAttribute('data-chosen', other === row);
			});
			var title = row.getAttribute('data-title');
			requestScreen.querySelector('[data-preview-title]').textContent = title;
			requestScreen.querySelector('[data-preview-edit]').href = row.getAttribute('data-edit');
			previewViews.hidden = !row.getAttribute('data-now');
			previewViews.querySelectorAll('[data-preview-view]').forEach(function (link) {
				var url = new URL(row.href);
				url.searchParams.set('view', link.getAttribute('data-preview-view'));
				link.href = url.href;
				if (link.getAttribute('data-preview-view') === view) { link.setAttribute('aria-current', 'true'); } else { link.removeAttribute('aria-current'); }
			});
			requestFrame.title = requestFrame.getAttribute('data-title-' + view).replace('%s', function () { return title; });
			// replaced, so the browser's Back button leaves the request instead of going through the previews
			requestFrame.contentWindow.location.replace(new URL(row.getAttribute('data-' + view), location.href).href);
		};
		var plainClick = function (e) { return e.button === 0 && !e.metaKey && !e.ctrlKey && !e.shiftKey && !e.altKey; };
		var requestTabs = Array.prototype.slice.call(requestScreen.querySelectorAll('[data-request-tabs] [role="tab"]'));
		var requestPanels = requestTabs.map(function (tab) { return document.getElementById(tab.getAttribute('aria-controls')); });
		var narrowScreen = window.matchMedia('(max-width: 1099px)');
		var openTab = 0;
		var showTab = function (index) {
			openTab = index;
			requestTabs.forEach(function (tab, i) {
				tab.setAttribute('aria-selected', i === index ? 'true' : 'false');
				tab.tabIndex = i === index ? 0 : -1;
				requestPanels[i].hidden = narrowScreen.matches && i !== index;
				// tabs only where they are: on a wide screen both parts are plain sections
				if (narrowScreen.matches) { requestPanels[i].setAttribute('role', 'tabpanel'); } else { requestPanels[i].removeAttribute('role'); }
			});
		};
		requestTabs.forEach(function (tab, i) {
			tab.addEventListener('click', function () { showTab(i); });
			tab.addEventListener('keydown', function (e) {
				var target = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: requestTabs.length - 1 }[e.key];
				if (target === undefined) { return; }
				e.preventDefault();
				target = (target + requestTabs.length) % requestTabs.length;
				showTab(target);
				requestTabs[target].focus();
			});
		});
		previewRows.forEach(function (row) {
			row.addEventListener('click', function (e) {
				if (!plainClick(e)) { return; }
				e.preventDefault();
				showPreview(row, 'draft');
				if (narrowScreen.matches) { showTab(1); requestTabs[1].focus({ preventScroll: true }); requestScreen.scrollIntoView(); }
			});
		});
		previewViews.addEventListener('click', function (e) {
			var link = e.target.closest('[data-preview-view]');
			if (!link || !previewRow || !plainClick(e)) { return; }
			e.preventDefault();
			showPreview(previewRow, link.getAttribute('data-preview-view'));
		});
		requestScreen.querySelector('[data-request-tabs]').hidden = false;
		narrowScreen.addEventListener('change', function () { showTab(openTab); });
		showTab(location.hash === '#request-preview' ? 1 : 0);
		if (openTab === 1 && narrowScreen.matches) { window.addEventListener('load', function () { setTimeout(function () { requestScreen.scrollIntoView(); }, 0); }); } // the tabs stay in view, not only the preview
	}

	// 4.6.0: the list beside an open enquiry – the open one stands where it was when the person clicked it, else it comes into
	// view; only the column scrolls, never the page
	var besideList = document.querySelector('[data-enquiries-beside] ul');
	var besideOpen = besideList && besideList.querySelector('[aria-current]');
	if (besideOpen) {
		var besideKey = 'kaleta-poptavky-vedle';
		var besidePlaces = {};
		try { besidePlaces = JSON.parse(sessionStorage.getItem(besideKey) || '{}') || {}; } catch (e) { /* private mode */ }
		var besidePlace = besidePlaces[besideOpen.getAttribute('href')];
		besideList.scrollTop = besideOpen.offsetTop - (typeof besidePlace === 'number' ? besidePlace : (besideList.clientHeight - besideOpen.offsetHeight) / 2);
		window.addEventListener('pagehide', function () {
			var places = {}, height = besideList.clientHeight;
			besideList.querySelectorAll('a').forEach(function (link) {
				var top = link.offsetTop - besideList.scrollTop;
				if (top < height && top + link.offsetHeight > 0) { places[link.getAttribute('href')] = Math.max(0, Math.min(top, height - link.offsetHeight)); } // in view, a cut one whole
			});
			try { sessionStorage.setItem(besideKey, JSON.stringify(places)); } catch (e) { /* private mode */ }
		});
	}

})();
