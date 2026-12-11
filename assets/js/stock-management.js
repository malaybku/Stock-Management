(function ($) {
	'use strict';
	var A = window.PSM || {};

	var trim = function (s) { return String(s == null ? '' : s).trim(); };
	var esc = function (s) { return $('<div>').text(s == null ? '' : String(s)).html(); };
	var num = function (v) { var n = parseFloat(v); return isNaN(n) ? 0 : n; };
	var qty = function (n) { return String(Math.round(num(n) * 1000) / 1000); };
	var money = function (n) { return (A.currency || '') + (Math.round(num(n) * 100) / 100).toFixed(2); };

	/* ---------- AJAX + notices ---------- */
	function call(action, data) {
		var d = $.Deferred(), req;
		if (window.FormData && data instanceof window.FormData) { // file uploads
			data.append('action', action);
			data.append('nonce', A.nonce);
			req = $.ajax({ url: A.ajax_url, type: 'POST', data: data, processData: false, contentType: false, dataType: 'json' });
		} else {
			req = $.post(A.ajax_url, $.extend({ action: action, nonce: A.nonce }, data), null, 'json');
		}
		req.done(function (r) {
			if (r && r.success) { d.resolve(r.data || {}); } else { d.reject((r && r.data) || { message: 'Request failed.' }); }
		}).fail(function (x) {
			var data = x.responseJSON && x.responseJSON.data;
			if (data) { d.reject(data); return; }
			// Not JSON: surface what the server actually sent so the cause is visible.
			var snippet = String(x.responseText || '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').slice(0, 300);
			d.reject({ message: 'The server returned an unexpected response (HTTP ' + x.status + ').', debug: snippet || x.statusText });
		});
		return d.promise();
	}

	function notify(type, msg, list, debug) {
		var cls = { success: 'success', error: 'danger', warning: 'warning', info: 'info' }[type] || 'info';
		var html = '<div class="alert alert-' + cls + ' alert-dismissible fade show" role="alert"><strong>' + esc(msg) + '</strong>';
		if (list && list.length) {
			html += '<ul class="mt-2">';
			$.each(list, function (_, l) { html += '<li>' + esc(l) + '</li>'; });
			html += '</ul>';
		}
		if (debug) { html += '<details class="mt-2 small"><summary>Technical details</summary><code>' + esc(debug) + '</code></details>'; }
		html += '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
		var $n = $('.psm-notices').first().html(html);
		if ($n.length) { $('html,body').animate({ scrollTop: Math.max(0, $n.offset().top - 70) }, 200); }
	}
	/** Re-fetch the current page and swap in fresh copies of the given sections (no full reload, no lost messages). */
	function refresh(selectors) {
		return $.get(window.location.href).done(function (html) {
			var $doc = $('<div>').append($.parseHTML(html));
			$.each([].concat(selectors), function (_, sel) {
				var $new = $doc.find(sel).first();
				if ($new.length && $(sel).length) { $(sel).replaceWith($new); }
			});
		});
	}

	function fail(r) { notify('error', r.message || 'Something went wrong.', r.errors, r.debug); }
	function flash(msg) { try { sessionStorage.setItem('psm_flash', msg); } catch (e) { /* ignore */ } }

	$(function () {
		try {
			var m = sessionStorage.getItem('psm_flash');
			if (m) { sessionStorage.removeItem('psm_flash'); notify('success', m); }
		} catch (e) { /* ignore */ }
	});

	function formData($inputs) {
		var o = {};
		$.each($inputs.serializeArray(), function (_, f) { o[f.name] = f.value; });
		return o;
	}

	/* ---------- Product form ---------- */
	$('#psm-product-form').on('submit', function (e) {
		e.preventDefault();
		var $f = $(this), $b = $f.find('[type=submit]').prop('disabled', true);
		call('psm_product_save', formData($f.find(':input')))
			.done(function (r) { flash(r.message); window.location = A.products_url; })
			.fail(function (r) { fail(r); $b.prop('disabled', false); });
	});

	$(document).on('click', '.psm-delete-product', function () {
		if (!window.confirm('Delete this product? This cannot be undone.')) { return; }
		call('psm_product_delete', { id: $(this).data('id') })
			.done(function (r) { flash(r.message); window.location.reload(); })
			.fail(fail);
	});

	// Media picker. Buttons name their hidden field and preview box (defaults serve the product form).
	$(document).on('click', '.psm-pick-image', function (e) {
		e.preventDefault();
		if (!window.wp || !wp.media) { return; }
		var $btn = $(this), target = $btn.data('target') || 'psm-image-id', preview = $btn.data('preview') || 'psm-image-preview';
		var frame = wp.media({ title: 'Choose image', multiple: false, library: { type: 'image' } });
		frame.on('select', function () {
			var a = frame.state().get('selection').first().toJSON();
			$('#' + target).val(a.id);
			$('#' + preview).html('<img class="rounded border bg-white p-1" src="' + esc(a.sizes && a.sizes.thumbnail ? a.sizes.thumbnail.url : a.url) + '" width="64" height="64" alt="" style="object-fit:contain">');
		});
		frame.open();
	});
	$(document).on('click', '.psm-clear-image', function () {
		$('#' + $(this).data('target')).val('0');
		$('#' + $(this).data('preview')).empty();
	});

	/* ---------- Stock entry / release form ---------- */
	function rowHtml(mode) {
		var priceLabel = mode === 'entry' ? 'Purchase price' : 'Selling price';
		var stockLabel = mode === 'entry' ? 'In stock' : 'Available';
		return '<div class="psm-row card card-body p-2 p-md-3 mb-2"><div class="row g-2 align-items-end">' +
			'<div class="col-12 col-lg-4 position-relative psm-ac"><label class="form-label">Product</label>' +
			'<input type="text" class="form-control psm-prod-input" placeholder="Search name, SKU or scan barcode" autocomplete="off" inputmode="search">' +
			'<input type="hidden" class="psm-pid"><div class="psm-suggest list-group shadow" hidden></div></div>' +
			'<div class="col-4 col-lg-2"><label class="form-label">' + stockLabel + '</label><div class="form-control-plaintext fw-semibold psm-stock">–</div></div>' +
			'<div class="col-4 col-lg-2"><label class="form-label">Quantity</label><input type="number" inputmode="decimal" class="form-control psm-qty" min="0" step="any"></div>' +
			'<div class="col-4 col-lg-2"><label class="form-label">' + priceLabel + '</label><input type="number" inputmode="decimal" class="form-control psm-price" min="0" step="0.01"></div>' +
			'<div class="col-8 col-lg-1"><label class="form-label">Total</label><div class="form-control-plaintext fw-semibold psm-line-total">' + money(0) + '</div></div>' +
			'<div class="col-4 col-lg-1 text-end"><button type="button" class="btn btn-outline-danger psm-del-row" aria-label="Remove row"><i class="bi bi-trash"></i></button></div>' +
			'</div></div>';
	}

	$('.psm-stock-form').each(function () {
		var $f = $(this), mode = $f.data('mode'), bulk = String($f.data('bulk')) === '1', $lines = $f.find('.psm-lines'), seq = 0;

		function recalc() {
			var grand = 0;
			$lines.find('.psm-row').each(function () {
				var $r = $(this), q = num($r.find('.psm-qty').val()), p = num($r.find('.psm-price').val());
				$r.find('.psm-line-total').text(money(q * p));
				grand += q * p;
				var stock = $r.data('stock');
				$r.toggleClass('psm-over', mode === 'release' && stock !== undefined && q > stock + 0.0004);
			});
			$f.find('.psm-grand').text(money(grand));
		}

		function fill($r, p) {
			$r.find('.psm-pid').val(p.id);
			$r.find('.psm-prod-input').val(p.name + ' (' + p.sku + ')').removeClass('is-invalid');
			$r.data('stock', num(p.current_stock));
			$r.find('.psm-stock').text(qty(p.current_stock) + ' ' + p.unit);
			$r.find('.psm-price').val(mode === 'entry' ? p.purchase_price : p.selling_price);
			if (!$r.find('.psm-qty').val()) { $r.find('.psm-qty').val(1); }
			closeSuggest($r);
			recalc();
			$r.find('.psm-qty').trigger('focus').trigger('select');
		}

		function closeSuggest($r) { $r.find('.psm-suggest').prop('hidden', true).empty(); $r.removeData('results').removeData('active'); }

		function addRow() { var $r = $(rowHtml(mode)).appendTo($lines); return $r; }

		function setActive($r, i) {
			var items = $r.find('.psm-sg-item').removeClass('active-item');
			if (!items.length) { return; }
			i = (i + items.length) % items.length;
			$r.data('active', i);
			items.eq(i).addClass('active-item')[0].scrollIntoView({ block: 'nearest' });
		}

		function search($r, term, done) {
			var id = ++seq;
			$r.data('seq', id);
			call('psm_product_search', { term: term }).done(function (res) {
				if ($r.data('seq') !== id) { return; } // stale response
				var $s = $r.find('.psm-suggest').empty();
				$r.data('results', res.products);
				if (!res.products.length) {
					$s.append('<div class="list-group-item text-muted">No matching active products</div>');
				}
				$.each(res.products, function (i, p) {
					$('<button type="button" class="list-group-item list-group-item-action psm-sg-item"></button>')
						.html('<div class="fw-semibold">' + esc(p.name) + '</div><div class="small text-muted">' + esc(p.sku) + ' · stock ' + esc(qty(p.current_stock)) + ' ' + esc(p.unit) + '</div>')
						.data('idx', i).appendTo($s);
				});
				$s.prop('hidden', false);
				$r.data('active', -1);
				if (done) { done(res.products); }
			}).fail(function (r) {
				var $s = $r.find('.psm-suggest').empty().append($('<div class="list-group-item text-danger small"></div>').text(r.message || 'Search failed.')).prop('hidden', false);
				if (r.debug) { $s.append($('<div class="list-group-item small text-muted"></div>').text(r.debug)); }
			});
		}

		addRow();
		$f.on('click', '.psm-add-row', function () { addRow().find('.psm-prod-input').trigger('focus'); });
		$f.on('click', '.psm-del-row', function () {
			$(this).closest('.psm-row').remove();
			if (!$lines.find('.psm-row').length) { addRow(); }
			recalc();
		});
		$f.on('input', '.psm-qty, .psm-price', recalc);

		var timer;
		$f.on('input', '.psm-prod-input', function () {
			var $r = $(this).closest('.psm-row'), term = trim($(this).val());
			$r.find('.psm-pid').val('');
			$r.removeData('stock').find('.psm-stock').text('–');
			clearTimeout(timer);
			timer = setTimeout(function () { search($r, term); }, 220);
		});
		$f.on('focus', '.psm-prod-input', function () {
			var $r = $(this).closest('.psm-row');
			if (!$r.find('.psm-pid').val() && !$r.data('results')) { search($r, trim($(this).val())); }
		});
		$f.on('keydown', '.psm-prod-input', function (e) {
			var $r = $(this).closest('.psm-row'), results = $r.data('results') || [], act = $r.data('active');
			if (e.key === 'ArrowDown') { e.preventDefault(); setActive($r, (act === undefined ? -1 : act) + 1); }
			else if (e.key === 'ArrowUp') { e.preventDefault(); setActive($r, (act === undefined ? 0 : act) - 1); }
			else if (e.key === 'Escape') { closeSuggest($r); }
			else if (e.key === 'Enter') {
				e.preventDefault(); // never submit the form from the product box; scanners send Enter
				if (results.length) { fill($r, results[act >= 0 ? act : 0]); return; }
				clearTimeout(timer);
				search($r, trim($(this).val()), function (list) { if (list.length === 1) { fill($r, list[0]); } });
			}
		});
		$f.on('click', '.psm-sg-item', function () {
			var $r = $(this).closest('.psm-row');
			fill($r, ($r.data('results') || [])[$(this).data('idx')]);
		});
		$(document).on('click', function (e) {
			if (!$(e.target).closest('.psm-ac').length) { $f.find('.psm-row').each(function () { closeSuggest($(this)); }); }
		});

		// Bulk: pick many products from a checklist.
		if (bulk) {
			var $many = $f.find('.psm-many'), mt;
			var loadMany = function (term) {
				call('psm_product_search', { term: term || '', limit: 50 }).done(function (r) {
					var $l = $many.find('.psm-many-list').empty();
					if (!r.products.length) { $l.append('<div class="list-group-item text-muted">No matching active products</div>'); }
					$.each(r.products, function (_, p) {
						var $i = $('<label class="list-group-item d-flex gap-2 align-items-center"><input type="checkbox" class="form-check-input mt-0"><span></span></label>');
						$i.find('span').html(esc(p.name) + ' <small class="text-muted">' + esc(p.sku) + ' · ' + esc(qty(p.current_stock)) + ' ' + esc(p.unit) + '</small>');
						$i.find('input').data('p', p);
						$l.append($i);
					});
				}).fail(fail);
			};
			$f.on('click', '.psm-add-many', function () { $many.prop('hidden', !$many.prop('hidden')); if (!$many.prop('hidden')) { loadMany(''); } });
			$many.on('input', '.psm-many-search', function () { var t = $(this).val(); clearTimeout(mt); mt = setTimeout(function () { loadMany(t); }, 250); });
			$many.on('click', '.psm-many-add', function () {
				$many.find('input:checked').each(function () {
					var p = $(this).data('p'), have = false;
					$lines.find('.psm-pid').each(function () { if (String($(this).val()) === String(p.id)) { have = true; } });
					if (have) { return; }
					var $empty = $lines.find('.psm-row').filter(function () { return !$(this).find('.psm-pid').val() && !$(this).find('.psm-prod-input').val(); }).first();
					fill($empty.length ? $empty : addRow(), p);
				});
				$many.prop('hidden', true);
			});
		}

		$f.on('submit', function (e) {
			e.preventDefault();
			if ($f.data('busy')) { return; }
			var items = [], bad = false;
			$lines.find('.psm-row').each(function () {
				var $r = $(this), pid = $r.find('.psm-pid').val(), text = trim($r.find('.psm-prod-input').val());
				$r.find('.psm-prod-input').removeClass('is-invalid');
				if (!pid) { if (text) { bad = true; $r.find('.psm-prod-input').addClass('is-invalid'); } return; }
				items.push({ product_id: pid, quantity: $r.find('.psm-qty').val(), unit_price: $r.find('.psm-price').val() });
			});
			if (bad) { notify('error', 'Pick each product from the list (or clear the row).'); return; }
			if (!items.length) { notify('error', 'Add at least one product.'); return; }

			var data = formData($f.find('.psm-common :input'));
			data.items = items;
			data.token = String($f.attr('data-token'));
			data.bulk = bulk ? 1 : 0;

			var $b = $f.find('[type=submit]');
			$f.data('busy', true);
			$b.prop('disabled', true);
			call(mode === 'entry' ? 'psm_entry_save' : 'psm_release_save', data)
				.done(function (r) {
					// Saved: replace the form with a confirmation and print options.
					var btns = '';
					$.each(r.print || [], function (_, p) {
						btns += '<a class="btn btn-outline-primary" target="_blank" rel="noopener" href="' + esc(p[1]) + '"><i class="bi bi-printer"></i> ' + esc(p[0]) + '</a> ';
					});
					$('.psm-notices').empty();
					$f.replaceWith('<div class="card border-0 shadow-sm mb-3"><div class="card-body text-center py-4">' +
						'<i class="bi bi-check-circle-fill text-success display-5"></i>' +
						'<h2 class="h5 mt-2 text-break">' + esc(r.message) + '</h2>' +
						'<div class="d-flex flex-wrap justify-content-center gap-2 mt-3">' + btns +
						'<a class="btn btn-primary" href="' + esc(window.location.href.split('#')[0]) + '"><i class="bi bi-plus-lg"></i> New ' + (mode === 'entry' ? 'entry' : 'release') + '</a></div></div></div>');
					refresh('#psm-history'); // the new transaction appears in the history table straight away
				})
				.fail(function (r) { fail(r); $f.data('busy', false); $b.prop('disabled', false); });
		});
	});

	/* ---------- Bulk product grid ---------- */
	var $bp = $('#psm-bulk-products');
	if ($bp.length) {
		var $tb = $bp.find('tbody'), counter = 0, unitOpts = '';
		$.each(A.units || [], function (_, u) { unitOpts += '<option>' + esc(u) + '</option>'; });

		var bpRow = function () {
			var i = counter++, c = 'form-control form-control-sm';
			return $('<tr data-idx="' + i + '"><td class="text-muted">' + (i + 1) + '</td>' +
				'<td><input data-f="name" type="text" class="' + c + '"></td><td><input data-f="sku" type="text" class="' + c + '" placeholder="auto"></td><td><input data-f="barcode" type="text" class="' + c + '"></td>' +
				'<td><input data-f="new_category" type="text" class="' + c + '"></td><td><select data-f="unit" class="form-select form-select-sm">' + unitOpts + '</select></td>' +
				'<td><input data-f="purchase_price" type="number" min="0" step="0.01" class="' + c + '"></td><td><input data-f="selling_price" type="number" min="0" step="0.01" class="' + c + '"></td>' +
				'<td><input data-f="opening_stock" type="number" min="0" step="any" class="' + c + '"></td><td><input data-f="min_stock" type="number" min="0" step="any" class="' + c + '"></td>' +
				'<td><button type="button" class="btn btn-sm btn-outline-danger psm-bp-del" aria-label="Remove"><i class="bi bi-x-lg"></i></button></td></tr>');
		};
		for (var k = 0; k < 5; k++) { $tb.append(bpRow()); }
		$bp.on('click', '.psm-bp-add', function () { $tb.append(bpRow()); });
		$bp.on('click', '.psm-bp-del', function () { $(this).closest('tr').remove(); });

		$bp.on('click', '.psm-bp-save', function () {
			var rows = [];
			$tb.find('tr').each(function () {
				var $r = $(this), o = { idx: $r.data('idx') }, any = false;
				$r.find('[data-f]').each(function () {
					var $i = $(this), v = $i.val();
					o[$i.data('f')] = v;
					if (v && $i.data('f') !== 'unit') { any = true; }
				});
				if (any) { rows.push(o); }
			});
			if (!rows.length) { notify('error', 'Enter at least one product.'); return; }
			var $b = $(this).prop('disabled', true);
			call('psm_products_bulk_save', { rows: rows }).done(function (r) {
				$.each(r.saved, function (_, idx) { $tb.find('tr[data-idx="' + idx + '"]').remove(); });
				notify(r.errors.length ? 'warning' : 'success', r.message, r.errors);
				if (!$tb.find('tr').length) { $tb.append(bpRow()); }
			}).fail(fail).always(function () { $b.prop('disabled', false); });
		});
	}
	window.PSM_UI = { call: call, notify: notify, fail: fail, esc: esc, refresh: refresh };
})(jQuery);
