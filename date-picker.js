(function () {
	'use strict';

	function updateUrl(date) {
		var url = new URL(window.location.href);
		if (date) {
			url.searchParams.set('date', date);
		} else {
			url.searchParams.delete('date');
		}
		window.history.replaceState({}, '', url.toString());
	}

	function setLoading(root, isLoading) {
		if (!root) {
			return;
		}
		root.classList.toggle('sbas-puzzle-loading', isLoading);
	}

	function fetchBundle(date, config) {
		var root = document.querySelector(config.target);
		if (!root) {
			updateUrl(date);
			window.location.reload();
			return;
		}

		setLoading(root, true);

		var body = new URLSearchParams();
		body.append('action', 'sbas_render_puzzle_bundle');
		body.append('nonce', config.nonce);
		body.append('date', date);

		fetch(config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
			},
			body: body.toString()
		})
			.then(function (response) {
				return response.json();
			})
			.then(function (payload) {
				if (!payload || !payload.success || !payload.data) {
					throw new Error((payload && payload.data && payload.data.message) || config.errorText);
				}

				root.innerHTML = payload.data.html;
				updateUrl(payload.data.date || date);

				var label = document.querySelector('[data-sbas-date-label]');
				if (label && payload.data.summary && payload.data.summary.label) {
					label.textContent = payload.data.summary.label;
				}
			})
			.catch(function () {
				updateUrl(date);
				window.location.reload();
			})
			.finally(function () {
				setLoading(root, false);
			});
	}

	document.addEventListener('change', function (event) {
		var select = event.target;
		if (!select || !select.matches('[data-sbas-date-picker]')) {
			return;
		}

		var config = window.sbasDatePicker;
		if (!config) {
			return;
		}

		var date = select.value;
		if (!date) {
			return;
		}

		if (config.mode === 'reload') {
			updateUrl(date);
			window.location.reload();
			return;
		}

		fetchBundle(date, config);
	});
})();
