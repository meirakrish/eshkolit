/* Eshkolit cookie consent. Vanilla JS; all text is set with textContent. */
(function () {
	'use strict';
	var C = window.ESHKOLIT_COOKIES;
	if (!C) { return; }
	var T = C.i18n, NAME = 'eshkolit_consent', box = null, badge = null;

	function el(tag, cls, text) { var n = document.createElement(tag); if (cls) { n.className = cls; } if (text !== undefined) { n.textContent = text; } return n; }
	function read() {
		var m = document.cookie.match(new RegExp('(?:^|; )' + NAME + '=([^;]*)'));
		if (!m) { return null; }
		try { var v = JSON.parse(decodeURIComponent(m[1])); return v && v.v === C.version ? v : null; } catch (e) { return null; }
	}
	function write(a, m) {
		var v = { v: C.version, a: a ? 1 : 0, m: m ? 1 : 0, t: Math.floor(Date.now() / 1000) };
		var d = new Date(Date.now() + C.days * 864e5);
		document.cookie = NAME + '=' + encodeURIComponent(JSON.stringify(v)) + '; expires=' + d.toUTCString() + '; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
		return v;
	}

	var loaded = { a: false, m: false };
	function inject(html) {
		var t = document.createElement('template'); t.innerHTML = html;
		Array.prototype.forEach.call(t.content.childNodes, function (n) {
			if (n.nodeName === 'SCRIPT') {
				var s = document.createElement('script');
				Array.prototype.forEach.call(n.attributes, function (at) { s.setAttribute(at.name, at.value); });
				s.text = n.text;
				document.head.appendChild(s);
			} else if (n.nodeType === 1) { document.body.appendChild(n); }
		});
	}
	function apply(v) {
		if (C.gcm && typeof window.gtag === 'function') {
			window.gtag('consent', 'update', {
				analytics_storage: v.a ? 'granted' : 'denied',
				ad_storage: v.m ? 'granted' : 'denied',
				ad_user_data: v.m ? 'granted' : 'denied',
				ad_personalization: v.m ? 'granted' : 'denied'
			});
		}
		if (typeof window.wp_set_consent === 'function') {
			window.wp_set_consent('statistics', v.a ? 'allow' : 'deny');
			window.wp_set_consent('statistics-anonymous', v.a ? 'allow' : 'deny');
			window.wp_set_consent('marketing', v.m ? 'allow' : 'deny');
			window.wp_set_consent('functional', 'allow');
			window.wp_set_consent('preferences', 'allow');
		}
		if (v.a && !loaded.a && C.analytics) { loaded.a = true; inject(C.analytics); }
		if (v.m && !loaded.m && C.marketing) { loaded.m = true; inject(C.marketing); }
		document.dispatchEvent(new CustomEvent('eshkolit_consent', { detail: { analytics: !!v.a, marketing: !!v.m } }));
	}

	function close() { if (box) { box.remove(); box = null; } if (badge) { badge.hidden = false; } }

	function choose(a, m) {
		var prev = read();
		var v = write(a, m);
		apply(v);
		close();
		// Withdrawing consent: reload so that the code that was loaded stops running.
		if (prev && ((prev.a && !a) || (prev.m && !m))) { location.reload(); }
	}

	function open(showCustom) {
		if (box) { return; }
		var cur = read() || { a: 0, m: 0 };
		box = el('div', 'ilc-ck');
		box.setAttribute('role', 'dialog'); box.setAttribute('aria-modal', 'false'); box.setAttribute('aria-label', T.title); box.setAttribute('dir', 'rtl');
		var inner = el('div', 'ilc-ck-in');
		inner.appendChild(el('strong', 'ilc-ck-title', T.title));
		var p = el('p', 'ilc-ck-text', C.text + ' ');
		if (C.privacy) { var a = el('a', '', T.privacy); a.href = C.privacy; p.appendChild(a); }
		inner.appendChild(p);

		var opts = el('div', 'ilc-ck-opts'); opts.hidden = !showCustom;
		function row(label, desc, checked, disabled) {
			var l = el('label', 'ilc-ck-row'); var i = el('input'); i.type = 'checkbox'; i.checked = checked; i.disabled = !!disabled;
			var s = el('span'); s.appendChild(el('b', '', label)); s.appendChild(el('small', '', desc));
			l.appendChild(i); l.appendChild(s); opts.appendChild(l); return i;
		}
		row(T.necessary, T.necDesc, true, true);
		var ia = row(T.stats, T.statsDesc, !!cur.a), im = row(T.marketing, T.mktDesc, !!cur.m);
		inner.appendChild(opts);

		var btns = el('div', 'ilc-ck-btns');
		var b1 = el('button', 'ilc-ck-btn', T.acceptAll), b2 = el('button', 'ilc-ck-btn', T.rejectAll), b3 = el('button', 'ilc-ck-btn is-link', showCustom ? T.save : T.custom);
		[b1, b2, b3].forEach(function (b) { b.type = 'button'; btns.appendChild(b); });
		b1.addEventListener('click', function () { choose(true, true); });
		b2.addEventListener('click', function () { choose(false, false); });
		b3.addEventListener('click', function () {
			if (opts.hidden) { opts.hidden = false; b3.textContent = T.save; } else { choose(ia.checked, im.checked); }
		});
		inner.appendChild(btns);
		box.appendChild(inner);
		document.body.appendChild(box);
		if (badge) { badge.hidden = true; }
		b1.focus({ preventScroll: true });
	}

	function init() {
		if (C.badge) {
			badge = el('button', 'ilc-ck-badge', '🍪'); badge.type = 'button'; badge.title = T.settings; badge.setAttribute('aria-label', T.settings); badge.hidden = true;
			badge.addEventListener('click', function () { open(true); });
			document.body.appendChild(badge);
		}
		document.addEventListener('click', function (e) {
			var t = e.target.closest && e.target.closest('.ilc-open-cookies, a[href="#ilc-cookies"]');
			if (t) { e.preventDefault(); open(true); }
		});
		var v = read();
		if (v) { apply(v); if (badge) { badge.hidden = false; } } else { open(false); }
	}
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
