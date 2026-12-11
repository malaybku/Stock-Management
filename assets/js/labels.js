(function ($) {
	'use strict';
	var A = window.PSM || {}, L = window.PSM_LABELS || {};
	if (!$('#psml-items').length) { return; }

	var trim = function (s) { return String(s == null ? '' : s).trim(); };
	var esc = function (s) { return $('<div>').text(s == null ? '' : String(s)).html(); };
	var num = function (v, d) { var n = parseFloat(v); return isNaN(n) ? d : n; };
	var clamp = function (v, a, b) { return Math.max(a, Math.min(b, v)); };

	// Layouts in mm. "sheet" layouts place labels on an A4 page; others print one label per page (roll printers).
	var PRESETS = {
		roll_50x25:  { n: 'Roll — 50 × 25 mm',  w: 50,  h: 25 },
		roll_38x25:  { n: 'Roll — 38 × 25 mm',  w: 38,  h: 25 },
		roll_75x50:  { n: 'Roll — 75 × 50 mm',  w: 75,  h: 50 },
		roll_100x50: { n: 'Roll — 100 × 50 mm', w: 100, h: 50 },
		a4_3x7:  { n: 'A4 sheet — 3 × 7 (63.5 × 38.1 mm, 21 labels)',  w: 63.5, h: 38.1, cols: 3, rows: 7,  mt: 15.1, ml: 7.2, gx: 2.5, gy: 0 },
		a4_2x7:  { n: 'A4 sheet — 2 × 7 (99.1 × 38.1 mm, 14 labels)',  w: 99.1, h: 38.1, cols: 2, rows: 7,  mt: 15.1, ml: 4.7, gx: 2.5, gy: 0 },
		a4_3x8:  { n: 'A4 sheet — 3 × 8 (70 × 37 mm, 24 labels)',      w: 70,   h: 37,   cols: 3, rows: 8,  mt: 0.5,  ml: 0,   gx: 0,   gy: 0 },
		a4_5x13: { n: 'A4 sheet — 5 × 13 (38.1 × 21.2 mm, 65 labels)', w: 38.1, h: 21.2, cols: 5, rows: 13, mt: 10.7, ml: 4.7, gx: 2.5, gy: 0 },
		custom_roll:  { n: 'Custom — single label per page', w: 60, h: 30 },
		custom_sheet: { n: 'Custom — A4 sheet', w: 50, h: 25, cols: 4, rows: 11, mt: 10, ml: 5, gx: 2, gy: 0 }
	};
	var items = []; // [{p, copies}]
	var $preset = $('#psml-preset');
	$.each(PRESETS, function (k, v) { $preset.append('<option value="' + k + '">' + esc(v.n) + '</option>'); });
	$preset.val('a4_3x7');

	function isSheet() { return String($preset.val()).indexOf('roll') !== 0 && $preset.val() !== 'custom_roll'; }

	function loadPreset() {
		var p = PRESETS[$preset.val()];
		$('#psml-w').val(p.w); $('#psml-h').val(p.h);
		$('#psml-cols').val(p.cols || 1); $('#psml-rows').val(p.rows || 1);
		$('#psml-mt').val(p.mt || 0); $('#psml-ml').val(p.ml || 0); $('#psml-gx').val(p.gx || 0); $('#psml-gy').val(p.gy || 0);
		$('.psml-sheet').toggle(isSheet());
	}

	function cfg() {
		return {
			sheet: isSheet(),
			w: clamp(num($('#psml-w').val(), 50), 15, 210), h: clamp(num($('#psml-h').val(), 25), 10, 297),
			cols: clamp(num($('#psml-cols').val(), 1), 1, 12), rows: clamp(num($('#psml-rows').val(), 1), 1, 30),
			mt: Math.max(0, num($('#psml-mt').val(), 0)), ml: Math.max(0, num($('#psml-ml').val(), 0)),
			gx: Math.max(0, num($('#psml-gx').val(), 0)), gy: Math.max(0, num($('#psml-gy').val(), 0)),
			code: $('#psml-code').val(),
			logo: $('#psml-f-logo').is(':checked') && !!L.logo, name: $('#psml-f-name').is(':checked'), price: $('#psml-f-price').is(':checked'),
			unit: $('#psml-f-unit').is(':checked'), sku: $('#psml-f-sku').is(':checked')
		};
	}

	/* ---------- one label ---------- */
	function codeSvg(value, c, w, h) {
		if (c.code === 'none' || !value) { return ''; }
		try {
			if (c.code === 'qr') {
				var qr = qrcode(0, 'M'); qr.addData(String(value)); qr.make();
				var size = Math.min(h * 0.46, w * 0.42);
				return '<span style="display:block;width:' + size + 'mm;height:' + size + 'mm">' + qr.createSvgTag({ scalable: true, margin: 0 }).replace('<svg', '<svg style="width:100%;height:100%"') + '</span>';
			}
			var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
			JsBarcode(svg, String(value), { format: 'CODE128', displayValue: false, margin: 0, height: 40, width: 2 });
			svg.setAttribute('viewBox', '0 0 ' + parseFloat(svg.getAttribute('width')) + ' ' + parseFloat(svg.getAttribute('height')));
			svg.removeAttribute('width'); svg.removeAttribute('height');
			svg.setAttribute('preserveAspectRatio', 'none');
			svg.setAttribute('style', 'width:92%;height:' + (h * (h > 30 ? 0.3 : 0.34)) + 'mm');
			return svg.outerHTML;
		} catch (e) {
			return '<span style="font-size:6pt;color:#b00">code error</span>';
		}
	}

	function labelHtml(p, c, x, y) {
		var w = c.w, h = c.h;
		var fName = clamp(h * 0.26, 6, 12), fPrice = clamp(h * 0.34, 8, 18), fSmall = clamp(h * 0.18, 5.5, 8);
		var code = codeSvg(p.barcode || p.sku, c, w, h);
		var top = '';
		if (c.logo) { top += '<img src="' + esc(L.logo) + '" alt="" style="max-height:' + (h * 0.2) + 'mm">'; }
		if (c.name) { top += '<span class="psml-name" style="font-size:' + fName + 'pt">' + esc(p.name) + '</span>'; }
		var bottom = '';
		if (c.price) { bottom += '<span class="psml-price" style="font-size:' + fPrice + 'pt">' + esc(A.currency || '') + (Math.round(num(p.selling_price, 0) * 100) / 100).toFixed(2) + '</span>'; }
		if (c.unit) { bottom += '<span style="font-size:' + fSmall + 'pt">/ ' + esc(p.unit) + '</span>'; }
		if (c.sku) { bottom += '<span class="psml-sku" style="font-size:' + fSmall + 'pt">' + esc(p.barcode || p.sku) + '</span>'; }
		return '<div class="psml-label" style="left:' + x + 'mm;top:' + y + 'mm;width:' + w + 'mm;height:' + h + 'mm">' +
			(top ? '<div class="psml-top">' + top + '</div>' : '<span></span>') + (code ? '<div class="psml-code">' + code + '</div>' : '<span></span>') +
			(bottom ? '<div class="psml-bottom">' + bottom + '</div>' : '<span></span>') + '</div>';
	}

	/* ---------- sheet of pages ---------- */
	function sheetHtml(c) {
		var list = [];
		$.each(items, function (_, it) { for (var i = 0; i < it.copies; i++) { list.push(it.p); } });
		if (!list.length) { return ''; }
		var html = '';
		if (!c.sheet) { // roll: each label is its own page
			$.each(list, function (_, p) {
				html += '<div class="psml-page" style="width:' + c.w + 'mm;height:' + c.h + 'mm">' + labelHtml(p, c, 0, 0) + '</div>';
			});
			return html;
		}
		var per = c.cols * c.rows;
		for (var s = 0; s < list.length; s += per) {
			html += '<div class="psml-page" style="width:210mm;height:297mm">';
			$.each(list.slice(s, s + per), function (i, p) {
				var col = i % c.cols, row = Math.floor(i / c.cols);
				html += labelHtml(p, c, c.ml + col * (c.w + c.gx), c.mt + row * (c.h + c.gy));
			});
			html += '</div>';
		}
		return html;
	}

	function render() {
		var total = 0;
		$.each(items, function (_, it) { total += it.copies; });
		$('#psml-total').text(total);
		var c = cfg(), $pv = $('#psml-preview');
		if (c.sheet && c.cols * (c.w + c.gx) + c.ml > 211) { $pv.before('<div class="alert alert-warning psml-warn">Labels are wider than an A4 page. Reduce columns or width.</div>'); }
		$('.psml-warn').not(':last').remove();
		var html = sheetHtml(c);
		$pv.html(html || '<p class="text-muted mb-0">Select products to see the labels.</p>');
		// Fit pages into the preview box on small screens.
		var avail = $pv.width() - 24, pageW = (c.sheet ? 210 : c.w) * 3.7795;
		$pv.find('.psml-page').css('zoom', pageW > avail ? Math.max(0.2, avail / pageW) : 1);
	}

	function renderItems() {
		var $b = $('#psml-items').empty();
		if (!items.length) { $b.html('<tr><td colspan="3" class="text-muted text-center py-3">No products selected yet.</td></tr>'); }
		$.each(items, function (i, it) {
			$b.append('<tr data-i="' + i + '"><td>' + esc(it.p.name) + '<div class="small text-muted">' + esc(it.p.sku) + '</div></td>' +
				'<td><input type="number" class="form-control form-control-sm psml-copies" min="1" max="500" value="' + it.copies + '"></td>' +
				'<td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger psml-rm" aria-label="Remove"><i class="bi bi-x-lg"></i></button></td></tr>');
		});
		render();
	}

	/* ---------- events ---------- */
	$preset.on('change', function () { loadPreset(); render(); });
	$('#psml-w,#psml-h,#psml-cols,#psml-rows,#psml-mt,#psml-ml,#psml-gx,#psml-gy,#psml-code,#psml-f-logo,#psml-f-name,#psml-f-price,#psml-f-unit,#psml-f-sku').on('input change', render);
	$(window).on('resize', render);

	$('#psml-items').on('input', '.psml-copies', function () {
		items[$(this).closest('tr').data('i')].copies = clamp(Math.round(num($(this).val(), 1)), 1, 500); render();
	}).on('click', '.psml-rm', function () { items.splice($(this).closest('tr').data('i'), 1); renderItems(); });
	$('#psml-apply-all').on('click', function () { var n = clamp(Math.round(num($('#psml-copies-all').val(), 1)), 1, 500); $.each(items, function (_, it) { it.copies = n; }); renderItems(); });
	$('#psml-clear').on('click', function () { items = []; renderItems(); });

	var timer, $res = $('#psml-results');
	$('#psml-search').on('input focus', function () {
		var term = trim($(this).val());
		clearTimeout(timer);
		timer = setTimeout(function () {
			$.post(A.ajax_url, { action: 'psm_product_search', nonce: A.nonce, term: term, limit: 20 }, null, 'json').done(function (r) {
				$res.empty();
				if (!r || !r.success) { $res.html('<div class="list-group-item text-danger small">Search failed.</div>').prop('hidden', false); return; }
				if (!r.data.products.length) { $res.html('<div class="list-group-item text-muted">No matching active products</div>'); }
				$.each(r.data.products, function (_, p) {
					$('<button type="button" class="list-group-item list-group-item-action"></button>').data('p', p)
						.html('<div class="fw-semibold">' + esc(p.name) + '</div><div class="small text-muted">' + esc(p.sku) + ' · ' + esc(A.currency || '') + num(p.selling_price, 0).toFixed(2) + '</div>').appendTo($res);
				});
				$res.prop('hidden', false);
			});
		}, 200);
	});
	$res.on('click', '.list-group-item-action', function () {
		var p = $(this).data('p'), have = false;
		$.each(items, function (_, it) { if (it.p.id === p.id) { it.copies++; have = true; } });
		if (!have) { items.push({ p: p, copies: 1 }); }
		$res.prop('hidden', true); $('#psml-search').val('').trigger('focus');
		renderItems();
	});
	$(document).on('click', function (e) { if (!$(e.target).closest('#psml-search,#psml-results').length) { $res.prop('hidden', true); } });

	$('#psml-print').on('click', function () {
		var c = cfg(), html = sheetHtml(c);
		if (!html) { window.alert('Select at least one product.'); return; }
		var size = c.sheet ? 'A4' : c.w + 'mm ' + c.h + 'mm';
		$('#psm-print-root,#psm-print-style').remove();
		$('<style id="psm-print-style">@page{size:' + size + ';margin:0}</style>').appendTo('head');
		$('<div id="psm-print-root"></div>').html(html).appendTo('body');
		$('body').addClass('psm-label-printing');
		var done = function () { $('body').removeClass('psm-label-printing'); $('#psm-print-root,#psm-print-style').remove(); window.removeEventListener('afterprint', done); };
		window.addEventListener('afterprint', done);
		setTimeout(function () { window.print(); }, 150);
	});

	loadPreset();
	render();
})(jQuery);
