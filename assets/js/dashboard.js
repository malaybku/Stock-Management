(function ($) {
	'use strict';
	var A = window.PSM || {};
	if (!window.Chart || !$('#psm-ch-daily').length) { return; }

	var IN = '#4f46e5', OUT = '#f59e0b', PALETTE = ['#4f46e5', '#0ea5e9', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#14b8a6', '#f97316', '#94a3b8'];
	Chart.defaults.font.family = 'inherit';
	Chart.defaults.maintainAspectRatio = false;

	function pair(id, type, labels, a, b, extra) {
		var el = document.getElementById(id);
		if (!el) { return; }
		new Chart(el, $.extend(true, {
			type: type,
			data: { labels: labels, datasets: [
				{ label: 'Stock entry', data: a, backgroundColor: IN + 'cc', borderColor: IN, tension: .3 },
				{ label: 'Stock release', data: b, backgroundColor: OUT + 'cc', borderColor: OUT, tension: .3 }
			] },
			options: { plugins: { legend: { position: 'bottom' } }, scales: { y: { beginAtZero: true } } }
		}, extra || {}));
	}

	$.post(A.ajax_url, { action: 'psm_dashboard_charts', nonce: A.nonce }, null, 'json').done(function (r) {
		if (!r || !r.success) { return; }
		var d = r.data;

		pair('psm-ch-daily', 'bar', d.daily.labels, d.daily.in, d.daily.out);
		pair('psm-ch-weekly', 'bar', d.weekly.labels, d.weekly.in, d.weekly.out);
		pair('psm-ch-monthly', 'line', d.monthly.labels, d.monthly.in, d.monthly.out, { data: { datasets: [{ fill: false }, { fill: false }] } });

		new Chart(document.getElementById('psm-ch-sales'), {
			type: 'bar',
			data: { labels: d.monthly.labels, datasets: [{ label: 'Sales (' + (A.currency || '') + ')', data: d.monthly.sales, backgroundColor: '#10b981cc' }] },
			options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
		});

		if (d.dist.values.length) {
			new Chart(document.getElementById('psm-ch-dist'), {
				type: 'doughnut',
				data: { labels: d.dist.labels, datasets: [{ data: d.dist.values, backgroundColor: PALETTE }] },
				options: { plugins: { legend: { position: 'bottom', labels: { boxWidth: 12 } } } }
			});
		} else {
			$('#psm-ch-dist').closest('.psm-chart').html('<p class="text-muted text-center pt-5">No stock yet.</p>');
		}

		if (d.users && document.getElementById('psm-ch-users')) {
			pair('psm-ch-users', 'bar', d.users.labels, d.users.in, d.users.out, { options: { indexAxis: 'y', scales: { x: { beginAtZero: true } } } });
		}
	});
})(jQuery);
