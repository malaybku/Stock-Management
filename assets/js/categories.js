(function ($) {
	'use strict';
	var $t = $('#psmc-table');
	if (!window.PSM_UI || (!$t.length && !$('#psmc-add').length)) { return; }
	var U = window.PSM_UI, esc = U.esc;

	function flashReload(msg) { try { sessionStorage.setItem('psm_flash', msg); } catch (e) { /* ignore */ } window.location.reload(); }

	$('#psmc-add').on('submit', function (e) {
		e.preventDefault();
		var $b = $(this).find('button').prop('disabled', true);
		U.call('psm_category_save', { name: $(this).find('[name=name]').val() })
			.done(function (r) { flashReload(r.message); }).fail(function (r) { U.fail(r); $b.prop('disabled', false); });
	});

	// Inline rename.
	$t.on('click', '.psmc-edit', function () {
		var $tr = $(this).closest('tr'), $name = $tr.find('.psmc-name'), old = $name.text();
		$name.replaceWith('<form class="psmc-form d-flex gap-2" novalidate><input type="text" class="form-control form-control-sm" maxlength="190" value="' + esc(old) + '"><button class="btn btn-sm btn-primary" type="submit" title="Save"><i class="bi bi-check2"></i></button><button class="btn btn-sm btn-outline-secondary psmc-cancel" type="button" title="Cancel"><i class="bi bi-x"></i></button></form>');
		$tr.find('.psmc-form input').trigger('focus').trigger('select');
		$tr.data('old', old);
	});
	$t.on('click', '.psmc-cancel', function () {
		var $tr = $(this).closest('tr');
		$tr.find('.psmc-form').replaceWith('<span class="psmc-name fw-semibold">' + esc($tr.data('old')) + '</span>');
	});
	$t.on('submit', '.psmc-form', function (e) {
		e.preventDefault();
		var $tr = $(this).closest('tr'), $b = $(this).find('[type=submit]').prop('disabled', true);
		U.call('psm_category_save', { id: $tr.data('id'), name: $(this).find('input').val() })
			.done(function (r) { flashReload(r.message); }).fail(function (r) { U.fail(r); $b.prop('disabled', false); });
	});

	$t.on('click', '.psmc-del', function () {
		var $tr = $(this).closest('tr'), n = parseInt($tr.data('count'), 10) || 0, name = $tr.find('.psmc-name').text() || $tr.data('old');
		var warn = 'Delete the category "' + name + '"?' + (n ? '\n\nIts ' + n + ' product(s) will stay, but become uncategorised.' : '');
		if (!window.confirm(warn)) { return; }
		U.call('psm_category_delete', { id: $tr.data('id') }).done(function (r) { flashReload(r.message); }).fail(U.fail);
	});
})(jQuery);
