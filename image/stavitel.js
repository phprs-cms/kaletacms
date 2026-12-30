/* Kaleta – page builder. No libraries and no build step.
 *
 * The state is a tree of elements (the same shape PHP cleans and renders: Builder\Build). Every change goes into the history (undo/redo),
 * shortly afterwards it is saved as a draft (action stavba_uloz) and the canvas – the real site page in an iframe – is re-rendered.
 * There is deliberately no second rendering in JavaScript: what is on the canvas is exactly what the visitor will see.
 */
(function () {
	'use strict';

	const T = window.T || ((s) => s);
	const root = document.getElementById('stavitel');
	const D = JSON.parse(document.getElementById('stavitel-data').textContent);
	/** Text fields of a right-to-left page (Arabic, D.smer) follow what is typed in them (dir="auto"); the builder itself stays left to right. */
	const contentDir = D.smer === 'rtl' ? 'auto' : null;
	let csrf = (document.querySelector('input[name="_csrf"]') || {}).value || '';
	const TYPY = Object.fromEntries(D.schema.prvky.map((p) => [p.typ, p]));
	const STYLE = D.schema.styl;
	const BP = { zaklad: T('Desktop'), tablet: T('Tablet'), mobil: T('Phone') }; // 3.11: "Phone", as in Site appearance
	const ICONS = {
		sekce: '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M3 15h18"/>',
		kontejner: '<rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 9h8M8 13h5"/>',
		mrizka: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
		nadpis: '<path d="M6 4v16M18 4v16M6 12h12"/>',
		text: '<path d="M4 6h16M4 10h16M4 14h16M4 18h10"/>',
		obrazek: '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 17-5-5-9 7"/>',
		tlacitko: '<rect x="3" y="8" width="18" height="8" rx="4"/><path d="M9 12h6"/>',
		seznam: '<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1"/><circle cx="4.5" cy="12" r="1"/><circle cx="4.5" cy="18" r="1"/>',
		citat: '<path d="M7 7h4v4c0 3-2 5-4 6M15 7h4v4c0 3-2 5-4 6"/>',
		faq: '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6M12 17h.01"/>',
		video: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m10 9 5 3-5 3z"/>',
		oddelovac: '<path d="M3 12h18"/>',
		kolekce: '<rect x="3" y="4" width="8" height="7" rx="1.5"/><rect x="13" y="4" width="8" height="7" rx="1.5"/><rect x="3" y="13" width="8" height="7" rx="1.5"/><rect x="13" y="13" width="8" height="7" rx="1.5"/><path d="M5.5 8h3M15.5 8h3M5.5 17h3M15.5 17h3"/>',
		logo: '<circle cx="12" cy="12" r="8"/><path d="M9 15V9l3 3 3-3v6"/>',
		menu: '<path d="M4 7h16M4 12h16M4 17h16"/>',
		komponenta: '<path d="M12 3 4 7.5v9L12 21l8-4.5v-9z"/><path d="M4 7.5 12 12l8-4.5M12 12v9"/>',
		formular: '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8"/><rect x="8" y="15" width="5" height="3" rx="1"/>',
		udaje: '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M14 10h4M14 14h4M6 16c.8-1.5 1.8-2 3-2s2.2.5 3 2"/>',
		clanek: '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7h8M8 11h8M8 15h5"/>',
		kod: '<path d="m8 8-4 4 4 4M16 8l4 4-4 4M13 6l-2 12"/>',
		blok: '<rect x="4" y="4" width="16" height="16" rx="2"/>',
		ikona: '<circle cx="12" cy="12" r="9"/><path d="m8 12.5 3 3 5-6"/>',
		galerie: '<rect x="3" y="3" width="8" height="8" rx="1"/><rect x="13" y="3" width="8" height="8" rx="1"/><rect x="3" y="13" width="8" height="8" rx="1"/><rect x="13" y="13" width="8" height="8" rx="1"/><path d="m13 19 3-3 5 4"/>',
		zalozky: '<path d="M3 20V8h6V5h6v3h6v12z"/><path d="M9 8h6"/>',
		karusel: '<rect x="6" y="5" width="12" height="14" rx="2"/><path d="M3 8v8M21 8v8"/>',
		cenik: '<rect x="3" y="6" width="5" height="12" rx="1"/><rect x="9.5" y="3" width="5" height="18" rx="1"/><rect x="16" y="6" width="5" height="12" rx="1"/>',
		'pred-po': '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M12 3v18M8 12h-2M18 12h-2"/>',
		hotspoty: '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="2.5"/><circle cx="15.5" cy="14.5" r="2.5"/>',
		'casova-osa': '<path d="M12 3v18"/><circle cx="12" cy="7" r="2"/><circle cx="12" cy="17" r="2"/><path d="M14 7h6M4 17h6"/>',
		mapa: '<path d="M3 6.5 9 4l6 2.5L21 4v13.5L15 20l-6-2.5L3 20z"/><path d="M9 4v13.5M15 6.5V20"/>',
		drobecky: '<path d="M3 12h4M10 12h4M17 12h4"/><path d="m6 9 2 3-2 3M13 9l2 3-2 3"/>',
		'predchozi-dalsi': '<path d="m9 7-5 5 5 5M15 7l5 5-5 5"/>',
		pocitadlo: '<path d="M4 17V7l3 3M11 7h4l-4 10h4M18 7v10"/>',
		prubeh: '<rect x="3" y="6" width="18" height="4" rx="2"/><rect x="3" y="14" width="18" height="4" rx="2"/><path d="M5 8h10M5 16h6"/>',
		hvezda: '<path d="m12 3.5 2.6 5.4 5.9.8-4.3 4.1 1 5.8L12 16.8l-5.2 2.8 1-5.8-4.3-4.1 5.9-.8z"/>',
		odpocet: '<circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2M9 2.5h6"/>',
		socialni: '<circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="6" r="2.5"/><circle cx="18" cy="18" r="2.5"/><path d="m8.2 10.8 7.6-3.6M8.2 13.2l7.6 3.6"/>',
		hledat: '<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.4-4.4"/>',
		'nahoru-prvek': '<circle cx="12" cy="12" r="9"/><path d="M12 16V8M8.5 11.5 12 8l3.5 3.5"/>',
		kosik: '<path d="M3 5h2l2.2 10.2a1.5 1.5 0 0 0 1.5 1.2h8.6a1.5 1.5 0 0 0 1.5-1.1L21 8H6.2"/><circle cx="9.5" cy="20" r="1.2"/><circle cx="17" cy="20" r="1.2"/>',
		svet: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
		newsletter: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/><path d="M16 15h3"/>',
		napoveda: '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6M12 17h.01"/>',
		presun: '<path d="M12 3v18M3 12h18M12 3l-3 3M12 3l3 3M12 21l-3-3M12 21l3-3M3 12l3-3M3 12l3 3M21 12l-3-3M21 12l-3 3"/>',
		nahoru: '<path d="m6 15 6-6 6 6"/>', dolu: '<path d="m6 9 6 6 6-6"/>', rodic: '<path d="M9 14 4 9l5-5M4 9h11a5 5 0 0 1 0 10h-2"/>',
		knihovna: '<path d="M4 5h4v14H4zM10 5h4v14h-4z"/><path d="m16 6 3.5-1 3 13.5-3.5 1z"/>',
		kopie: '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/>',
		smazat: '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
		zpet: '<path d="M9 14 4 9l5-5M4 9h11a5 5 0 0 1 0 10h-3"/>', vpred: '<path d="m15 14 5-5-5-5M20 9H9a5 5 0 0 0 0 10h3"/>',
		pocitac: '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>', tablet: '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M11 18h2"/>',
		mobil: '<rect x="7" y="3" width="10" height="18" rx="2"/><path d="M11 18h2"/>', verze: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		zamek: '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>', odemceno: '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 7.5-2"/>',
		skryto: '<path d="M3 3l18 18M10.6 5.1A10 10 0 0 1 12 5c6.5 0 10 7 10 7a17 17 0 0 1-3.2 4M6.6 6.6C3.7 8.4 2 12 2 12s3.5 7 10 7a9.6 9.6 0 0 0 4.4-1"/>',
		vice: '<circle cx="5" cy="12" r="1.2"/><circle cx="12" cy="12" r="1.2"/><circle cx="19" cy="12" r="1.2"/>',
		oko: '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>', zavrit: '<path d="M6 6l12 12M18 6 6 18"/>',
		sdilet: '<path d="M10 14a4.5 4.5 0 0 0 6.4 0l3.2-3.2a4.5 4.5 0 0 0-6.4-6.4L12 5.6"/><path d="M14 10a4.5 4.5 0 0 0-6.4 0l-3.2 3.2a4.5 4.5 0 0 0 6.4 6.4l1.2-1.2"/>',
		komentar: '<path d="M4 5h16v11H9l-5 4z"/><path d="M8 9h8M8 12h5"/>',
		schranka: '<rect x="6" y="5" width="12" height="16" rx="2"/><path d="M9 5a3 3 0 0 1 6 0"/><path d="M9 12h6M9 16h4"/>',
		pridat: '<path d="M12 5v14M5 12h14"/>', strom: '<path d="M4 5h6M8 12h6M8 19h6M6 5v14h2M6 12h2"/><path d="M14 5h6M18 12h2M18 19h2"/>',
		vlastnosti: '<path d="M4 7h10M18 7h2M4 17h4M12 17h8"/><circle cx="16" cy="7" r="2"/><circle cx="10" cy="17" r="2"/>',
	};

	const state = {
		stavba: D.stavba && Array.isArray(D.stavba.deti) ? D.stavba : { v: 1, deti: [] },
		vybrane: null, bp: 'zaklad', stavPrvku: '', levo: 'pridat', pravo: 'obsah', zpet: [], vpred: [], posledniKlic: null, posledniCas: 0,
		zmeny: !!D.zmeny, uklada: false, skryte: {}, casovac: null, verze: D.verze || '', ulozeno: '', pokusy: 0, prihlaseni: false, konflikt: false, vycistena: null, chyby: {}, casy: {}, sbalene: {}, otevrene: {}, trida: null, tazeny: null, tazeno: null, upravaNaPlatne: false, dialogNaPlatne: false, umistovani: null, lupa: '', vlozeni: null,
		prijemci: Array.isArray(D.prijemci) ? D.prijemci : [], // forms of the saved draft that notify nobody or not everyone named, found by the server (4.0.1)
		vzory: Array.isArray(D.vzory) ? D.vzory : [], // sample content of the saved draft, found by the server (3.11, UX310-1)
	};

	/* ---------- small helpers ---------- */

	function el(tag, attributes, ...children) {
		const e = document.createElement(tag);
		for (const [k, v] of Object.entries(attributes || {})) {
			if (v === null || v === undefined || v === false) { continue; }
			if (k.startsWith('on')) { e.addEventListener(k.slice(2), v); } else if (k === 'html') { e.innerHTML = v; } else { e.setAttribute(k, v === true ? '' : v); }
		}
		for (const d of children.flat()) { if (d !== null && d !== undefined && d !== false) { e.append(d instanceof Node ? d : String(d)); } }
		return e;
	}
	const icon = (name) => el('span', { html: '<svg class="st-ikona" viewBox="0 0 24 24" aria-hidden="true">' + (ICONS[name] || ICONS.blok) + '</svg>' }).firstChild;
	const clone = (o) => JSON.parse(JSON.stringify(o));
	const newId = () => Math.random().toString(16).slice(2, 9).padEnd(7, '0');
	// the text of an element's HTML for labels: parsed in a document without a window, where nothing loads or runs (N3182-2)
	const inert = document.implementation.createHTMLDocument('');
	const text = (html) => { const d = inert.createElement('div'); d.innerHTML = html || ''; return d.textContent.trim(); };

	/**
	 * A request to the admin. Never ends with an exception: returns the response JSON, or {ok: false, chyba, …} –
	 * sit (the connection failed), prihlaseni (a sign-in page came instead of JSON, or the form token expired).
	 * 4.1.7: after a new sign-in in another tab the refused request (nothing of it was done) is sent once more with the new token.
	 */
	function query(address, data) {
		return request(address, data).then((j) => (j.prihlaseni && data ? refreshToken().then((ok) => (ok ? request(address, data) : j)) : j));
	}
	function request(address, data) {
		const f = new FormData();
		f.append('_csrf', csrf);
		for (const [k, v] of Object.entries(data || {})) { f.append(k, v); }
		return fetch(address, { method: data ? 'POST' : 'GET', body: data ? f : undefined, credentials: 'same-origin' })
			.then((r) => r.text().then((body) => {
				try { const j = JSON.parse(body); if (j && typeof j === 'object') { j.status = r.status; return j; } } catch (e) { /* not JSON */ }
				// the sign-in page, or the refused form token (400, an HTML page); another HTML error (403, 404, 413) is not about the sign-in
				if (r.status === 400 || r.status === 401 || (r.status < 400 && /<form/i.test(body))) {
					return { ok: false, prihlaseni: true, status: r.status, chyba: T('Your session has expired. Sign in again in a new tab – your unsaved changes stay here and will save automatically.') };
				}
				return { ok: false, status: r.status, chyba: T('The server returned an unexpected response.') + ' (' + r.status + ')' };
			}))
			.catch(() => ({ ok: false, sit: true, chyba: T('Could not connect to the server.') }));
	}
	/** After a new sign-in (another tab) the session has a new form token – the editor fetches it. */
	function refreshToken() {
		return fetch(D.adresy.admin + '?action=token', { credentials: 'same-origin' }).then((r) => r.json()).then((j) => { if (j.csrf && (!D.uzivatel || j.user === D.uzivatel)) { csrf = j.csrf; document.querySelectorAll('#paleta[data-csrf]').forEach((x) => { x.dataset.csrf = csrf; }); return true; } return false; }).catch(() => false);
	}

	function confirmAction(message, button, cancel) {
		return new Promise((done) => {
			const d = el('dialog', { class: 'st-dialog' },
				el('div', {}, el('p', {}, message)),
				el('footer', {}, el('button', { type: 'button', class: 'st-tl', onclick: () => { d.close(); done(false); } }, cancel || T('Cancel')),
					el('button', { type: 'button', class: 'st-tl st-tl-hlavni', onclick: () => { d.close(); done(true); } }, button || T('Continue'))));
			d.addEventListener('close', () => { d.remove(); done(false); }); // Esc is Cancel; after a button the promise is settled already
			document.body.append(d);
			d.showModal();
		});
	}

	/* ---------- tree ---------- */

	function find(id, children = state.stavba.deti, parent = null) {
		for (let i = 0; i < children.length; i++) {
			if (children[i].id === id) { return { p: children[i], pole: children, i, rodic: parent }; }
			if (children[i].deti) { const n = find(id, children[i].deti, children[i]); if (n) { return n; } }
		}
		return null;
	}
	/** The element's position in the tree as the validator writes it in error keys: deti[0].deti[2]. */
	function elementPath(id, children = state.stavba.deti, path = 'deti') {
		for (let i = 0; i < children.length; i++) {
			const c = path + '[' + i + ']';
			if (children[i].id === id) { return c; }
			if (children[i].deti) { const n = elementPath(id, children[i].deti, c + '.deti'); if (n) { return n; } }
		}
		return null;
	}
	/** The element by the position from an error key (the deepest element present on the path). */
	function elementByPath(key) {
		let children = state.stavba.deti;
		let found = null;
		for (const m of key.matchAll(/deti\[(\d+)\]/g)) {
			const p = children && children[Number(m[1])];
			if (!p) { break; }
			found = p;
			children = p.deti;
		}
		return found;
	}
	function contains(p, id) { return (p.deti || []).some((d) => d.id === id || contains(d, id)); }
	// a copy gets new ids and no anchors – two identical anchors on a page would break #… links and popups
	function withNewIds(p) { const k = clone(p); (function walk(x) { x.id = newId(); delete x.kotva; (x.deti || []).forEach(walk); })(k); return k; }

	function newElement(type) {
		const s = TYPY[type];
		const content = {};
		for (const [k, def] of Object.entries(s.vlastnosti || {})) { content[k] = clone(def.vychozi ?? ''); }
		const style = s.vychozi_styl && Object.keys(s.vychozi_styl).length ? clone(s.vychozi_styl) : {};
		// a container can have default contents ("Výpis kolekce", Collection list: a card template with {{nazev}} and {{url}})
		return Object.assign({ id: newId(), typ: type, znacka: s.znacky[0], obsah: content, styl: style }, s.kontejner ? { deti: (s.vychozi_deti || []).map(withNewIds) } : {});
	}

	function labelText(p) {
		if (p.popis) { return p.popis; }
		const s = TYPY[p.typ] || { nazev: p.typ };
		const excerpt = p.typ === 'nadpis' ? text(p.obsah.text) : p.typ === 'tlacitko' ? p.obsah.text : p.typ === 'text' ? text(p.obsah.html) : p.typ === 'citat' ? p.obsah.autor : '';
		return excerpt ? s.nazev + ': ' + excerpt.slice(0, 40) : s.nazev;
	}

	/* ---------- changes, history, saving ---------- */

	function applyChange(fn, key) {
		const now = Date.now();
		// typing into one field is merged in the history (otherwise Undo would go back letter by letter)
		if (!key || key !== state.posledniKlic || now - state.posledniCas > 1500) {
			state.zpet.push(JSON.stringify(state.stavba));
			if (state.zpet.length > 150) { state.zpet.shift(); }
			state.vpred = [];
		}
		state.posledniKlic = key || null;
		state.posledniCas = now;
		fn();
		state.zmeny = true;
		scheduleSave();
		if (!key) { redraw(); } else { redrawTree(); redrawBar(); }
	}
	function back() {
		if (wrongTime()) { state.casy = {}; scheduleSave(); redraw(); return; } // first only the refused time goes, the build has the one from before it
		if (!state.zpet.length) { return; }
		state.vpred.push(JSON.stringify(state.stavba)); state.stavba = JSON.parse(state.zpet.pop()); state.posledniKlic = null; state.zmeny = true; scheduleSave(); redraw();
	}
	function forward() { if (!state.vpred.length) { return; } state.casy = {}; state.zpet.push(JSON.stringify(state.stavba)); state.stavba = JSON.parse(state.vpred.pop()); state.posledniKlic = null; state.zmeny = true; scheduleSave(); redraw(); }

	function scheduleSave(after) {
		clearTimeout(state.casovac);
		if (!state.pokusy) { setState(T('Unsaved…')); }
		state.casovac = setTimeout(save, after || 600);
	}
	/** A typed time the build cannot take (dateTimeField): nothing is saved or published until it is corrected (4.7.0). */
	const wrongTime = () => Object.values(state.casy).find((w) => find(w.id));
	function tellWrongTime(w) {
		w.ukaz();
		setState(T('Not saved – %s: check the time').replace('%s', () => labelText(find(w.id).p)), true); // the whole sentence stands at the field
	}
	const rejectInvalid = () => JSON.stringify(state.stavba) !== state.ulozeno;

	/*
	 * Saving goes through a queue: two never run at once and every call of save() returns a promise that resolves when the
	 * build state from the moment of the call is saved (true), or saving failed (false). Publish relies on this – it publishes
	 * only what the server really has. A failed save retries by itself; a conflict with someone else's change is handled by a dialog.
	 */
	let queue = Promise.resolve(true), pending = null;
	function save() {
		clearTimeout(state.casovac);
		state.casovac = null;
		if (pending) { return pending; } // a save that will take the current state is already queued
		pending = queue.then(() => { pending = null; return saveNow(); });
		queue = pending;
		return pending;
	}
	function saveNow() {
		if (state.konflikt) { return Promise.resolve(false); }
		const wrong = wrongTime();
		if (wrong) { tellWrongTime(wrong); return Promise.resolve(false); }
		const sent = JSON.stringify(state.stavba);
		if (sent === state.ulozeno) {
			if (!state.pokusy) { setState(T('Draft saved')); } // a change that changed nothing (e.g. leaving a field)
			return Promise.resolve(true);
		}
		state.uklada = true;
		setState(T('Saving…'));
		return query(D.adresy.uloz, { stavba: sent, verze: state.verze }).then((j) => {
			state.uklada = false;
			if (!j.ok) { return saveError(j); }
			state.pokusy = 0;
			stayed = false;
			state.prihlaseni = false;
			state.ulozeno = sent;
			state.verze = j.verze || state.verze;
			const noted = Object.keys(state.chyby).length > 0; // the notes at the fields go with the redraw
			state.chyby = { ...j.zkraceno, ...j.chyby }; // 4.1.6: zkraceno = what was cut to the limit of its field
			state.vzory = Array.isArray(j.vzory) ? j.vzory : [];
			state.prijemci = Array.isArray(j.prijemci) ? j.prijemci : [];
			// the server cleaned the tree (dropped invalid values) – it is taken over only when nothing changed meanwhile and the user is not typing;
			// a refused value (with its warning) stays in the field to be corrected
			state.vycistena = (noted || plain(JSON.stringify(j.stavba)) !== plain(sent)) && !Object.keys(j.chyby || {}).length ? { sent, stavba: j.stavba } : null;
			adoptSanitized();
			state.zmeny = j.zmeny;
			if (j.koncept && draftBy) { draftBy.textContent = j.koncept; draftBy.title = j.koncept; } // in place: rebuilding the bar under the cursor would swallow a click
			if ('koncept' in j) { D.stranka.koncept = j.koncept || null; }
			const count = Object.keys(state.chyby).length;
			if (wrongTime()) { tellWrongTime(wrongTime()); } else if (!rejectInvalid()) { setState(count ? T('Saved, but with warnings: ') + count : T('Draft saved'), count > 0); }
			redrawBar();
			if (rejectInvalid()) { scheduleSave(300); } else { refreshPreview(); }
			return true;
		});
	}
	function saveError(j) {
		if (j.konflikt) { state.konflikt = true; conflictDialog(j); return false; }
		if (!j.prihlaseni && (j.status === 400 || j.status === 403 || j.status === 404)) { setState(j.chyba || T('Saving failed.'), true); return false; }
		// network, expired sign-in, server error: the changes stay in the editor and the save is retried
		state.pokusy++;
		state.prihlaseni = !!j.prihlaseni;
		const after = Math.min(30, 3 * state.pokusy);
		setState(j.chyba + ' ' + T('Changes are not saved yet, retrying in %s s.').replace('%s', after), true, j.prihlaseni ? { adresa: D.adresy.admin, text: T('Přihlásit se') } : null);
		clearTimeout(state.casovac);
		state.casovac = setTimeout(() => (state.prihlaseni ? refreshToken() : Promise.resolve()).then(save), after * 1000);
		return false;
	}
	/**
	 * 4.3: leaving the builder from the palette (Ctrl/⌘+K) or by the link back – the draft is saved first and only then go() opens
	 * the other page. When the save fails, refuses a value just typed, or does not answer in time, the person stays and the bar says so.
	 */
	let stayed = false;
	function leave(go) {
		const typed = rejectInvalid();
		const saved = () => save().then((ok) => (ok && rejectInvalid() ? saved() : ok)); // also what changed while it was being saved
		let over = false;
		const stay = () => { over = stayed = true; stateText.prepend(T('You are still on this page.') + ' '); stateText.classList.add('chyba'); };
		const slow = setTimeout(stay, 10000);
		saved().then((ok) => (ok ? saveClasses() : false)).then((ok) => {
			clearTimeout(slow);
			if (over) { return; } // it took too long: nobody is taken away in the middle of further work
			if (!ok || (typed && Object.keys(state.chyby).length)) { stay(); return; }
			go();
		});
	}
	/** A build without what is no difference: an empty style (the Style tab adds it), an empty object read back from PHP as a list. */
	const plain = (json) => json.replaceAll('{}', '[]').replaceAll(',"styl":[]', '');
	function adoptSanitized() {
		const v = state.vycistena;
		if (!v || state.upravaNaPlatne || state.stisk) { return; } // a redraw between pressing and releasing a button would swallow the click
		if (document.querySelector('dialog[open]')) { return; } // an open dialog holds an element of the present tree
		const a = document.activeElement;
		if (a && root.contains(a) && a.matches('input, textarea, select, [contenteditable]')) { return; } // only after leaving the field (focusout)
		state.vycistena = null;
		if (plain(JSON.stringify(state.stavba)) !== plain(v.sent)) { return; }
		state.stavba = v.stavba;
		redrawPanels();
		state.ulozeno = JSON.stringify(state.stavba); // after the redraw: the Style tab adds an empty style, which would be a change to save again and again
	}
	function conflictDialog(j) {
		setState(j.chyba, true);
		const d = el('dialog', { class: 'st-dialog' },
			el('div', {}, el('h2', {}, T('Concurrent edit')), el('p', {}, j.chyba),
				el('p', {}, T('Load the newer version (your changes since the last save will be lost – they stay in Undo), or overwrite it with yours.'))),
			el('footer', {},
				el('button', { type: 'button', class: 'st-tl', onclick: () => {
					d.close();
					state.zpet.push(JSON.stringify(state.stavba));
					state.stavba = j.stavba; state.ulozeno = JSON.stringify(j.stavba); state.verze = j.verze; state.konflikt = false; state.casy = {}; state.vybrane = null; state.zmeny = true;
					setState(T('Newer version loaded')); redraw(); refreshPreview();
				} }, T('Load newer')),
				el('button', { type: 'button', class: 'st-tl st-tl-hlavni', onclick: () => {
					d.close();
					state.konflikt = false; state.verze = j.verze; // the next save is based on the version on the server, so it overwrites it
					state.ulozeno = ''; // 4.1.6: mine is not what the server has, even when it was saved before the other change (a conflict found by Publish)
					save();
				} }, T('Overwrite with mine'))));
		d.addEventListener('cancel', (e) => e.preventDefault());
		d.addEventListener('close', () => d.remove());
		document.body.append(d);
		d.showModal();
	}

	/* ---------- canvas: the real page in an iframe, swapped without flicker ---------- */

	let frame2, preview, previewPending = false, scale;
	// 3.20 (C2): opened with #element=<id> (from an enquiry: the form it came from) – the first drawn canvas scrolls to the selection
	// 4.2.2: also an element just added or duplicated; its id waits here until a drawn canvas has it (one may be loading without it)
	let scrollToId = null;
	const WIDTHS = { zaklad: 1280, tablet: 820, mobil: 390 };

	/** The iframe has the device width (desktop 1280 px) and is scaled down to fit – so the site's real breakpoints apply on the canvas. */
	function previewSize(frame) {
		if (!frame || !frame2) { return; }
		const w = frame2.clientWidth;
		const h = frame2.clientHeight;
		// preview: a wide monitor (1920 px) only for desktop; zoom is fixed, otherwise the canvas fits the window
		const width = state.bp === 'zaklad' ? (state.lupa === '1920' ? 1920 : Math.max(w, WIDTHS.zaklad)) : WIDTHS[state.bp];
		const m = /^\d+$/.test(state.lupa) && state.lupa !== '1920' ? Number(state.lupa) / 100 : Math.min(1, w / width);
		frame2.classList.toggle('st-ramec-posun', m * width > w + 1);
		frame.style.width = width + 'px';
		frame.style.height = Math.round(h / m) + 'px';
		frame.style.left = Math.max(0, Math.round((w - width * m) / 2)) + 'px';
		frame.style.transform = m < 1 ? 'scale(' + m + ')' : '';
		if (scale) { scale.textContent = width + ' px' + (m < 1 ? ' · ' + Math.round(m * 100) + ' %' : ''); }
	}
	function refreshPreview() {
		if (state.upravaNaPlatne) { return; }
		if (previewPending) { previewPending = 'znovu'; return; }
		previewPending = true;
		const fresh = el('iframe', { class: 'st-nacita', title: T('Page preview'), src: D.nahled + '&t=' + Date.now() });
		previewSize(fresh);
		fresh.addEventListener('load', () => {
			const offset = preview && preview.contentWindow ? preview.contentWindow.scrollY : 0;
			try { fresh.contentWindow.scrollTo(0, offset); } catch (e) { /* nothing */ }
			preparePreview(fresh);
			if (preview) { preview.remove(); }
			fresh.classList.remove('st-nacita');
			preview = fresh;
			markInPreview(scrollToId !== null && scrollToId === state.vybrane);
			if (scrollToId !== state.vybrane || (fresh.contentDocument && fresh.contentDocument.querySelector('[data-ka-id="' + scrollToId + '"]'))) { scrollToId = null; }
			const retry = previewPending === 'znovu';
			previewPending = false;
			if (retry) { refreshPreview(); }
		});
		frame2.append(fresh);
	}

	function preparePreview(frame) {
		const doc = frame.contentDocument;
		if (!doc) { return; }
		doc.head.append(Object.assign(doc.createElement('style'), { textContent:
			'[data-ka-id]{cursor:default} .ka-st-hover{outline:1px dashed #ff4f2e!important;outline-offset:-1px} .ka-st-vybrany{outline:2px solid #ff4f2e!important;outline-offset:-2px}'
			+ '[contenteditable]{outline:2px solid #f79009!important;outline-offset:2px;cursor:text} .ka-upravit-zde,.cookies-lista,.cookies-znovu{display:none!important}'
			// 3.58 (B2): the formatting bar of a text edited on the canvas – the editor's own look, never the site's
			+ '#ka-st-format{position:absolute;z-index:2147483647;display:flex;gap:2px;margin:0;padding:3px;border-radius:7px;background:#121212;box-shadow:0 4px 14px rgb(0 0 0/.28);transform-origin:0 0}'
			+ '#ka-st-format[hidden]{display:none}#ka-st-format button{all:unset;box-sizing:border-box;min-width:28px;height:28px;padding:0 7px;border-radius:5px;color:#F6F4EE;font:600 14px/28px system-ui,sans-serif;text-align:center;cursor:pointer}'
			+ '#ka-st-format button:hover,#ka-st-format button:focus-visible{background:rgb(255 79 46/.3)}#ka-st-format [data-format=italic]{font-style:italic}#ka-st-format [data-format=mark]{color:#FF4F2E}' }));
		doc.addEventListener('click', (e) => {
			if (e.target.closest('[contenteditable]') || e.target.id === 'ka-st-uchyt' || e.target.closest('.ka-st-skryty-prvek button') || e.target.closest('#ka-st-format')) { return; }
			e.preventDefault();
			e.stopPropagation(); // page scripts do not run on the canvas (player, popups, sharing) – a click only selects
			if (state.umistovani) {
				// move by tapping (touch and mouse): the element lands before, after or inside the tapped element depending on where it was tapped
				state.tazeno = state.umistovani;
				const place = canvasSpot(doc, e);
				state.tazeno = null;
				showSpot(doc, null);
				if (place) { const what = state.umistovani; endPlacing(); dropAt(what, place); }
				return;
			}
			// a locked element ("Struktura → zámek", Structure → lock) cannot be selected on the canvas: the nearest unlocked ancestor gets the selection
			let t = e.target.closest('[data-ka-id]');
			while (t && t.hasAttribute('data-ka-zamek')) { t = t.parentElement && t.parentElement.closest('[data-ka-id]'); }
			selection(t ? t.getAttribute('data-ka-id') : null);
			// 3.23.1 (N-U13): with the panels folded into rails, the first element selected on the canvas opens Properties – it
			// shows where an element's settings are; later taps leave the panels as they are (a tap on the page closes them)
			if (t && state.vybrane && narrowLayout.matches && !state.vlastnostiUkazany) { state.vlastnostiUkazany = true; setPanel('pravy', false, true); }
		}, true);
		hiddenOnCanvas(doc);
		hiddenStrips(doc);
		doc.addEventListener('pointermove', (e) => {
			if (!state.umistovani) { return; }
			state.tazeno = state.umistovani;
			showSpot(doc, canvasSpot(doc, e));
			state.tazeno = null;
		});
		doc.addEventListener('mouseover', (e) => {
			doc.querySelectorAll('.ka-st-hover').forEach((x) => x.classList.remove('ka-st-hover'));
			const t = e.target.closest('[data-ka-id]');
			if (t) { t.classList.add('ka-st-hover'); }
		});
		doc.addEventListener('dblclick', (e) => { const t = e.target.closest('[data-ka-id]'); if (t && !t.hasAttribute('data-ka-zamek')) { editOnCanvas(t); } });
		doc.addEventListener('keydown', keys);
		doc.addEventListener('paste', onPaste);
		doc.addEventListener('pointerdown', () => setPanel('')); // a tap on the page closes a tablet panel (3.23, U15)
		canvasMenu(doc);
		doc.addEventListener('dragover', (e) => {
			if (!state.tazeno) { return; }
			const place = canvasSpot(doc, e);
			showSpot(doc, place);
			if (place) { e.preventDefault(); e.dataTransfer.dropEffect = state.tazeno.presun ? 'move' : 'copy'; }
		});
		doc.addEventListener('dragleave', (e) => { if (!e.relatedTarget) { showSpot(doc, null); } });
		doc.addEventListener('drop', (e) => {
			const place = state.tazeno && canvasSpot(doc, e);
			showSpot(doc, null);
			if (!place) { return; }
			e.preventDefault();
			dropAt(state.tazeno, place);
			state.tazeno = null;
		});
	}

	/** Elements hidden only in the editor (the eye in Structure) – they stay on the site; the state is not saved. */
	function hiddenOnCanvas(doc) {
		doc = doc || (preview && preview.contentDocument);
		if (!doc) { return; }
		let st = doc.getElementById('ka-st-skryte');
		if (!st) { st = Object.assign(doc.createElement('style'), { id: 'ka-st-skryte' }); doc.head.append(st); }
		st.textContent = Object.keys(state.skryte).filter((id) => state.skryte[id]).map((id) => '[data-ka-id="' + id + '"]{display:none!important}').join('');
	}

	/* ---------- 3.21 (U4): visibility per device – stored as the Display style „none“ at the breakpoint (zaklad, tablet, mobil), as before ---------- */

	const DEVICES = ['zaklad', 'tablet', 'mobil'];
	const DEVICE_ICONS = { zaklad: 'pocitac', tablet: 'tablet', mobil: 'mobil' };
	/** The display value an element gets on a device: its own, otherwise inherited from the larger screen (the renderer's media queries cascade the same way). */
	function deviceDisplay(p, bp) {
		const style = p.styl && !Array.isArray(p.styl) ? p.styl : {};
		for (const st of [bp, ...INHERITANCE[bp]]) { if (style[st] && style[st].zobrazeni !== undefined) { return style[st].zobrazeni; } }
		return '';
	}
	function hiddenOnDevice(p, bp) { return deviceDisplay(p, bp) === 'none'; }
	/**
	 * Shows or hides the element on one device only. The other devices keep what they showed before: where the cascade would
	 * change them, an own value is written (hidden = „none“, shown = the display the element had, e.g. flex of a container;
	 * without one „revert-layer“ – the element's own display from its base CSS, e.g. inline-flex of a button, not a forced block).
	 */
	function toggleDeviceVisibility(p, bp) {
		const before = Object.fromEntries(DEVICES.map((d) => [d, deviceDisplay(p, d)]));
		const shown = DEVICES.map((d) => before[d]).find((v) => v && v !== 'none') || 'revert-layer';
		applyChange(() => {
			p.styl = p.styl && !Array.isArray(p.styl) ? p.styl : {};
			const write = (d, hidden) => { p.styl[d] = Object.assign(p.styl[d] || {}, { zobrazeni: hidden ? 'none' : (before[d] && before[d] !== 'none' ? before[d] : shown) }); };
			if (p.styl[bp]) { delete p.styl[bp].zobrazeni; } // the own value goes first; the cascade decides, an own value only where it decides wrongly
			if (hiddenOnDevice(p, bp) === (before[bp] === 'none')) { write(bp, before[bp] !== 'none'); }
			DEVICES.filter((d) => d !== bp).forEach((d) => { if (hiddenOnDevice(p, d) !== (before[d] === 'none')) { write(d, before[d] === 'none'); } });
			DEVICES.forEach((d) => { if (p.styl[d] && !Object.keys(p.styl[d]).length) { delete p.styl[d]; } });
			if (!Object.keys(p.styl).length) { delete p.styl; }
		});
		hiddenStrips();
	}

	/** An element hidden on the current device is a dashed 24 px strip on the canvas (editor only): a click selects it, „show“ brings it back. */
	function hiddenStrips(doc) {
		doc = doc || (preview && preview.contentDocument);
		if (!doc || !doc.head) { return; }
		doc.querySelectorAll('.ka-st-skryty-prvek').forEach((x) => x.remove());
		if (!doc.getElementById('ka-st-pruhy')) {
			doc.head.append(Object.assign(doc.createElement('style'), { id: 'ka-st-pruhy', textContent:
				'.ka-st-skryty-prvek{display:flex!important;align-items:center;gap:6px;box-sizing:border-box;height:24px;margin:2px 0;padding:0 8px;border:1px dashed #ff4f2e;border-radius:4px;background:rgb(255 79 46 / .06);color:#ff4f2e;font:12px/1 system-ui,sans-serif;white-space:nowrap;overflow:hidden;cursor:pointer!important}'
				+ '.ka-st-skryty-prvek span{overflow:hidden;text-overflow:ellipsis}.ka-st-skryty-prvek button{flex:none;padding:0 6px;border:0;border-radius:3px;background:#ff4f2e;color:#fff;font:inherit;line-height:18px;cursor:pointer}' }));
		}
		const label = { zaklad: T('Hidden on desktop'), tablet: T('Hidden on tablet'), mobil: T('Hidden on phone') }[state.bp];
		(function walk(children) {
			children.forEach((p) => {
				if (!hiddenOnDevice(p, state.bp) || state.skryte[p.id]) { if (p.deti) { walk(p.deti); } return; }
				doc.querySelectorAll('[data-ka-id="' + p.id + '"]:not(.ka-st-skryty-prvek)').forEach((t) => {
					const strip = doc.createElement('div');
					strip.className = 'ka-st-skryty-prvek';
					strip.setAttribute('data-ka-id', p.id); // a click selects the hidden element; the handle and the outline sit on the strip
					strip.title = T('Only in the editor: on the website this element is left out on this device. Click to select it.');
					const name = doc.createElement('span');
					name.textContent = label + ' (' + labelText(p) + ') –';
					const button = doc.createElement('button');
					button.type = 'button';
					button.textContent = T('show');
					// the element as the build holds it now: after an undo the build is a new object and this $p a stale copy
					button.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); const n = find(p.id); if (n) { toggleDeviceVisibility(n.p, state.bp); } });
					strip.addEventListener('dblclick', (e) => e.stopPropagation());
					strip.append(name, button);
					t.before(strip);
				});
			});
		})(state.stavba.deti);
	}

	/** Structure (3.21, U4): the node of an element hidden on some device carries that device's icon. */
	function deviceMarks(p) {
		const hidden = DEVICES.filter((d) => hiddenOnDevice(p, d));
		return hidden.length ? el('span', { class: 'st-uzel-zarizeni', title: T('Hidden on: ') + hidden.map((d) => BP[d]).join(', ') }, hidden.map((d) => icon(DEVICE_ICONS[d]))) : null;
	}

	/** 3.21 (U4): one Visibility row in Advanced – the element shown or hidden per device; it writes the same style the two former checkboxes did. */
	function visibilityRow(p) {
		return el('div', { class: 'st-pole st-viditelnost' }, el('span', {}, T('Shown on')),
			el('span', { class: 'st-skupina', role: 'group', 'aria-label': T('Shown on') }, DEVICES.map((bp) => {
				const hidden = hiddenOnDevice(p, bp);
				const own = ((p.styl || {})[bp] || {}).zobrazeni === 'none';
				const title = (hidden ? T('Hidden on ') : T('Shown on ')) + BP[bp] + (hidden && !own ? ' ' + T('(inherited from the larger screen)') : '') + ' – ' + (hidden ? T('click to show') : T('click to hide'));
				return el('button', { type: 'button', 'data-bp': bp, 'aria-pressed': String(!hidden), title, 'aria-label': BP[bp] + ': ' + (hidden ? T('hidden') : T('shown')), onclick: () => toggleDeviceVisibility(p, bp) },
					icon(DEVICE_ICONS[bp]), el('span', {}, BP[bp]));
			})),
			el('small', { style: 'color:var(--text-slaby)' }, T('A hidden element is a dashed strip on the canvas; on the website it is left out on that device.')));
	}

	/* ---------- 3.21 (U3): where an element has its own style values – a dot on the device buttons, device icons and „×“ next to the fields ---------- */

	/** The storage key of a breakpoint in the edited state family ('' = plain, hover, aktivni): hover on the phone is hover_mobil. */
	function stateKey(bp, family) { return family ? family + (bp === 'zaklad' ? '' : '_' + bp) : bp; }
	/** How many own style values the selected element (or $p) has at a breakpoint, in all three state families. */
	function ownValuesOn(bp, p) {
		p = p || (state.vybrane && (find(state.vybrane) || {}).p);
		const style = p && p.styl && !Array.isArray(p.styl) ? p.styl : {};
		return ['', 'hover', 'aktivni'].reduce((n, f) => n + Object.keys(style[stateKey(bp, f)] || {}).length, 0);
	}
	/** The dot on a device button of the top bar: the selected element has own values on that (not current) breakpoint. */
	function deviceDot(bp) { return state.bp !== bp && ownValuesOn(bp) ? el('span', { class: 'st-tecka' }) : null; }
	function deviceTitle(bp) { const n = state.bp !== bp ? ownValuesOn(bp) : 0; return BP[bp] + (n ? ' – ' + T('own style values of the selected element here: ') + n : ''); }
	/** The dots and titles of the device buttons follow the selected element in place – the bar is not rebuilt under the cursor. */
	function updateDeviceDots() {
		if (!tabList) { return; }
		tabList.querySelectorAll('.st-skupina button[data-bp]').forEach((b) => {
			const dot = b.querySelector('.st-tecka');
			const wanted = deviceDot(b.dataset.bp);
			b.title = deviceTitle(b.dataset.bp);
			if (wanted && !dot) { b.append(wanted); } else if (!wanted && dot) { dot.remove(); }
		});
	}
	function switchDevice(bp) { state.bp = bp; frame2.dataset.bp = bp; previewSize(preview); redrawBar(); redrawPanels(); hiddenStrips(); }
	/** Next to a style field: device icons for the smaller breakpoints that override it (a click edits there) and „×“ clearing the value set here. */
	function fieldMarks(target, key, def, value, change) {
		const smaller = DEVICES.slice(DEVICES.indexOf(state.bp) + 1);
		const shown = (v) => (def.typ === 'vyber' && def.moznosti[v] ? T(def.moznosti[v]) : v);
		const marks = smaller.filter((bp) => (target.styl[stateKey(bp, state.stavPrvku)] || {})[key] !== undefined).map((bp) => {
			const t = T('Set on ') + BP[bp] + ': ' + shown(target.styl[stateKey(bp, state.stavPrvku)][key]);
			return el('button', { type: 'button', class: 'st-znacka-bp', title: t, 'aria-label': t, onclick: () => switchDevice(bp) }, icon(DEVICE_ICONS[bp]));
		});
		if (value !== '') { marks.push(el('button', { type: 'button', class: 'st-vynulovat', title: T('Reset – clear the value set here'), 'aria-label': T('Reset – clear the value set here') + ' (' + T(def.popisek) + ')', onclick: () => change('') }, '×')); }
		return marks.length ? el('span', { class: 'st-pole-znacky' }, marks) : null;
	}
	/**
	 * A style change with a history key does not rebuild the inspector (the focus stays in the field): the field's row updates
	 * itself – the „set here“ look and its marks; a reset also empties the field.
	 */
	function withFieldMarks(target, key, def, change) {
		const wrapped = (value) => {
			change(value);
			const input = right.querySelector('#st-v-' + key);
			const row = input && input.closest('.st-vlastnost');
			if (!row) { return; }
			if (value === '') {
				// a reset: the row is drawn anew – the inherited value in grey, no custom font size field, no colour swatch or inline
				// message left from the cleared value; the focus stays in the row (the „×“ that had it is gone)
				const focused = row.contains(document.activeElement);
				const fresh = styleControl(target, key, def, change);
				row.replaceWith(fresh);
				const again = focused && fresh.querySelector('#st-v-' + key);
				if (again) { again.focus(); }
				return;
			}
			const own = (target.styl[currentState()] || {})[key] ?? '';
			row.classList.toggle('nastaveno', own !== '');
			const name = row.querySelector('.st-vlastnost-nazev');
			const old = name && name.querySelector('.st-pole-znacky');
			if (old) { old.remove(); }
			const marks = name && fieldMarks(target, key, def, own, wrapped);
			if (marks) { name.append(marks); }
		};
		return wrapped;
	}

	/* ---------- dragging on the canvas: a new element, a ready-made section or moving the selected element ---------- */

	function startDrag(e, what) {
		hideSectionPreview();
		state.tazeno = what;
		e.dataTransfer.effectAllowed = what.presun ? 'move' : 'copy';
		e.dataTransfer.setData('text/plain', 'kaleta');
	}

	/** Move by tapping – a replacement for dragging on touch devices: select an element, tap „Přesunout“ (Move) and then the place. */
	function startPlacing(id) {
		if (!id) { return; }
		state.umistovani = { presun: id };
		document.body.classList.add('st-umistovani');
		setState(T('Tap the place on the page to move the element to (top or bottom part of an element = before or after, middle of a container = inside). Esc cancels.'));
	}

	function endPlacing() {
		state.umistovani = null;
		document.body.classList.remove('st-umistovani');
		setState('');
	}

	function endDrag() {
		state.tazeno = null;
		const doc = preview && preview.contentDocument;
		if (doc) { showSpot(doc, null); }
	}

	/**
	 * Where the element would land: {cil: id, kam: 'pred' | 'za' | 'dovnitr'}, or {koren: true} on an empty page. Sections only between sections;
	 * inside a container when the pointer is in its middle part (or it is empty); never a move into itself.
	 */
	function canvasSpot(doc, e) {
		const type = state.tazeno.novy || (state.tazeno.sekce ? 'sekce' : (find(state.tazeno.presun) || { p: {} }).p.typ);
		let node = e.target.closest ? e.target.closest('[data-ka-id]') : null;
		while (node && !find(node.getAttribute('data-ka-id'))) { node = node.parentElement && node.parentElement.closest('[data-ka-id]'); }
		if (!node) { return state.stavba.deti.length ? null : { koren: true }; }
		let n = find(node.getAttribute('data-ka-id'));
		if (type === 'sekce' || type === 'obsah') {
			while (n.rodic) { n = find(n.rodic.id); }
			node = doc.querySelector('[data-ka-id="' + n.p.id + '"]') || node;
		}
		const moving = state.tazeno.presun && find(state.tazeno.presun);
		if (moving && (moving.p.id === n.p.id || contains(moving.p, n.p.id))) { return null; }
		const r = node.getBoundingClientRect();
		const y = (e.clientY - r.top) / Math.max(1, r.height);
		const inside = type !== 'sekce' && type !== 'obsah' && TYPY[n.p.typ] && TYPY[n.p.typ].kontejner && (!n.p.deti.length || (y > 0.25 && y < 0.75));
		return { cil: n.p.id, kam: inside ? 'dovnitr' : (y < 0.5 ? 'pred' : 'za'), node };
	}

	/** A blue line (before / after) or a frame (inside) on the canvas. */
	function showSpot(doc, place) {
		let htmlTag = doc.getElementById('ka-st-misto');
		if (!place || !place.uzel) { if (htmlTag) { htmlTag.hidden = true; } return; }
		if (!htmlTag) {
			htmlTag = Object.assign(doc.createElement('div'), { id: 'ka-st-misto' });
			htmlTag.style.cssText = 'position:absolute;z-index:2147483646;pointer-events:none;border-radius:3px';
			doc.body.append(htmlTag);
		}
		const r = place.uzel.getBoundingClientRect();
		const x = r.left + doc.defaultView.scrollX;
		const y = r.top + doc.defaultView.scrollY;
		htmlTag.hidden = false;
		Object.assign(htmlTag.style, place.kam === 'dovnitr'
			? { left: x + 'px', top: y + 'px', width: r.width + 'px', height: r.height + 'px', background: 'rgb(255 79 46 / 0.08)', outline: '2px dashed #ff4f2e' }
			: { left: x + 'px', top: (place.kam === 'pred' ? y - 2 : y + r.height - 2) + 'px', width: r.width + 'px', height: '4px', background: '#ff4f2e', outline: 'none' });
	}

	function dropAt(what, place) {
		if (what.presun) {
			const n = find(what.presun);
			const target = !place.koren && find(place.cil);
			if (!n || !target) { return; }
			if (place.kam !== 'dovnitr' && !target.rodic && n.p.typ !== 'sekce' && n.p.typ !== 'obsah') {
				// an element moved between sections gets its own section
				applyChange(() => {
					n.pole.splice(n.i, 1);
					const c = find(place.cil);
					c.pole.splice(c.i + (place.kam === 'za' ? 1 : 0), 0, Object.assign(newElement('sekce'), { deti: [n.p] }));
				});
			} else {
				move(what.presun, place.cil, place.kam);
			}
			selection(what.presun);
			redrawPanels();
			return;
		}
		const embedUrl = (element, fromLibrary) => {
			// a lone element between sections gets its own section (as when inserted by tapping)
			const target = place.koren ? null : find(place.cil);
			const sectionGap = place.koren || (place.kam !== 'dovnitr' && !target.rodic);
			const inserting = sectionGap && element.typ !== 'sekce' && element.typ !== 'obsah' ? Object.assign(newElement('sekce'), { deti: [element] }) : element;
			applyChange(() => {
				if (place.koren) { state.stavba.deti.push(inserting); } else {
					const c = find(place.cil);
					if (place.kam === 'dovnitr') { c.p.deti.push(inserting); } else { c.pole.splice(c.i + (place.kam === 'za' ? 1 : 0), 0, inserting); }
				}
				if (fromLibrary) { demoteLibraryH1(inserting); }
			});
			selection(element.id);
			redrawPanels();
		};
		if (what.novy) { embedUrl(newElement(what.novy)); return; }
		if (what.vlastni) { embedUrl(withNewIds(what.vlastni)); return; }
		if (what.sekce === TITLE_SECTION && titleBand()) { showTitleBand(); return; }
		query(D.adresy.sekce + '&key=' + encodeURIComponent(what.sekce), { ok: 1 }).then((j) => {
			if (!j.ok) { setState(j.chyba, true); return; }
			D.tridy = j.tridy;
			embedUrl(j.prvek, true);
		});
	}

	function markInPreview(shift) {
		const doc = preview && preview.contentDocument;
		if (!doc) { return; }
		doc.querySelectorAll('.ka-st-vybrany').forEach((x) => x.classList.remove('ka-st-vybrany'));
		const t = state.vybrane && doc.querySelector('[data-ka-id="' + state.vybrane + '"]');
		let handle = doc.getElementById('ka-st-uchyt');
		if (t) {
			t.classList.add('ka-st-vybrany');
			if (shift) { t.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
			// handle at the top left: dragging it moves the selected element elsewhere on the page
			if (!handle) {
				handle = Object.assign(doc.createElement('div'), { id: 'ka-st-uchyt', draggable: true, title: T('Drag or tap to move') });
				handle.textContent = '⠿';
				handle.style.cssText = 'position:absolute;z-index:2147483647;display:grid;place-items:center;width:22px;height:22px;border-radius:4px;background:#ff4f2e;color:#fff;font:14px/1 system-ui;cursor:grab;user-select:none';
				handle.addEventListener('dragstart', (e) => startDrag(e, { presun: state.vybrane }));
				handle.addEventListener('dragend', endDrag);
				handle.addEventListener('click', (e) => { e.stopPropagation(); e.preventDefault(); startPlacing(state.vybrane); }, true);
				doc.body.append(handle);
			}
			// a component without its own wrapper has display: contents – it has no box, the outline is drawn around its content
			handle.style.display = t.hasAttribute('data-ka-zamek') ? 'none' : ''; // a locked element is not dragged
			let r = t.getBoundingClientRect();
			let outline = doc.getElementById('ka-st-obrys');
			if (doc.defaultView.getComputedStyle(t).display === 'contents') {
				const scope = doc.createRange();
				scope.selectNodeContents(t);
				r = scope.getBoundingClientRect();
				if (!outline) {
					outline = Object.assign(doc.createElement('div'), { id: 'ka-st-obrys' });
					outline.style.cssText = 'position:absolute;z-index:2147483646;pointer-events:none;outline:2px solid #ff4f2e;outline-offset:2px';
					doc.body.append(outline);
				}
				Object.assign(outline.style, { left: r.left + doc.defaultView.scrollX + 'px', top: r.top + doc.defaultView.scrollY + 'px', width: r.width + 'px', height: r.height + 'px' });
				outline.hidden = false;
			} else if (outline) {
				outline.hidden = true;
			}
			handle.hidden = false;
			handle.style.left = Math.max(0, r.left + doc.defaultView.scrollX) + 'px';
			handle.style.top = Math.max(0, r.top + doc.defaultView.scrollY - 24) + 'px';
		} else if (handle) {
			handle.hidden = true;
			const outline = doc.getElementById('ka-st-obrys');
			if (outline) { outline.hidden = true; }
		}
	}

	/** Double-click on a heading, text, button or reference: typing right on the canvas. */
	function editOnCanvas(node) {
		const n = find(node.getAttribute('data-ka-id'));
		if (!n || !['nadpis', 'text', 'tlacitko', 'citat'].includes(n.p.typ)) { return; }
		// in a collection the canvas shows the item's substituted value – editing would overwrite the {{placeholder}}; the text is changed in the Content panel
		if (elementCollection(n.p.id) && JSON.stringify(n.p.obsah).includes('{{')) { selection(n.p.id); setState(T('Edit text with collection {{tags}} in the Content panel.')); return; }
		const target = n.p.typ === 'citat' ? node.querySelector('p') : node;
		if (!target) { return; }
		state.upravaNaPlatne = true;
		// 3.56: the HTML and the texts with a no-break space before editing – an untouched text keeps its no-break spaces
		const before = target.innerHTML.trim();
		const kept = window.kaletaTextyMezer ? window.kaletaTextyMezer(target) : null;
		const changedBefore = state.zmeny; // typing shows the draft state at once (syncInspector); no real change gives it back
		target.contentEditable = n.p.typ === 'tlacitko' ? 'plaintext-only' : 'true';
		target.focus();
		// 3.23.1 (N-U1): a paste on the canvas goes through the same cleanup as the panel editor (image/editor.js) – Word's list
		// paragraphs become lists, its fonts and colours are dropped; a heading, a button and a quote take plain text only
		const paste = (e) => {
			const transfer = e.clipboardData;
			if (!transfer) { return; }
			const html = n.p.typ === 'text' && window.kaletaCistiHtml ? transfer.getData('text/html') : '';
			const plain = transfer.getData('text/plain');
			const doc = target.ownerDocument;
			e.preventDefault();
			if (html) { doc.execCommand('insertHTML', false, window.kaletaCistiHtml(html, 'paste')); return; }
			if (plain) { doc.execCommand('insertText', false, n.p.typ === 'text' ? plain : plain.replace(/\s+/g, ' ').trim()); }
		};
		target.addEventListener('paste', paste);
		// 3.58 (B2): bold, italic, link and remove formatting over a selection (a heading also highlights); a button stays plain text
		const bar = n.p.typ === 'tlacitko' ? null : canvasFormatBar(target, n.p.typ);
		const done = () => {
			if (state.dialogNaPlatne) { return; } // the link dialog took the focus – the edit goes on when it closes
			target.removeEventListener('blur', done);
			target.removeEventListener('paste', paste);
			target.removeAttribute('contenteditable');
			if (bar) { bar.end(); }
			state.upravaNaPlatne = false;
			const field = { nadpis: 'text', text: 'html', tlacitko: 'text', citat: 'text' }[n.p.typ];
			const typed = target.innerHTML.trim();
			// nothing typed: the stored value stays as it is (a double-click and a click away change nothing, 3.56 review 2)
			const value = n.p.typ === 'tlacitko' ? target.textContent.trim() : (typed === before || typed === n.p.obsah[field] ? n.p.obsah[field] : canvasHtml(target, kept));
			// nothing changed (a paste of the same text too): the "Editing on the canvas…" status goes as well (3.23.1)
			if (value !== n.p.obsah[field]) { applyChange(() => { n.p.obsah[field] = value; }); } else { state.zmeny = changedBefore; redrawBar(); refreshPreview(); setState(state.zmeny ? T('Draft in progress') : T('Publikováno')); }
		};
		target.addEventListener('blur', done);
		// 3.6 (UXA-14): the inspector and the top bar follow the typing; the build itself changes once, when editing ends (done)
		target.addEventListener('input', () => {
			const key = { nadpis: 'text', text: 'html', tlacitko: 'text', citat: 'text' }[n.p.typ];
			syncInspector(n.p.id, key, n.p.typ === 'tlacitko' ? target.textContent.trim() : target.innerHTML.trim());
		});
		target.addEventListener('keydown', (e) => {
			// Ctrl/⌘+B, I, K format as the bar does; Escape closes the bar first, the edit second
			if (bar && (e.ctrlKey || e.metaKey) && !e.altKey && ['b', 'i', 'k'].includes(e.key.toLowerCase())) { e.preventDefault(); bar.run({ b: 'bold', i: 'italic', k: 'link' }[e.key.toLowerCase()]); return; }
			if (e.key === 'Escape' && bar && bar.shown()) { e.preventDefault(); bar.hide(); return; }
			if (e.key === 'Escape' || (e.key === 'Enter' && n.p.typ !== 'text' && !e.shiftKey)) { e.preventDefault(); target.blur(); }
		});
	}

	/**
	 * 3.58 (B2): the formatting bar over a selection in a text edited on the canvas. It lives in the canvas document (a click in
	 * the editor around it would blur the text and end the edit), keeps the selection (mousedown does not take the focus),
	 * shows above a selection inside the edited element and keeps its size whatever the canvas zoom. What it inserts is saved
	 * through the same sanitizer as typed text (Build::inline / html on the server).
	 */
	function canvasFormatBar(target, type) {
		const doc = target.ownerDocument;
		const win = doc.defaultView;
		let bar = doc.getElementById('ka-st-format');
		if (!bar) {
			bar = doc.createElement('div');
			bar.id = 'ka-st-format';
			bar.setAttribute('role', 'toolbar');
			bar.setAttribute('aria-label', T('Text formatting'));
			doc.body.append(bar);
		}
		bar.textContent = '';
		const buttons = [['bold', 'B', T('Bold') + ' (Ctrl+B)'], ['italic', 'I', T('Italic') + ' (Ctrl+I)'], ['link', '🔗', T('Link') + ' (Ctrl+K)']]
			.concat(type === 'nadpis' ? [['mark', '●', T('Highlight in the accent colour')]] : [], [['clear', '⌫', T('Remove formatting')]]);
		buttons.forEach(([command, label, title]) => {
			const b = doc.createElement('button');
			b.type = 'button';
			b.textContent = label;
			b.title = title;
			b.setAttribute('aria-label', title);
			b.dataset.format = command;
			b.addEventListener('mousedown', (e) => { e.preventDefault(); }); // the text keeps the focus and the selection
			b.addEventListener('click', (e) => { e.preventDefault(); run(command); });
			bar.append(b);
		});
		bar.hidden = true;
		const selected = () => {
			const sel = doc.getSelection();
			return sel && sel.rangeCount && !sel.isCollapsed && target.contains(sel.anchorNode) && target.contains(sel.focusNode) ? sel.getRangeAt(0) : null;
		};
		const place = () => {
			const range = selected();
			if (!range || state.dialogNaPlatne) { bar.hidden = true; return; }
			const frame = win.frameElement;
			// the canvas is the page drawn at 1280 px and scaled down: the bar is scaled back up to stay readable
			const zoom = frame && frame.clientWidth ? frame.getBoundingClientRect().width / frame.clientWidth : 1;
			const scale = zoom > 0 ? 1 / zoom : 1;
			bar.style.transform = 'scale(' + scale + ')';
			bar.hidden = false;
			const r = range.getBoundingClientRect();
			const height = bar.offsetHeight * scale;
			const top = r.top - height - 8 < 0 ? r.bottom + 8 : r.top - height - 8;
			bar.style.top = Math.round(top + win.scrollY) + 'px';
			bar.style.left = Math.round(Math.max(4, Math.min(r.left, doc.documentElement.clientWidth - bar.offsetWidth * scale - 4)) + win.scrollX) + 'px';
		};
		const changed = () => { target.dispatchEvent(new Event('input', { bubbles: true })); place(); };
		const around = (node, tags) => { const el = node && (node.nodeType === 1 ? node : node.parentElement); const m = el && el.closest(tags); return m && target.contains(m) ? m : null; };
		const unwrap = (el) => { el.replaceWith(...el.childNodes); };
		function run(command) {
			const range = selected();
			if (!range) { return; }
			if (command === 'link') {
				if (!window.kaletaOdkazDialog) { return; }
				state.dialogNaPlatne = true;
				bar.hidden = true;
				window.kaletaOdkazDialog(doc, range, () => { win.focus(); target.focus(); }, () => { state.dialogNaPlatne = false; win.focus(); target.focus(); changed(); });
				return;
			}
			// the highlight, and bold in a heading (already bold to the browser, whose own command would turn it off): wrap or unwrap
			if (command === 'mark' || (command === 'bold' && type === 'nadpis')) {
				const tag = command === 'mark' ? 'mark' : 'strong';
				const m = around(range.commonAncestorContainer, command === 'mark' ? 'mark' : 'strong, b');
				if (m) { unwrap(m); } else {
					// wrapped through the DOM, so links, italics or a highlight inside the selection stay
					const el = doc.createElement(tag);
					el.append(range.extractContents());
					range.insertNode(el);
					const sel = doc.getSelection();
					const r = doc.createRange();
					r.selectNodeContents(el);
					sel.removeAllRanges();
					sel.addRange(r);
				}
			} else if (command === 'clear') {
				doc.execCommand('removeFormat', false, null);
				doc.execCommand('unlink', false, null);
				const sel = selected();
				if (sel) { target.querySelectorAll('mark').forEach((m) => { if (sel.intersectsNode(m)) { unwrap(m); } }); }
			} else {
				doc.execCommand(command, false, null);
			}
			changed();
		}
		const onSelection = () => { if (state.upravaNaPlatne) { place(); } };
		doc.addEventListener('selectionchange', onSelection);
		win.addEventListener('scroll', onSelection, { passive: true });
		return {
			run,
			shown: () => !bar.hidden,
			hide: () => { bar.hidden = true; },
			end: () => { bar.hidden = true; doc.removeEventListener('selectionchange', onSelection); win.removeEventListener('scroll', onSelection); },
		};
	}

	/**
	 * 3.56: the HTML of an element edited on the canvas, with the no-break spaces of the texts typed or pasted into turned into
	 * spaces – the editor's rule (window.kaletaMezery), on a copy; a text that has not changed since editing began ($kept)
	 * keeps its no-break spaces.
	 */
	function canvasHtml(target, kept) {
		if (!window.kaletaMezery) { return target.innerHTML.trim(); }
		const copy = target.cloneNode(true);
		window.kaletaMezery(copy, kept);
		return copy.innerHTML.trim();
	}

	/** Shows a value typed on the canvas in the inspector's field and the draft state in the top bar, before it is saved. */
	function syncInspector(id, key, value) {
		if (state.vybrane === id && state.pravo === 'obsah') {
			const box = right.querySelector('[data-pole="' + key + '"]');
			const surface = box && box.querySelector('.editor-plocha');
			const input = box && box.querySelector('input, textarea');
			// the rich-text field shows the typed HTML through the editor's cleanup (3.18.2, CodeQL #42); a space typed at the end arrives as &nbsp;
			if (surface) { if (window.kaletaZobrazCiste) { window.kaletaZobrazCiste(surface, value, true); } else { surface.textContent = ''; } } else if (input) { input.value = value.replace(/&nbsp;/g, '\u00a0'); }
		}
		if (!state.zmeny) { state.zmeny = true; redrawBar(); }
		setState(T('Editing on the canvas…'));
	}

	/* ---------- selection and tree edits ---------- */

	function selection(id) {
		state.vybrane = id && find(id) ? id : null;
		state.trida = null;
		state.posledniKlic = null;
		redrawPanels();
		markInPreview(true);
	}

	/**
	 * A ready-made section brings its own H1 (a hero). Placed below the first section of a page that already has an H1, its H1
	 * becomes an H2 (3.6) – one main heading per page; the pre-publish check would flag it otherwise.
	 */
	function demoteLibraryH1(element) {
		if (!D.stranka.nadpisy) { return; }
		let top = find(element.id);
		while (top && top.rodic) { top = find(top.rodic.id); }
		if (!top || top.pole !== state.stavba.deti || top.i === 0) { return; }
		const h1 = (list, inside) => list.flatMap((p) => [...(p.typ === 'nadpis' && p.znacka === 'h1' ? [[p, inside || p === element]] : []), ...h1(p.deti || [], inside || p === element)]);
		const all = h1(state.stavba.deti, false);
		if (!all.some(([, inside]) => !inside)) { return; } // the page has no H1 of its own – this one stays the main heading
		all.filter(([, inside]) => inside).forEach(([p]) => { p.znacka = 'h2'; });
	}

	function insert(element, fromLibrary) {
		if (root.dataset.panel === 'levy') { setPanel(''); } // a tablet: the Add panel steps aside so the inserted element is seen (3.23, U15)
		const v = state.vybrane && find(state.vybrane);
		applyChange(() => {
			if (!v && element.typ !== 'sekce' && element.typ !== 'obsah') {
				// sections are at the top level: a lone element gets its own section (page content in an envelope has its own wrapper)
				const section = newElement('sekce');
				section.deti.push(element);
				state.stavba.deti.push(section);
			} else if (v && TYPY[v.p.typ].kontejner && element.typ !== 'sekce') {
				v.p.deti.push(element);
			} else if (v) {
				if (element.typ === 'sekce' || element.typ === 'obsah') {
					// a section belongs at the top level – after the section containing the selected element
					let upper = v; while (upper.rodic) { upper = find(upper.rodic.id); }
					upper.pole.splice(upper.i + 1, 0, element);
				} else { v.pole.splice(v.i + 1, 0, element); }
			} else { state.stavba.deti.push(element); }
			if (fromLibrary) { demoteLibraryH1(element); }
			state.vybrane = element.id;
			scrollToId = element.id;
		});
		state.pravo = 'obsah';
		redrawPanels();
	}

	function remove(id) {
		const n = find(id);
		if (!n) { return; }
		applyChange(() => { n.pole.splice(n.i, 1); state.vybrane = n.rodic ? n.rodic.id : (n.pole[n.i] || n.pole[n.i - 1] || {}).id || null; });
	}
	function duplicate(id) {
		const n = find(id);
		if (!n) { return; }
		const copied = withNewIds(n.p);
		applyChange(() => { n.pole.splice(n.i + 1, 0, copied); state.vybrane = copied.id; scrollToId = copied.id; });
	}
	function offset(id, direction) {
		const n = find(id);
		if (!n || n.i + direction < 0 || n.i + direction >= n.pole.length) { return; }
		applyChange(() => { n.pole.splice(n.i, 1); n.pole.splice(n.i + direction, 0, n.p); });
	}
	function move(id, targetId, destination) {
		const n = find(id);
		const c = find(targetId);
		if (!n || !c || id === targetId || contains(n.p, targetId)) { return; }
		applyChange(() => {
			n.pole.splice(n.i, 1);
			const target = find(targetId);
			if (destination === 'dovnitr') { target.p.deti.push(n.p); } else { target.pole.splice(target.i + (destination === 'za' ? 1 : 0), 0, n.p); }
		});
	}

	/* ---------- clipboard (also between pages and between Kaleta sites) ---------- */

	// Within one site the copy lives in localStorage. For another Kaleta site the same element goes as text into the system
	// clipboard: an envelope {"kaleta":"elements",…} with its classes and components (Builder\ElementClipboard), which the
	// paste event of the other builder recognises and sends to its server.
	const CLIPBOARD_FORMAT = 'elements';
	function envelope(elements) {
		return query(D.adresy.balicek, { prvky: JSON.stringify(elements) })
			.then((j) => JSON.stringify(j.ok ? j.schranka : { kaleta: CLIPBOARD_FORMAT, v: 1, site: location.origin, elements, classes: [], components: [] }));
	}
	/** Writes a promised text into the system clipboard; Safari accepts a promise only through ClipboardItem. */
	function writeClipboard(text) {
		if (!navigator.clipboard) { return Promise.reject(new Error('clipboard')); }
		if (window.ClipboardItem) {
			try { return navigator.clipboard.write([new ClipboardItem({ 'text/plain': text.then((t) => new Blob([t], { type: 'text/plain' })) })]); } catch (e) { /* ClipboardItem without promises */ }
		}
		return text.then((t) => navigator.clipboard.writeText(t));
	}
	function copy() {
		const n = state.vybrane && find(state.vybrane);
		if (!n) { return; }
		try { localStorage.setItem('ka-stavitel-schranka', JSON.stringify(n.p)); } catch (e) { /* private mode */ }
		setState(T('Copied'));
		writeClipboard(envelope([n.p])).catch(() => setState(T('Copied within this site – for another Kaleta site use More actions → Copy for another Kaleta site.')));
	}
	/** The copy from this site (localStorage). */
	function pasteFromClipboard() {
		let p = null;
		try { p = JSON.parse(localStorage.getItem('ka-stavitel-schranka') || 'null'); } catch (e) { p = null; }
		if (p && TYPY[p.typ]) { insert(withNewIds(p)); return true; }
		return false;
	}
	/**
	 * Text from the system clipboard: an envelope from this or another Kaleta site; anything else is not for the editor.
	 * Every envelope goes through the server (N3182-2): any web page can put text claiming this site into the clipboard, so
	 * the claim is never trusted here – the server checks the elements, and keeps code elements only in an envelope this
	 * site signed when it was copied (Builder\ElementClipboard::signature).
	 */
	function pasteText(text) {
		let data = null;
		try { data = JSON.parse(text); } catch (e) { return false; }
		if (!data || data.kaleta !== CLIPBOARD_FORMAT || !Array.isArray(data.elements) || !data.elements.length) { return false; }
		const own = data.site === location.origin;
		setState(own ? T('Inserting elements…') : T('Inserting elements from another site…'));
		query(D.adresy.vlozeni, { schranka: text }).then((j) => {
			if (!j.ok) { setState(j.chyba || T('The elements could not be inserted.'), true); return; }
			D.tridy = j.tridy;
			setComponents(j.komponenty);
			insertAll(j.prvky);
			const notes = j.hlaseni || [];
			setState([own ? T('Inserted') : T('Inserted from %s.').replace('%s', String(data.site))].concat(notes).join(' '), notes.length > 0);
		});
		return true;
	}
	/** The first element goes where a new element goes (after the selection or into the container), the others follow it. */
	function insertAll(elements) {
		if (!elements.length) { return; }
		insert(elements[0]);
		elements.slice(1).forEach((p) => {
			const previous = state.vybrane && find(state.vybrane);
			if (!previous) { insert(p); return; }
			applyChange(() => { previous.pole.splice(previous.i + 1, 0, p); state.vybrane = p.id; scrollToId = p.id; });
		});
		redrawPanels();
	}
	/** Ctrl+V: the paste event brings the system clipboard; when none comes (nothing in it), the copy from this site is used. */
	function onPaste(e) {
		const v = e.target;
		if ((v && (v.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(v.tagName))) || document.querySelector('dialog[open]')) { return; }
		clearTimeout(state.vlozeni);
		const text = e.clipboardData ? e.clipboardData.getData('text/plain') : '';
		if (pasteText(text)) { e.preventDefault(); return; }
		pasteFromClipboard();
	}
	function copyDialog(id) {
		const n = find(id);
		if (!n) { return; }
		const area = el('textarea', { rows: 8, readonly: true, 'aria-label': T('Elements as text') });
		area.value = T('Preparing…');
		const copyButton = el('button', { type: 'button', class: 'st-tl st-tl-hlavni', disabled: true, onclick: () => {
			area.focus(); area.select();
			(navigator.clipboard ? navigator.clipboard.writeText(area.value) : Promise.reject()).then(() => { copyButton.textContent = T('Copied'); }, () => { document.execCommand('copy'); copyButton.textContent = T('Copied'); });
		} }, T('Copy'));
		envelope([n.p]).then((text) => { area.value = text; copyButton.disabled = false; area.focus(); area.select(); });
		const d = el('dialog', { class: 'st-dialog' },
			el('div', {}, el('h2', {}, T('Copy for another Kaleta site')),
				el('p', {}, T('The text carries the element with its classes and components. In the builder of the other site press Ctrl+V, or choose More actions → Paste from another Kaleta site.')), area),
			el('footer', {}, el('button', { type: 'button', class: 'st-tl', onclick: () => d.close() }, T('Close')), copyButton));
		d.addEventListener('close', () => d.remove());
		document.body.append(d);
		d.showModal();
	}
	function pasteDialog() {
		const area = el('textarea', { rows: 8, placeholder: '{"kaleta":"elements", …}', 'aria-label': T('Elements as text') });
		const note = el('p', { class: 'st-sdilet-chyba', hidden: true });
		const d = el('dialog', { class: 'st-dialog' },
			el('div', {}, el('h2', {}, T('Paste from another Kaleta site')),
				el('p', {}, T('Paste the text the builder of the other site copied (Ctrl+C on an element, or More actions → Copy for another Kaleta site).')), area, note),
			el('footer', {}, el('button', { type: 'button', class: 'st-tl', onclick: () => d.close() }, T('Close')),
				el('button', { type: 'button', class: 'st-tl st-tl-hlavni', onclick: () => {
					if (pasteText(area.value.trim())) { d.close(); return; }
					note.hidden = false;
					note.textContent = T('The text is not a copy of Kaleta elements.');
				} }, T('Insert'))));
		d.addEventListener('close', () => d.remove());
		document.body.append(d);
		d.showModal();
		area.focus();
	}

	/* ---------- 3.21: element menu, nesting path, keyboard moves, instant canvas text ---------- */

	// the style clipboard of the Style tab ("Copy style" / "Paste style"): the same browser key, so both places share it
	const STYLE_CLIPBOARD = 'ka-st-styl';
	function styleClipboard() { try { return JSON.parse(localStorage.getItem(STYLE_CLIPBOARD) || 'null'); } catch (e) { return null; } }
	/** Copies the style of an element (or a class record, without the own declarations of its states – only a class has them); the Style tab is redrawn, so its „Paste style“ is enabled at once. */
	function copyStyle(p) {
		try { localStorage.setItem(STYLE_CLIPBOARD, JSON.stringify({ styl: p.styl && !Array.isArray(p.styl) ? { ...p.styl, css: undefined } : {}, tridy: p.tridy || [] })); setState(T('Style copied.')); } catch (e) { return; /* private mode */ }
		redrawRight();
	}
	function pasteStyle(p) {
		const v = styleClipboard();
		if (!v) { return; }
		applyChange(() => { p.styl = clone(v.styl || {}); if (v.tridy && v.tridy.length) { p.tridy = v.tridy.slice(); } else { delete p.tridy; } });
		redrawRight();
	}
	/** Whether this site's element clipboard (Ctrl+C, localStorage) holds an element the builder knows. */
	function hasElementCopy() {
		try { const p = JSON.parse(localStorage.getItem('ka-stavitel-schranka') || 'null'); return !!(p && TYPY[p.typ]); } catch (e) { return false; }
	}

	/**
	 * U8 (3.21): the element menu – right-click on the canvas or a Structure row, Shift+F10 or the menu key on the selected
	 * element or a focused row. ARIA menu: arrows, Home and End move, Enter runs, Esc and a click outside close it.
	 * at = {x, y} in the builder window; fromTree = the focus returns to the Structure row afterwards.
	 */
	let elementMenu = null;
	function openElementMenu(id, at, fromTree) {
		const n = find(id);
		if (!n) { return; }
		if (state.vybrane !== id) { selection(id); }
		const p = n.p;
		const now = () => (find(id) || n).p; // an action runs on the element as the build holds it then (an undo or a reload replaces the objects)
		const back = () => {
			const row = fromTree && leftContent && leftContent.querySelector('[data-id="' + CSS.escape(state.vybrane || id) + '"]');
			if (row) { row.focus(); } else if (!fromTree && preview) { preview.focus(); }
		};
		const items = [
			[icon('kopie'), T('Duplicate'), 'Ctrl+D', true, () => duplicate(id)],
			[icon('smazat'), T('Delete'), 'Delete', true, () => remove(id)],
			[icon('schranka'), T('Copy'), 'Ctrl+C', true, () => copy()],
			[icon('schranka'), T('Paste'), 'Ctrl+V', hasElementCopy(), () => pasteFromClipboard()],
			[icon('kopie'), T('Copy style'), '', true, () => copyStyle(now())],
			[icon('kopie'), T('Paste style'), '', !!styleClipboard(), () => pasteStyle(now())],
			[icon('komponenta'), T('Save as component'), '', !!D.adresy.komponenta && p.typ !== 'komponenta', () => saveAsComponent(id)],
			[icon('rodic'), T('Select parent element'), 'Esc', !!n.rodic, () => selection(n.rodic.id)],
		];
		if (!elementMenu) {
			elementMenu = el('div', { id: 'st-kontext', class: 'st-vice st-kontext', popover: 'auto', role: 'menu', 'aria-label': T('Element actions') });
			elementMenu.addEventListener('keydown', elementMenuKeys);
			document.body.append(elementMenu);
		}
		if (elementMenu.matches(':popover-open')) { elementMenu.hidePopover(); }
		elementMenu.dataset.prvek = id;
		elementMenu.setAttribute('aria-label', T('Element actions') + ': ' + labelText(p));
		elementMenu.back = back;
		elementMenu.replaceChildren(...items.map(([ik, name, key, enabled, action]) => el('button', { type: 'button', role: 'menuitem', tabindex: '-1', 'aria-disabled': enabled ? null : 'true',
			onclick: () => {
				if (!enabled) { return; }
				elementMenu.hidePopover();
				action();
				if (fromTree) { setTimeout(back, 0); }
			} }, ik, el('span', {}, name), key ? el('kbd', {}, key.replace('Ctrl', /Mac|iPhone|iPad/.test(navigator.platform) ? '⌘' : 'Ctrl')) : null)));
		elementMenu.showPopover();
		elementMenu.openedAt = Date.now();
		// inside the window: to the left or above the pointer when there is no room
		const w = elementMenu.offsetWidth, h = elementMenu.offsetHeight;
		elementMenu.style.left = Math.max(8, Math.min(at.x, window.innerWidth - w - 8)) + 'px';
		elementMenu.style.top = Math.max(8, at.y + h > window.innerHeight - 8 ? at.y - h : at.y) + 'px';
		const first = elementMenu.querySelector('[role="menuitem"]:not([aria-disabled])');
		if (first) { first.focus(); }
	}
	function closeElementMenu() { if (elementMenu && elementMenu.matches(':popover-open')) { elementMenu.hidePopover(); } }
	function elementMenuKeys(e) {
		const all = Array.from(elementMenu.querySelectorAll('[role="menuitem"]'));
		const i = all.indexOf(document.activeElement);
		const go = (j) => { e.preventDefault(); all[(j + all.length) % all.length].focus(); };
		if (e.key === 'ArrowDown') { go(i + 1); } else if (e.key === 'ArrowUp') { go(i < 0 ? all.length - 1 : i - 1); } else if (e.key === 'Home') { go(0); } else if (e.key === 'End') { go(all.length - 1); }
		else if (e.key === 'Escape' || e.key === 'Tab') { e.preventDefault(); elementMenu.hidePopover(); elementMenu.back(); }
		e.stopPropagation(); // the builder's own keys (Esc = select the parent, Delete) do not run under the menu
	}
	/** A point on the canvas (iframe coordinates) in the builder window: the iframe is scaled down to fit. */
	function canvasPoint(x, y) {
		const r = preview.getBoundingClientRect();
		const m = r.width / Math.max(1, preview.offsetWidth);
		return { x: r.left + x * m, y: r.top + y * m };
	}
	/** Right-click on the canvas (called from preparePreview): the element under the pointer – the nearest unlocked one – gets the menu. */
	function canvasMenu(doc) {
		doc.addEventListener('contextmenu', (e) => {
			if (e.target.closest('[contenteditable]') || state.umistovani) { return; } // the browser's own menu while typing on the canvas
			// opened by Shift+F10 or the menu key a moment ago (the browser follows the key with this event); a right-click while
			// the menu is open moves it to the element under the pointer – a click in the canvas iframe does not close a popover
			if (elementMenu && elementMenu.matches(':popover-open') && Date.now() - (elementMenu.openedAt || 0) < 400) { e.preventDefault(); return; }
			let t = e.target.closest('[data-ka-id]');
			while (t && t.hasAttribute('data-ka-zamek')) { t = t.parentElement && t.parentElement.closest('[data-ka-id]'); }
			if (!t || !find(t.getAttribute('data-ka-id'))) { return; }
			e.preventDefault();
			openElementMenu(t.getAttribute('data-ka-id'), canvasPoint(e.clientX, e.clientY), false);
		});
		doc.addEventListener('pointerdown', (e) => { if (e.button !== 2) { closeElementMenu(); } }); // a click on the canvas is outside the menu too
	}
	/** The menu from the keyboard on the selected element: below its top left corner on the canvas. */
	function selectedMenu() {
		const doc = preview && preview.contentDocument;
		const t = doc && doc.querySelector('[data-ka-id="' + state.vybrane + '"]');
		const r = t ? t.getBoundingClientRect() : { left: 0, top: 0 };
		const at = preview ? canvasPoint(Math.max(0, r.left), Math.max(0, r.top)) : { x: 100, y: 100 };
		openElementMenu(state.vybrane, { x: at.x + 8, y: at.y + 8 }, false);
	}
	/** Structure rows (listeners on the left panel, capture): the menu by right-click and Shift+F10, Alt+arrows move the row's element. */
	function treeShortcuts(e) {
		const row = e.target.closest && e.target.closest('.st-uzel[data-id]');
		if (!row || (e.type !== 'contextmenu' && e.target !== row)) { return; }
		const id = row.dataset.id;
		if (e.type === 'contextmenu') {
			e.preventDefault();
			if (elementMenu && elementMenu.matches(':popover-open') && elementMenu.dataset.prvek === id) { return; } // opened by Shift+F10 a moment ago
			const r = row.getBoundingClientRect();
			openElementMenu(id, e.clientX || e.clientY ? { x: e.clientX, y: e.clientY } : { x: r.left + 24, y: r.bottom }, true);
			return;
		}
		if (e.key === 'ContextMenu' || (e.shiftKey && e.key === 'F10')) {
			e.preventDefault(); e.stopPropagation();
			const r = row.getBoundingClientRect();
			openElementMenu(id, { x: r.left + 24, y: r.bottom }, true);
		} else if (e.altKey && !e.ctrlKey && !e.metaKey && /^Arrow(Up|Down|Left|Right)$/.test(e.key)) {
			e.preventDefault(); e.stopPropagation(); // not the tree's own arrow keys
			if (state.vybrane !== id) { selection(id); }
			nudge(id, e.key);
			const again = leftContent && leftContent.querySelector('[data-id="' + CSS.escape(id) + '"]');
			if (again) { again.focus(); }
		}
	}

	/**
	 * U18 (3.21): Alt+↑/↓ moves the element among its siblings (the Up / Down buttons), Alt+← moves it out of its parent (after it),
	 * Alt+→ into the container just before it. An element moved out of a top-level section gets a section of its own.
	 */
	function nudge(id, key) {
		const n = find(id);
		if (!n) { return; }
		const place = () => { const m = find(id); return m ? [m.rodic ? m.rodic.id : '', m.i] : null; };
		const before = place();
		nudgeOnce(n, id, key);
		if (JSON.stringify(place()) !== JSON.stringify(before)) { announceMove(id); }
	}
	/** 3.23.1 (N-U15): where a keyboard move put the element, for a screen reader – "Moved after Heading: Delivery." */
	function announceMove(id) {
		const n = find(id);
		if (!n) { return; }
		const previous = n.pole[n.i - 1];
		announce(previous ? T('Moved after %s.').replace('%s', labelText(previous))
			: n.rodic ? T('Moved to the start of %s.').replace('%s', labelText(n.rodic)) : T('Moved to the start of the page.'));
	}
	let announcer = null;
	function announce(message) {
		if (!announcer) { announcer = el('div', { class: 'st-ohlas', 'aria-live': 'polite' }); document.body.append(announcer); }
		announcer.textContent = '';
		setTimeout(() => { announcer.textContent = message; }, 50); // emptied first, so the same message twice is read twice
	}
	function nudgeOnce(n, id, key) {
		if (key === 'ArrowUp' || key === 'ArrowDown') { offset(id, key === 'ArrowUp' ? -1 : 1); return; }
		const top = n.p.typ === 'sekce' || n.p.typ === 'obsah';
		if (key === 'ArrowLeft') {
			if (!n.rodic) { return; }
			if (find(n.rodic.id).rodic || top) { move(id, n.rodic.id, 'za'); return; }
			const parentId = n.rodic.id;
			applyChange(() => { n.pole.splice(n.i, 1); const c = find(parentId); c.pole.splice(c.i + 1, 0, Object.assign(newElement('sekce'), { deti: [n.p] })); });
			return;
		}
		const before = n.pole[n.i - 1];
		if (top || !before || !TYPY[before.typ] || !TYPY[before.typ].kontejner || !Array.isArray(before.deti)) { setState(T('There is no container just before this element to move it into.')); return; }
		state.sbalene[before.id] = false;
		move(id, before.id, 'dovnitr');
	}

	/** U8 (3.21): the nesting path under the panel header – Section › Grid › Container › Heading; every ancestor selects itself. */
	function breadcrumb(id) {
		const chain = [];
		for (let n = find(id); n; n = n.rodic ? find(n.rodic.id) : null) { chain.unshift(n.p); }
		if (chain.length < 2) { return null; }
		const name = (p) => p.popis || (TYPY[p.typ] || { nazev: p.typ }).nazev;
		// a long chain keeps its ends: the first ancestor, … (shows the rest), the two closest ancestors and the element
		const folded = chain.length > 4 && state.celaCesta !== id ? chain.slice(1, -3) : []; // unfolded for this element only
		const items = [];
		chain.forEach((p, i) => {
			if (folded.includes(p)) {
				if (p === folded[0]) { items.push(el('li', {}, el('button', { type: 'button', class: 'st-cesta-vice', title: folded.map(name).join(' › '), 'aria-label': T('Show the whole path'), onclick: () => { state.celaCesta = id; redrawRight(); } }, '…'))); }
				return;
			}
			items.push(el('li', {}, i === chain.length - 1
				? el('span', { 'aria-current': 'true', title: labelText(p) }, name(p))
				: el('button', { type: 'button', title: labelText(p), onclick: () => selection(p.id) }, name(p))));
		});
		return el('nav', { class: 'st-cesta', 'aria-label': T('Element path') }, el('ol', {}, items));
	}

	/**
	 * U16 (3.21): typing in the Content panel shows on the canvas at once; the full re-render after the save comes later, as
	 * before. Only text goes to the canvas: the value is parsed in an inert document and rebuilt from a short list of tags
	 * without attributes (paragraphs, line breaks, bold, italic) – anything else (links, lists, collection {{tags}}) waits
	 * for the re-render from the server.
	 */
	const FAST_TEXT = { nadpis: 'text', tlacitko: 'text', text: 'html' };
	const FAST_TAGS = ['P', 'BR', 'STRONG', 'EM', 'B', 'I', 'U'];
	function fastCanvasText(p, key, value) {
		const doc = preview && preview.contentDocument;
		if (FAST_TEXT[p.typ] !== key || typeof value !== 'string' || value.includes('{{') || state.upravaNaPlatne || !doc) { return; }
		// the element itself, never the dashed strip of an element hidden on this device (it carries the same data-ka-id, 3.21 U4);
		// every copy of it (a card template in a collection list repeats it)
		const nodes = Array.from(doc.querySelectorAll('[data-ka-id="' + p.id + '"]:not(.ka-st-skryty-prvek)'));
		if (!nodes.length || nodes.some((node) => node.querySelector('[data-ka-id]'))) { return; }
		if (p.typ === 'tlacitko') {
			// a button: its text node only (an icon stays); a typed tag is dropped by the server, so it waits for the re-render
			if (/[<>]/.test(value)) { return; }
			nodes.forEach((node) => { const textNode = Array.from(node.childNodes).find((x) => x.nodeType === 3); if (textNode) { textNode.data = value.trim(); } });
			return;
		}
		const source = inert.createElement('div');
		source.innerHTML = value;
		const copyNodes = (from, to) => Array.from(from.childNodes).every((x) => {
			if (x.nodeType === 3) { to.append(doc.createTextNode(x.data)); return true; }
			if (x.nodeType !== 1 || !FAST_TAGS.includes(x.tagName) || x.attributes.length) { return false; }
			const copied = doc.createElement(x.tagName.toLowerCase());
			to.append(copied);
			return copyNodes(x, copied);
		});
		const result = doc.createDocumentFragment();
		if (copyNodes(source, result)) { nodes.forEach((node) => node.replaceChildren(result.cloneNode(true))); markInPreview(false); }
	}

	/* ---------- keys ---------- */

	function keys(e) {
		const v = e.target;
		// 3.23 (U15): on a tablet Esc closes the open panel first – also from a field inside it – and the focus returns to its rail button
		if (e.key === 'Escape' && root.dataset.panel && narrowLayout.matches && !document.querySelector('dialog[open], .st-vice:popover-open, .st-kontext:popover-open')) { e.preventDefault(); setPanel('', true); return; }
		const typing = v.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(v.tagName);
		const mod = e.ctrlKey || e.metaKey;
		if (mod && e.key.toLowerCase() === 's') { e.preventDefault(); save(); return; }
		// 4.3: Ctrl/⌘+K on the canvas opens the palette (outside it image/admin.js does); in a text being edited there it is a link
		if (mod && !e.altKey && e.key.toLowerCase() === 'k' && v.ownerDocument !== document && !v.isContentEditable && !document.querySelector('dialog:modal')) {
			const opener = tabList.querySelector('[data-paleta]');
			if (opener) { e.preventDefault(); opener.click(); }
			return;
		}
		if (typing || document.querySelector('dialog[open], .st-vice:popover-open')) { return; } // in an open dialog or menu the keys (Esc) belong to them
		// selected text is copied as text, not as an element
		const marked = String(window.getSelection() || '') || (preview && preview.contentWindow ? String(preview.contentWindow.getSelection() || '') : '');
		if (mod && e.key.toLowerCase() === 'c' && marked) { return; }
		if (mod && e.key.toLowerCase() === 'z') { e.preventDefault(); if (e.shiftKey) { forward(); } else { back(); } }
		else if (mod && e.key.toLowerCase() === 'y') { e.preventDefault(); forward(); }
		else if (mod && e.key.toLowerCase() === 'd' && state.vybrane) { e.preventDefault(); duplicate(state.vybrane); }
		else if (mod && e.key.toLowerCase() === 'c' && state.vybrane) { copy(); }
		else if (mod && e.key.toLowerCase() === 'v') { clearTimeout(state.vlozeni); state.vlozeni = setTimeout(pasteFromClipboard, 250); } // the paste event (onPaste) comes first when the system clipboard has text
		else if ((e.key === 'Delete' || e.key === 'Backspace') && state.vybrane) { e.preventDefault(); remove(state.vybrane); }
		else if ((e.key === 'ContextMenu' || (e.shiftKey && e.key === 'F10')) && state.vybrane) { e.preventDefault(); selectedMenu(); }
		else if (e.altKey && !mod && /^Arrow(Up|Down|Left|Right)$/.test(e.key) && state.vybrane) { e.preventDefault(); nudge(state.vybrane, e.key); }
		else if (e.key === '?' && !mod) { e.preventDefault(); hint(); }
		else if (e.key === 'Escape' && state.umistovani) { const doc = preview && preview.contentDocument; if (doc) { showSpot(doc, null); } endPlacing(); }
		else if (e.key === 'Escape' && state.vybrane) { const n = find(state.vybrane); selection(n && n.rodic ? n.rodic.id : null); }
	}

	/* ---------- top bar ---------- */

	let tabList, stateText;
	function setState(message, error, link) {
		if (!stateText) { return; }
		stateText.replaceChildren(message, link ? el('a', { href: link.adresa, target: '_blank', rel: 'noopener' }, ' ' + link.text) : '');
		stateText.classList.toggle('chyba', !!error);
	}

	function createBar() {
		stateText = el('span', { class: 'st-stav', role: 'status' }, state.zmeny ? T('Draft in progress') : T('Publikováno'));
		tabList = el('header', { class: 'st-lista' });
		root.append(tabList);
		redrawBar();
	}
	let barLook = '';
	let draftBy = null;
	function redrawBar() {
		// the bar is rebuilt only when what it shows changes – re-rendering under the cursor would "swallow" a click in progress
		const look = [state.zmeny, state.bp, state.lupa, state.zpet.length > 0 || !!wrongTime(), state.vpred.length > 0, D.stranka.publikovana, D.stranka.zobrazena, openComments().length, !!D.stranka.koncept, D.vzhled.koncept].join();
		updateDeviceDots();
		if (look === barLook && tabList.childElementCount) { return; }
		if (state.stisk && tabList.childElementCount) { return; } // 4.3: a press that ends an edit on the canvas – rebuilt when it is released, so that the click lands
		barLook = look;
		const bpTl = Object.entries({ zaklad: 'pocitac', tablet: 'tablet', mobil: 'mobil' }).map(([bp, ik]) =>
			el('button', { type: 'button', 'data-bp': bp, title: deviceTitle(bp), 'aria-label': BP[bp], 'aria-pressed': String(state.bp === bp), onclick: () => switchDevice(bp) }, icon(ik), deviceDot(bp)));
		tabList.replaceChildren(...[
			el('a', { class: 'st-tl', href: D.zpet.adresa, title: D.zpet.text, onclick: (e) => {
				// 4.3: an unsaved change is saved first; after a failed save the next click goes, with the browser's own question
				if (stayed || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || !(rejectInvalid() || state.uklada || wrongTime())) { return; }
				e.preventDefault();
				leave(() => { location.href = D.zpet.adresa; });
			} }, icon('rodic'), el('span', { class: 'st-text' }, D.zpet.text)),
			// a short status chip (3.6): the whole sentence is its tooltip, so the bar keeps one line at 1440 px
			// 3.24 (N-U6): next to the chip, who made the draft and when – the server's sentence ("Draft by Jana, 21:05"); a save updates it in place
			(draftBy = state.zmeny && D.stranka.koncept ? el('small', { class: 'st-koncept-kdo', 'data-draft-by': '', title: D.stranka.koncept }, D.stranka.koncept) : null,
			el('div', { class: 'st-nazev' }, el('h1', {}, document.getElementById('paleta') // 4.3: the title opens the palette (image/admin.js, [data-paleta])
				? el('button', { type: 'button', class: 'st-titulek', 'data-paleta': '', 'aria-haspopup': 'dialog', title: T('Go to another page (Ctrl+K)') }, el('span', {}, D.stranka.titulek), icon('dolu')) : D.stranka.titulek), el('div', { class: 'st-cip-radek' }, D.stranka.poPublikovani && !D.stranka.zobrazena
				? el('small', { class: 'st-cip st-skryta', title: T('Hidden until you publish – then it goes on the site') }, T('Hidden until published'))
				: el('small', { class: 'st-cip' + (state.zmeny ? ' st-cip-koncept' : ''), title: state.zmeny ? T('draft in progress – visitors see the published version') + (D.stranka.koncept ? ' · ' + D.stranka.koncept : '') : T('no changes against the live site') },
					state.zmeny ? T('Unpublished draft') : T('Live')),
				// 4.1.7: the canvas is drawn with the draft look, visitors still have the published one
				D.vzhled.koncept ? el('a', { class: 'st-cip st-cip-koncept', href: D.vzhled.adresa, target: '_blank', rel: 'noopener', 'data-draft-look': '',
					title: T('The canvas shows the unpublished look (colours, fonts). Visitors see it after you publish the look in Site appearance.') }, T('Draft look')) : null,
				draftBy))),
			el('div', { class: 'st-skupina', role: 'group', 'aria-label': T('Zařízení') }, bpTl),
			el('select', { class: 'st-lupa', 'aria-label': T('Preview size'), title: T('Preview size'), onchange: (e) => { state.lupa = e.target.value; previewSize(preview); } },
				[['', T('Fit')], ['1920', T('Wide monitor (1920 px)')], ['100', '100 %'], ['75', '75 %'], ['50', '50 %']].map(([k, n]) => el('option', { value: k, selected: state.lupa === k }, n))),
			el('div', { class: 'st-skupina', role: 'group', 'aria-label': T('History') },
				el('button', { type: 'button', title: T('Undo (Ctrl+Z)'), disabled: !state.zpet.length && !wrongTime(), onclick: back }, icon('zpet')),
				el('button', { type: 'button', title: T('Redo (Ctrl+Shift+Z)'), disabled: !state.vpred.length, onclick: forward }, icon('vpred'))),
			stateText,
			...barMenu(),
			el('a', { class: 'st-tl', href: D.stranka.adresa, target: '_blank', rel: 'noopener', title: T('Open the published page – the draft preview is under ⋯ → Share') }, icon('oko')),
			el('button', { type: 'button', class: 'st-tl', title: T('Help and keyboard shortcuts (?)'), 'aria-label': T('Help'), onclick: hint }, icon('napoveda')),
			D.stranka.publikovana && state.zmeny ? el('button', { type: 'button', class: 'st-tl', onclick: discard }, T('Discard changes')) : null,
			el('button', { type: 'button', class: 'st-tl st-tl-hlavni', disabled: (!state.zmeny && D.stranka.publikovana) || D.stranka.smiPublikovat === false,
				title: D.stranka.smiPublikovat === false ? T('Only an editor or administrator can publish. Your changes stay saved as a draft.')
					: (!state.zmeny && D.stranka.publikovana ? T('Nothing to publish – all changes are live') : null), onclick: publishAfterCheck }, T('Publish')),
		].filter(Boolean));
	}

	/** Whether the canvas shows the draft look – the server says it with every answer that can change it (4.1.7). */
	function noteLook(j) {
		if (typeof j.vzhledKoncept === 'boolean') { D.vzhled.koncept = j.vzhledKoncept; redrawBar(); }
	}

	/** Versions, Share and Comments in the "⋯" menu of the top bar (3.6); the button shows the number of open comments. */
	function barMenu() {
		const open = openComments().length;
		const items = [
			[icon('verze'), T('Versions'), T('Draft history and published versions'), versionsDialog],
			D.adresy.sdilet ? [icon('sdilet'), T('Share'), T('Share a link to the draft preview'), shareDialog] : null,
			D.komentare || D.tym ? [icon('komentar'), T('Comments') + (open ? ' (' + open + ')' : ''), D.tym ? T('Comments of the team and of people with a preview link') : T('Comments from people with a preview link'), commentsDialog] : null,
		].filter(Boolean);
		const menu = el('div', { id: 'st-lista-vice', class: 'st-vice', popover: 'auto' },
			items.map(([ik, name, description, action]) => el('button', { type: 'button', title: description, onclick: () => { menu.hidePopover(); action(); } }, ik, el('span', {}, name))));
		const button = el('button', { type: 'button', class: 'st-tl st-lista-vice', popovertarget: 'st-lista-vice', title: T('Versions, sharing and comments'), 'aria-label': T('Versions, sharing and comments') + (open ? ' (' + open + ')' : '') },
			icon('vice'), open ? el('span', { class: 'st-pocet' }, String(open)) : null);
		menu.addEventListener('toggle', (e) => {
			if (e.newState !== 'open') { return; }
			const r = button.getBoundingClientRect();
			menu.style.top = (r.bottom + 4) + 'px';
			menu.style.left = Math.max(8, r.right - menu.offsetWidth) + 'px';
		});
		return [button, menu];
	}

	/** What the page lacks for a visitor or a search engine: buttons without a link, images without a file or description, the heading outline. */
	function check() {
		const findings = [];
		const headings = [];
		const tags = (x) => typeof x === 'string' && x.includes('{{');
		(function walk(children, inComponent) {
			children.forEach((p) => {
				const o = p.obsah || {};
				if (p.typ === 'tlacitko' && (!o.odkaz || o.odkaz === '#')) { findings.push([p.id, T('The button “%s” leads nowhere – add a link.').replace('%s', o.text || '')]); }
				if (p.typ === 'obrazek' && !o.src) { findings.push([p.id, T('No image selected – it will not appear on the site.')]); }
				if (p.typ === 'obrazek' && o.src && o.dekorativni === true && o.odkaz) { findings.push([p.id, T('A linked image needs a description – the link has no name otherwise. Turn off Decorative image and describe where it leads.')]); }
				if (p.typ === 'obrazek' && o.src && o.dekorativni !== true && !o.alt && !tags(o.src)) { findings.push([p.id, T('The image has no description for blind visitors (alt).')]); }
				const level = p.typ === 'nadpis' && /^h([1-6])$/.exec(p.znacka || 'h2'); // a heading with the p tag (big number, label) is not in the outline
				if (level) { headings.push([p.id, Number(level[1]), text(o.text)]); }
				if (p.deti) { walk(p.deti, inComponent); }
			});
		})(state.stavba.deti);
		findings.push(...contrastCheck());
		if (D.stranka.nadpisy) {
			const h1 = headings.filter((n) => n[1] === 1);
			if (!h1.length) { findings.push([headings[0] ? headings[0][0] : null, T('The page has no main heading (h1) – search engines and screen readers use it to tell what the page is about.')]); }
			// "Fix it" (3.6): every H1 after the first becomes an H2
			if (h1.length > 1) { findings.push([h1[1][0], T('The page has more than one main heading (h1) – keep just one.'), () => h1.slice(1).forEach(([id]) => { const n = find(id); if (n) { n.p.znacka = 'h2'; } })]); }
			headings.forEach((n, i) => {
				if (i > 0 && n[1] > headings[i - 1][1] + 1) {
					// a Collection list item heading holds {{tokens}} – named for what it is (3.11)
					findings.push([n[0], (n[2].includes('{{') ? T('The item heading of a Collection list skips a level (h%d → h%d).') : T('The heading “%s” skips a level (h%d → h%d).').replace('%s', n[2].slice(0, 40)))
						.replace('%d', headings[i - 1][1]).replace('%d', n[1])]);
				}
			});
		}
		// sample content from the starter site or a template (3.11, found by the server): its summary first, the elements
		// after the other findings, so a finding with "Fix it" is never pushed out of the list
		const fromServer = (list) => list.filter((f) => !f.id || find(f.id)).map((f) => [f.id, f.zprava]);
		const sample = fromServer(state.vzory);
		return [...fromServer(state.prijemci), ...sample.slice(0, 1), ...findings, ...sample.slice(1)];
	}
	/**
	 * Text contrast on the canvas (WCAG AA: 4.5 : 1, large text 3 : 1): the text color against the first opaque surface below it.
	 * The browser converts colors (oklch and color-mix too) via a drawing canvas; an element on a background image is not evaluated.
	 */
	function contrastCheck() {
		const doc = preview && preview.contentDocument;
		if (!doc) { return []; }
		const c = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
		const rgb = (color) => { c.clearRect(0, 0, 1, 1); c.fillStyle = '#000'; c.fillStyle = color; c.fillRect(0, 0, 1, 1); return Array.from(c.getImageData(0, 0, 1, 1).data); };
		const luminance = ([r, g, b]) => [r, g, b].map((x) => { x /= 255; return x <= 0.04045 ? x / 12.92 : ((x + 0.055) / 1.055) ** 2.4; }).reduce((s, x, i) => s + x * [0.2126, 0.7152, 0.0722][i], 0);
		const findings = [];
		const seen = new Set();
		Array.from(doc.querySelectorAll('[data-ka-id]')).slice(0, 400).forEach((node) => {
			const text = Array.from(node.childNodes).some((n) => n.nodeType === 3 && n.textContent.trim()) ? node : node.querySelector('h1,h2,h3,h4,p,li,a,span,strong');
			if (!text || !text.textContent.trim()) { return; }
			const id = node.getAttribute('data-ka-id');
			if (seen.has(id)) { return; }
			const style = doc.defaultView.getComputedStyle(text);
			let below = text;
			let background = null;
			while (below && below.nodeType === 1) {
				const ps = doc.defaultView.getComputedStyle(below);
				if (ps.backgroundImage !== 'none') { return; }
				const b = rgb(ps.backgroundColor);
				if (ps.backgroundColor !== 'transparent' && ps.backgroundColor !== 'rgba(0, 0, 0, 0)') { background = b; break; }
				below = below.parentElement;
			}
			background = background || rgb(doc.defaultView.getComputedStyle(doc.body).backgroundColor);
			const [l1, l2] = [luminance(rgb(style.color)), luminance(background)].sort((x, y) => y - x);
			const ratio = (l1 + 0.05) / (l2 + 0.05);
			const large = parseFloat(style.fontSize) >= 24 || (parseFloat(style.fontSize) >= 18.66 && Number(style.fontWeight) >= 700);
			if (ratio < (large ? 3 : 4.5)) {
				seen.add(id);
				findings.push([id, T('Text “%s” has low contrast against its background (%d : 1) – it is hard to read.').replace('%s', text.textContent.trim().slice(0, 30)).replace('%d', ratio.toFixed(1))]);
			}
		});
		return findings.slice(0, 6);
	}

	/** Help: keyboard shortcuts, the builder guide on kaletacms.com and starting the editor tour. */
	function hint() {
		const mod = /Mac|iPhone|iPad/.test(navigator.platform) ? '⌘' : 'Ctrl';
		const shortcuts = [[mod + '+S', T('Save draft')], [mod + '+Z / ' + mod + '+Shift+Z', T('Undo / redo')], [mod + '+D', T('Duplicate the selected element')],
			[mod + '+C / ' + mod + '+V', T('Copy and paste an element (also between pages and Kaleta sites)')], ['Delete', T('Delete the selected element')], ['Esc', T('Select the parent element / cancel moving')],
			[T('double-click'), T('Edit text right on the canvas')], ['↑ ↓ ← →', T('Move within Structure')], ['?', T('This help')]];
		if (document.getElementById('paleta')) { shortcuts.splice(1, 0, [mod + '+K', T('Go to another page or section')]); } // 4.3
		const alt = mod === '⌘' ? '⌥' : 'Alt'; // 3.21 (U8, U18): the element menu and moving by keyboard
		shortcuts.splice(-1, 0, [alt + '+↑ / ' + alt + '+↓', T('Move the selected element up or down')], [alt + '+← / ' + alt + '+→', T('Move the element out of its parent / into the container before it')],
			['Shift+F10', T('Element menu (also right-click on the canvas or in Structure)')]);
		const d = el('dialog', { class: 'st-dialog' },
			el('div', {}, el('h2', {}, T('Keyboard shortcuts')),
				el('dl', { class: 'st-zkratky' }, shortcuts.flatMap(([k, t]) => [el('dt', {}, el('kbd', {}, k)), el('dd', {}, t)]))),
			el('footer', {}, D.adresy.navod ? el('a', { class: 'st-tl', href: D.adresy.navod, target: '_blank', rel: 'noopener' }, T('Builder guide')) : null,
				el('button', { type: 'button', class: 'st-tl', onclick: () => { d.close(); tour(0); } }, T('Editor tour')),
				el('button', { type: 'button', class: 'st-tl st-tl-hlavni', onclick: () => d.close() }, T('Close'))));
		d.addEventListener('close', () => d.remove());
		document.body.append(d);
		d.showModal();
	}

	/** Intro tour: four stops, each highlighting a part of the editor. The first time it starts by itself, then from the help. */
	function tour(step) {
		const stops = [
			[left, T('Elements and ready-made sections'), T('On the left you pick an element or a whole ready-made section. Click to insert it after the selected element, drag it anywhere on the page. The Structure tab shows the page as a tree.')],
			[frame2, T('The page as visitors will see it'), T('Click to select an element, double-click to edit text. At the top you switch the preview to tablet and mobile – the style then changes only for that width.')],
			[right, T('Content, style and advanced'), T('On the right you change the text, links, colours, spacing and behaviour of the selected element. Take colours and sizes from the list – they keep the website consistent.')],
			[tabList, T('Saving and publishing'), T('Changes save automatically as a draft. Visitors see them only after Publish – before that we warn you about missing links, descriptions and low contrast.')],
		];
		document.querySelectorAll('.st-zvyraznene').forEach((x) => x.classList.remove('st-zvyraznene'));
		try { localStorage.setItem('ka-st-prohlidka', '1'); } catch (e) { /* private mode */ }
		if (step >= stops.length) { setPanel(''); return; }
		const [target, heading, text] = stops[step];
		setPanel(!narrowLayout.matches ? '' : target === left ? 'levy' : target === right ? 'pravy' : ''); // on a tablet the panels are overlays (3.23, U15)
		target.classList.add('st-zvyraznene');
		const d = el('dialog', { class: 'st-dialog st-prohlidka' },
			el('div', {}, el('small', {}, (step + 1) + ' / ' + stops.length), el('h2', {}, heading), el('p', {}, text)),
			el('footer', {}, el('button', { type: 'button', class: 'st-tl', onclick: () => { d.close(); tour(stops.length); } }, T('Skip')),
				el('button', { type: 'button', class: 'st-tl st-tl-hlavni', onclick: () => { d.close(); tour(step + 1); } }, step + 1 < stops.length ? T('Next') : T('Done'))));
		d.addEventListener('close', () => d.remove());
		document.body.append(d);
		d.show();
	}

	/**
	 * Before publishing shows the check findings; publishing is possible anyway (warnings only). A finding with a fix offers
	 * "Fix it". The draft is saved first, so the server's findings (sample content) are those of what gets published.
	 */
	function publishAfterCheck() {
		save().then((ok) => { if (ok) { showCheck(); } });
	}
	function showCheck() {
		const findings = check();
		if (!findings.length) { publish(); return; }
		const list = el('ul', { class: 'st-kontrola' });
		const intro = el('p', {}, T('We found a few things on the page worth fixing:'));
		const publishButton = el('button', { type: 'button', class: 'st-tl st-tl-hlavni', onclick: () => { d.close(); publish(); } }, T('Publish anyway'));
		const show = (items) => {
			list.replaceChildren(...items.slice(0, 12).map(([id, message, fix]) => el('li', {},
				id ? el('button', { type: 'button', class: 'st-odkaz', onclick: () => { d.close(); selection(id); } }, message) : el('span', {}, message),
				fix ? el('button', { type: 'button', class: 'st-tl', onclick: () => { applyChange(fix); show(check()); } }, T('Fix it')) : null)));
			if (!items.length) { intro.textContent = T('Everything is fixed – the page is ready to publish.'); publishButton.textContent = T('Publish'); }
		};
		show(findings);
		const d = el('dialog', { class: 'st-dialog' },
			el('div', {}, el('h2', {}, T('Pre-publish check')), intro, list),
			el('footer', {}, el('button', { type: 'button', class: 'st-tl', onclick: () => d.close() }, T('Back to editing')), publishButton));
		d.addEventListener('close', () => d.remove());
		document.body.append(d);
		d.showModal();
	}
	function publish() {
		save().then((ok) => {
			if (!ok) { return null; } // saving has already shown the message; nothing older gets published
			setState(T('Publishing…'));
			return query(D.adresy.publikuj, { ok: 1, verze: state.verze });
		}).then((j) => {
			if (!j) { return; }
			if (!j.ok) { if (j.konflikt) { state.konflikt = true; conflictDialog(j); } else { setState(j.chyba || T('Publishing failed.'), true); } return; }
			state.zmeny = rejectInvalid();
			D.stranka.publikovana = true;
			if (typeof j.zobrazena === 'boolean') { D.stranka.zobrazena = j.zobrazena; } // a page that waited for its first publish is on the site now (3.5)
			noteLook(j);
			setState(!D.stranka.zobrazena ? T('Published (the page is still hidden – make it public in the page settings)') : (!D.vzhled.koncept ? T('Published – changes are live')
				: (D.vzhled.smiPublikovat ? T('Published. The look you see here is still a draft – publish it in Site appearance.') : T('Published. The look you see here is still a draft – an administrator publishes it.'))));
			redrawBar();
		});
	}
	function discard() {
		confirmAction(T('Discard all changes since the last publish? This cannot be undone.'), T('Discard')).then((yes) => {
			if (!yes) { return; }
			// a scheduled save would recreate the draft after discarding; a running one is left to finish
			stopSaving().then(() => query(D.adresy.zahod, { ok: 1 })).then((j) => {
				if (!j.ok) { setState(j.chyba, true); return; }
				state.stavba = j.stavba; state.ulozeno = JSON.stringify(j.stavba); state.verze = j.verze; state.konflikt = false; state.casy = {};
				state.zpet = []; state.vpred = []; state.zmeny = false; state.vybrane = null;
				setState(T('Changes discarded')); redraw(); refreshPreview();
			});
		});
	}
	/** Cancels a scheduled save and waits until the one already running finishes (returns a promise). */
	function stopSaving() {
		clearTimeout(state.casovac);
		state.casovac = null;
		return queue;
	}
	/**
	 * Versions (3.25): the draft history (the last autosaves, U17) and the published versions; each can be compared with the
	 * current draft per section (C21, text only) and loaded into the draft – Undo takes the load back, and the replaced draft
	 * stays in the draft history on the server.
	 */
	function versionsDialog() {
		query(D.adresy.revize).then((j) => {
			if (j.ok === false) { setState(j.chyba, true); return; }
			const body = el('div', {});
			const d = el('dialog', { class: 'st-dialog st-verze' }, body, el('footer', {}, el('button', { type: 'button', class: 'st-tl', onclick: () => d.close() }, T('Close'))));
			const row = (label, r, draft) => el('li', {}, el('span', {}, label),
				el('span', { class: 'st-verze-akce' },
					el('button', { type: 'button', class: 'st-tl st-verze-porovnej', onclick: () => compareVersion(d, body, label, r.idr, draft) }, T('Compare')),
					el('button', { type: 'button', class: 'st-tl st-verze-obnov', onclick: () => { d.close(); restoreVersion(r.idr, draft); } }, T('Load into draft'))));
			const drafts = (j.koncepty || []).map((r) => row(T('Draft – %s').replace('%s', r.kdy) + (r.kdo ? ' (' + T('by %s').replace('%s', r.kdo) + ')' : ''), r, true));
			const published = (j.revize || []).map((r) => row(r.kdy + (r.kdo ? ' · ' + r.kdo : ''), r, false));
			const show = () => body.replaceChildren(el('h2', {}, T('Versions')),
				el('h3', {}, T('Draft history')), el('p', { class: 'st-sdilet-pozn' }, T('The last autosaves of the draft. Loading one makes it the draft – Undo takes it back.')),
				drafts.length ? el('ul', { class: 'st-verze-koncepty' }, drafts) : el('p', { class: 'st-prazdno' }, T('No autosaves yet.')),
				el('h3', {}, T('Published versions')),
				published.length ? el('ul', { class: 'st-verze-publikovane' }, published) : el('p', { class: 'st-prazdno' }, T('No older versions yet.')));
			d.zpetNaVerze = show;
			show();
			d.addEventListener('close', () => d.remove());
			document.body.append(d);
			d.showModal();
		});
	}
	/** Loads a published version or a draft history entry into the draft; the current state goes to Undo. */
	function restoreVersion(idr, draft) {
		stopSaving().then(() => query(D.adresy.obnov, { idr })).then((o) => {
			if (!o.ok) { setState(o.chyba, true); return; }
			state.zpet.push(JSON.stringify(state.stavba)); state.vpred = []; state.stavba = o.stavba; state.ulozeno = JSON.stringify(o.stavba); state.verze = o.verze; state.konflikt = false; state.casy = {};
			state.zmeny = true; state.vybrane = null;
			setState(draft ? T('The earlier draft is back – Undo takes it back') : T('The older version is in the draft – publish it when ready')); redraw(); refreshPreview();
		});
	}
	/** The text compare of a version with the current draft (3.25, C21): one block per section, unchanged sections only counted. */
	function compareVersion(d, body, label, idr, draft) {
		query(D.adresy.porovnej + (D.adresy.porovnej.includes('?') ? '&' : '?') + 'version=' + encodeURIComponent(idr)).then((j) => {
			if (!j.ok) { setState(j.chyba, true); return; }
			const STATES = { changed: T('Changed'), added: T('Only in the current draft'), removed: T('Not in the current draft'), layout: T('Only the layout or style changed'), same: T('Unchanged') };
			const blocks = [];
			let same = 0;
			(j.sekce || []).forEach((s) => {
				if (s.stav === 'same') { same++; return; }
				blocks.push(el('section', { class: 'st-porovnani-sekce st-porovnani-' + s.stav },
					el('h4', {}, s.nazev, ' ', el('small', {}, STATES[s.stav] || s.stav)),
					s.html ? el('div', { class: 'st-diff', html: s.html }) : null));
			});
			const changed = blocks.length > 0;
			body.replaceChildren(el('h2', {}, T('Compare: %s').replace('%s', label)),
				el('p', { class: 'st-sdilet-pozn' }, T('Against the current draft: struck-through text is only in this version, underlined text only in the current draft. Text only – images and styles are not compared.')),
				changed ? el('p', { class: 'st-porovnani-souhrn' }, T('%s words added, %s removed').replace('%s', j.pridano).replace('%s', j.smazano)
					+ (same ? ' · ' + T('Unchanged sections: %s').replace('%s', same) : '')) : el('p', { class: 'st-prazdno' }, T('The text is the same as in the current draft.')),
				el('div', { class: 'st-porovnani' }, blocks),
				el('p', { class: 'st-verze-akce' },
					el('button', { type: 'button', class: 'st-tl', onclick: () => d.zpetNaVerze() }, T('Back to versions')),
					el('button', { type: 'button', class: 'st-tl st-tl-hlavni st-verze-obnov', onclick: () => { d.close(); restoreVersion(idr, draft); } }, T('Load into draft'))));
		});
	}

	/**
	 * Comments from shared previews (2.15): the unresolved ones first; a click on the element scrolls the canvas to it, one
	 * click resolves. 3.26: a second tab, Team – the signed-in colleagues' thread on the page (Core\Comments, the same as in
	 * the page settings): write, mention with "@" (image/admin.js offers the people), edit or delete one's own.
	 */
	function openComments() { return (D.komentare || []).filter((c) => !c.vyrizeno); }
	function commentsDialog() {
		const list = el('ul', { class: 'st-komentare' });
		const guests = el('div', { role: 'tabpanel', id: 'st-komentare-host' },
			el('p', { class: 'st-sdilet-pozn' }, T('Written by people who opened a preview link that allows comments. Feedback to act on in the draft – nothing publishes by itself.')), list);
		const team = D.tym ? teamPanel() : null;
		let tab = team && (!D.komentare || !openComments().length) ? 'tym' : 'host';
		const tabs = team ? el('div', { class: 'st-zalozky st-komentare-zalozky', role: 'tablist' }) : null;
		const showTab = () => {
			if (!tabs) { return; }
			tabs.replaceChildren(...[['host', T('Preview link')], ['tym', T('Team')]].map(([key, name]) => el('button', { type: 'button', role: 'tab', id: 'st-zalozka-' + key,
				'aria-selected': tab === key ? 'true' : 'false', 'aria-controls': key === 'tym' ? 'st-komentare-tym' : 'st-komentare-host', onclick: () => { tab = key; showTab(); } }, name)));
			guests.hidden = tab !== 'host';
			team.panel.hidden = tab !== 'tym';
		};
		const d = el('dialog', { class: 'st-dialog st-komentare-dialog' }, el('div', {}, el('h2', {}, T('Comments on the draft')), tabs,
			D.komentare ? guests : null, team ? team.panel : null),
			el('footer', {}, el('button', { type: 'button', class: 'st-tl', onclick: () => d.close() }, T('Close'))));
		const render = () => {
			list.replaceChildren(...(D.komentare || []).map((c) => el('li', { class: c.vyrizeno ? 'st-komentar-vyrizeny' : null },
				el('div', { class: 'st-komentar-hlava' }, el('strong', {}, c.jmeno), ' · ', c.kdy, c.vyrizeno ? ' · ' + T('resolved') : ''),
				c.citace ? el('blockquote', {}, c.citace) : null,
				el('p', {}, c.text),
				el('div', { class: 'st-komentar-akce' },
					c.prvek && find(c.prvek) ? el('button', { type: 'button', class: 'st-odkaz', onclick: () => { d.close(); selection(c.prvek); } }, T('Show the element')) : null,
					!c.vyrizeno ? el('button', { type: 'button', class: 'st-tl', onclick: (e) => { e.target.disabled = true; query(D.adresy.komentarVyrizen, { id: c.id }).then((j) => {
						if (!j.ok) { e.target.disabled = false; setState(j.chyba, true); return; }
						D.komentare = j.komentare || []; render(); redrawBar();
					}); } }, T('Resolve')) : null))));
			if (!(D.komentare || []).length) { list.replaceChildren(el('li', { class: 'st-prazdno' }, T('No comments yet. Share a preview link with comments allowed.'))); }
		};
		render();
		showTab();
		d.addEventListener('close', () => d.remove());
		document.body.append(d);
		d.showModal();
	}

	/** The Team tab (3.26): the thread, the composer, Edit and Delete; every change answers with the fresh thread. */
	function teamPanel() {
		const list = el('ul', { class: 'st-komentare st-komentare-tym' });
		const people = JSON.stringify(D.tym.lide || []);
		const message = el('p', { class: 'st-tym-hlaska', role: 'status' });
		const send = (data, button) => {
			if (button) { button.disabled = true; }
			message.textContent = '';
			return query(D.tym.adresa, Object.assign({ format: 'json', ids: D.tym.ids }, data)).then((j) => {
				if (button) { button.disabled = false; }
				if (!j.ok) { message.textContent = j.chyba || T('The comment could not be saved.'); message.classList.add('chyba'); return false; }
				message.classList.remove('chyba');
				D.tym.komentare = j.komentare || []; render();
				return true;
			});
		};
		const field = (value, label) => el('textarea', { rows: '3', maxlength: '5000', 'aria-label': label, 'data-mentions': people }, value || '');
		const composer = field('', T('New comment'));
		const add = el('button', { type: 'button', class: 'st-tl st-tl-hlavni', onclick: () => {
			if (!composer.value.trim()) { composer.focus(); return; }
			send({ op: 'add', text: composer.value }, add).then((ok) => { if (ok) { composer.value = ''; } });
		} }, T('Add comment'));
		const render = () => {
			list.replaceChildren(...(D.tym.komentare || []).map((c) => {
				if (c.smazano) { return el('li', { class: 'st-komentar-smazany', 'data-tym-komentar': c.id }, el('div', { class: 'st-komentar-hlava' }, T('Comment deleted'), ' · ', c.kdo, ', ', c.kdy)); }
				const text = el('div', { class: 'st-komentar-text', html: c.html });
				const li = el('li', { 'data-tym-komentar': c.id },
					el('div', { class: 'st-komentar-hlava' }, el('strong', {}, c.kdo), ' · ', c.kdy, c.pres ? ' · ' + T('through Claude') : '', c.upraveno ? ' · ' + T('edited') : ''), text);
				const actions = el('div', { class: 'st-komentar-akce' },
					c.muj ? el('button', { type: 'button', class: 'st-odkaz', onclick: () => {
						const edit = field(c.text, T('Edit the comment'));
						const save = el('button', { type: 'button', class: 'st-tl st-tl-hlavni', onclick: () => send({ op: 'edit', comment: c.id, text: edit.value }, save) }, T('Save the comment'));
						text.replaceWith(el('div', { class: 'st-komentar-uprava' }, edit, el('div', { class: 'st-komentar-akce' }, save, el('button', { type: 'button', class: 'st-tl', onclick: render }, T('Cancel')))));
						actions.remove();
						edit.focus();
					} }, T('Edit')) : null,
					c.smaze ? el('button', { type: 'button', class: 'st-odkaz st-odkaz-nebezpecne', onclick: (e) => {
						confirmAction(c.muj ? T('Delete your comment? The thread keeps a note that it was deleted.') : T('Delete this comment of %s? The thread keeps a note that it was deleted.').replace('%s', c.kdo), T('Delete'))
							.then((yes) => yes ? send({ op: 'delete', comment: c.id }, e.target) : null);
					} }, T('Delete')) : null);
				if (c.muj || c.smaze) { li.append(actions); }
				return li;
			}));
			if (!(D.tym.komentare || []).length) { list.replaceChildren(el('li', { class: 'st-prazdno' }, T('No team comments yet. Write the first one – type @ to mention a colleague.'))); }
		};
		render();
		const panel = el('div', { role: 'tabpanel', id: 'st-komentare-tym', class: 'st-tym' },
			el('p', { class: 'st-sdilet-pozn' }, T('Comments of your colleagues on this page – only administration users see them. Also in the page settings.')), list,
			el('label', { class: 'st-tym-novy' }, el('span', {}, T('New comment')), composer), message, el('div', { class: 'st-komentar-akce' }, add));
		return { panel };
	}

	/** A draft preview link for a colleague or client: anyone can open it without signing in, valid for 1–7 days. */
	function shareDialog() {
		const days = el('select', { 'aria-label': T('Link validity') },
			[['1', T('1 day')], ['3', T('3 days')], ['7', T('7 days')]].map(([k, n]) => el('option', { value: k, selected: k === '7' }, n)));
		const result = el('div', { class: 'st-sdilet', 'aria-live': 'polite' });
		// comments (2.15): the visitor with the link can click an element and write what they think; the flag is signed into the key
		const comments = D.komentare ? el('input', { type: 'checkbox' }) : null;
		const create = el('button', { type: 'button', class: 'st-tl st-tl-hlavni', onclick: () => {
			create.disabled = true;
			// the link shows what the server has – unsaved changes are saved first
			save().then((ok) => ok ? query(D.adresy.sdilet, { dni: days.value, komentare: comments && comments.checked ? '1' : '0' }) : { ok: false, chyba: T('The draft could not be saved.') }).then((j) => {
				create.disabled = false;
				if (!j.ok) { result.replaceChildren(el('p', { class: 'st-sdilet-chyba' }, j.chyba || T('The link could not be created.'))); return; }
				const field = el('input', { type: 'text', readonly: true, value: j.odkaz, 'aria-label': T('Preview link'), onfocus: (e) => e.target.select() });
				const copy = el('button', { type: 'button', class: 'st-tl', onclick: () => {
					field.select();
					(navigator.clipboard ? navigator.clipboard.writeText(j.odkaz) : Promise.reject()).then(() => { copy.textContent = T('Copied'); }, () => { document.execCommand('copy'); copy.textContent = T('Copied'); });
				} }, T('Copy'));
				const isValid = new Date(j.plati_do * 1000).toLocaleString(document.documentElement.lang === 'en' ? 'en-GB' : document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' });
				result.replaceChildren(el('div', { class: 'st-sdilet-radek' }, field, copy), el('p', { class: 'st-sdilet-pozn' }, T('Valid until %s.').replace('%s', isValid)));
				field.focus();
			});
		} }, T('Create link'));
		const d = el('dialog', { class: 'st-dialog' },
			el('div', {}, el('h2', {}, T('Share preview')),
				el('p', {}, T('Anyone with the link can see the draft without signing in – including changes you make later. Search engines do not index it.')),
				el('label', { class: 'st-sdilet-radek' }, el('span', {}, T('Platnost')), days),
				comments ? el('label', { class: 'st-sdilet-radek' }, comments, el('span', {}, T('Allow comments – whoever opens the link can click an element and write a note with their name'))) : null, result),
			el('footer', {}, el('button', { type: 'button', class: 'st-tl', onclick: () => d.close() }, T('Close')), create));
		d.addEventListener('close', () => d.remove());
		document.body.append(d);
		d.showModal();
	}

	/* ---------- left panel: Add and Structure ---------- */

	let left, leftContent, right;
	function redrawLeft() {
		const tabItem = (key, name) => el('button', { type: 'button', role: 'tab', 'aria-selected': String(state.levo === key), onclick: () => { state.levo = key; redrawLeft(); } }, name);
		leftContent = el('div', { class: 'st-panel' });
		left.replaceChildren(el('div', { class: 'st-zalozky', role: 'tablist' }, tabItem('pridat', T('Přidat')), tabItem('struktura', T('Structure'))), leftContent);
		if (state.levo === 'pridat') { addPanel(); } else { redrawTree(); }
		setPanel(root.dataset.panel || ''); // the rail buttons say which tab is open (3.23, U15)
	}

	/** AI: a new section from a description – inserted after the selected section (or at the end) as a normal change, can be undone. */
	function aiSection() {
		const field = el('textarea', { rows: 5, placeholder: T('E.g.: Three cards with our services – kitchens, wardrobes, staircases. A short description and a contact link for each.') });
		const d = el('dialog', { class: 'st-dialog' }, el('div', {}, el('h2', {}, T('Create a section with AI')),
			el('label', { class: 'st-pole' }, el('span', {}, T('What should the section contain?')), field),
			el('p', { class: 'st-prazdno', style: 'text-align:left;padding:0' }, T('The assistant drafts texts and layout in your site\'s style. Check the result – fill in facts (numbers, prices, names) yourself.'))),
		el('footer', {}, el('button', { type: 'button', class: 'st-tl', onclick: () => d.close() }, T('Cancel')),
			el('button', { type: 'button', class: 'st-tl st-tl-hlavni', onclick: () => {
				const prompt = field.value.trim();
				if (!prompt) { field.focus(); return; }
				d.close();
				setState(T('The assistant is drafting a section…'));
				query(D.adresy.aiSekce, { prompt }).then((j) => {
					if (!j.ok) { setState(j.chyba || T('The assistant did not respond.'), true); return; }
					D.tridy = j.tridy;
					const v = state.vybrane && find(state.vybrane);
					let upper = v; while (upper && upper.rodic) { upper = find(upper.rodic.id); }
					applyChange(() => { state.stavba.deti.splice(upper ? upper.i + 1 : state.stavba.deti.length, 0, ...j.prvky); });
					selection(j.prvky[0].id);
					redrawPanels();
					setState(j.hlaseni && j.hlaseni.length ? T('Section inserted. Notes: ') + j.hlaseni.join(' ') : T('Section inserted – check the texts.'));
				});
			} }, T('Create'))));
		d.addEventListener('close', () => d.remove());
		document.body.append(d);
		d.showModal();
		field.focus();
	}

	/** AI: rewriting an element's text (shorter, longer…) – the result is a normal change, Undo reverts it. */
	function aiRewrites(p) {
		const key = { nadpis: 'text', text: 'html', tlacitko: 'text', citat: 'text' }[p.typ];
		if (!D.ai || !key || !(p.obsah[key] || '').trim() || String(p.obsah[key]).includes('{{')) { return null; }
		const instructions = [['kratsi', T('shorter')], ['delsi', T('longer')], ['formalne', T('more formal')], ['pratelsky', T('friendlier')], ['oprava', T('fix mistakes')]];
		return el('div', { class: 'st-ai' }, el('span', {}, '✨ ' + T('Rewrite with AI:')), el('div', {}, instructions.map(([instruction, name]) => el('button', { type: 'button', onclick: (e) => {
			e.target.disabled = true;
			setState(T('The assistant is rewriting the text…'));
			query(D.adresy.aiText, { text: p.obsah[key], instruction, html: key === 'html' ? '1' : '0' }).then((j) => {
				e.target.disabled = false;
				if (!j.ok) { setState(j.chyba || T('The assistant did not respond.'), true); return; }
				applyChange(() => { p.obsah[key] = j.text; });
				redrawRight();
				setState(T('Text rewritten – Ctrl+Z undoes it.'));
			});
		} }, name))));
	}

	function addPanel() {
		if (D.ai) { leftContent.append(el('button', { type: 'button', class: 'st-tl st-ai-sekce', onclick: aiSection }, '✨ ' + T('Create a section with AI'))); }
		// one search for elements, my sections and ready-made sections
		const searchBox = el('input', { type: 'search', class: 'st-hledat', placeholder: T('Search elements or sections…'), 'aria-label': T('Search elements or sections'), oninput: (e) => render(e.target.value) });
		const content = el('div', {});
		leftContent.append(searchBox, content);
		const groups = {};
		D.schema.prvky.forEach((p) => { (groups[p.skupina] = groups[p.skupina] || []).push(p); });
		const render = (search) => {
			const q = search.trim().toLowerCase();
			const matches = (...texts) => !q || texts.join(' ').toLowerCase().includes(q);
			// 3.12 (UX310-22): elements whose name matches come alone – "form" finds Form, not Embed, whose description
			// mentions forms; the descriptions are searched only when no name matches
			const byName = D.schema.prvky.some((p) => matches(p.nazev));
			content.replaceChildren();
			for (const [name, elements] of Object.entries(groups)) {
				const selected = elements.filter((p) => (byName ? matches(p.nazev) : matches(p.nazev, p.popis, T(name))));
				if (!selected.length) { continue; }
				content.append(el('h3', {}, T(name)), el('div', { class: 'st-prvky' }, selected.map((p) =>
					el('button', { type: 'button', 'data-dlazdice': 'prvek:' + p.typ, title: p.popis, draggable: 'true', onclick: () => insert(newElement(p.typ)),
						ondragstart: (e) => startDrag(e, { novy: p.typ }), ondragend: endDrag }, icon(p.ikona), p.nazev))));
			}
			const mine = (D.mojeSekce || []).filter((m) => matches(m.nazev));
			if (mine.length) {
				content.append(el('h3', {}, T('My sections')), el('div', { class: 'st-knihovna' }, mine.map((m) => el('span', { class: 'st-moje-sekce' },
					el('button', { type: 'button', 'data-dlazdice': 'moje:' + m.id, draggable: 'true', onclick: () => insert(withNewIds(m.prvek)), ondragstart: (e) => startDrag(e, { vlastni: m.prvek }), ondragend: endDrag }, el('strong', {}, m.nazev)),
					D.adresy.smazSekci ? el('button', { type: 'button', class: 'st-odebrat', title: T('Remove from my sections'), 'aria-label': T('Remove from my sections') + ': ' + m.nazev, onclick: () => confirmAction(T('Remove the section “%s” from my sections? It stays on pages where it is already used.').replace('%s', m.nazev), T('Odebrat')).then((yes) => {
						if (yes) { query(D.adresy.smazSekci, { idx: m.id }).then((j) => { if (j.ok) { D.mojeSekce = j.sekce; redrawLeft(); } else { setState(j.chyba, true); } }); }
					}) }, '×') : null))));
			}
			libraryFilter(q);
		};
		const library = el('div', {});
		let libraryFilter = () => {};
		// ready-made sections by category; search filters by name and description
		libraryFilter = (q) => {
			const blocks = Object.entries(D.kategorieKnihovny || { obsah: '' }).map(([category, categoryName]) => {
				const section = D.knihovna.filter((s) => (s.kategorie || 'obsah') === category && (!q || (s.nazev + ' ' + s.popis).toLowerCase().includes(q)));
				return section.length ? el('div', {}, el('h3', {}, categoryName), el('div', { class: 'st-knihovna' }, section.map(sectionButton))) : null;
			}).filter(Boolean);
			library.replaceChildren(...(blocks.length ? [el('h3', { class: 'st-nadpis-knihovny' }, T('Ready-made sections')), ...blocks] : []));
			content.append(library);
			if (!content.querySelector('button')) { content.append(el('p', { class: 'st-prazdno' }, T('Nothing like that here.'))); }
		};
		render('');
	}

	/** A live preview of a ready-made section next to the panel (the server renders it in the site design, scaled down). */
	let previewSection = null;
	let sectionPreviewTimer = null;
	function showSectionPreview(button, key) {
		clearTimeout(sectionPreviewTimer);
		sectionPreviewTimer = setTimeout(() => {
			if (!previewSection) {
				previewSection = el('div', { class: 'st-nahled-sekce', 'aria-hidden': 'true' }, el('iframe', { tabindex: '-1', title: '' }));
				document.body.append(previewSection);
			}
			const r = button.getBoundingClientRect();
			const iframe = previewSection.firstChild;
			if (iframe.dataset.klic !== key) { iframe.dataset.klic = key; iframe.src = D.adresy.nahledSekce + encodeURIComponent(key); }
			previewSection.style.left = Math.max(8, Math.min(r.right + 12, window.innerWidth - 392)) + 'px';
			previewSection.style.top = Math.max(8, Math.min(window.innerHeight - 280, r.top - 40)) + 'px';
			previewSection.hidden = false;
		}, 250);
	}
	function hideSectionPreview() {
		clearTimeout(sectionPreviewTimer);
		if (previewSection) { previewSection.hidden = true; }
	}

	/**
	 * 3.24 (N-U4): the ready-made "Page title" is not offered twice. A page whose first section holds its main heading (h1) –
	 * the title band of a new page or a template, or a hero – already has its title: the button says so, and choosing it
	 * selects that band instead of adding a second one whose heading would be demoted to h2.
	 */
	const TITLE_SECTION = 'nadpis-stranky';
	function titleBand() {
		if (!D.stranka.nadpisy) { return null; }
		const first = state.stavba.deti[0];
		const hasH1 = (p) => (p.typ === 'nadpis' && p.znacka === 'h1') || (p.deti || []).some(hasH1);
		return first && first.typ === 'sekce' && hasH1(first) ? first : null;
	}
	function showTitleBand() {
		const band = titleBand();
		if (!band) { return; }
		if (root.dataset.panel === 'levy') { setPanel(''); } // a tablet: the Add panel steps aside so the band is seen
		selection(band.id);
		setState(T('The page already starts with its title – it is selected, edit it there.'));
	}

	function sectionButton(s) {
		const already = s.klic === TITLE_SECTION && titleBand() !== null;
		return (
			el('button', { onmouseenter: (e) => showSectionPreview(e.currentTarget, s.klic), onmouseleave: hideSectionPreview, onfocus: (e) => showSectionPreview(e.currentTarget, s.klic), onblur: hideSectionPreview, type: 'button', 'data-dlazdice': 'sekce:' + s.klic, draggable: 'true', ondragstart: (e) => startDrag(e, { sekce: s.klic }), ondragend: endDrag, onclick: () => {
				if (s.klic === TITLE_SECTION && titleBand()) { showTitleBand(); return; }
				query(D.adresy.sekce + '&key=' + encodeURIComponent(s.klic), { ok: 1 }).then((j) => {
					if (!j.ok) { setState(j.chyba, true); return; }
					D.tridy = j.tridy;
					insert(j.prvek, true);
				});
			} }, el('strong', {}, s.nazev), el('small', {}, s.popis), already ? el('small', { class: 'st-uz-je' }, T('Already on this page')) : null));
	}

	function redrawTree() {
		if (state.levo !== 'struktura' || !leftContent) { return; }
		const node = (p) => {
			const s = TYPY[p.typ] || { nazev: p.typ, ikona: 'blok' };
			const hasChildren = p.deti && p.deti.length;
			const row = el('div', {
				class: 'st-uzel' + (state.skryte[p.id] ? ' st-skryty' : ''), draggable: p.zamek ? null : 'true', role: 'treeitem', 'aria-selected': String(state.vybrane === p.id),
				'aria-expanded': hasChildren ? String(!state.sbalene[p.id]) : null, tabindex: state.vybrane === p.id || (!state.vybrane && state.stavba.deti[0] === p) ? '0' : '-1',
				'data-id': p.id, onkeydown: (e) => treeKeys(e, p, hasChildren),
				onclick: () => {
					const u = state.umistovani && find(state.umistovani.presun);
					if (!u) { selection(p.id); return; }
					// move by tapping in Structure: inside an empty container, otherwise after the tapped element
					if (u.p.id === p.id || contains(u.p, p.id)) { return; }
					const what = state.umistovani;
					endPlacing();
					dropAt(what, { cil: p.id, kam: TYPY[p.typ] && TYPY[p.typ].kontejner && !hasChildren ? 'dovnitr' : 'za' });
				},
				onmouseenter: () => { const t = preview && preview.contentDocument && preview.contentDocument.querySelector('[data-ka-id="' + p.id + '"]'); if (t) { t.classList.add('ka-st-hover'); } },
				onmouseleave: () => { const t = preview && preview.contentDocument && preview.contentDocument.querySelector('[data-ka-id="' + p.id + '"]'); if (t) { t.classList.remove('ka-st-hover'); } },
				ondragstart: (e) => { state.tazeny = p.id; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', p.id); },
				ondragover: (e) => {
					if (!state.tazeny || state.tazeny === p.id) { return; }
					e.preventDefault();
					const r = row.getBoundingClientRect();
					const y = (e.clientY - r.top) / r.height;
					const destination = s.kontejner && y > 0.25 && y < 0.75 ? 'dovnitr' : (y < 0.5 ? 'pred' : 'za');
					row.classList.remove('cil-pred', 'cil-za', 'cil-dovnitr');
					row.classList.add('cil-' + destination);
					row.dataset.kam = destination;
				},
				ondragleave: () => row.classList.remove('cil-pred', 'cil-za', 'cil-dovnitr'),
				ondrop: (e) => { e.preventDefault(); row.classList.remove('cil-pred', 'cil-za', 'cil-dovnitr'); if (state.tazeny) { move(state.tazeny, p.id, row.dataset.kam || 'za'); } state.tazeny = null; },
				ondragend: () => { state.tazeny = null; },
			},
			hasChildren ? el('button', { type: 'button', class: 'st-sbalit', 'aria-label': T('Collapse / expand'), onclick: (e) => { e.stopPropagation(); state.sbalene[p.id] = !state.sbalene[p.id]; redrawTree(); } }, state.sbalene[p.id] ? '▸' : '▾') : el('span', { style: 'width:16px;flex:none' }),
			icon(s.ikona), el('span', {}, labelText(p)), el('small', {}, p.znacka), deviceMarks(p),
			el('span', { class: 'st-uzel-akce' },
				el('button', { type: 'button', title: T('Hide in the editor only (stays on the site)'), 'aria-label': T('Hide in the editor only (stays on the site)'), 'aria-pressed': String(!!state.skryte[p.id]), tabindex: '-1',
					onclick: (e) => { e.stopPropagation(); state.skryte[p.id] = !state.skryte[p.id]; hiddenOnCanvas(); redrawTree(); } }, icon(state.skryte[p.id] ? 'skryto' : 'oko')),
				el('button', { type: 'button', title: T('Lock: cannot be selected or moved on the canvas'), 'aria-label': T('Lock: cannot be selected or moved on the canvas'), 'aria-pressed': String(!!p.zamek), tabindex: '-1',
					onclick: (e) => { e.stopPropagation(); applyChange(() => { if (p.zamek) { delete p.zamek; } else { p.zamek = true; } }); } }, icon(p.zamek ? 'zamek' : 'odemceno'))));
			return el('li', { role: 'none' }, row, hasChildren && !state.sbalene[p.id] ? el('ul', { role: 'group' }, p.deti.map(node)) : null);
		};
		leftContent.replaceChildren(state.stavba.deti.length
			? el('ul', { class: 'st-strom', role: 'tree' }, state.stavba.deti.map(node))
			: el('p', { class: 'st-prazdno' }, T('The page is empty. Add a section from the Add panel.')));
	}

	/** The tree from the keyboard (ARIA tree pattern): up/down arrows between visible nodes, right/left expand, collapse or jump to the parent. */
	function treeKeys(e, p, hasChildren) {
		const nodes = Array.from(leftContent.querySelectorAll('.st-uzel'));
		const i = nodes.indexOf(e.currentTarget);
		const focusTarget = (u) => { if (u) { nodes.forEach((x) => { x.tabIndex = -1; }); u.tabIndex = 0; u.focus(); } };
		if (e.key === 'ArrowDown') { e.preventDefault(); focusTarget(nodes[i + 1]); }
		else if (e.key === 'ArrowUp') { e.preventDefault(); focusTarget(nodes[i - 1]); }
		else if (e.key === 'Home') { e.preventDefault(); focusTarget(nodes[0]); }
		else if (e.key === 'End') { e.preventDefault(); focusTarget(nodes[nodes.length - 1]); }
		else if (e.key === 'ArrowRight' && hasChildren) {
			e.preventDefault();
			if (state.sbalene[p.id]) { state.sbalene[p.id] = false; redrawTree(); focusTarget(leftContent.querySelector('[data-id="' + p.id + '"]')); } else { focusTarget(nodes[i + 1]); }
		} else if (e.key === 'ArrowLeft') {
			e.preventDefault();
			const n = find(p.id);
			if (hasChildren && !state.sbalene[p.id]) { state.sbalene[p.id] = true; redrawTree(); focusTarget(leftContent.querySelector('[data-id="' + p.id + '"]')); } else if (n && n.rodic) { focusTarget(leftContent.querySelector('[data-id="' + n.rodic.id + '"]')); }
		} else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); selection(p.id); }
	}

	/* ---------- right panel: properties of the selected element, or class editing ---------- */

	function redrawPanels() { redrawTree(); redrawRight(); updateDeviceDots(); }
	function redraw() {
		redrawBar();
		// 4.1.7: the tile of the palette that added something keeps the focus (the keyboard goes on from it), like redrawRight() below
		const tile = left.contains(document.activeElement) ? document.activeElement.dataset.dlazdice : '';
		redrawLeft();
		const again = tile && left.querySelector('[data-dlazdice="' + CSS.escape(tile) + '"]');
		if (again && !left.contains(document.activeElement)) { again.focus(); }
		redrawRight();
	}

	/**
	 * The panel is rebuilt on every change (and when a check comes back from the server): the field that had the focus gets
	 * it back – by its form row (data-polozka) and its place among the controls – so a redraw never throws the keyboard out
	 * of the inspector (3.12, found by the Form inspector test on a slow CI runner).
	 */
	function redrawRight() {
		const active = document.activeElement;
		const row = active && right.contains(active) ? active.closest('[data-polozka]') : null;
		const scope = active && right.contains(active) ? (row || right) : null;
		const controls = (root) => [...root.querySelectorAll('input, select, textarea, button, summary')];
		const index = scope ? controls(scope).indexOf(active) : -1;
		const caret = index >= 0 && typeof active.selectionStart === 'number' ? [active.selectionStart, active.selectionEnd] : null;
		redrawRightPanel();
		if (index < 0 || (document.activeElement && right.contains(document.activeElement))) { return; } // nothing to keep, or the panel moved the focus itself
		const newScope = row ? right.querySelector('[data-polozka="' + CSS.escape(row.dataset.polozka) + '"]') : right;
		const target = newScope && controls(newScope)[index];
		if (!target) { return; }
		target.focus();
		if (caret && typeof target.setSelectionRange === 'function') { try { target.setSelectionRange(caret[0], caret[1]); } catch (e) { /* not a text field */ } }
	}

	function redrawRightPanel() {
		if (state.trida !== null) { classesPanel(); return; }
		const n = state.vybrane && find(state.vybrane);
		if (!n) {
			right.replaceChildren(el('div', { class: 'st-panel' }, el('p', { class: 'st-prazdno' }, T('Select an element on the canvas or in the structure. Double-click text to edit it right on the page.')),
				D.adresy.nastaveni ? el('p', { class: 'st-prazdno' }, el('a', { href: D.adresy.nastaveni }, D.textNastaveni || T('Page settings (title, address, SEO)'))) : null));
			return;
		}
		const p = n.p;
		const s = TYPY[p.typ];
		const tabItem = (key, name) => el('button', { type: 'button', role: 'tab', 'aria-selected': String(state.pravo === key), onclick: () => { state.pravo = key; redrawRight(); } }, name);
		const panel = el('div', { class: 'st-panel' });
		// errors from the server: at the selected element (at the specific field too), for the others only a count with a link
		const path = state.cestaVybraneho = elementPath(p.id);
		const all = Object.entries(state.chyby);
		const custom = all.filter(([k]) => k === path || k.startsWith(path + '.obsah') || k.startsWith(path + '.styl'));
		const elsewhere = all.filter(([k]) => !custom.some(([v]) => v === k));
		if (custom.length || elsewhere.length) {
			panel.append(el('ul', { class: 'st-chyby' }, custom.slice(0, 6).map(([, t]) => el('li', {}, t)),
				elsewhere.length ? el('li', {}, T('Warnings on other elements: ') + elsewhere.length + ' ', el('button', { type: 'button', class: 'st-odkaz', onclick: () => { const x = elementByPath(elsewhere[0][0]); if (x) { selection(x.id); } } }, T('ukázat'))) : null));
		}
		// less frequent actions are in the „Další akce“ (More actions) menu (with a description), so the bar fits the panel even on a laptop
		const more = [
			p.zamek ? null : [icon('presun'), state.umistovani ? T('Cancel move by tapping') : T('Move by tapping the target (works on touch screens too)'), () => (state.umistovani ? endPlacing() : startPlacing(p.id))],
			D.adresy.komponenta && p.typ !== 'komponenta' ? [icon('komponenta'), T('Save as component'), () => saveAsComponent(p.id)] : null,
			D.adresy.ulozSekci ? [icon('knihovna'), T('Save to my sections (then insert it on any page)'), () => saveToMySections(p.id)] : null,
			[icon('schranka'), T('Copy for another Kaleta site (as text)'), () => copyDialog(p.id)],
			[icon('schranka'), T('Paste from another Kaleta site (as text)'), () => pasteDialog()],
		].filter(Boolean);
		const offer = more.length ? el('div', { id: 'st-vice', class: 'st-vice', popover: 'auto' },
			more.map(([ik, description, action]) => el('button', { type: 'button', onclick: () => { offer.hidePopover(); action(); } }, ik, el('span', {}, description)))) : null;
		const moreButton = offer ? el('button', { type: 'button', title: T('More actions'), 'aria-label': T('More actions'), popovertarget: 'st-vice' }, icon('vice')) : null;
		if (offer) {
			// the menu below the button, aligned to its right edge (a popover is otherwise drawn in the middle of the window)
			offer.addEventListener('toggle', (e) => {
				if (e.newState !== 'open') { return; }
				const r = moreButton.getBoundingClientRect();
				offer.style.top = (r.bottom + 4) + 'px';
				offer.style.left = Math.max(8, r.right - offer.offsetWidth) + 'px';
			});
		}
		// 3.20 (U13): an instance of a component says where the component itself is edited – a change there shows everywhere
		const componentLink = p.typ === 'komponenta' && D.adresy.upravKomponentu && p.obsah.komponenta
			? el('p', { class: 'st-hlava-odkaz' }, el('a', { href: D.adresy.upravKomponentu + encodeURIComponent(p.obsah.komponenta) }, T('Edit this component (changes everywhere)'))) : null;
		right.replaceChildren(
			el('div', { class: 'st-hlava-prvku' }, icon(s.ikona), el('strong', {}, s.nazev), el('div', { class: 'st-akce' },
				el('button', { type: 'button', title: T('Up'), onclick: () => offset(p.id, -1) }, icon('nahoru')),
				el('button', { type: 'button', title: T('Down'), onclick: () => offset(p.id, 1) }, icon('dolu')),
				n.rodic ? el('button', { type: 'button', title: T('Select parent element (Esc)'), onclick: () => selection(n.rodic.id) }, icon('rodic')) : null,
				el('button', { type: 'button', title: T('Duplicate (Ctrl+D)'), onclick: () => duplicate(p.id) }, icon('kopie')),
				moreButton, offer,
				el('button', { type: 'button', class: 'nebezpecne', title: T('Delete (Delete)'), onclick: () => remove(p.id) }, icon('smazat')))),
			breadcrumb(p.id) || '',
			componentLink || '', // replaceChildren() writes a null as the text "null" (shown since 3.20 under every non-component header)
			el('div', { class: 'st-zalozky', role: 'tablist' }, tabItem('obsah', T('Content')), tabItem('styl', T('Styl')), tabItem('pokrocile', T('Pokročilé'))),
			panel,
		);
		if (state.pravo === 'obsah') { contentPanel(panel, p, s); } else if (state.pravo === 'styl') { stylePanel(panel, p, 'prvek:' + p.id); } else { advancedPanel(panel, p, s); }
	}

	/** The collection whose items the element receives: the nearest parent "Výpis kolekce" (Collection list), otherwise the collection of the detail template. */
	function elementCollection(id) {
		let n = find(id);
		while (n) {
			if (n.p.typ === 'kolekce' && n.p.id !== id) { return (D.kolekce || []).find((k) => k.seo_link === n.p.obsah.kolekce) || null; }
			n = n.rodic ? find(n.rodic.id) : null;
		}
		return D.kolekceDetailu || null;
	}

	/** The nearest Collection list around the element (not the element itself), or null. */
	function enclosingList(id) {
		let n = find(id);
		n = n && n.rodic ? find(n.rodic.id) : null;
		while (n) {
			if (n.p.typ === 'kolekce') { return n; }
			n = n.rodic ? find(n.rodic.id) : null;
		}
		return null;
	}

	/** Help for {{pole}} placeholders – a click copies the placeholder. */
	function placeholderHint(collection) {
		const tags = (collection.vestavene === false ? [] : [['nazev', T('Název')], ['url', T('Detail address')], ['datum', T('Date')]]).concat(collection.pole.map((p) => [p.klic, p.popisek]));
		if (!tags.length) { return null; }
		return el('div', { class: 'st-znacky' }, el('span', {}, (collection.napoveda || (collection.vestavene === false ? T('Component properties “%s” – insert into text, image or link:') : T('Fields of collection “%s” – insert into text, image or link:'))).replace('%s', collection.nazev)),
			el('div', {}, tags.map(([key, name]) => el('button', { type: 'button', title: name, onclick: (e) => {
				const htmlTag = '{{' + key + '}}';
				if (navigator.clipboard) { navigator.clipboard.writeText(htmlTag); }
				e.target.textContent = T('copied');
				setTimeout(() => { e.target.textContent = htmlTag; }, 1200);
			} }, '{{' + key + '}}'))));
	}

	/**
	 * A dialog with one named field instead of window.prompt() (that cannot be styled or translated and browsers suppress it).
	 * Enter saves, Esc cancels; returns the entered text, or null.
	 */
	function askName(heading, fieldLabel, value, hint) {
		return new Promise((done) => {
			const headingId = 'st-dialog-' + newId();
			const field = el('input', { type: 'text', maxlength: 100, value: value, required: true });
			let result = null;
			const d = el('dialog', { class: 'st-dialog', 'aria-labelledby': headingId },
				el('form', { method: 'dialog', onsubmit: (e) => {
					if (!field.value.trim()) { e.preventDefault(); field.focus(); return; }
					result = field.value.trim();
				} },
				el('div', {}, el('h2', { id: headingId }, heading),
					el('label', { class: 'st-pole' }, el('span', {}, fieldLabel), field),
					hint ? el('p', { class: 'st-prazdno', style: 'text-align:left;padding:0' }, hint) : null),
				el('footer', {}, el('button', { type: 'button', class: 'st-tl', onclick: () => d.close() }, T('Cancel')),
					el('button', { type: 'submit', class: 'st-tl st-tl-hlavni' }, T('Uložit')))));
			d.addEventListener('close', () => { d.remove(); done(result); });
			document.body.append(d);
			d.showModal();
			field.select();
		});
	}

	/** A copy of the selected element into the own library ("Moje sekce", My sections) – unlike a component, it is edited independently after inserting. */
	function saveToMySections(id) {
		const n = find(id);
		if (!n) { return; }
		askName(T('Save to my sections'), T('Section name'), labelText(n.p),
			T('The section appears in the Add panel → My sections. Each insert is a separate copy; if it should be the same everywhere, save it as a component.')).then((name) => {
			if (!name) { return; }
			query(D.adresy.ulozSekci, { name, prvek: JSON.stringify(n.p) }).then((j) => {
				if (!j.ok) { setState(j.chyba || T('Saving failed.'), true); return; }
				D.mojeSekce = j.sekce;
				setState(T('The section is in the Add panel → My sections.'));
				if (state.levo === 'pridat') { redrawLeft(); }
			});
		});
	}

	/** The selected element is saved as a component (administrator) and a use of the component remains in its place. */
	function saveAsComponent(id) {
		const n = find(id);
		if (!n) { return; }
		askName(T('Save as component'), T('Component name (e.g. Service card):').replace(/:$/, ''), labelText(n.p),
			T('A component is a shared template: editing it under Components changes it everywhere it is used. The element on this page is replaced by the component.')).then((name) => {
			if (name) { saveComponent(n, name); }
		});
	}

	/** The site's components changed (saved, pasted from another site): the choice in the Component element follows. */
	function setComponents(list) {
		if (!Array.isArray(list)) { return; }
		D.komponenty = list;
		const options = { '': '—' };
		list.forEach((k) => { options[String(k.id)] = k.nazev; });
		if (TYPY.komponenta) { TYPY.komponenta.vlastnosti.komponenta.moznosti = options; }
	}

	function saveComponent(n, name) {
		query(D.adresy.komponenta, { name, prvek: JSON.stringify(n.p) }).then((j) => {
			if (!j.ok) { setState(j.chyba || T('Saving failed.'), true); return; }
			setComponents(j.komponenty);
			const usage = { id: newId(), typ: 'komponenta', znacka: 'div', obsah: { komponenta: String(j.id), hodnoty: {} }, styl: {} };
			applyChange(() => { n.pole.splice(n.i, 1, usage); state.vybrane = usage.id; });
			redrawPanels();
			setState(T('Component saved – edits in Components apply everywhere it is used.'));
		});
	}

	/** Property values of a component use: fields according to the selected component, empty = default value. */
	function valueField(p) {
		const component = (D.komponenty || []).find((k) => String(k.id) === String(p.obsah.komponenta));
		if (!component) { return null; }
		const wrapper = el('div', { class: 'st-pole' }, el('span', {}, T('Properties')));
		if (!component.vlastnosti.length) {
			wrapper.append(el('p', { class: 'st-prazdno' }, T('The component has no properties – it looks the same everywhere.')));
			return wrapper;
		}
		if (!p.obsah.hodnoty || Array.isArray(p.obsah.hodnoty)) { p.obsah.hodnoty = {}; }
		component.vlastnosti.forEach((v) => {
			const def = { typ: v.typ === 'radky' || v.typ === 'html' ? 'radky' : (v.typ === 'obrazek' ? 'obrazek' : 'text'), popisek: v.popisek + ' {{' + v.klic + '}}' };
			const inputEl = field(def, p.obsah.hodnoty[v.klic] || '', (h) => applyChange(() => { p.obsah.hodnoty[v.klic] = h; }, 'hodnoty:' + p.id + ':' + v.klic));
			const input = inputEl.querySelector('input, textarea');
			if (input && v.vychozi) { input.placeholder = v.vychozi; }
			wrapper.append(inputEl);
		});
		return wrapper;
	}

	/**
	 * Where the data of an element lives (3.20, U11): the Form's enquiries and spam protection, the collection behind a
	 * list, Business details, the menu behind a navigation, the services and people behind a booking. Only the screens the
	 * person may open arrive in D.adresy (Admin\BuilderActions::dataLinks); null when there is nothing to link.
	 */
	function dataLinks(p) {
		const a = D.adresy;
		const links = [];
		if (p.typ === 'formular') {
			if (a.poptavky) { links.push([a.poptavky, T('Open Enquiries')]); }
			if (a.antispam) { links.push([a.antispam, T('Spam protection')]); }
		} else if (p.typ === 'kolekce') {
			const chosen = (D.kolekce || []).find((k) => k.seo_link === p.obsah.kolekce);
			if (chosen && a.kolekce) { links.push([a.kolekce + chosen.id, T('Manage this collection')]); }
			if (!chosen && a.novaKolekce) { links.push([a.novaKolekce, T('Add a collection')]); }
		} else if (p.typ === 'udaje' && a.firma) {
			links.push([a.firma, T('Edit business details')]);
		} else if (p.typ === 'navigace' && a.menu) {
			links.push([a.menu, T('Edit the menu')]);
		} else if (p.typ === 'rezervace' && a.sluzby) {
			links.push([a.sluzby, T('Services and people')]);
		}
		return links.length ? el('p', { class: 'st-odkazy-dat' }, links.map(([href, text]) => el('a', { href }, text))) : null;
	}

	function contentPanel(panel, p, s) {
		if (p.typ === 'komponenta') {
			// 3.23 (U10): a use of a deleted component keeps showing what it refers to instead of a silent "—"
			const def = s.vlastnosti.komponenta;
			const missing = p.obsah.komponenta && !(String(p.obsah.komponenta) in (def.moznosti || {}));
			panel.append(field(missing ? Object.assign({}, def, { moznosti: Object.assign({}, def.moznosti, { [p.obsah.komponenta]: T('%s (not found)').replace('%s', '#' + p.obsah.komponenta) }) }) : def,
				p.obsah.komponenta, (h) => { applyChange(() => { p.obsah.komponenta = h; p.obsah.hodnoty = {}; }); redrawRight(); }));
			const values = valueField(p);
			if (values) { panel.append(values); }
			return;
		}
		const collection = p.typ !== 'kolekce' && p.typ !== 'obsah' ? elementCollection(p.id) : null; // Page content has no field to insert into
		const hint = collection ? placeholderHint(collection) : null;
		if (hint) { panel.append(hint); }
		const ai = aiRewrites(p);
		if (ai) { panel.append(ai); }
		const where = dataLinks(p);
		const properties = Object.entries(s.vlastnosti || {});
		if (!properties.length) { panel.append(el('p', { class: 'st-prazdno' }, s.kontejner ? T('A container has no content of its own – put elements into it and set its look in the Style tab.') : T('This element has no editable content.')), where); return; }
		// a Collection list (3.12, UX310-14): the filter and date options fold under "More options" (open when one of them is
		// set); its field keys, like every reference to the site's data, are a choice (3.23, U10 – dataChoices)
		const more = p.typ === 'kolekce' ? el('details', { class: 'st-vice-voleb', open: COLLECTION_MORE.some((k) => p.obsah[k] && p.obsah[k] !== (s.vlastnosti[k] || {}).vychozi) },
			el('summary', {}, T('More options'))) : null;
		// 4.0.13: the groups of a list fold the same way, open once a field to group by is chosen
		const groups = p.typ === 'kolekce' ? el('details', { class: 'st-vice-voleb', open: !!p.obsah.skupina_pole }, el('summary', {}, T('Groups'))) : null;
		// 3.22 (C15): a property with „kdyz“ ({key: value}) shows only while the element's content has that value (the Form's
		// own confirmation text only with the confirmation e-mail on); a change of such a key redraws the panel
		const dependsOn = new Set(properties.flatMap(([, d]) => (d.kdyz ? Object.keys(d.kdyz) : [])));
		// the field and category choices follow the element's own collection (Collection list, Store locator)
		if (properties.some(([, d]) => d.volby === 'pole' || d.volby === 'kategorie') && s.vlastnosti.kolekce) { dependsOn.add('kolekce'); }
		properties.forEach(([key, def]) => {
			if (def.kdyz && !Object.entries(def.kdyz).every(([pk, pv]) => (p.obsah[pk] === undefined ? (s.vlastnosti[pk] || {}).vychozi : p.obsah[pk]) === pv)) { return; }
			const change = (h) => {
				if (JSON.stringify(p.obsah[key]) !== JSON.stringify(h)) { applyChange(() => { p.obsah[key] = h; }, 'obsah:' + p.id + ':' + key); fastCanvasText(p, key, h); }
				if (dependsOn.has(key)) { redrawRight(); }
			};
			const options = { chyba: state.chyby[state.cestaVybraneho + '.obsah.' + key], prvek: p, klic: key };
			const choices = def.volby ? dataChoices(p, def) : null;
			const control = choices ? choiceField(def, p.obsah[key], change, choices, p.id + ':' + key, options) : field(def, p.obsah[key], change, options);
			control.dataset.pole = key; // typing on the canvas updates this field (syncInspector)
			(groups && COLLECTION_GROUPS.includes(key) ? groups : (more && COLLECTION_MORE.includes(key) ? more : panel)).append(control);
		});
		if (more) { panel.append(more); }
		if (groups) { panel.append(groups); }
		if (p.typ === 'nadpis') { panel.append(headingLevel(p, s)); }
		if (where) { panel.append(where); }
	}

	/** Collection list options under "More options". */
	const COLLECTION_MORE = ['filtr_pole', 'filtr_hodnota', 'bez_aktualni', 'filtry', 'obdobi', 'obdobi_od', 'obdobi_do', 'trida_pole', 'tridy_hodnot']; // 3.58 (C1): the row class too
	/** Collection list options under "Groups" (4.0.13). */
	const COLLECTION_GROUPS = ['skupina_pole', 'skupina_znacka', 'skupina_stitek', 'skupina_ostatni', 'skupina_trida', 'skupina_trida_nadpisu', 'skupina_trida_stitku'];

	/**
	 * The collection a field or category choice of an element lists (3.23, U10): its own "kolekce" (Collection list, Store
	 * locator – empty there = the first Branches collection), otherwise the collection whose items it receives (an item
	 * template: Previous / next item). null = unknown (no collection chosen, or a deleted one).
	 */
	function choiceCollection(p) {
		const own = TYPY[p.typ] && TYPY[p.typ].vlastnosti && TYPY[p.typ].vlastnosti.kolekce;
		if (!own) { return elementCollection(p.id); }
		const slug = p.obsah.kolekce || (p.typ === 'pobocky' && D.volby ? D.volby.pobocky : '');
		return (D.kolekce || []).find((k) => k.seo_link === slug) || null;
	}

	/**
	 * What a field referring to the site's data offers (3.23, U10; „volby“ of Builder\Element): [value, label] pairs from
	 * the collections, their fields and categories, the news categories, the Bookings services and people – or null when
	 * the data is not known here (no collection chosen, or a section this person may not open): the field then stays free.
	 */
	function dataChoices(p, def) {
		const V = D.volby || {};
		switch (def.volby) {
			case 'kolekce': return (D.kolekce || []).map((k) => [k.seo_link, k.nazev]);
			case 'pole': {
				const collection = choiceCollection(p);
				return collection ? (collection.pole || []).filter((f) => !def.typy_poli || def.typy_poli.includes(f.typ)).map((f) => [f.klic, f.popisek || f.klic]) : null;
			}
			case 'kategorie': {
				const collection = choiceCollection(p);
				return collection && V.kategorie ? (V.kategorie[collection.seo_link] || []).map((c) => [c.adresa, c.nazev]) : null;
			}
			case 'kategorie_novinek': return Array.isArray(V.kategorieNovinek) ? V.kategorieNovinek.map((c) => [c.adresa, c.nazev]) : null;
			case 'sluzba': return Array.isArray(V.sluzby) ? V.sluzby.map((x) => [String(x.id), x.nazev]) : null;
			case 'osoba': return Array.isArray(V.osoby) ? V.osoby.map((x) => [String(x.id), x.nazev]) : null;
			case 'trida': return Object.keys(D.tridy || {}).map((t) => [t, t]); // 4.0.13: a shared class of the site (several names: Custom…)
			default: return null;
		}
	}

	/** Elements and fields whose free "Custom…" value is being typed – the panel redraws without hiding it again. */
	const customOpen = new Set();
	const CUSTOM = '\u0001custom';

	/**
	 * A choice from the site's data instead of a typed key or id (3.23, U10): the empty value with its meaning, fixed values,
	 * the data, a stored value that is not among them (shown, marked "not found" – never silently replaced), and "Custom…"
	 * that opens a free field for a value not in the list. The stored value keeps its type (text, or a number for ids).
	 */
	function choiceField(def, value, change, choices, memo, options) {
		const number = def.typ === 'cislo';
		const blank = number ? '0' : '';
		const current = value === undefined || value === null || value === '' ? (number ? '0' : '') : String(value);
		const list = [[blank, def.prazdna || '—'], ...Object.entries(def.pevne || {}), ...choices.filter(([v]) => v !== blank)];
		const missing = current !== blank && !list.some(([v]) => v === current);
		// 4.0.13: a class field may hold two or three classes – found when every one of them is a class of the site
		const allFound = missing && def.volby === 'trida' && current.split(/\s+/).every((t) => list.some(([v]) => v === t));
		const error = options && options.chyba;
		const custom = customOpen.has(memo);
		const label = def.kratce || T(def.popisek || '');
		const free = el('input', { type: number ? 'number' : 'text', value: current === blank ? '' : current, hidden: !custom, 'aria-label': label + ' – ' + T('Custom value'),
			min: number ? (def.min ?? 0) : null, max: number ? (def.max ?? null) : null, maxlength: number ? null : (def.max || null), placeholder: number ? null : T('Custom value'),
			oninput: (e) => change(number ? (parseInt(e.target.value, 10) || 0) : e.target.value.trim()) });
		const select = el('select', { onchange: (e) => {
			if (e.target.value === CUSTOM) {
				customOpen.add(memo);
				free.hidden = false;
				free.focus();
				return;
			}
			customOpen.delete(memo);
			free.hidden = true;
			change(number ? (parseInt(e.target.value, 10) || 0) : e.target.value);
		} }, list.map(([v, name]) => el('option', { value: v, selected: !custom && v === current }, name)),
		missing ? el('option', { value: current, selected: !custom }, allFound ? current : T('%s (not found)').replace('%s', current)) : null,
		el('option', { value: CUSTOM, selected: custom }, T('Custom…')));
		return el('label', { class: 'st-pole st-volba' + (error ? ' st-pole-chyba' : ''), title: def.kratce ? T(def.popisek || '') : null }, el('span', {}, label),
			error ? el('small', { class: 'st-chyba-pole', role: 'alert' }, error) : null, select, free);
	}

	/**
	 * Heading level (3.6): H1–H6 and a plain line right in Content – the same choice as Advanced → HTML tag. One H1 per page
	 * (the pre-publish check says so), the outline should not skip levels.
	 */
	function headingLevel(p, s) {
		const names = { p: T('Text line') };
		return el('div', { class: 'st-pole st-uroven', role: 'group', 'aria-label': T('Heading level') }, el('span', {}, T('Level')),
			el('span', { class: 'st-skupina' }, s.znacky.slice().sort().map((z) => el('button', { type: 'button', 'aria-pressed': String(p.znacka === z),
				title: z === 'p' ? T('Not a heading – a highlighted line outside the outline') : null, onclick: () => { if (p.znacka !== z) { applyChange(() => { p.znacka = z; }); } } }, names[z] || z.toUpperCase()))));
	}

	/**
	 * A date-and-time field (typ termin, 3.21 U24): the browser's date picker and the administration's 24-hour time field
	 * (4.7.0, kaletaTimeField in image/admin.js) instead of a typed "YYYY-MM-DD HH:MM", which is what the build keeps. A date
	 * chosen without a time starts at 00:00. A time is taken as it is typed; one without a date, or one that is no time, waits in
	 * state.casy – also when another element is selected – and stops saving (wrongTime). The build then gets back the value from
	 * before the typing: the "2" of a 25:00 was a time as well, and leaving the page or a copy of the element would keep 02:00.
	 */
	function dateTimeField(value, change, id, key) {
		const stored = String(value || '').trim();
		const known = /^(\d{4}-\d{2}-\d{2})(?:[ T](\d{2}:\d{2}))?$/.exec(stored);
		const memo = id + ':' + key, waits = state.casy[memo];
		const date = el('input', { type: 'date', value: waits ? waits.den : known ? known[1] : '' });
		const time = el('input', { type: 'text', inputmode: 'numeric', autocomplete: 'off', placeholder: T('e.g. 14:30'), 'aria-label': T('Time'), value: waits ? waits.cas : known ? known[2] || '00:00' : '' });
		const wrap = el('span', { class: 'vyber vyber-cas' }, time);
		const message = el('small', { class: 'st-chyba-pole', role: 'alert' });
		const show = () => { message.textContent = state.casy[memo] ? state.casy[memo].zprava : ''; };
		if (waits) { waits.ukaz = show; show(); }
		let present = value, before = value, history = state.zpet.slice();
		const put = (v) => { present = v; change(v); };
		const begin = () => { before = present; history = state.zpet.slice(); };
		const take = (e) => {
			if (e.target === date && date.value !== '' && time.value.trim() === '') { time.value = '00:00'; }
			const typed = time.value.trim() !== '', at = window.kaletaTimeOf(time.value), waited = !!state.casy[memo];
			const wrong = typed && !at ? T('Write the time like 14:30, or choose it from the list.')
				: typed && date.value === '' && (waited || e.target === time) ? T('Fill in the date as well, not only the time.') : '';
			if (wrong) {
				state.casy[memo] = { id, den: date.value, cas: time.value, zprava: wrong, ukaz: show };
				if (present !== before) { put(before); state.zpet = history.slice(); state.posledniKlic = null; }
				redrawBar();
				if (e.type === 'change') { tellWrongTime(state.casy[memo]); } else if (!state.pokusy) { setState(T('Unsaved…')); } // half a time is not an error yet
				return;
			}
			delete state.casy[memo];
			show();
			if (waited) { scheduleSave(); redrawBar(); } // what waited with it
			if (!date.validity.badInput) { put(date.value === '' ? '' : date.value + ' ' + (at || '00:00')); } // a half-typed date: the stored value waits until the picker has a whole one
		};
		date.addEventListener('input', take);
		['input', 'change'].forEach((type) => time.addEventListener(type, take));
		time.addEventListener('focus', begin);
		time.addEventListener('keydown', (e) => { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's' && !state.casy[memo]) { begin(); } }); // saved on purpose
		time.addEventListener('blur', () => { if (date.value !== '' && time.value.trim() === '') { time.value = '00:00'; } });
		window.kaletaTimeField(time);
		return el('span', { class: 'datum-cas' }, date, ' ', wrap, message);
	}

	/** A control for a content field according to the type from the schema. */
	function field(def, value, change, options) {
		const description = T(def.popisek || '');
		const error = options && options.chyba;
		const wrapper = el('label', { class: 'st-pole' + (error ? ' st-pole-chyba' : '') }, el('span', {}, description), error ? el('small', { class: 'st-chyba-pole', role: 'alert' }, error) : null);
		let inputEl;
		switch (def.typ) {
			case 'prepinac':
				return el('label', { class: 'st-zaskrt' }, el('input', { type: 'checkbox', checked: !!value, onchange: (e) => change(e.target.checked) }), description);
			case 'vyber':
				// a stored true / false (the image loading of builds before 3.5) means '1' / '' – the select shows that, not its first option
				inputEl = el('select', { disabled: !!def.jen_cteni, onchange: (e) => change(e.target.value) }, Object.entries(def.moznosti).map(([k, v]) => el('option', { value: k, selected: k === (value === true ? '1' : value === false ? '' : String(value ?? def.vychozi ?? '')) }, T(v))));
				if (def.jen_cteni) { // 3.34 review low (f): the Purpose of a form, shown read-only to someone without Applications
					wrapper.append(inputEl, el('small', {}, T('Only someone who may open Applications can change this.')));
					return wrapper;
				}
				break;
			case 'cislo':
				inputEl = el('input', { type: 'number', min: def.min ?? 0, max: def.max ?? 100, value: value, oninput: (e) => change(parseInt(e.target.value, 10) || 0) });
				break;
			case 'termin':
				inputEl = dateTimeField(value, change, options.prvek.id, options.klic);
				break;
			case 'radky': case 'kod':
				inputEl = el('textarea', { rows: def.typ === 'kod' ? 8 : 5, dir: def.typ === 'radky' ? contentDir : null, oninput: (e) => change(e.target.value) });
				inputEl.value = value || '';
				break;
			case 'html': {
				const ta = el('textarea', { 'data-editor': 'stavitel', dir: contentDir, oninput: (e) => change(e.target.value) });
				ta.value = value || '';
				wrapper.append(ta);
				if (window.kaletaVytvorEditor) { setTimeout(() => window.kaletaVytvorEditor(ta), 0); }
				return wrapper;
			}
			case 'obrazek': {
				// 3.6 (UXA-13): a thumbnail with Replace and Remove; the address itself (https://…, a {{field}}) only under "Address"
				const box = el('div', { class: 'st-pole st-obrazek-pole' + (error ? ' st-pole-chyba' : '') }, el('span', {}, description), error ? el('small', { class: 'st-chyba-pole', role: 'alert' }, error) : null);
				const shown = (v) => !!v && !String(v).includes('{{');
				const imagePreview = el('img', { class: 'st-obrazek-nahled', alt: '', src: shown(value) ? value : null, hidden: !shown(value) });
				const empty = el('span', { class: 'st-obrazek-prazdny', hidden: !!value }, T('No image chosen'));
				const pick = el('button', { type: 'button', class: 'st-tl st-obrazek-vybrat' });
				const removeButton = el('button', { type: 'button', class: 'st-tl nebezpecne st-obrazek-odebrat' }, T('Remove'));
				const show = (v) => {
					imagePreview.hidden = !shown(v);
					if (shown(v)) { imagePreview.src = v; }
					empty.hidden = !!v;
					removeButton.hidden = !v;
					pick.textContent = v ? T('Replace') : T('Choose image');
				};
				inputEl = el('input', { type: 'text', value: value || '', placeholder: 'media/…, https://…', oninput: (e) => { change(e.target.value); show(e.target.value); } });
				pick.addEventListener('click', () => window.kaletaVyberObrazek && window.kaletaVyberObrazek((o) => {
					inputEl.value = o.url; show(o.url); change(o.url);
					// the description for blind users from the Media library, when the element has none yet (can be overwritten)
					const p = options && options.prvek;
					if (p && 'alt' in p.obsah && !p.obsah.alt && p.obsah.dekorativni !== true && o.nazev) { applyChange(() => { p.obsah.alt = o.nazev; }); redrawRight(); }
				}));
				removeButton.addEventListener('click', () => { inputEl.value = ''; show(''); change(''); });
				show(value || '');
				box.append(el('div', { class: 'st-obrazek-nahled-obal' }, imagePreview, empty), el('span', { class: 'st-pole-radek' }, pick, removeButton),
					el('details', { class: 'st-obrazek-adresa', open: !!value && !/^\/?([A-Za-z0-9_.-]+\/){0,3}media\//.test(value) }, el('summary', {}, T('Address')), inputEl));
				inputEl.setAttribute('aria-label', description + ' – ' + T('Address'));
				return box;
			}
			case 'polozky':
				return itemField(def, Array.isArray(value) ? value : [], change, options);
			default:
				if (def.media === 'video' || def.media === 'soubor') { // a file from Media (section background video, a form's gated file): not a link menu, but a file picker
					const video = def.media === 'video';
					inputEl = el('input', { type: 'text', value: value ?? '', placeholder: video ? 'media/…/video.mp4' : 'media/…/file.pdf', oninput: (e) => change(e.target.value) });
					wrapper.append(el('span', { class: 'st-pole-radek' }, inputEl, el('button', { type: 'button', class: 'st-tl', onclick: () => window.kaletaVyberObrazek && window.kaletaVyberObrazek((o) => {
						if (video && !/\.(mp4|webm)$/i.test(o.url || '')) { setState(T('Choose a video in MP4 or WebM format.'), true); return; }
						inputEl.value = o.url; change(o.url);
					}, false, true) }, T('Media'))));
					return wrapper;
				}
				inputEl = el('input', { type: 'text', value: value ?? '', dir: def.typ === 'text' ? contentDir : null, placeholder: def.typ === 'odkaz' ? T('site page, https://…, #anchor, mailto:, tel:') : (def.priklad || null), // 3.54: a suggested wording, never stored
					'data-odkaz-vyber': def.typ === 'odkaz', oninput: (e) => change(e.target.value) }); // 3.25 (N-U9): the link picker of image/editor.js
		}
		wrapper.append(inputEl);
		return wrapper;
	}

	/**
	 * Items of a field (form fields, tabs, questions…). 3.12 (UX310-18): a list whose schema has a summary (souhrn – the form
	 * fields) shows each item as one row – "Name · text · Required" – that opens into its settings: the basic ones first, the
	 * options of a choice, the price estimate folded (open when set), and the condition behind "Add a condition". The open
	 * rows and groups are remembered per element while the inspector redraws; the saved values are the same as before.
	 */
	function itemField(def, previous, change, options) {
		const wrapper = el('div', { class: 'st-pole' }, el('span', {}, T(def.popisek)));
		// works on a copy: every change (adding, removing and moving too) then goes through zmena → history, save, canvas re-render
		const items = clone(Array.isArray(previous) ? previous : []);
		const save = () => change(clone(items));
		const compact = Array.isArray(def.souhrn);
		const list = state.vybrane + ':' + ((options && options.klic) || def.popisek);
		const PARTS = ['', 'odhad', 'podminka'];
		const openKey = (i, part) => list + '|' + i + '|' + part;
		const isOpen = (i, part) => !!state.otevrene[openKey(i, part)];
		const setOpen = (i, part, open) => { if (open) { state.otevrene[openKey(i, part)] = true; } else { delete state.otevrene[openKey(i, part)]; } };
		// moving or removing an item takes its open rows along
		const reorder = (move) => {
			const flags = items.map((_, j) => PARTS.map((part) => isOpen(j, part)));
			flags.forEach((_, j) => PARTS.forEach((part) => setOpen(j, part, false)));
			move(flags);
			flags.forEach((f, j) => PARTS.forEach((part, n) => setOpen(j, part, f[n])));
		};
		const summaryText = (item) => def.souhrn.map((k) => {
			const d = def.pole[k] || {};
			if (d.typ === 'prepinac') { return item[k] ? T(d.popisek) : ''; }
			if (d.typ === 'vyber') { return T((d.moznosti || {})[item[k] ?? d.vychozi] || String(item[k] ?? '')); }
			return String(item[k] ?? '').trim() || T('(no label)');
		}).filter(Boolean).concat(item.kdyz_pole ? [T('with a condition')] : []).join(' · ');
		items.forEach((item, i) => {
			// a field with the condition „kdyz“ ({pole: hodnota}) shows only when another field of the item has the given value (options only for a select)
			const visible = (d) => !d.kdyz || Object.entries(d.kdyz).every(([pk, pv]) => item[pk] === pv);
			let label = null;
			const control = (k, d) => field(d, item[k], (h) => {
				item[k] = h;
				save();
				if (label && (def.souhrn.includes(k) || k === 'kdyz_pole')) { label.textContent = summaryText(item); } // the row follows, the focus stays
				if (Object.values(def.pole).some((other) => other.kdyz && k in other.kdyz)) { redrawRight(); }
			});
			const actions = el('div', { class: 'st-polozka-akce st-akce' },
				el('button', { type: 'button', title: T('Up'), 'aria-label': T('Up'), onclick: () => { if (i > 0) { reorder((f) => f.splice(i - 1, 0, f.splice(i, 1)[0])); items.splice(i - 1, 0, items.splice(i, 1)[0]); change(clone(items)); redrawRight(); } } }, icon('nahoru')),
				el('button', { type: 'button', class: 'nebezpecne', title: T('Odebrat'), 'aria-label': T('Odebrat'), onclick: () => { reorder((f) => f.splice(i, 1)); items.splice(i, 1); change(clone(items)); redrawRight(); } }, icon('smazat')));
			const fields = Object.entries(def.pole).filter(([, d]) => visible(d));
			if (!compact) {
				const box = el('div', { class: 'st-polozka' });
				fields.forEach(([k, d]) => box.append(control(k, d)));
				box.append(actions);
				wrapper.append(box);
				return;
			}
			const group = (name) => fields.filter(([, d]) => (d.skupina || '') === name);
			label = el('span', {}, summaryText(item));
			const box = el('details', { class: 'st-polozka st-polozka-radek', 'data-polozka': openKey(i, ''), open: isOpen(i, ''), ontoggle: (e) => { if (e.target === box) { setOpen(i, '', box.open); } } },
				el('summary', {}, label));
			group('').forEach(([k, d]) => box.append(control(k, d)));
			const choices = group('moznosti');
			if (choices.length) { box.append(el('div', { class: 'st-polozka-skupina', role: 'group', 'aria-label': T('Options') }, choices.map(([k, d]) => control(k, d)))); }
			// 3.34 B: a choice field of a form can take the open jobs as its options – the server matches the chosen title to the job
			const positions = (D.volby || {}).pozice;
			if (options && options.klic === 'pole' && item.typ === 'vyber' && Array.isArray(positions) && positions.length) {
				box.append(el('button', { type: 'button', class: 'st-tl', 'data-pozice': '', onclick: () => {
					item.moznosti = positions.join('\n');
					if (!String(item.popisek || '').trim()) { item.popisek = T('Position'); }
					save();
					redrawRight();
				} }, T('Fill with the open jobs')));
			}
			const estimate = group('odhad');
			if (estimate.length) {
				// the price estimate: the estimate field's own settings are open, a number's price per unit is folded until set
				const set = estimate.some(([k]) => String(item[k] ?? '') !== '') || item.typ === 'odhad';
				const fold = el('details', { class: 'st-polozka-skupina', open: set || isOpen(i, 'odhad'), ontoggle: (e) => { if (e.target === fold) { setOpen(i, 'odhad', fold.open); } } },
					el('summary', {}, T('Price estimate')), estimate.map(([k, d]) => control(k, d)));
				box.append(fold);
			}
			const condition = group('podminka');
			if (condition.length) {
				const set = condition.some(([k]) => String(item[k] ?? '') !== '');
				if (set || isOpen(i, 'podminka')) {
					// the field labels of the form for the first box (typing any label still works – that is what is saved)
					const listId = 'st-dl-podminka-' + i;
					const others = items.filter((_, j) => j !== i).map((o) => String(o.popisek || '').trim()).filter(Boolean);
					const block = el('div', { class: 'st-polozka-skupina st-podminka', role: 'group', 'aria-label': T('Condition') }, el('strong', {}, T('Condition')),
						el('datalist', { id: listId }, others.map((o) => el('option', { value: o }))));
					condition.forEach(([k, d]) => {
						const c = control(k, d);
						if (k === 'kdyz_pole') { const input = c.querySelector('input'); if (input) { input.setAttribute('list', listId); } }
						block.append(c);
					});
					block.append(el('button', { type: 'button', class: 'st-tl', onclick: () => { condition.forEach(([k]) => { item[k] = ''; }); setOpen(i, 'podminka', false); save(); redrawRight(); } }, T('Remove the condition')));
					box.append(block);
				} else {
					box.append(el('button', { type: 'button', class: 'st-tl st-pridat-podminku', onclick: () => {
						setOpen(i, 'podminka', true);
						redrawRight();
						const input = right.querySelector('[data-polozka="' + CSS.escape(openKey(i, '')) + '"] .st-podminka input');
						if (input) { input.focus(); }
					} }, T('Add a condition')));
				}
			}
			box.append(actions);
			wrapper.append(box);
		});
		wrapper.append(el('button', { type: 'button', class: 'st-tl', onclick: () => {
			const newVersion = {};
			Object.entries(def.pole).forEach(([k, d]) => { newVersion[k] = d.vychozi ?? ''; });
			items.push(newVersion);
			if (compact) { setOpen(items.length - 1, '', true); }
			change(clone(items));
			redrawRight();
			// the new row is open: its first box takes the focus
			const input = compact && right.querySelector('[data-polozka="' + CSS.escape(openKey(items.length - 1, '')) + '"] input, [data-polozka="' + CSS.escape(openKey(items.length - 1, '')) + '"] select');
			if (input) { input.focus(); }
		} }, T('Add item')));
		return wrapper;
	}

	/* ---------- style (of an element and a class) ---------- */

	const HINTS = {
		mezera: ['2xs', 'xs', 's', 'm', 'l', 'xl', '2xl', '3xl', '0'], krok: ['-1', '0', '1', '2', '3', '4', '5'], zaobleni: ['0', 's', 'm', 'l', 'plne'], stin: ['s', 'm', 'l', 'none'],
		barva: Object.keys(D.schema.tokeny.barvy).concat(['transparent']), delka: ['auto', '100%', '50%', 'var(--ka-sirka-textu)', 'var(--ka-sirka)', '20rem', '30rem', '60vh', 'fit-content'],
		sloupce: ['1', '2', '3', '4', 'auto:14rem', 'auto:16rem', 'auto:20rem', '2fr 1fr', '1fr 2fr'], cislo: ['-1', '0', '1', '2'],
		radky: ['1', '2', '3', 'auto 1fr auto'], ramecek: Object.keys((D.schema.styl.ramecek || {}).moznosti || {}).concat(['1px solid linka', '2px dashed primarni']),
		oblast: [],
	};
	const datalists = el('div', { hidden: true }, Object.entries(HINTS).map(([type, values]) => el('datalist', { id: 'st-dl-' + type }, values.map((h) => el('option', { value: h })))));
	/** The anchors of elements on this page: [['#contact', 'Section Contact'], …] – also for the link dialog of the text editor (3.22, U6). */
	function pageAnchors() {
		const anchors = [];
		(function walk(children) { children.forEach((p) => { if (p.kotva) { anchors.push(['#' + p.kotva, labelText(p)]); } if (p.deti) { walk(p.deti); } }); })(state.stavba.deti);
		return anchors;
	}
	window.kaletaKotvy = pageAnchors; // image/editor.js

	/** An approximate token color (for the swatch in the panel) – derived shades are mixed the same way as on the site. */
	function tokenColor(h) {
		const b = D.barvy;
		const mapping = { primarni: b.primarni, sekundarni: b.sekundarni, text: b.text, pozadi: b.pozadi, plocha: b.plocha, bila: '#fff', cerna: '#000',
			'primarni-jemna': 'color-mix(in oklch, ' + b.primarni + ' 12%, ' + b.pozadi + ')', tlumeny: 'color-mix(in oklch, ' + b.text + ' 64%, ' + b.pozadi + ')',
			linka: 'color-mix(in oklch, ' + b.text + ' 14%, ' + b.pozadi + ')', 'na-primarni': '#fff' };
		return mapping[h] || h;
	}

	/** The edited style state: a breakpoint, or hover/press – separately on tablet and mobile (hover_tablet…). */
	function currentState() { return state.stavPrvku ? state.stavPrvku + (state.bp === 'zaklad' ? '' : '_' + state.bp) : state.bp; }
	const INHERITANCE = { zaklad: [], tablet: ['zaklad'], mobil: ['tablet', 'zaklad'], hover: ['zaklad'], hover_tablet: ['hover', 'tablet', 'zaklad'],
		hover_mobil: ['hover_tablet', 'hover', 'mobil', 'tablet', 'zaklad'], aktivni: ['hover', 'zaklad'], aktivni_tablet: ['aktivni', 'hover_tablet', 'hover', 'tablet', 'zaklad'],
		aktivni_mobil: ['aktivni_tablet', 'aktivni', 'hover_mobil', 'hover_tablet', 'hover', 'mobil', 'tablet', 'zaklad'] };
	function inherited(style, key) {
		for (const st of INHERITANCE[currentState()] || []) { if (style[st] && style[st][key] !== undefined) { return style[st][key]; } }
		return '';
	}

	/**
	 * 3.21 (U2): the style groups a non-designer needs for each kind of element. The Style tab shows these; the other groups wait
	 * behind "Show all properties" (a group that already has a value is always shown). null = every group (a component, custom HTML);
	 * a class record has no type and shows every group too. Nothing leaves the data model: every property stays storable.
	 */
	const RELEVANT_GROUPS = (() => {
		const box = ['rozlozeni', 'rozmery', 'mezery', 'pozadi', 'pokrocile']; // sections, containers, grids
		const words = ['typografie', 'mezery']; // headings, text, lists
		const card = ['typografie', 'mezery', 'pozadi']; // text in a box
		const media = ['rozmery', 'mezery', 'pozadi', 'pokrocile']; // images, video, maps
		const widget = ['rozlozeni', 'rozmery', 'mezery', 'pozadi']; // forms, galleries, carousels
		const listing = ['rozlozeni', 'rozmery', 'mezery']; // lists of items
		const row = ['rozlozeni', 'typografie', 'mezery']; // links in a row
		return {
			sekce: box, kontejner: box, mrizka: box,
			nadpis: words, text: words, seznam: words, udaje: words, drobecky: words, pocitadlo: words, hodnoceni: words, obsah: words,
			citat: card, faq: card, casova_osa: card, odpocet: card, cenik: ['rozlozeni', 'typografie', 'mezery', 'pozadi'], zalozky: ['rozlozeni', 'typografie', 'mezery', 'pozadi'],
			tlacitko: ['typografie', 'mezery', 'pozadi', 'pokrocile'], do_poptavky: ['typografie', 'mezery', 'pozadi', 'pokrocile'],
			obrazek: media, video: media, mapa: media, pred_po: media, hotspoty: media, vlozeni: media, logo: ['rozmery', 'mezery'],
			ikona: ['rozmery', 'typografie', 'mezery', 'pozadi'], oddelovac: ['rozmery', 'mezery', 'pozadi'], prubeh: ['rozmery', 'mezery', 'pozadi'],
			formular: widget, galerie: widget, karusel: widget, newsletter: widget, hledani: widget, rezervace: widget, predobjednavka: widget,
			kolekce: listing, novinky: listing, pobocky: listing, recenze_google: ['rozlozeni', 'mezery', 'pozadi'],
			navigace: row, jazyky: row, socialni: row, predchozi_dalsi: row,
			nahoru: ['rozmery', 'pozadi', 'pokrocile'], komponenta: null, html: null,
		};
	})();

	/** Style panel: $cil is an element ({styl}) or a class record; a change goes through zmen (element) or ulozTridu (class). */
	function stylePanel(panel, target, changeKey, shouldSave) {
		target.styl = target.styl && !Array.isArray(target.styl) ? target.styl : {};
		const s = currentState();
		panel.append(el('div', { class: 'st-stav-stylu' },
			el('span', {}, T('Editing: '), el('strong', {}, [{ hover: T('hover and focus'), aktivni: T('pressed') }[state.stavPrvku], state.stavPrvku && state.bp === 'zaklad' ? '' : BP[state.bp]].filter(Boolean).join(' · '))),
			el('span', { class: 'st-skupina', role: 'group', 'aria-label': T('Element state') }, [['', T('Běžný')], ['hover', T('Najetí')], ['aktivni', T('Pressed')]].map(([k, n]) =>
				el('button', { type: 'button', class: 'st-tl', 'aria-pressed': String(state.stavPrvku === k), title: k === 'hover' ? T('Mouse hover – also applies to keyboard focus') : null, onclick: () => { state.stavPrvku = k; redrawRight(); } }, n)))));
		// copying only the style (without content) between elements and pages – the browser keeps it; the same clipboard as the element menu (3.21)
		panel.append(el('div', { class: 'st-pole-radek st-styl-schranka' },
			el('button', { type: 'button', class: 'st-tl', onclick: () => copyStyle(target) }, T('Copy style')),
			el('button', { type: 'button', class: 'st-tl', disabled: !styleClipboard() || shouldSave, onclick: () => pasteStyle(target) }, T('Paste style'))));
		if (s !== 'zaklad') { panel.append(el('p', { class: 'napoveda', style: 'margin:0 0 8px;font-size:12px;color:var(--text-slaby)' }, T('Empty field = same value as on the larger screen (grey).'))); }
		// the first (open) group by element kind: Typography for text, Size for an image, otherwise Layout
		const first = { nadpis: 'typografie', text: 'typografie', tlacitko: 'typografie', seznam: 'typografie', citat: 'typografie', drobecky: 'typografie',
			pocitadlo: 'typografie', obrazek: 'rozmery', video: 'rozmery', mapa: 'rozmery' }[target.typ];
		const groups = first ? { [first]: [] } : {};
		Object.entries(STYLE).forEach(([key, def]) => { (groups[def.skupina] = groups[def.skupina] || []).push([key, def]); });
		const box = el('div', { class: 'st-styl' });
		// 3.21 (U2): groups this kind of element does not need wait behind "Show all properties" (remembered while the builder is open);
		// a group with a value in any state stays; Spacing and the type's first group are open
		const relevant = RELEVANT_GROUPS[target.typ] || null;
		const showAll = !relevant || !!state.otevrene['styl:vse'];
		let hiddenGroups = 0;
		Object.entries(groups).forEach(([group, properties], order) => {
			const isSet = properties.filter(([k]) => target.styl[s] && target.styl[s][k] !== undefined).length;
			const anySet = properties.some(([k]) => Object.values(target.styl).some((st) => st && st[k] !== undefined));
			if (!showAll && !anySet && !relevant.includes(group)) { hiddenGroups++; return; }
			// U19: a space before the count badge (a pill), so the header reads "Spacing 1", not "Spacing1"
			const det = el('details', { open: isSet > 0 || order === 0 || group === 'mezery' }, el('summary', {}, T(D.schema.skupiny_stylu[group]), isSet ? [' ', el('small', { class: 'st-pocet' }, isSet)] : null));
			const content = el('div');
			const set = (key, value) => {
				const perform = () => {
					target.styl[s] = target.styl[s] || {};
					if (value === '') { delete target.styl[s][key]; if (!Object.keys(target.styl[s]).length) { delete target.styl[s]; } } else { target.styl[s][key] = value; }
				};
				if (shouldSave) { perform(); shouldSave(); } else { applyChange(perform, changeKey + ':' + s + ':' + key); }
			};
			if (group === 'rozlozeni' && ((target.styl[s] || {}).zobrazeni || inherited(target.styl, 'zobrazeni')) === 'grid') { content.append(gridEditor(target, s, set)); }
			properties.forEach(([key, def]) => content.append(styleControl(target, key, def, (value) => set(key, value))));
			det.append(content);
			box.append(det);
		});
		if (relevant) {
			box.append(el('label', { class: 'st-zaskrt st-styl-vse' }, el('input', { type: 'checkbox', checked: showAll, onchange: (e) => {
				if (e.target.checked) { state.otevrene['styl:vse'] = true; } else { delete state.otevrene['styl:vse']; }
				redrawRight();
			} }), T('Show all properties'), hiddenGroups ? el('small', {}, T('%s hidden').replace('%s', hiddenGroups)) : null));
		}
		panel.append(box);
	}

	function styleControl(target, key, def, change) {
		const s = currentState();
		change = withFieldMarks(target, key, def, change);
		const value = (target.styl[s] || {})[key] ?? '';
		const inheritedFrom = inherited(target.styl, key);
		let inputEl;
		if (def.typ === 'vyber') {
			inputEl = el('select', { onchange: (e) => change(e.target.value) }, el('option', { value: '' }, inheritedFrom ? '↳ ' + T(def.moznosti[inheritedFrom] || inheritedFrom) : '—'),
				Object.entries(def.moznosti).map(([k, v]) => el('option', { value: k, selected: k === value }, T(v))));
		} else if (def.typ === 'krok') {
			inputEl = stepControl(value, inheritedFrom, change); // 3.21 (U5): named steps, a custom length checked right in the field
		} else if (def.typ === 'mezera') {
			inputEl = spaceControl(value, inheritedFrom, change); // 3.26 (N-U2): the spacing steps, a custom length checked in the field
		} else if (def.typ === 'barva') {
			inputEl = colourControl(value, inheritedFrom, change); // 3.26 (N-U2): the site's colours as swatches, a custom colour checked in the field
		} else {
			const field = el('input', { type: 'text', value: value, placeholder: inheritedFrom, list: HINTS[def.typ] ? 'st-dl-' + def.typ : null,
				onchange: (e) => change(e.target.value.trim()), oninput: (e) => { if (sample) { sample.style.background = tokenColor(e.target.value || inheritedFrom || 'transparent'); } } });
			// color: the swatch is also the color picker (a custom shade as #hex); the site tokens are offered by the list in the field
			const sample = def.typ === 'barva' ? el('label', { class: 'st-vzorek', title: T('Pick a custom colour'), style: 'background:' + tokenColor(value || inheritedFrom || 'transparent') },
				el('input', { type: 'color', 'aria-label': T('Pick a custom colour'), value: /^#[0-9a-f]{6}$/i.test(value) ? value : '#000000',
					oninput: (e) => { sample.style.background = e.target.value; }, onchange: (e) => { field.value = e.target.value; change(e.target.value); } })) : null;
			inputEl = el('span', { class: 'st-pole-radek' }, sample, field,
				def.typ === 'obrazek' ? el('button', { type: 'button', class: 'st-tl', title: T('Media'), onclick: () => window.kaletaVyberObrazek && window.kaletaVyberObrazek((o) => { field.value = o.url; change(o.url); }) }, '…') : null,
				def.typ === 'stin' || def.typ === 'ramecek' ? el('button', { type: 'button', class: 'st-tl', title: T('Compose your own'), 'aria-expanded': 'false', onclick: (e) => {
					const opened = e.currentTarget.getAttribute('aria-expanded') === 'true';
					e.currentTarget.setAttribute('aria-expanded', String(!opened));
					const box = e.currentTarget.closest('.st-vlastnost').querySelector('.st-sklad');
					if (box) { box.remove(); return; }
					e.currentTarget.closest('.st-vlastnost').append((def.typ === 'stin' ? shadowStack : borderStack)(value || inheritedFrom, (h) => { field.value = h; change(h); }));
				} }, '✎') : null);
			if (def.typ === 'ramecek') { field.setAttribute('list', 'st-dl-ramecek'); }
		}
		const id = 'st-v-' + key;
		(inputEl.matches('select') ? inputEl : inputEl.querySelector('select, input[type="text"]')).id = id;
		const error = target.id && state.chyby[state.cestaVybraneho + '.styl.' + s + '.' + key];
		return el('div', { class: 'st-vlastnost' + (value !== '' ? ' nastaveno' : '') + (error ? ' st-pole-chyba' : '') }, el('span', { class: 'st-vlastnost-nazev' }, el('label', { for: id, title: def.css }, T(def.popisek)), fieldMarks(target, key, def, value, change)), inputEl,
			error ? el('small', { class: 'st-chyba-pole', role: 'alert' }, error) : null);
	}

	/** The form a free length may take – the same rule as Style::value() on the server, so the field and the save agree (a unit test compares the two). */
	const LENGTH = /^(auto|0|-?\d{1,5}(\.\d{1,4})?(px|rem|em|%|vw|vh|svh|dvh|ch|fr)|(min|max|clamp|calc)\([-a-z0-9 .,%+*\/()]{1,70}\)|var\(--ka-[a-z0-9-]{1,40}\)|fit-content|min-content|max-content)$/i; // mirrors Style::LENGTH_PATTERN
	/** What the steps of the type scale (–1…5) are for; how big they are is set in Site appearance. */
	const STEP_NAMES = { '-1': 'Small', 0: 'Normal', 1: 'Larger', 2: 'Large', 3: 'Extra large', 4: 'Heading', 5: 'Title' };

	/** The form a free colour may take – the same rule as Style::color() on the server (a unit test compares the two). */
	const COLOUR = /^(#[0-9a-f]{3,8}|transparent|currentColor|(rgba?|hsla?|oklch|oklab|lab|lch|hwb)\([0-9., %\/+-]{3,60}\)|var\(--ka-barva-[a-z-]{1,30}\))$/i; // mirrors Style::COLOR_PATTERN
	/** 3.26 (N-U2): what the spacing steps are (lowercase keys: the words agree with „spacing“ in every language); the sizes are set in Site appearance. */
	const SPACE_NAMES = { 0: 'none', '2xs': 'tiny', xs: 'very small', s: 'small', m: 'medium', l: 'large', xl: 'very large', '2xl': 'huge', '3xl': 'largest' };

	/**
	 * 3.21 (U5), 3.26 (N-U2): a token choice – a select of the design system's tokens and „Custom…“, which reveals a text field
	 * checked as the server checks it: an invalid value („xl“ as a font size, „primarni“ as a margin) is marked at the field and
	 * is not saved. A stored value keeps its form (a token or a custom value), so existing sites render as before; a stored value
	 * the server would refuse shows in the custom field with the message. o: tokens, label(token), pattern, placeholder,
	 * fieldLabel, invalid; colour adds swatch (the sample with the colour picker) and swatches (one button per token).
	 */
	function tokenControl(value, inheritedFrom, change, o) {
		const custom = value !== '' && !o.tokens.includes(value);
		const valid = (h) => h === '' || o.tokens.includes(h) || o.pattern.test(h);
		const wrapper = el('span', { class: 'st-krok' });
		const field = el('input', { type: 'text', class: 'st-krok-vlastni', placeholder: o.placeholder, 'aria-label': T(o.fieldLabel), value: custom ? value : '' });
		const message = el('small', { class: 'st-chyba-pole', role: 'alert', hidden: !custom || valid(value) }, T(o.invalid));
		const mark = (ok) => { message.hidden = ok; const row = wrapper.closest('.st-vlastnost'); if (row) { row.classList.toggle('st-pole-chyba', !ok); } };
		const shown = (h) => { if (o.shown) { o.shown(h || inheritedFrom); } };
		const pick = (h) => { shown(h); change(h); };
		const select = el('select', { onchange: (e) => {
			if (e.target.value === 'vlastni') { wrapper.append(field, message); field.focus(); return; }
			field.remove(); message.remove(); mark(true); pick(e.target.value);
		} }, el('option', { value: '' }, inheritedFrom ? '↳ ' + (o.tokens.includes(inheritedFrom) ? o.label(inheritedFrom) : inheritedFrom) : '—'),
			o.tokens.map((k) => el('option', { value: k, selected: k === value }, o.label(k))),
			el('option', { value: 'vlastni', selected: custom }, T('Custom…')));
		/** A value from outside the select (a swatch, the colour picker): the select and the custom field follow it. */
		const take = (h) => {
			if (o.tokens.includes(h)) { select.value = h; field.remove(); message.remove(); } else { select.value = 'vlastni'; field.value = h; wrapper.append(field, message); }
			mark(true); pick(h);
		};
		field.addEventListener('input', () => { const h = field.value.trim(); mark(valid(h)); if (h !== '' && valid(h)) { shown(h); } });
		field.addEventListener('change', () => { const h = field.value.trim(); if (valid(h)) { pick(h); } });
		wrapper.append(o.swatch ? el('span', { class: 'st-pole-radek' }, o.swatch(take), select) : select);
		if (o.swatches) { wrapper.append(o.swatches(take)); }
		if (custom) { wrapper.append(field, message); }
		return wrapper;
	}

	/** 3.21 (U5): font size – the steps of the type scale (–1…5) and a custom length. */
	function stepControl(value, inheritedFrom, change) {
		return tokenControl(value, inheritedFrom, change, { tokens: (D.schema.tokeny.kroky || HINTS.krok).map(String), label: (k) => k + ' · ' + T(STEP_NAMES[k] || k), pattern: LENGTH,
			placeholder: '18px, 1.25rem', fieldLabel: 'Custom font size', invalid: 'Not a valid size. Use a number with a unit (18px, 1.25rem, 120%) or pick a step.' });
	}

	/** 3.26 (N-U2): a spacing (padding, margin, gap, offsets) – the spacing steps of the design system and a custom length. */
	function spaceControl(value, inheritedFrom, change) {
		return tokenControl(value, inheritedFrom, change, { tokens: ['0', ...(D.schema.tokeny.mezery || HINTS.mezera).filter((k) => k !== '0')], label: (k) => k + ' · ' + T(SPACE_NAMES[k] || k),
			pattern: LENGTH, placeholder: '24px, 1.5rem', fieldLabel: 'Custom spacing', invalid: 'Not a valid spacing. Use a number with a unit (24px, 1.5rem, 5%) or pick a step.' });
	}

	/** 3.26 (N-U2): a colour – the site's colours as a select and as swatches, the sample doubles as the picker of a custom colour. */
	function colourControl(value, inheritedFrom, change) {
		const names = Object.assign({}, D.schema.tokeny.barvy || {}, { transparent: 'Transparent' });
		const tokens = Object.keys(names);
		let sample = null;
		const buttons = [];
		return tokenControl(value, inheritedFrom, change, { tokens, label: (k) => T(names[k] || k), pattern: COLOUR, placeholder: '#1e40af, oklch(…)', fieldLabel: 'Custom colour',
			invalid: 'Not a valid colour. Use #hex, rgb(…) or oklch(…), or pick a colour of the site.',
			shown: (h) => {
				if (sample) { sample.style.background = tokenColor(h || 'transparent'); }
				buttons.forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.token === h)));
			},
			swatch: (take) => (sample = el('label', { class: 'st-vzorek', title: T('Pick a custom colour'), style: 'background:' + tokenColor(value || inheritedFrom || 'transparent') },
				el('input', { type: 'color', 'aria-label': T('Pick a custom colour'), value: /^#[0-9a-f]{6}$/i.test(value) ? value : '#000000',
					oninput: (e) => { sample.style.background = e.target.value; }, onchange: (e) => take(e.target.value) }))),
			swatches: (take) => el('span', { class: 'st-vzorky', role: 'group', 'aria-label': T('Colours of the site') }, tokens.filter((k) => k !== 'transparent').map((k) => {
				const b = el('button', { type: 'button', class: 'st-vzorek-tl', 'data-token': k, title: T(names[k]), 'aria-label': T(names[k]), 'aria-pressed': String(k === value),
					style: 'background:' + tokenColor(k), onclick: () => take(k) });
				buttons.push(b);
				return b;
			})),
		});
	}

	/** Shadow builder: offset, blur, spread, color and opacity → „0 8px 24px color-mix(…)“; color tokens work. */
	function shadowStack(value, change) {
		const m = /^(inset\s+)?(-?[\d.]+)(?:px)?\s+(-?[\d.]+)(?:px)?\s+(-?[\d.]+)?(?:px)?\s*(-?[\d.]+)?(?:px)?\s*(\S+)?/.exec(/^[slm]$|^none$/.test(value) ? '' : value) || [];
		const v = { inset: !!m[1], x: m[2] || '0', y: m[3] || '8', blur: m[4] || '24', spread: m[5] || '0', barva: m[6] && m[6][0] === '#' ? m[6].slice(0, 7) : '#000000', sila: 15 };
		const collapse = () => change((v.inset ? 'inset ' : '') + v.x + 'px ' + v.y + 'px ' + v.blur + 'px ' + v.spread + 'px ' + v.barva + Math.round(v.sila * 2.55).toString(16).padStart(2, '0'));
		const number = (key, labelText, min, max) => el('label', {}, el('span', {}, T(labelText)), el('input', { type: 'number', min, max, value: v[key], oninput: (e) => { v[key] = e.target.value || '0'; collapse(); } }));
		return el('div', { class: 'st-sklad' }, number('x', 'Horizontal', -60, 60), number('y', 'Vertical', -60, 60), number('blur', 'Blur', 0, 120), number('spread', 'Spread', -40, 40),
			el('label', {}, el('span', {}, T('Barva')), el('input', { type: 'color', value: v.barva, oninput: (e) => { v.barva = e.target.value; collapse(); } })),
			el('label', {}, el('span', {}, T('Strength')), el('input', { type: 'range', min: 3, max: 60, value: v.sila, oninput: (e) => { v.sila = +e.target.value; collapse(); } })),
			el('label', { class: 'st-zaskrt' }, el('input', { type: 'checkbox', checked: v.inset, onchange: (e) => { v.inset = e.target.checked; collapse(); } }), T('Inset')));
	}

	/** Border builder: width, line and color (a token or custom) → „2px dashed primarni“. */
	function borderStack(value, change) {
		const m = /^(\d+(?:\.\d)?)px\s+(solid|dashed|dotted|double)\s+(\S+)$/.exec(value) || [];
		const v = { sirka: m[1] || '1', cara: m[2] || 'solid', barva: m[3] || 'linka' };
		const collapse = () => change(v.sirka + 'px ' + v.cara + ' ' + v.barva);
		return el('div', { class: 'st-sklad' },
			el('label', {}, el('span', {}, T('Width')), el('input', { type: 'number', min: 1, max: 20, value: v.sirka, oninput: (e) => { v.sirka = e.target.value || '1'; collapse(); } })),
			el('label', {}, el('span', {}, T('Čára')), el('select', { onchange: (e) => { v.cara = e.target.value; collapse(); } },
				[['solid', 'plná'], ['dashed', 'čárkovaná'], ['dotted', 'tečkovaná'], ['double', 'dvojitá']].map(([k, n]) => el('option', { value: k, selected: k === v.cara }, T(n))))),
			el('label', {}, el('span', {}, T('Barva')), el('input', { type: 'text', list: 'st-dl-barva', value: v.barva, onchange: (e) => { v.barva = e.target.value.trim() || 'linka'; collapse(); } })));
	}

	/**
	 * Grid editor: a preview of columns and rows, quick presets and naming areas by clicking into cells
	 * (nested elements then get „Oblast v mřížce“ (Grid area)). Writes to the properties sloupce, radky and oblasti.
	 */
	function gridEditor(target, s, set) {
		const value = (k) => (target.styl[s] || {})[k] || inherited(target.styl, k);
		const columns = value('sloupce') || '1';
		const columnCount = /^\d+$/.test(columns) ? +columns : /^auto:/.test(columns) ? 3 : columns.trim().split(/\s+/).length;
		const areas = value('oblasti') ? value('oblasti').split('/').map((r) => r.trim().split(/\s+/)) : [];
		const rows = value('radky');
		const rowCount = Math.max(areas.length, /^\d+$/.test(rows) ? +rows : rows ? rows.trim().split(/\s+/).length : 0, 1);
		const widths = /^\d+$/.test(columns) || /^auto:/.test(columns) ? Array(columnCount).fill('1fr') : columns.trim().split(/\s+/);
		const grid = el('div', { class: 'st-mrizka-nahled', style: 'grid-template-columns:' + widths.map((w) => /fr$/.test(w) ? w : 'auto').join(' ') });
		for (let r = 0; r < rowCount; r++) {
			for (let c = 0; c < Math.min(columnCount, 12); c++) {
				const name = (areas[r] || [])[c] || '.';
				grid.append(el('input', { type: 'text', value: name === '.' ? '' : name, 'aria-label': T('Area') + ' ' + (r + 1) + '/' + (c + 1), placeholder: '·',
					onchange: (e) => {
						const table = Array.from({ length: rowCount }, (_, ri) => Array.from({ length: Math.min(columnCount, 12) }, (_, childIndex) => (areas[ri] || [])[childIndex] || '.'));
						table[r][c] = (e.target.value.trim().toLowerCase().replace(/[^a-z0-9-]/g, '') || '.').replace(/^(\d)/, 'o$1');
						set('oblasti', table.every((ra) => ra.every((x) => x === '.')) ? '' : table.map((ra) => ra.join(' ')).join(' / '));
					} }));
			}
		}
		const preset = (text, h) => el('button', { type: 'button', class: 'st-tl', 'aria-pressed': String(columns === h), onclick: () => set('sloupce', h) }, text);
		return el('div', { class: 'st-mrizka' },
			el('div', { class: 'st-mrizka-predvolby' }, preset('1', '1'), preset('2', '2'), preset('3', '3'), preset('4', '4'), preset('2 : 1', '2fr 1fr'), preset('1 : 2', '1fr 2fr'), preset(T('fit to space'), 'auto:16rem')),
			el('div', { class: 'st-mrizka-radky' }, el('span', {}, T('Rows')),
				el('button', { type: 'button', class: 'st-tl', 'aria-label': T('Remove row'), onclick: () => set('radky', rowCount > 1 ? String(rowCount - 1) : '') }, '−'),
				el('strong', {}, String(rowCount)),
				el('button', { type: 'button', class: 'st-tl', 'aria-label': T('Add row'), onclick: () => set('radky', String(Math.min(12, rowCount + 1))) }, '+')),
			grid,
			el('small', {}, T('Type area names into the cells (the same name across several cells = the element spans them). Then give the nested element its “Grid area”.')));
	}

	/* ---------- advanced: tag, classes, anchor ---------- */

	function advancedPanel(panel, p, s) {
		if (p.typ === 'nadpis') {
			// 3.21 (U9): a heading's tag is its Level in Content (headingLevel) – one place, not two
			panel.append(el('p', { class: 'napoveda', style: 'margin:0 0 8px;font-size:12px;color:var(--text-slaby)' }, T('The HTML tag of a heading is its Level in the Content tab.')));
		} else if (s.znacky.length > 1) {
			panel.append(field({ typ: 'vyber', popisek: 'HTML tag', moznosti: Object.fromEntries(s.znacky.map((z) => [z, '<' + z + '>'])) }, p.znacka, (h) => applyChange(() => { p.znacka = h; })));
		}
		panel.append(
			field({ typ: 'text', popisek: 'Name in Structure' }, p.popis || '', (h) => applyChange(() => { if (h) { p.popis = h; } else { delete p.popis; } }, 'popis:' + p.id)),
			field({ typ: 'text', popisek: 'Anchor (id for a #… link)' }, p.kotva || '', (h) => applyChange(() => { if (h) { p.kotva = h; } else { delete p.kotva; } }, 'kotva:' + p.id)),
		);
		const classes = p.tridy || [];
		const newClass = el('input', { type: 'text', list: 'st-dl-tridy', placeholder: T('e.g. card'), onkeydown: (e) => { if (e.key === 'Enter') { e.preventDefault(); addClass(); } } });
		const addClass = () => {
			const name = newClass.value.trim().toLowerCase();
			if (!/^(?!ka-)[a-z][a-z0-9-]{0,40}(__[a-z0-9-]{1,30})?(--[a-z0-9-]{1,30})?$/.test(name) || classes.includes(name)) { return; }
			applyChange(() => { p.tridy = classes.concat([name]); });
		};
		panel.append(el('div', { class: 'st-pole' }, el('span', {}, T('Classes')),
			el('div', { class: 'st-tridy' }, classes.map((t) => el('span', { class: 'st-trida' },
				el('a', { href: '#', title: T('Edit class'), onclick: (e) => { e.preventDefault(); state.trida = t; redrawRight(); } }, '.' + t),
				el('button', { type: 'button', title: T('Remove class from element'), onclick: () => applyChange(() => { p.tridy = classes.filter((x) => x !== t); if (!p.tridy.length) { delete p.tridy; } }) }, '×')))),
			el('span', { class: 'st-pole-radek' }, newClass, el('button', { type: 'button', class: 'st-tl', onclick: addClass }, T('Přidat'))),
			el('datalist', { id: 'st-dl-tridy' }, Object.keys(D.tridy).map((t) => el('option', { value: t }))),
			el('small', { style: 'color:var(--text-slaby)' }, T('A class shares its look between elements on all pages. Click a class to edit it.'))));
		const cssField = el('textarea', { rows: 4, placeholder: 'transition: transform .2s;\nbackdrop-filter: blur(8px);', onchange: (e) => applyChange(() => { const h = e.target.value.trim(); if (h) { p.css = h; } else { delete p.css; } }) });
		cssField.value = p.css || '';
		const attributeField = el('textarea', { rows: 3, placeholder: 'data-event=cta\naria-label=' + T('Main call to action'), onchange: (e) => applyChange(() => {
			const attributes = {};
			e.target.value.split('\n').forEach((row) => { const i = row.indexOf('='); if (i > 0) { attributes[row.slice(0, i).trim()] = row.slice(i + 1).trim(); } });
			if (Object.keys(attributes).length) { p.atributy = attributes; } else { delete p.atributy; }
		}) });
		attributeField.value = Object.entries(p.atributy || {}).map(([k, v]) => k + '=' + v).join('\n');
		panel.append(el('h3', {}, T('Custom CSS and attributes')),
			el('label', { class: 'st-pole' + (state.chyby[state.cestaVybraneho + '.css'] ? ' st-pole-chyba' : '') }, el('span', {}, T('CSS for this element only (property: value;)')), cssField,
				state.chyby[state.cestaVybraneho + '.css'] ? el('small', { class: 'st-chyba-pole' }, state.chyby[state.cestaVybraneho + '.css']) : null),
			el('label', { class: 'st-pole' + (state.chyby[state.cestaVybraneho + '.atributy'] ? ' st-pole-chyba' : '') }, el('span', {}, T('Attributes (name=value, one per line; data-…, aria-…, title, lang, role, rel)')), attributeField,
				state.chyby[state.cestaVybraneho + '.atributy'] ? el('small', { class: 'st-chyba-pole' }, state.chyby[state.cestaVybraneho + '.atributy']) : null));
		const cond = p.podminky || {};
		const setCondition = (key, h) => applyChange(() => { p.podminky = Object.assign({}, p.podminky || {}); if (h) { p.podminky[key] = h; } else { delete p.podminky[key]; } if (!Object.keys(p.podminky).length) { delete p.podminky; } });
		panel.append(el('h3', {}, T('Display conditions')),
			field({ typ: 'vyber', popisek: 'Komu', moznosti: { '': 'všem', ne: 'visitors only (not signed in)', ano: 'only people signed in to the administration' } }, cond.prihlaseni || '', (h) => setCondition('prihlaseni', h)),
			el('div', { class: 'st-pole-radek' },
				el('label', { class: 'st-pole' }, el('span', {}, T('Show from')), el('input', { type: 'date', value: cond.od || '', onchange: (e) => setCondition('od', e.target.value) })),
				el('label', { class: 'st-pole' }, el('span', {}, T('Show until (inclusive)')), el('input', { type: 'date', value: cond.do || '', onchange: (e) => setCondition('do', e.target.value) }))));
		// language versions: nothing checked = every version; shown on a single-language site only when a build already has the condition
		const languages = D.jazyky || [];
		const chosenLanguages = Array.isArray(cond.jazyky) ? cond.jazyky : null;
		if (languages.length > 1 || chosenLanguages) {
			panel.append(el('div', { class: 'st-pole' }, el('span', {}, T('Only in these language versions (none checked = all)')),
				languages.map((l) => el('label', { class: 'st-zaskrt' }, el('input', { type: 'checkbox', checked: !!chosenLanguages && chosenLanguages.includes(l.kod), onchange: (e) => {
					const list = (chosenLanguages || []).filter((k) => k !== l.kod);
					if (e.target.checked) { list.push(l.kod); }
					setCondition('jazyky', list.length ? list : null);
				} }), l.nazev))));
		}
		// 3.56 (A4): only when a field of the item is filled – any of the checked ones; the fields of the collection whose items
		// the element receives (the nearest list, else the item template), and a key set elsewhere (Claude) the list lacks
		// stays as an extra checked box – the editor never drops it
		// (3.56 review: inside a list of categories the category's fields – CollectionCategories::builderFields – not the items')
		const filledList = enclosingList(p.id);
		const filledFrom = filledList && filledList.p.obsah.zdroj === 'kategorie' ? { vestavene: true, pole: D.poleKategorie || [] } : elementCollection(p.id);
		const chosenFilled = Array.isArray(cond.vyplneno) ? cond.vyplneno : [];
		if (filledFrom || chosenFilled.length) {
			const offered = filledFrom ? (filledFrom.vestavene === false ? [] : [['nazev', T('Název')]]).concat(filledFrom.pole.map((f) => [f.klic, f.popisek || f.klic])) : [];
			chosenFilled.forEach((k) => { if (!offered.some(([key]) => key === k)) { offered.push([k, '{{' + k + '}}']); } });
			panel.append(el('div', { class: 'st-pole' }, el('span', {}, T('Show only when filled (any of the checked fields)')),
				offered.map(([key, name]) => el('label', { class: 'st-zaskrt' }, el('input', { type: 'checkbox', value: key, checked: chosenFilled.includes(key), onchange: (e) => {
					const list = chosenFilled.filter((k) => k !== key);
					if (e.target.checked) { list.push(key); }
					setCondition('vyplneno', list.length ? list : null);
				} }), name))));
		}
		// a query parameter of the page address: a campaign link (?utm_campaign=jaro) or a variant (?variant=b)
		const parameter = cond.parametr || {};
		const setParameter = (name, value) => setCondition('parametr', name ? Object.assign({ nazev: name }, value ? { hodnota: value } : {}) : null);
		panel.append(el('div', { class: 'st-pole-radek' },
				el('label', { class: 'st-pole' }, el('span', {}, T('Only with a URL parameter (name)')),
					el('input', { type: 'text', value: parameter.nazev || '', placeholder: 'utm_campaign', maxlength: 40, onchange: (e) => setParameter(e.target.value.trim(), parameter.hodnota || '') })),
				el('label', { class: 'st-pole' }, el('span', {}, T('…with the value (empty = any)')),
					el('input', { type: 'text', value: parameter.hodnota || '', placeholder: 'spring', maxlength: 80, disabled: !parameter.nazev, onchange: (e) => setParameter(parameter.nazev || '', e.target.value.trim()) }))),
			el('div', {}, state.chyby[state.cestaVybraneho + '.podminky'] ? el('small', { class: 'st-chyba-pole' }, state.chyby[state.cestaVybraneho + '.podminky']) : null, // el() skips null – append() would write "null"
				el('small', { style: 'color:var(--text-slaby)' }, T('On the canvas the element is always visible. On the website it appears only when the conditions are met – for example a promotional banner for a week.') + ' '
					+ T('A page with a date, sign-in or URL parameter condition is assembled for every visit (it is not cached).'))));
		panel.append(el('h3', {}, T('Visibility')), visibilityRow(p));
	}

	/* ---------- editing a shared class ---------- */

	const classTimer = {};
	const classUnsaved = {}; // class => { send } of its last edit until the server has stored it (4.3)
	/** Stores the edits of shared classes that still wait; false = one was refused or could not be sent (the bar says why). */
	function saveClasses() {
		return Promise.all(Object.keys(classUnsaved).map((name) => {
			clearTimeout(classTimer[name]);
			classQueue[name] = (classQueue[name] || Promise.resolve()).then(() => (classUnsaved[name] ? classUnsaved[name].send() : null));
			return classQueue[name];
		})).then(() => Object.keys(classUnsaved).length === 0);
	}
	const classQueue = {}; // saves of one class go one after another: each starts from the form the one before stored
	function classesPanel() {
		const name = state.trida;
		const record = D.tridy[name] || (D.tridy[name] = { styl: {}, css: '' });
		if (Array.isArray(record.styl)) { record.styl = {}; }
		const saveClass = () => {
			setState(T('Unsaved…'));
			classUnsaved[name] = { send };
			clearTimeout(classTimer[name]); // a timer for each class separately – switching to another class does not cancel saving the previous one
			classTimer[name] = setTimeout(() => { classQueue[name] = (classQueue[name] || Promise.resolve()).then(send); }, 500);
		};
		const send = () => {
			const edit = classUnsaved[name]; // a later edit has its own – it stays unsaved
			return query(D.adresy.trida, { name, styl: JSON.stringify(record.styl), css: record.css, verze: record.verze || '' }).then((j) => stored(j, edit));
		};
		const stored = (j, edit) => {
			if (j.konflikt) { // 4.1.6: changed by somebody else (or by Claude) since this builder loaded it
				setState(j.chyba, true);
				return confirmAction(j.chyba, T('Overwrite with mine'), T('Load newer')).then((mine) => {
					if (mine) { record.verze = j.verze; return send(); }
					clearTimeout(classTimer[name]);
					delete classUnsaved[name];
					D.tridy = j.tridy;
					setState(T('Newer version loaded'));
					if (state.trida === name) { redrawRight(); }
					refreshPreview();
				});
			}
			if (!j.ok) { setState(j.chyba, true); return; }
			if (classUnsaved[name] === edit) { delete classUnsaved[name]; }
			D.tridy = j.tridy;
			record.verze = (j.tridy[name] || {}).verze;
			noteLook(j);
			setState(j.chyby ? T('Class saved with a warning') : (D.vzhled.koncept ? T('Class saved to the draft look') : T('Class saved – it applies on all pages')), !!j.chyby);
			refreshPreview();
		};
		const panel = el('div', { class: 'st-panel' });
		right.replaceChildren(el('div', { class: 'st-hlava-prvku' }, el('strong', {}, T('Class') + ' .' + name),
			el('div', { class: 'st-akce' }, el('button', { type: 'button', title: T('Back to element'), onclick: () => { state.trida = null; redrawRight(); } }, icon('zavrit')))), panel);
		panel.append(el('p', { style: 'margin:0 0 10px;font-size:12px;color:var(--text-slaby)' }, T('Class changes apply to all elements with this class across the site. Visitors see them after you publish the look in Site appearance.')));
		if (!D.adresy.smazSekci) {
			// shared classes are edited only by an administrator (the server enforces it too)
			panel.append(el('p', { class: 'st-prazdno', style: 'text-align:left;padding:0' }, T('Only an administrator edits a shared class – a change applies to the whole website. Set the look of a single element in its style.')));
			return;
		}
		stylePanel(panel, record, 'trida:' + name, saveClass);
		// 4.0.2: the declarations belong to the state being edited – the base ones in record.css, the others in record.styl.css (Style::STATE_CSS)
		const s = currentState();
		const css = el('textarea', { rows: 5, placeholder: 'transition: transform .2s;', oninput: (e) => {
			if (s === 'zaklad') { record.css = e.target.value; } else { record.styl.css = { ...record.styl.css, [s]: e.target.value }; }
			saveClass();
		} });
		css.value = (s === 'zaklad' ? record.css : (record.styl.css || {})[s]) || '';
		const whereParts = el('p', { class: 'st-prazdno', style: 'text-align:left;padding:0' }, T('Checking where the class is used…'));
		query(D.adresy.trida, { name, pouziti: '1' }).then((j) => {
			whereParts.textContent = j.ok ? (j.pouziti.length ? T('Used in: ') + j.pouziti.join(', ') : T('The class is not used in any published or draft build yet.')) : '';
		});
		const newName = el('input', { type: 'text', value: name, 'aria-label': T('New class name') });
		panel.append(el('h3', {}, T('Custom CSS')), el('label', { class: 'st-pole' }, el('span', {}, s === 'zaklad' ? T('Extra declarations (property: value;)') : T('Extra declarations only in the state you are editing (property: value;)')), css),
			el('h3', {}, T('Where it is used')), whereParts);
		if (D.adresy.smazSekci) { // renaming and deleting is allowed to an administrator (the change affects the whole site)
			panel.append(el('h3', {}, T('Rename')), el('span', { class: 'st-pole-radek' }, newName, el('button', { type: 'button', class: 'st-tl', onclick: () => {
				const fresh = newName.value.trim().toLowerCase();
				if (!fresh || fresh === name) { return; }
				// first save unsaved changes, then rename in all builds and reload the editor
				save().then((ok) => (ok ? saveClasses() : false)).then((ok) => (ok ? query(D.adresy.trida, { name, novy_nazev: fresh }) : null)).then((j) => {
					if (!j) { return; }
					if (!j.ok) { setState(j.chyba, true); return; }
					window.location.reload();
				});
			} }, T('Rename'))));
		}
		if (!D.adresy.smazSekci) { return; }
		panel.append(el('button', { type: 'button', class: 'st-tl', onclick: () => confirmAction(T('Delete class .') + name + T('? Elements keep it in the structure, but it will lose its look.'), T('Smazat')).then((yes) => {
				if (!yes) { return; }
				query(D.adresy.trida, { name, smazat: '1', verze: record.verze || '' }).then((j) => { if (!j.ok) { setState(j.chyba, true); if (j.konflikt) { D.tridy = j.tridy; redrawRight(); } return; } D.tridy = j.tridy; noteLook(j); clearTimeout(classTimer[name]); delete classUnsaved[name]; state.trida = null; redrawRight(); refreshPreview(); });
			}) }, T('Delete class')));
	}

	/* ---------- tablet: the panels as overlays opened from icon rails (3.23, U15) ---------- */

	/**
	 * Below 1180 px (stavitel.css; 1024 px until 3.23.1, N-U5) the left and right panels fold into icon rails beside the canvas and open over it, so the
	 * page keeps most of the width. root[data-panel] says which one is open ('levy', 'pravy' or none); on a desktop the
	 * rails are hidden and the attribute changes nothing. Esc (keys), a tap on the page or inserting an element close it.
	 */
	let railButtons = {};
	function setPanel(which, returnFocus, keepFocus) {
		const before = root.dataset.panel || '';
		if (which) { root.dataset.panel = which; } else { delete root.dataset.panel; }
		Object.entries(railButtons).forEach(([key, b]) => b.setAttribute('aria-expanded', String(!!which && key.startsWith(which) && (which === 'pravy' || state.levo === key.split(':')[1]))));
		if (which && which !== before && narrowLayout.matches && !keepFocus) {
			const panel = which === 'levy' ? left : right;
			const first = panel.querySelector('[role="tab"][aria-selected="true"], input, select, textarea, button, a[href]');
			if (first) { first.focus(); }
		}
		if (!which && before && returnFocus) {
			const back = before === 'levy' ? railButtons['levy:' + state.levo] : railButtons.pravy;
			if (back && narrowLayout.matches) { back.focus(); }
		}
	}
	const narrowLayout = window.matchMedia('(max-width: 1179px)');
	function railButton(key, iconName, name, controls, open) {
		const b = el('button', { type: 'button', class: 'st-tl', title: name, 'aria-label': name, 'aria-controls': controls, 'aria-expanded': 'false', onclick: open }, icon(iconName));
		railButtons[key] = b;
		return b;
	}
	function leftRailOpen(tab) {
		return () => {
			if (root.dataset.panel === 'levy' && state.levo === tab) { setPanel('', true); return; }
			if (state.levo !== tab) { state.levo = tab; redrawLeft(); }
			setPanel('levy');
		};
	}

	/* ---------- start ---------- */

	createBar();
	left = el('aside', { class: 'st-levy', id: 'st-panel-levy', 'aria-label': T('Elements and structure') });
	right = el('aside', { class: 'st-pravy', id: 'st-panel-pravy', 'aria-label': T('Properties') });
	frame2 = el('div', { class: 'st-ramec', 'data-bp': 'zaklad' });
	scale = el('span', { class: 'st-meritko', 'aria-hidden': 'true' });
	const leftRail = el('nav', { class: 'st-pruh st-pruh-levy', 'aria-label': T('Elements and structure') },
		railButton('levy:pridat', 'pridat', T('Přidat'), 'st-panel-levy', leftRailOpen('pridat')), railButton('levy:struktura', 'strom', T('Structure'), 'st-panel-levy', leftRailOpen('struktura')));
	const rightRail = el('nav', { class: 'st-pruh st-pruh-pravy', 'aria-label': T('Properties') },
		railButton('pravy', 'vlastnosti', T('Properties'), 'st-panel-pravy', () => setPanel(root.dataset.panel === 'pravy' ? '' : 'pravy', root.dataset.panel === 'pravy')));
	root.append(leftRail, left, el('main', { class: 'st-platno', onpointerdown: () => setPanel('') }, frame2, scale), right, rightRail, datalists);
	new ResizeObserver(() => previewSize(preview)).observe(frame2);
	root.hidden = false;
	// 3.20 (C2): #element=<id> in the address selects that element on opening (an enquiry links to the form it came from) and the
	// canvas scrolls to it once drawn; an unknown id is ignored. The hash is dropped so a reload after a save does not reselect it.
	const wanted = /(?:^#|[#&])element=([A-Za-z0-9_-]+)/.exec(location.hash || '');
	const wantsVersions = location.hash === '#versions'; // 4.7.0: from a row of the change log
	if (wanted && find(wanted[1])) {
		state.vybrane = wanted[1];
		state.pravo = 'obsah';
		scrollToId = state.vybrane;
	}
	if (wanted || wantsVersions) { history.replaceState(null, '', location.pathname + location.search); }
	redraw();
	refreshPreview();
	if (wantsVersions && D.adresy.revize) { versionsDialog(); }
	document.addEventListener('keydown', keys);
	document.addEventListener('kaleta:leave', (e) => { e.preventDefault(); leave(e.detail); }); // 4.3: the palette (image/admin.js)
	document.addEventListener('paste', onPaste);
	left.addEventListener('keydown', treeShortcuts, true); left.addEventListener('contextmenu', treeShortcuts); // 3.21 (U8, U18)
	// no tour on a phone: there the builder shows only "needs a bigger screen" instead of itself (stavitel.css, same width);
	// it is not marked as seen, so it starts on the first opening on a desktop or tablet
	const narrow = window.matchMedia('(max-width: 719px)').matches;
	try { if (!narrow && !localStorage.getItem('ka-st-prohlidka')) { setTimeout(() => tour(0), 800); } } catch (e) { /* private mode */ }
	state.ulozeno = JSON.stringify(state.stavba);
	root.addEventListener('focusout', () => setTimeout(adoptSanitized, 0));
	window.addEventListener('pointerdown', (e) => { state.stisk = e.button === 0; }, true); // a native menu of the right button may swallow the release
	['pointerup', 'pointercancel', 'dragend', 'blur'].forEach((e) => window.addEventListener(e, () => { state.stisk = false; setTimeout(() => { adoptSanitized(); redrawBar(); }, 0); }, true));
	window.addEventListener('focus', () => { if (state.pokusy && rejectInvalid()) { (state.prihlaseni ? refreshToken() : Promise.resolve()).then(save); } });
	// 3.23 (U10): back in the window, the choices of dynamic elements are asked again (a category or a service added in another tab)
	let choicesAsked = Date.now();
	window.addEventListener('focus', () => {
		if (!D.adresy.volby || Date.now() - choicesAsked < 15000) { return; }
		choicesAsked = Date.now();
		query(D.adresy.volby).then((j) => {
			if (!j.ok || !j.volby) { return; }
			const before = JSON.stringify([D.kolekce, D.volby]);
			D.kolekce = j.kolekce;
			D.volby = j.volby;
			if (JSON.stringify([D.kolekce, D.volby]) !== before && state.vybrane && state.pravo === 'obsah' && state.trida === null) { redrawRight(); }
		});
	});
	// unsaved changes: the browser asks whether to really leave the page; if so, they are sent once more in the background (keepalive)
	window.addEventListener('beforeunload', (e) => { if (rejectInvalid() || state.uklada || wrongTime() || Object.keys(classUnsaved).length) { save(); saveClasses(); e.preventDefault(); e.returnValue = ''; } });
	window.addEventListener('pagehide', () => {
		if (!rejectInvalid() || state.konflikt) { return; }
		const f = new FormData();
		f.append('_csrf', csrf); f.append('stavba', JSON.stringify(state.stavba)); f.append('verze', state.verze);
		try { fetch(D.adresy.uloz, { method: 'POST', body: f, credentials: 'same-origin', keepalive: true }); } catch (e) { /* over the keepalive limit – the warning has already been shown */ }
	});
})();
