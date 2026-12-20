/* Kaleta - light / dark mode of the admin: set before the page renders so it does not flicker.
 * A separate file because of the admin's Content-Security-Policy (no inline scripts). */
try { var t = localStorage.getItem('kaleta-tema'); if (t) { document.documentElement.setAttribute('data-tema', t); } } catch (e) {}
/* 4.1.2 (N177): "Recently opened" of the command palette holds names and e-mails. A page for signed-out people (data-signed-out on
 * this script: the sign-in and the password page) forgets it here and, by the storage event, in the other tabs (image/admin.js);
 * the copy 4.1.1 and older kept in localStorage goes on every page. */
try {
	var recentKey = 'kaleta-paleta-posledni';
	var typedKey = 'kaleta-rozepsane'; // 4.1.7: the replies and notes being written (image/admin.js, data-keep-text) go the same way
	if (document.currentScript.hasAttribute('data-signed-out')) {
		[recentKey, typedKey].forEach(function (key) { sessionStorage.removeItem(key); localStorage.setItem(key, ''); localStorage.removeItem(key); });
	}
	localStorage.removeItem(recentKey);
} catch (e) {}
