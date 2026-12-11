(function ($) {
	'use strict';

	// Reports: show only the filters that apply to the chosen report.
	function toggleReportFilters() {
		var $sel = $('#psm-report-select');
		if (!$sel.length) { return; }
		var uses = String($sel.find('option:selected').data('uses') || '').split(',');
		$('[data-filter]').each(function () {
			$(this).toggleClass('d-none', $sel.val() !== '' && uses.indexOf($(this).data('filter')) === -1);
		});
	}
	$(document).on('change', '#psm-report-select', toggleReportFilters);
	$(toggleReportFilters);

	// Documentation: filter the sections by search text.
	$(document).on('input', '#psmd-filter', function () {
		var q = String($(this).val()).toLowerCase();
		$('#psmd-body section').each(function () {
			$(this).toggle(!q || $(this).text().toLowerCase().indexOf(q) > -1);
		});
	});
})(jQuery);
