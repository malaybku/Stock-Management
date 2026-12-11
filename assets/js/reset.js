(function ($) {
	'use strict';
	var $root = $('#psm-reset');
	if (!$root.length || !window.PSM_UI) { return; }
	var U = window.PSM_UI, op = '', timer;

	function show(n) { $root.find('.psmr-step').addClass('d-none').filter('[data-step="' + n + '"]').removeClass('d-none'); }

	$root.on('change', 'input[name="psmr-op"]', function () {
		op = $(this).val();
		$('#psmr-warn-title').text($(this).data('label'));
		$('#psmr-warn-text').text($(this).data('warn'));
		$('#psmr-confirm').removeClass('d-none');
	});

	function countdown(sec) {
		var $r = $('#psmr-resend').prop('disabled', true);
		clearInterval(timer);
		timer = setInterval(function () {
			sec--;
			if (sec <= 0) { clearInterval(timer); $r.prop('disabled', false).text('Resend code'); return; }
			$r.text('Resend in ' + sec + 's');
		}, 1000);
		$r.text('Resend in ' + sec + 's');
	}

	function request($btn) {
		var html = $btn.html();
		$btn.prop('disabled', true);
		U.call('psm_reset_request', { op: op, phrase: $('#psmr-phrase').val(), backup: $('#psmr-backup').is(':checked') ? 1 : 0 })
			.done(function (r) {
				$('.psm-notices').empty();
				$('#psmr-sent').text(r.message);
				show(2);
				$('#psmr-otp').val('').trigger('focus');
				countdown(r.cooldown || 60);
			}).fail(U.fail).always(function () { if ($btn.attr('id') === 'psmr-send') { $btn.prop('disabled', false).html(html); } });
	}
	$('#psmr-send').on('click', function () { request($(this)); });
	$('#psmr-resend').on('click', function () { request($(this)); });
	$('#psmr-cancel').on('click', function () { clearInterval(timer); $('#psmr-otp').val(''); show(1); });

	$('#psmr-do').on('click', function () {
		var otp = $('#psmr-otp').val().replace(/\D/g, '');
		if (otp.length !== 6) { U.notify('error', 'Enter the 6-digit code from the e-mail.'); return; }
		if (!window.confirm('Last warning: this permanently deletes data and cannot be undone. Continue?')) { return; }
		var $b = $(this).prop('disabled', true);
		U.call('psm_reset_verify', { op: op, otp: otp }).done(function (r) {
			clearInterval(timer);
			$('.psm-notices').empty();
			$('#psmr-done').html('<div class="text-center py-4"><i class="bi bi-check-circle-fill text-success display-5"></i><h2 class="h5 mt-2">Reset completed</h2><p class="text-muted text-break">' + U.esc(r.message) + '</p><a class="btn btn-primary" href="' + U.esc(window.location.href.split('#')[0]) + '">Done</a></div>');
			show(3);
		}).fail(U.fail).always(function () { $b.prop('disabled', false); });
	});
})(jQuery);
