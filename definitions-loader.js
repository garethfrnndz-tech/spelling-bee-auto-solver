(function () {
	'use strict';

	if (!window.sbasDefinitionsLoader || !Array.isArray(window.sbasDefinitionsLoader.words)) {
		return;
	}

	var config = window.sbasDefinitionsLoader;
	var words = config.words.slice();
	var batchSize = parseInt(config.batch, 10) || 10;

	function updateRow(word, definition, synonyms) {
		document.querySelectorAll('.sbas-def-row[data-word="' + word + '"]').forEach(function (row) {
			var defCell = row.querySelector('.sbas-def-def');
			var synCell = row.querySelector('.sbas-def-syn');
			if (defCell && definition) {
				defCell.textContent = definition;
			}
			if (synCell && synonyms) {
				synCell.textContent = synonyms;
			}
		});
	}

	function loadBatch(start) {
		var chunk = words.slice(start, start + batchSize);
		if (!chunk.length) {
			return Promise.resolve();
		}

		var body = new URLSearchParams();
		body.append('action', 'sbas_load_definitions_batch');
		body.append('nonce', config.nonce);
		body.append('date', config.date);
		body.append('words', chunk.join(','));

		return fetch(config.ajaxUrl, {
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
				if (!payload || !payload.success || !payload.data || !payload.data.rows) {
					return;
				}
				Object.keys(payload.data.rows).forEach(function (word) {
					var row = payload.data.rows[word];
					updateRow(word, row.definition || '', row.synonyms || '');
				});
			})
			.catch(function () {
				return;
			});
	}

	function run() {
		var chain = Promise.resolve();
		for (var i = 0; i < words.length; i += batchSize) {
			(function (start) {
				chain = chain.then(function () {
					return loadBatch(start);
				});
			})(i);
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', run);
	} else {
		run();
	}
})();
