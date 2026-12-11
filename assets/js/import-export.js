(function ($) {
	'use strict';
	var $root = $('#psm-import');
	if (!$root.length || !window.PSM_UI) { return; }
	var U = window.PSM_UI, esc = U.esc, call = U.call;
	var S = { token: '', type: '', fields: [], headers: [], total: 0 };

	function show(step) {
		$root.find('.psmi-step').addClass('d-none').filter('[data-step="' + step + '"]').removeClass('d-none');
		$('html,body').animate({ scrollTop: Math.max(0, $root.offset().top - 70) }, 150);
	}
	$root.on('click', '.psmi-back', function () { show($(this).data('to')); });

	// Sample template links follow the selected type.
	$root.on('click', '.psmi-tpl', function (e) {
		e.preventDefault();
		window.location = $root.data('template-url') + '&type=' + encodeURIComponent($('#psmi-type').val()) + '&format=' + $(this).data('format');
	});

	/* Step 1: upload */
	$('#psmi-upload').on('click', function () {
		var file = $('#psmi-file')[0].files[0];
		if (!file) { U.notify('error', 'Choose a .csv or .xlsx file first.'); return; }
		var fd = new window.FormData();
		fd.append('type', $('#psmi-type').val());
		fd.append('file', file);
		var $b = $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Reading file…');
		call('psm_import_upload', fd).done(function (r) {
			S.token = r.token; S.type = $('#psmi-type').val(); S.fields = r.fields; S.headers = r.headers; S.total = r.total;
			$('.psm-notices').empty();
			$('#psmi-fileinfo').text('— ' + file.name + ', ' + r.total + ' data rows');
			var $m = $('#psmi-map').empty();
			$.each(r.fields, function (_, f) {
				var opts = '<option value="">— not in my file —</option>';
				$.each(r.headers, function (i, h) {
					var sample = r.sample[0] && r.sample[0][i] ? ' (e.g. ' + String(r.sample[0][i]).slice(0, 24) + ')' : '';
					opts += '<option value="' + i + '"' + (String(r.suggest[f.key]) === String(i) ? ' selected' : '') + '>' + esc(h || ('Column ' + (i + 1))) + esc(sample) + '</option>';
				});
				$m.append('<tr><td>' + esc(f.label) + (f.required ? ' <span class="badge text-bg-danger">required</span>' : '') + '</td><td><select class="form-select form-select-sm" data-field="' + esc(f.key) + '">' + opts + '</select></td></tr>');
			});
			$('#psmi-modebox').toggle(S.type === 'products');
			show(2);
		}).fail(U.fail).always(function () { $b.prop('disabled', false).html('<i class="bi bi-upload"></i> Upload &amp; continue'); });
	});

	/* Step 2: validate */
	$('#psmi-validate').on('click', function () {
		var map = {};
		$('#psmi-map select').each(function () { map[$(this).data('field')] = $(this).val(); });
		var $b = $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Validating…');
		call('psm_import_validate', { token: S.token, map: map, mode: $('#psmi-mode').val() }).done(function (r) {
			$('.psm-notices').empty();
			var c = r.counts, ready = c['new'] + c.update;
			var newLabel = S.type === 'products' ? 'New products' : 'Rows ready';
			$('#psmi-summary').html(
				'<span class="badge text-bg-secondary fs-6">' + r.total + ' rows</span>' +
				'<span class="badge text-bg-success fs-6">' + c['new'] + ' ' + esc(newLabel.toLowerCase()) + '</span>' +
				(c.update ? '<span class="badge text-bg-info fs-6">' + c.update + ' to update</span>' : '') +
				(c.duplicate ? '<span class="badge text-bg-warning fs-6">' + c.duplicate + ' duplicates skipped</span>' : '') +
				'<span class="badge text-bg-' + (c.error ? 'danger' : 'secondary') + ' fs-6">' + c.error + ' with errors</span>');
			var eh = '';
			if (r.errors.length) {
				eh = '<div class="alert alert-danger mb-0"><strong>Rows with errors will be skipped</strong>' + (c.error > r.errors.length ? ' (showing the first ' + r.errors.length + ')' : '') +
					'<div class="table-responsive mt-2" style="max-height:240px;overflow:auto"><table class="table table-sm mb-0"><tbody>';
				$.each(r.errors, function (_, e) { eh += '<tr><td class="text-nowrap">Row ' + e.row + '</td><td>' + esc(e.messages.join('; ')) + '</td></tr>'; });
				eh += '</tbody></table></div></div>';
			}
			$('#psmi-errors').html(eh);
			var ph = '';
			if (r.preview.length) {
				var cols = Object.keys(r.preview[0]);
				ph = '<h3 class="h6">Preview of the first rows</h3><div class="table-responsive"><table class="table table-sm table-striped"><thead class="table-light"><tr>';
				$.each(cols, function (_, k) { ph += '<th>' + esc(k) + '</th>'; });
				ph += '</tr></thead><tbody>';
				$.each(r.preview, function (_, row) { ph += '<tr>'; $.each(cols, function (_, k) { ph += '<td>' + esc(row[k]) + '</td>'; }); ph += '</tr>'; });
				ph += '</tbody></table></div>';
			}
			$('#psmi-preview').html(ph);
			$('#psmi-start').prop('disabled', ready === 0).text(ready === 0 ? 'Nothing to import' : 'Start import (' + ready + ' rows)');
			show(3);
		}).fail(U.fail).always(function () { $b.prop('disabled', false).html('<i class="bi bi-check2-square"></i> Validate file'); });
	});

	/* Step 4: chunked import (safe to retry: the server never applies a chunk twice) */
	function run(offset) {
		call('psm_import_commit', { token: S.token, offset: offset }).done(function (r) {
			var pct = Math.min(100, Math.round(r.next / r.total * 100));
			$('#psmi-bar').css('width', pct + '%').text(pct + '%');
			if (!r.done) { run(r.next); return; }
			$('#psmi-bar').removeClass('progress-bar-animated progress-bar-striped').addClass(r.failed ? 'bg-warning' : 'bg-success');
			var h = '<div class="alert alert-' + (r.failed ? 'warning' : 'success') + '"><strong>Import finished.</strong> ' +
				r.ok + ' added' + (r.updated ? ', ' + r.updated + ' updated' : '') + (r.skipped ? ', ' + r.skipped + ' skipped (duplicates)' : '') + ', ' + r.failed + ' failed.</div>';
			if (r.errors.length) {
				h += '<div class="table-responsive" style="max-height:240px;overflow:auto"><table class="table table-sm"><tbody>';
				$.each(r.errors, function (_, e) { h += '<tr><td class="text-nowrap">Row ' + e.row + '</td><td>' + esc(e.messages.join('; ')) + '</td></tr>'; });
				h += '</tbody></table></div>';
			}
			h += '<a class="btn btn-primary" href="' + esc($root.data('history-url')) + '">View import history</a> <a class="btn btn-outline-secondary" href="' + esc(window.location.href.split('#')[0]) + '">Import another file</a>';
			$('#psmi-result').html(h);
		}).fail(function (r) {
			$('#psmi-result').html('<div class="alert alert-danger"><strong>' + esc(r.message || 'Import interrupted.') + '</strong> ' +
				(r.debug ? '<div class="small">' + esc(r.debug) + '</div>' : '') +
				'<button type="button" class="btn btn-sm btn-outline-danger mt-2" id="psmi-retry">Retry from where it stopped</button></div>');
			$('#psmi-retry').off('click').on('click', function () { $('#psmi-result').empty(); run(offset); });
		});
	}
	$('#psmi-start').on('click', function () {
		$(this).prop('disabled', true);
		$('#psmi-bar').css('width', '0%').text('0%');
		$('#psmi-result').empty();
		show(4);
		run(0);
	});
})(jQuery);
