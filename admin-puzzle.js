(function ($) {
	'use strict';

	function setStatus(message, isError) {
		var $status = $('#sbas-admin-load-status');
		if (!$status.length) {
			return;
		}
		$status.text(message || '');
		$status.toggleClass('sbas-admin-load-status--error', !!isError);
	}

	function fillForm(data) {
		$('#sbas_letters').val(data.letters || '');
		$('#sbas_center').val(data.center || '');
		$('#sbas_pangrams').val(data.pangrams || '');
		$('#sbas_words').val(data.words || '');
	}

	function fetchPuzzle(date) {
		if (!date || !window.sbasAdminPuzzle) {
			return;
		}

		setStatus(window.sbasAdminPuzzle.loadingText || 'Loading...', false);

		$.post(window.sbasAdminPuzzle.ajaxUrl, {
			action: 'sbas_fetch_puzzle_form',
			nonce: window.sbasAdminPuzzle.nonce,
			date: date
		})
			.done(function (response) {
				if (!response || !response.success || !response.data || !response.data.form) {
					setStatus(window.sbasAdminPuzzle.errorText || 'Could not load puzzle.', true);
					return;
				}

				fillForm(response.data.form);

				if (response.data.saved && response.data.summary) {
					var summary = response.data.summary;
					setStatus(
						(summary.label || summary.date) +
							' — ' +
							(summary.letters || '') +
							' (' +
							(summary.total_words || 0) +
							' words)',
						false
					);
				} else {
					setStatus(window.sbasAdminPuzzle.emptyText || 'No saved data for this date yet.', false);
				}
			})
			.fail(function () {
				setStatus(window.sbasAdminPuzzle.errorText || 'Could not load puzzle.', true);
			});
	}

	$(function () {
		var $date = $('#sbas_date');
		if (!$date.length) {
			return;
		}

		$date.on('change', function () {
			fetchPuzzle($(this).val());
		});

		if ($date.val()) {
			fetchPuzzle($date.val());
		}
	});
})(jQuery);
