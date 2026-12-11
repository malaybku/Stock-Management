(function ($) {
	'use strict';
	if (!window.PSM_UI) { return; }
	var U = window.PSM_UI, A = window.PSM || {};

	function randomPassword(len) {
		var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789!@#$%*-_', out = '', buf = new Uint32Array(len);
		(window.crypto || window.msCrypto).getRandomValues(buf);
		for (var i = 0; i < len; i++) { out += chars.charAt(buf[i] % chars.length); }
		return out;
	}
	$(document).on('click', '.psmu-gen', function () { $('#psmu-pass').attr('type', 'text').val(randomPassword(14)); });
	$(document).on('click', '.psmu-show', function () {
		var $p = $('#psmu-pass'), show = $p.attr('type') === 'password';
		$p.attr('type', show ? 'text' : 'password');
		$(this).find('i').attr('class', 'bi bi-eye' + (show ? '-slash' : ''));
	});

	$('#psm-user-form').on('submit', function (e) {
		e.preventDefault();
		var $f = $(this), $b = $f.find('[type=submit]').prop('disabled', true), data = { id: $f.data('id') };
		$.each($f.serializeArray(), function (_, x) { data[x.name] = x.value; });
		U.call('psm_user_save', data).done(function (r) {
			try { sessionStorage.setItem('psm_flash', r.message); } catch (err) { /* ignore */ }
			window.location = A.users_url;
		}).fail(function (r) { U.fail(r); $b.prop('disabled', false); });
	});

	$(document).on('click', '.psmu-toggle', function () {
		var $b = $(this), activate = String($b.data('active')) === '1';
		var q = activate ? 'Activate ' + $b.data('name') + '?' : 'Deactivate ' + $b.data('name') + '? They will be logged out and can no longer log in. Their stock history is kept.';
		if (!window.confirm(q)) { return; }
		U.call('psm_user_toggle', { id: $b.data('id'), active: activate ? 1 : 0 }).done(function (r) {
			try { sessionStorage.setItem('psm_flash', r.message); } catch (err) { /* ignore */ }
			window.location.reload();
		}).fail(U.fail);
	});
})(jQuery);
