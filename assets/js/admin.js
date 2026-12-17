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

	// Reports: print only the report card, never the surrounding page.
	// On beforeprint the card moves into #psm-print-root and body gets
	// psm-label-printing, which print.css uses to show just that root.
	var reportPrint = { card: null, parent: null, next: null };
	document.addEventListener('beforeprint', function () {
		var card = document.querySelector('.psm-report-print');
		if (!card || document.body.classList.contains('psm-label-printing')) { return; }
		var root = document.getElementById('psm-print-root');
		if (!root) {
			root = document.createElement('div');
			root.id = 'psm-print-root';
			document.body.appendChild(root);
		}
		reportPrint = { card: card, parent: card.parentNode, next: card.nextSibling };
		root.appendChild(card);
		document.body.classList.add('psm-label-printing');
	});
	document.addEventListener('afterprint', function () {
		if (!reportPrint.card) { return; }
		reportPrint.parent.insertBefore(reportPrint.card, reportPrint.next);
		reportPrint = { card: null, parent: null, next: null };
		document.body.classList.remove('psm-label-printing');
	});
})(jQuery);
