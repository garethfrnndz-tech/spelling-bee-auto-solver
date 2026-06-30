(function () {
	'use strict';

	var HEADING_RESET =
		/h1,\s*h2,\s*h3,\s*h4,\s*h5,\s*h6\s*\{\s*font-size:\s*inherit;\s*font-weight:\s*inherit;\s*\}/g;

	function stripTailwindHeadingReset() {
		document.querySelectorAll('style').forEach(function (styleEl) {
			var css = styleEl.textContent || '';
			if (css.indexOf('font-size:inherit') === -1 || css.indexOf('h1, h2') === -1) {
				return;
			}
			var cleaned = css.replace(HEADING_RESET, '');
			if (cleaned !== css) {
				styleEl.textContent = cleaned;
			}
		});
	}

	window.tailwind = window.tailwind || {};
	window.tailwind.config = Object.assign({}, window.tailwind.config, {
		corePlugins: Object.assign({}, window.tailwind.config && window.tailwind.config.corePlugins, {
			preflight: false,
		}),
	});

	var script = document.createElement('script');
	script.src = window.sbasTailwindSrc || '';
	script.onload = function () {
		stripTailwindHeadingReset();
		setTimeout(stripTailwindHeadingReset, 0);
		setTimeout(stripTailwindHeadingReset, 100);
		if (typeof MutationObserver !== 'undefined') {
			new MutationObserver(stripTailwindHeadingReset).observe(document.head, {
				childList: true,
				subtree: true,
			});
		}
	};
	document.head.appendChild(script);
})();
