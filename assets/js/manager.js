/* Eshkolit simple store manager (front-end). Vanilla JS; all text is set with textContent. */
(function () {
	'use strict';
	var root = document.getElementById('ilc-manager');
	if (!root || !window.ESHKOLIT_MGR) { return; }
	var C = window.ESHKOLIT_MGR, T = C.i18n;
	var hideOos = !!C.hideOos;

	function el(tag, cls, text) {
		var n = document.createElement(tag);
		if (cls) { n.className = cls; }
		if (text !== undefined && text !== null) { n.textContent = text; }
		return n;
	}
	/* a round count badge at the end of a pill */
	function badge(btn, n) {
		btn.appendChild(el('span', 'ilc-mgr-count', String(n)));
		return btn;
	}
	function post(action, data) {
		var body = new URLSearchParams();
		body.set('action', 'eshkolit_mgr_' + action);
		body.set('nonce', C.nonce);
		Object.keys(data || {}).forEach(function (k) { body.set(k, data[k]); });
		return fetch(C.ajax, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); })
			.then(function (j) {
				if (!j.success) { throw new Error((j.data && j.data.message) || T.error); }
				return j.data;
			});
	}
	function flash(box, msg, bad) {
		box.textContent = msg;
		box.className = 'ilc-mgr-flash' + (bad ? ' is-bad' : ' is-ok');
		clearTimeout(box._t);
		box._t = setTimeout(function () { box.textContent = ''; box.className = 'ilc-mgr-flash'; }, bad ? 5000 : 1800);
	}

	/* ---------- shell ---------- */
	var chips = el('div', 'ilc-mgr-chips');
	var tabs = el('div', 'ilc-mgr-tabs');
	var view = el('div', 'ilc-mgr-view');
	root.appendChild(chips); root.appendChild(tabs); root.appendChild(view);

	/* header search shared by both tabs */
	var hq = document.createElement('input');
	hq.type = 'search'; hq.className = 'ilc-mgr-hsearch';
	var hn = document.querySelector('#masthead .secondary-navigation');
	if (hn && hn.parentNode) { hn.parentNode.insertBefore(hq, hn); } else { root.insertBefore(hq, chips); }
	var hTimer, hCb = null;
	hq.addEventListener('input', function () { clearTimeout(hTimer); hTimer = setTimeout(function () { if (hCb) { hCb(hq.value.trim()); } }, 350); });
	function bindSearch(ph, cb) { hq.value = ''; hq.placeholder = ph || ''; hCb = cb || null; }

	var tabBtn = {}, views = {}, tabSearch = {}, chipHooks = [];

	function loadChips() {
		post('summary').then(function (s) {
			chips.textContent = '';
			var a = badge(el('button', 'ilc-mgr-chip' + (s.open_orders ? ' is-hot' : ''), T.newOrders), s.open_orders);
			a.type = 'button'; a.addEventListener('click', function () { show('orders'); });
			var b = badge(el('button', 'ilc-mgr-chip' + (s.outofstock ? ' is-warn' : ''), T.lowStock), s.outofstock);
			b.type = 'button'; b.addEventListener('click', function () { show('products', 'outofstock'); });
			chips.appendChild(a); chips.appendChild(b);
			chipHooks.forEach(function (fn) { try { fn(s, chips); } catch (e) { /* an add-on chip must never break the manager */ } });
		}).catch(function () {});
	}

	function remember(tab, filter) {
		try { history.replaceState(null, '', '#' + tab + (filter ? '/' + filter : '')); } catch (e) { /* ignore */ }
	}
	function show(name, filter) {
		Object.keys(tabBtn).forEach(function (k) { tabBtn[k].classList.toggle('is-active', k === name); });
		view.textContent = '';
		hq.style.display = tabSearch[name] ? '' : 'none';
		if (views[name]) { views[name](filter); }
	}

	/* ---------- sales summary ---------- */
	function salesView(start) {
		var periods = [['today', T.pToday], ['7', T.p7], ['30', T.p30], ['month', T.pMonth]];
		var cur = ['today', '7', '30', 'month'].indexOf(start) > -1 ? start : '7';
		var pills = el('div', 'ilc-mgr-filters'), body = el('div', 'ilc-mgr-sales');
		view.appendChild(pills); view.appendChild(body);
		function money2(n) { return Number(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ' + C.currency; }
		function drawPills() {
			pills.textContent = '';
			periods.forEach(function (p) {
				var b = el('button', 'ilc-mgr-filter' + (cur === p[0] ? ' is-active' : ''), p[1]); b.type = 'button';
				b.addEventListener('click', function () { cur = p[0]; remember('sales', cur); drawPills(); load(); });
				pills.appendChild(b);
			});
		}
		function stat(label, value, extra) {
			var c = el('div', 'ilc-mgr-kpi'); c.appendChild(el('span', 'ilc-mgr-kpil', label)); c.appendChild(el('strong', 'ilc-mgr-kpiv', value));
			if (extra) { c.appendChild(extra); }
			return c;
		}
		function load() {
			body.textContent = ''; body.appendChild(el('p', 'ilc-mgr-note', T.loading));
			var want = cur;
			post('sales', { period: cur }).then(function (d) {
				if (want !== cur) { return; }
				body.textContent = '';
				var delta = null;
				if (d.prev > 0) {
					var pc = Math.round((d.revenue - d.prev) / d.prev * 100);
					delta = el('span', 'ilc-mgr-delta ' + (pc >= 0 ? 'is-up' : 'is-down'), (pc >= 0 ? '▲ ' : '▼ ') + Math.abs(pc) + '% ' + T.vsPrev);
				}
				var k = el('div', 'ilc-mgr-kpis');
				k.appendChild(stat(T.revenue, money2(d.revenue), delta));
				k.appendChild(stat(T.ordersCount, String(d.orders)));
				k.appendChild(stat(T.avgOrder, money2(d.avg)));
				k.appendChild(stat(T.itemsSold, String(d.items)));
				body.appendChild(k);
				if (!d.orders) { body.appendChild(el('p', 'ilc-mgr-note', T.noSales)); return; }
				var max = 0; d.bars.forEach(function (b) { if (b.v > max) { max = b.v; } });
				var chart = el('div', 'ilc-mgr-bars');
				d.bars.forEach(function (b, i) {
					var col = el('div', 'ilc-mgr-bcol'); col.title = b.k + ': ' + money2(b.v);
					var bar = el('div', 'ilc-mgr-sbar'); bar.style.height = (max ? Math.max(b.v / max * 100, b.v > 0 ? 3 : 0) : 0) + '%';
					col.appendChild(bar);
					if (d.bars.length <= 12 || i % Math.ceil(d.bars.length / 8) === 0) { col.appendChild(el('span', 'ilc-mgr-blab', b.k)); }
					chart.appendChild(col);
				});
				body.appendChild(chart);
				body.appendChild(el('p', 'ilc-mgr-note', T.salesNote));
				var h = el('div', 'ilc-mgr-sechead'); h.appendChild(el('h3', '', T.topProducts)); body.appendChild(h);
				var g = el('div', 'ilc-mgr-cgrid');
				d.top.forEach(function (p, i) {
					var card = el('div', 'ilc-mgr-card'), row = el('div', 'ilc-mgr-bestrow');
					row.appendChild(el('span', 'ilc-mgr-rank' + (i < 3 ? ' is-top' : ''), String(i + 1)));
					if (p.image) { var im = el('img', 'ilc-mgr-oimg'); im.src = p.image; im.alt = ''; im.loading = 'lazy'; row.appendChild(im); }
					var nm = el('div', 'ilc-mgr-oname'); nm.style.flex = '1'; nm.appendChild(el('span', '', p.name)); nm.appendChild(el('small', '', p.qty + ' ' + T.sold));
					var sk = /^\d+$/.test(p.stock) ? parseInt(p.stock, 10) : (p.stock === 'outofstock' ? 0 : -1);
					nm.appendChild(el('span', 'ilc-mgr-stk' + (sk === 0 ? ' is-out' : (sk > 0 && sk <= 5 ? ' is-low' : '')), sk === 0 ? T.soldOut : (sk > 0 ? sk + ' ' + T.leftStock : T.inStockYes)));
					row.appendChild(nm); row.appendChild(el('span', 'ilc-mgr-stat is-money', money2(p.rev)));
					card.appendChild(row); g.appendChild(card);
				});
				body.appendChild(g);
			}).catch(function (e) { body.textContent = ''; body.appendChild(el('p', 'ilc-mgr-note is-bad', e.message)); });
		}
		remember('sales', cur); drawPills(); load();
	}

	/* ---------- categories (shared by the filter chips and the cards) ---------- */
	var catList = null, catDefault = 0, refreshCats = null;
	function loadCats() {
		return post('categories').then(function (d) { catList = d.items; catDefault = d['default']; return catList; });
	}
	function ensureCats() {
		return catList ? Promise.resolve(catList) : loadCats().catch(function () { catList = []; return catList; });
	}

	/* ---------- products ---------- */
	function productsView(startFilter) {
		var state = { page: 1, search: '', filter: startFilter, cat: 0 };
		var bar = el('div', 'ilc-mgr-bar');
		
		var filters = el('div', 'ilc-mgr-filters');
		var fl = [['all', T.all], ['featured', T.featured], ['sale', T.sale], ['outofstock', T.outofstock], ['hidden', T.hidden]];
		fl.forEach(function (f) {
			var b = el('button', 'ilc-mgr-filter', f[1]); b.type = 'button'; b.dataset.f = f[0];
			b.addEventListener('click', function () { state.filter = f[0]; state.page = 1; mark(); load(true); });
			filters.appendChild(b);
		});
		function mark() { Array.prototype.forEach.call(filters.children, function (b) { b.classList.toggle('is-active', b.dataset.f === state.filter); });  remember('products', state.filter); }
		bar.appendChild(filters);
		var list = el('div', 'ilc-mgr-list');
		var more = el('button', 'ilc-mgr-more button', T.more); more.type = 'button'; more.hidden = true;
		view.appendChild(bar); view.appendChild(list); view.appendChild(more);
		var catRow = el('div', 'ilc-mgr-cats');
		bar.appendChild(catRow);
		var rule = el('label', 'ilc-mgr-rule');
		var rcb = el('input'); rcb.type = 'checkbox'; rcb.checked = hideOos;
		rule.appendChild(rcb);
		var rtx = el('span', 'ilc-mgr-ruletx'); rtx.appendChild(el('strong', '', T.hideoos)); rtx.appendChild(el('small', '', T.hideoosNote));
		rule.appendChild(rtx);
		var rflash = el('span', 'ilc-mgr-flash'); rule.appendChild(rflash);
		rcb.addEventListener('change', function () {
			flash(rflash, T.saving, false);
			post('oos_rule', { value: rcb.checked ? 'yes' : 'no' }).then(function (d) { hideOos = !!d.hide_oos; flash(rflash, T.saved, false); load(true); })
				.catch(function (e) { rcb.checked = hideOos; flash(rflash, e.message, true); });
		});
		bar.appendChild(rule);
		function drawCats() {
			catRow.textContent = '';
			var vis = (catList || []).filter(function (c) { return c.count > 0 || c.id === state.cat; });
			vis = vis.filter(function (c) { return c.id === catDefault; }).concat(vis.filter(function (c) { return c.id !== catDefault; }));
			catRow.hidden = !vis.length;
			if (!vis.length) { return; }
			var all = el('button', 'ilc-mgr-cat' + (state.cat ? '' : ' is-active'), T.allcats); all.type = 'button';
			all.addEventListener('click', function () { state.cat = 0; state.page = 1; drawCats(); load(true); });
			catRow.appendChild(all);
			function catLabel(c) {
				var par = c.depth ? catList.filter(function (x) { return x.id === c.parent; })[0] : null;
				return par ? par.name + ' › ' + c.name : c.name;
			}
			vis.forEach(function (c) {
				var b = badge(el('button', 'ilc-mgr-cat' + (state.cat === c.id ? ' is-active' : ''), catLabel(c)), c.count);
				b.type = 'button'; b.setAttribute('aria-pressed', state.cat === c.id ? 'true' : 'false');
				b.addEventListener('click', function () { state.cat = state.cat === c.id ? 0 : c.id; state.page = 1; drawCats(); load(true); });
				catRow.appendChild(b);
			});
		}
		refreshCats = function () { return loadCats().then(drawCats).catch(function () {}); };
		bindSearch(T.search, function (v) { state.search = v; state.page = 1; load(true); });
		more.addEventListener('click', function () { state.page++; load(false); });
		mark();

		function load(reset) {
			if (reset) { list.textContent = ''; list.appendChild(el('p', 'ilc-mgr-note', T.loading)); }
			ensureCats().then(function () { drawCats(); return post('products', state); }).then(function (d) {
				if (reset) { list.textContent = ''; }
				if (!d.items.length && reset) { list.appendChild(el('p', 'ilc-mgr-note', T.none)); }
				d.items.forEach(function (p) { list.appendChild(productCard(p)); });
				more.hidden = state.page >= d.pages;
			}).catch(function (e) { list.textContent = ''; list.appendChild(el('p', 'ilc-mgr-note is-bad', e.message)); });
		}
		load(true);
	}

	function field(label, input) {
		var w = el('label', 'ilc-mgr-field');
		w.appendChild(el('span', 'ilc-mgr-lab', label));
		w.appendChild(input);
		return w;
	}

	function productCard(p) {
		var card = el('div', 'ilc-mgr-card');
		var catOpen = false;
		var flashBox = el('div', 'ilc-mgr-flash');

		function render(d) {
			card.textContent = '';
			card.classList.toggle('is-hidden', d.status !== 'publish');
			var head = el('div', 'ilc-mgr-head');
			var img = el('img', 'ilc-mgr-img'); img.src = d.image; img.alt = ''; img.loading = 'lazy';
			var title = el('div', 'ilc-mgr-title');
			title.appendChild(el('strong', '', d.name));
			if (d.sku) { title.appendChild(el('small', '', d.sku)); }
			var star = el('button', 'ilc-mgr-star' + (d.featured ? ' is-on' : ''), d.featured ? '★' : '☆');
			star.type = 'button'; star.title = T.feature; star.setAttribute('aria-pressed', d.featured ? 'true' : 'false'); star.setAttribute('aria-label', T.feature);
			star.addEventListener('click', function () { save(d, 'featured', d.featured ? 'no' : 'yes'); });
			head.appendChild(img); head.appendChild(title); head.appendChild(star);
			card.appendChild(head);

			var grid = el('div', 'ilc-mgr-grid');
			if (d.simple) {
				var pr = numInput(d.price, function (v) { save(d, 'price', v); });
				var sa = numInput(d.sale, function (v) { save(d, 'sale', v); });
				grid.appendChild(field(T.price + ' (' + C.currency + ')', pr));
				grid.appendChild(field(T.saleprice + ' (' + C.currency + ')', sa));
			} else {
				var note = el('div', 'ilc-mgr-var');
				note.appendChild(el('span', '', d.price_html));
				grid.appendChild(note);
			}
			if (d.manage) {
				// Stock is counted: the status follows the quantity.
				var qty = el('input', 'ilc-mgr-input'); qty.type = 'number'; qty.min = '0'; qty.step = '1'; qty.inputMode = 'numeric'; qty.value = d.qty;
				qty.addEventListener('change', function () { save(d, 'qty', qty.value); });
				var qf = field(T.stock + ' (' + (d.stock === 'instock' ? T.instock : (d.stock === 'outofstock' ? T.soldout : T.backorder)) + ')', qty);
				if (d.stock === 'outofstock') { qf.classList.add('is-out'); }
				grid.appendChild(qf);
			} else {
				var st = el('select', 'ilc-mgr-select');
				[['instock', T.instock], ['outofstock', T.soldout], ['onbackorder', T.backorder]].forEach(function (o) {
					var op = el('option', '', o[1]); op.value = o[0]; if (d.stock === o[0]) { op.selected = true; } st.appendChild(op);
				});
				st.addEventListener('change', function () { save(d, 'stock_status', st.value); });
				grid.appendChild(field(T.stock, st));
			}
			card.appendChild(grid);
			if (hideOos && d.stock === 'outofstock' && !d.keep && d.status === 'publish') { card.appendChild(el('div', 'ilc-mgr-oosnote', T.oosHidden)); }

			var real = (catList || []).filter(function (c) { return c.id !== catDefault; });
			if (real.length) {
				var crow = el('div', 'ilc-mgr-catrow');
				crow.appendChild(el('span', 'ilc-mgr-lab', T.categories));
				var tags = el('span', 'ilc-mgr-tags');
				var own = real.filter(function (c) { return d.cats.indexOf(c.id) !== -1; });
				if (!own.length) { tags.appendChild(el('span', 'ilc-mgr-tag is-warn', T.nocat)); }
				own.forEach(function (c) { tags.appendChild(el('span', 'ilc-mgr-tag', c.name)); });
				crow.appendChild(tags);
				var cbtn = el('button', 'ilc-mgr-linkbtn', catOpen ? T.close : T.choosecats); cbtn.type = 'button';
				cbtn.setAttribute('aria-expanded', catOpen ? 'true' : 'false');
				cbtn.addEventListener('click', function () { catOpen = !catOpen; render(d); });
				crow.appendChild(cbtn);
				card.appendChild(crow);
				if (catOpen) {
					var panel = el('div', 'ilc-mgr-catpanel');
					real.forEach(function (c) {
						var lb = el('label', 'ilc-mgr-catopt'); lb.style.paddingInlineStart = (c.depth * 18) + 'px';
						var ck = el('input'); ck.type = 'checkbox'; ck.value = c.id; ck.checked = d.cats.indexOf(c.id) !== -1;
						ck.addEventListener('change', function () {
							var ids = [];
							Array.prototype.forEach.call(panel.querySelectorAll('input:checked'), function (i) { ids.push(i.value); });
							save(d, 'cats', ids.join(','));
						});
						lb.appendChild(ck); lb.appendChild(document.createTextNode(' ' + c.name));
						panel.appendChild(lb);
					});
					card.appendChild(panel);
				}
			}

			var foot = el('div', 'ilc-mgr-foot');
			var vis = el('label', 'ilc-mgr-check');
			var cb = el('input'); cb.type = 'checkbox'; cb.checked = d.status === 'publish';
			cb.addEventListener('change', function () { save(d, 'visible', cb.checked ? 'yes' : 'no'); });
			vis.appendChild(cb); vis.appendChild(document.createTextNode(' ' + T.visible));
			var a = el('a', 'ilc-mgr-link', T.edit); a.href = d.edit; a.target = '_blank'; a.rel = 'noopener';
			foot.appendChild(vis);
			if (hideOos) {
				var keep = el('label', 'ilc-mgr-check');
				var kb = el('input'); kb.type = 'checkbox'; kb.checked = !!d.keep;
				kb.addEventListener('change', function () { save(d, 'keep', kb.checked ? 'yes' : 'no'); });
				keep.appendChild(kb); keep.appendChild(document.createTextNode(' ' + T.keepvis));
				foot.appendChild(keep);
			}
			foot.appendChild(a); foot.appendChild(flashBox);
			card.appendChild(foot);
		}
		function numInput(val, onchange) {
			var i = el('input', 'ilc-mgr-input'); i.type = 'text'; i.inputMode = 'decimal'; i.value = val;
			i.addEventListener('change', function () { onchange(i.value); });
			return i;
		}
		function save(d, f, v) {
			flash(flashBox, T.saving, false);
			post('save_product', { id: d.id, field: f, value: v }).then(function (nd) {
				render(nd); flash(flashBox, T.saved, false);
				card.querySelector('.ilc-mgr-foot').appendChild(flashBox);
				if (f === 'stock_status' || f === 'qty') { loadChips(); }
				if (f === 'cats' && refreshCats) { refreshCats(); }
			}).catch(function (e) {
				render(d); card.querySelector('.ilc-mgr-foot').appendChild(flashBox); flash(flashBox, e.message, true);
			});
		}
		render(p);
		return card;
	}

	/* ---------- orders ---------- */
	function ordersView(startFilter) {
		var state = { page: 1, filter: startFilter || 'open', search: '' };
		var bar = el('div', 'ilc-mgr-bar');
		var filters = el('div', 'ilc-mgr-filters');
		[['all', T.all], ['open', T.fOpen], ['processing', T.fProcessing], ['on-hold', T.fOnHold], ['pending', T.fPending], ['completed', T.fCompleted], ['cancelled', T.fCancelled], ['refunded', T.fRefunded]].forEach(function (f) {
			var b = el('button', 'ilc-mgr-filter', f[1]); b.type = 'button'; b.dataset.f = f[0];
			b.addEventListener('click', function () { state.filter = f[0]; state.page = 1; mark(); load(true); });
			filters.appendChild(b);
		});
		function mark() { Array.prototype.forEach.call(filters.children, function (b) { b.classList.toggle('is-active', b.dataset.f === state.filter); });  remember('orders', state.filter); }
		bar.appendChild(filters);
		var split = el('div', 'ilc-mgr-split');
		var wrap = el('div', 'ilc-mgr-olistw');
		var list = el('div', 'ilc-mgr-olist');
		var pane = el('div', 'ilc-mgr-opane');
		var busy = false, last = 1;
		wrap.appendChild(list);
		split.appendChild(wrap); split.appendChild(pane);
		view.appendChild(bar); view.appendChild(split);
		list.addEventListener('scroll', function () {
			if (!busy && state.page < last && list.scrollTop + list.clientHeight >= list.scrollHeight - 80) { state.page++; load(false); }
		});
		mark();
		var rows = [], current = 0;
		function narrow() { return window.matchMedia && window.matchMedia('(max-width: 820px)').matches; }
		function pick(o) {
			current = o.id;
			rows.forEach(function (r) { r.sel(r.o.id === o.id); });
			pane.textContent = '';
			var back = el('button', 'ilc-mgr-btn ilc-mgr-oback', T.backlist); back.type = 'button';
			back.addEventListener('click', function () { split.classList.remove('is-detail'); });
			pane.appendChild(back);
			pane.appendChild(orderDetail(o, function () { rows.forEach(function (r) { r.refresh(); }); }));
			split.classList.add('is-detail');
		}
		function load(reset) {
			if (reset) { rows = []; list.textContent = ''; list.appendChild(el('p', 'ilc-mgr-note', T.loading)); pane.textContent = ''; split.classList.remove('is-detail'); }
			busy = true;
			post('orders', state).then(function (d) {
				busy = false; last = d.pages;
				if (reset) { list.textContent = ''; }
				if (!d.items.length && reset) { list.appendChild(el('p', 'ilc-mgr-note', T.none)); }
				d.items.forEach(function (o) {
					var r = orderRow(o, function () { pick(o); });
					rows.push(r); list.appendChild(r.el);
				});
				if (reset && d.items.length) {
					if (narrow()) { pane.appendChild(el('p', 'ilc-mgr-note', T.pickorder)); } else { pick(d.items[0]); }
				}
				if (state.page < last && list.scrollHeight <= list.clientHeight + 10) { state.page++; load(false); }
			}).catch(function (e) { busy = false; list.textContent = ''; list.appendChild(el('p', 'ilc-mgr-note is-bad', e.message)); });
		}
		bindSearch(T.orderSearch, function (v) { state.search = v; state.page = 1; load(true); });
		load(true);
	}

	function orderRow(o, onPick) {
		var b = el('button', 'ilc-mgr-orow'); b.type = 'button';
		var txt = el('span', 'ilc-mgr-orowt');
		var st = el('strong', '', '#' + o.number + ' · ' + o.total);
		if (o.refunded) { st.appendChild(el('em', 'ilc-mgr-oref', ' · ' + T.refundedl + ' ' + o.refunded)); }
		txt.appendChild(st);
		txt.appendChild(el('small', '', o.name + (o.city ? ' · ' + o.city : '') + ' · ' + o.date));
		var chip = el('span', 'ilc-mgr-ost', o.label);
		b.appendChild(txt); b.appendChild(chip);
		b.addEventListener('click', onPick);
		function refresh() { chip.textContent = o.label; chip.className = 'ilc-mgr-ost is-' + o.status; }
		refresh();
		return { el: b, o: o, refresh: refresh, sel: function (on) { b.classList.toggle('is-sel', on); } };
	}

	function orderDetail(o, onChange) {
		var card = el('div', 'ilc-mgr-card ilc-mgr-order');
		var flashBox = el('div', 'ilc-mgr-flash');
		var head = el('div', 'ilc-mgr-ohead');
		var title = el('div', 'ilc-mgr-title');
		title.appendChild(el('strong', 'ilc-mgr-obig', T.order + ' #' + o.number));
		title.appendChild(el('small', '', o.date));
		head.appendChild(title);
		var side = el('div', 'ilc-mgr-oside');
		var sel = el('select', 'ilc-mgr-select');
		var known = false;
		Object.keys(C.statuses).forEach(function (k) {
			var op = el('option', '', C.statuses[k]); op.value = k; if (k === o.status) { op.selected = true; known = true; } sel.appendChild(op);
		});
		if (!known) { var cur = el('option', '', o.label); cur.value = o.status; cur.selected = true; cur.disabled = true; sel.insertBefore(cur, sel.firstChild); }
		sel.setAttribute('aria-label', T.statuslabel);
		sel.addEventListener('change', function () {
			flash(flashBox, T.saving, false);
			post('order_status', { id: o.id, status: sel.value }).then(function (d) { o.status = d.status; o.label = C.statuses[d.status] || o.label; flash(flashBox, T.saved, false); loadChips(); if (onChange) { onChange(); } })
				.catch(function (e) { sel.value = o.status; flash(flashBox, e.message, true); });
		});
		side.appendChild(sel);
		head.appendChild(side);
		card.appendChild(head);
		card.appendChild(flashBox);
		var panel = el('div', 'ilc-mgr-opanel');
		card.appendChild(panel);
		var tabNow = 'main';
		panel.appendChild(el('p', 'ilc-mgr-note', T.loading));
		post('order_details', { id: o.id }).then(function (d) { drawPanel(d); })
			.catch(function (e) { panel.textContent = ''; panel.appendChild(el('p', 'ilc-mgr-note is-bad', e.message)); });
		function sec(titleText) { var w = el('div', 'ilc-mgr-osec'); w.appendChild(el('h4', '', titleText)); return w; }
		function line(parent, text, href) {
			if (!text) { return; }
			var l = el('div', 'ilc-mgr-oline');
			if (href) { var a2 = el('a', 'ilc-mgr-link', text); a2.href = href; l.appendChild(a2); } else { l.textContent = text; }
			parent.appendChild(l);
		}
		function field2(label, input) { var w = el('label', 'ilc-mgr-field'); w.appendChild(el('span', 'ilc-mgr-lab', label)); w.appendChild(input); return w; }
		function drawPanel(d) {
			panel.textContent = '';
			var mainBox = el('div', 'ilc-mgr-otab'), histBox = el('div', 'ilc-mgr-otab');
			var pills = el('div', 'ilc-mgr-filters ilc-mgr-otabs');
			function showTab() {
				mainBox.hidden = tabNow !== 'main'; histBox.hidden = tabNow !== 'hist';
				Array.prototype.forEach.call(pills.children, function (b) { b.classList.toggle('is-active', b.dataset.t === tabNow); });
			}
			[['main', T.tabdetails], ['hist', T.tabhistory + ' (' + d.notes.length + ')']].forEach(function (p) {
				var b = el('button', 'ilc-mgr-filter', p[1]); b.type = 'button'; b.dataset.t = p[0];
				b.addEventListener('click', function () { tabNow = p[0]; showTab(); });
				pills.appendChild(b);
			});
			panel.appendChild(pills); panel.appendChild(mainBox); panel.appendChild(histBox);
			var grid = el('div', 'ilc-mgr-ogrid');
			var c1 = sec(T.custlabel);
			line(c1, d.name);
			line(c1, d.phone, d.phone ? 'tel:' + d.phone.replace(/[^\d+]/g, '') : '');
			line(c1, d.email, d.email ? 'mailto:' + d.email : '');
			line(c1, d.payment ? T.paymethod + ': ' + d.payment : '');
			var c2 = sec(T.shipto);
			d.address.forEach(function (t) { line(c2, t); });
			line(c2, d.method ? T.shipmethod + ': ' + d.method : '');
			grid.appendChild(c1); grid.appendChild(c2);
			mainBox.appendChild(grid);
			if (d.note && d.note.trim()) { var nb = el('div', 'ilc-mgr-onote'); nb.appendChild(el('strong', '', T.custnote + ': ')); nb.appendChild(document.createTextNode(d.note)); mainBox.appendChild(nb); }

			var its = sec(T.itemsl);
			d.items.forEach(function (it) {
				var r = el('div', 'ilc-mgr-oitem');
				var im = el('img', 'ilc-mgr-oimg'); im.src = it.image; im.alt = ''; im.loading = 'lazy';
				var nm = el('div', 'ilc-mgr-oname'); nm.appendChild(el('span', '', it.name)); if (it.sku) { nm.appendChild(el('small', '', it.sku)); }
				r.appendChild(im); r.appendChild(nm);
				r.appendChild(el('span', 'ilc-mgr-oqty', '× ' + it.qty));
				r.appendChild(el('span', 'ilc-mgr-oprice', it.total));
				its.appendChild(r);
			});
			var tot = el('div', 'ilc-mgr-otot');
			tot.appendChild(el('span', '', T.shipping + ': ' + d.shipping));
			if (d.discount) { tot.appendChild(el('span', '', T.discount + ': ' + d.discount)); }
			tot.appendChild(el('strong', '', T.totall + ': ' + d.total));
			its.appendChild(tot);
			mainBox.appendChild(its);

			var tr = sec(T.tracking);
			var form = el('div', 'ilc-mgr-otrack');
			var car = el('input', 'ilc-mgr-input'); car.type = 'text'; car.value = d.carrier; car.setAttribute('list', 'ilc-carriers'); car.maxLength = 60;
			var dl = el('datalist'); dl.id = 'ilc-carriers';
			[T.carrierPost, T.carrierCourier, T.carrierPickup, 'UPS', 'DHL'].forEach(function (c) { var op = el('option'); op.value = c; dl.appendChild(op); });
			var num = el('input', 'ilc-mgr-input'); num.type = 'text'; num.value = d.number; num.dir = 'ltr'; num.maxLength = 60;
			var lnk = el('input', 'ilc-mgr-input'); lnk.type = 'url'; lnk.value = d.link; lnk.dir = 'ltr'; lnk.maxLength = 300;
			form.appendChild(field2(T.carrier, car)); form.appendChild(dl); form.appendChild(field2(T.trackno, num)); form.appendChild(field2(T.tracklink, lnk));
			var ship = el('button', 'ilc-mgr-btn is-primary', d.status === 'completed' ? T.shipnotify : T.shipmark); ship.type = 'button';
			ship.addEventListener('click', function () {
				if (!num.value.trim()) { num.focus(); return; }
				flash(flashBox, T.saving, false);
				post('order_ship', { id: o.id, carrier: car.value, number: num.value, link: lnk.value }).then(function (nd) {
					o.status = nd.status; o.label = C.statuses[nd.status] || o.label; sel.value = nd.status; drawPanel(nd); flash(flashBox, T.shipped, false); loadChips(); if (onChange) { onChange(); }
				}).catch(function (e) { flash(flashBox, e.message, true); });
			});
			tr.appendChild(form);
			mainBox.appendChild(tr);

			var nt = sec(T.noteslabel);
			var nf = el('div', 'ilc-mgr-onoteform');
			var ta = el('textarea', 'ilc-mgr-input'); ta.rows = 2; ta.placeholder = T.addnote; ta.setAttribute('aria-label', T.addnote);
			var sc = el('label', 'ilc-mgr-check'); var scb = el('input'); scb.type = 'checkbox'; sc.appendChild(scb); sc.appendChild(document.createTextNode(' ' + T.sendcust));
			var addn = el('button', 'ilc-mgr-btn', T.addbtn); addn.type = 'button';
			addn.addEventListener('click', function () {
				if (!ta.value.trim()) { ta.focus(); return; }
				flash(flashBox, T.saving, false);
				post('order_note', { id: o.id, text: ta.value, customer: scb.checked ? 'yes' : 'no' }).then(function (nd) { drawPanel(nd); flash(flashBox, T.saved, false); })
					.catch(function (e) { flash(flashBox, e.message, true); });
			});
			nf.appendChild(ta); nf.appendChild(sc); nf.appendChild(addn);
			nt.appendChild(nf);
			d.notes.forEach(function (n) {
				var r = el('div', 'ilc-mgr-onl' + (n.system ? ' is-system' : '') + (n.customer ? ' is-cust' : ''));
				r.appendChild(el('small', '', n.date + (n.customer ? ' · ' + T.sendcust : '')));
				r.appendChild(el('span', '', n.text));
				nt.appendChild(r);
			});
			histBox.appendChild(nt);

			var pr = el('a', 'ilc-mgr-btn', T.printslip); pr.href = d.slip; pr.target = '_blank'; pr.rel = 'noopener';
			// Print in a hidden frame on this page; the link still opens the slip in a new tab for middle-click or if the frame fails.
			pr.addEventListener('click', function (e) {
				if (e.button || e.ctrlKey || e.metaKey || e.shiftKey) { return; }
				e.preventDefault();
				var old = document.getElementById('eshkolit-print-frame');
				if (old) { old.remove(); }
				var fr = document.createElement('iframe');
				fr.id = 'eshkolit-print-frame';
				fr.title = T.printslip;
				fr.setAttribute('aria-hidden', 'true');
				fr.style.cssText = 'position:absolute;width:0;height:0;border:0;opacity:0;pointer-events:none';
				fr.src = d.slip;
				document.body.appendChild(fr);
			});
			var op2 = el('a', 'ilc-mgr-btn', T.open); op2.href = o.edit; op2.target = '_blank'; op2.rel = 'noopener';
			var pw = el('div', 'ilc-mgr-foot'); pw.appendChild(ship); pw.appendChild(pr); pw.appendChild(op2);
			mainBox.appendChild(pw);
			showTab();
		}
		return card;
	}

	/* Core views. Add-ons register theirs with EshkolitMgr.register(key, fn) before the page boots. */
	views.sales = salesView;
	views.products = function (f) { productsView(f || 'all'); };
	views.orders = ordersView;
	window.EshkolitMgr = {
		register: function (key, fn) { if (typeof fn === 'function') { views[key] = fn; } },
		onSummary: function (fn) { if (typeof fn === 'function') { chipHooks.push(fn); } },
		api: {
			el: el, post: post, flash: flash, badge: badge, C: C, T: T, view: view,
			show: show, remember: remember, bindSearch: bindSearch, loadChips: loadChips,
			loadCats: loadCats, ensureCats: ensureCats,
			catList: function () { return catList; }, catDefault: function () { return catDefault; },
			setCats: function (items, def) { catList = items; catDefault = def; }
		}
	};

	function boot() {
		(C.tabs || []).forEach(function (d) {
			if (!views[d.key]) { return; }
			var b = el('button', 'ilc-mgr-tab', d.label);
			b.type = 'button';
			b.addEventListener('click', function () { show(d.key); });
			tabs.appendChild(b); tabBtn[d.key] = b; tabSearch[d.key] = !!d.search;
		});
		loadChips();
		var hp = location.hash.replace('#', '').split('/');
		if (tabBtn[hp[0]]) { show(hp[0], hp[1] || ''); } else { show(tabBtn.sales ? 'sales' : Object.keys(tabBtn)[0]); }
	}
	// Start once the whole page has loaded, so add-on scripts printed after this one have registered their views.
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', boot); } else { boot(); }
})();
