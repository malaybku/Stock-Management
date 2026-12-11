(function ($) {
	'use strict';
	if (!window.PSM_UI) { return; }
	var U = window.PSM_UI;

	$('.psm-settings-form').on('submit', function (e) {
		e.preventDefault();
		var $f = $(this), $b = $f.find('[type=submit]').prop('disabled', true);
		var data = { group: $f.data('group') };
		$.each($f.serializeArray(), function (_, x) { data[x.name] = x.value; });
		U.call('psm_settings_save', data).done(function (r) {
			U.notify('success', r.message);
			if (data.group === 'shop' && data.shop_name) { $('.psm-brand span, .psm-topbar .navbar-brand').text(data.shop_name); }
			if (r.next) { $('#psm-next-run').text(r.next); }
		}).fail(U.fail).always(function () { $b.prop('disabled', false); });
	});

	// E-mail tests use the SAVED settings, so save first.
	$('.psm-mail-test').on('click', function () {
		var $b = $(this).prop('disabled', true), html = $b.html();
		$b.html('<span class="spinner-border spinner-border-sm"></span> Sending…');
		U.call($b.data('action'), {}).done(function (r) { U.notify('success', r.message); }).fail(U.fail)
			.always(function () { U.refresh(['#psm-email-log', '#psm-last-sent']); }).always(function () { $b.prop('disabled', false).html(html); });
	});
})(jQuery);
