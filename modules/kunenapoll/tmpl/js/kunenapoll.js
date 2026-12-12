/**
 * @package     Kunena.mod_kunenapoll
 * @copyright   (C) 2026 Kunena Team
 * @license     GNU General Public License version 3 or later
 *
 * The vote of the poll module without leaving the page: the form is sent to com_ajax (the helper of the module checks
 * the token and the rules of Kunena), and the poll is replaced by the answer. Without this script, or when the request
 * fails before an answer, the form posts to the vote of Kunena itself.
 */
(() => {
	'use strict';

	const options = (window.Joomla && Joomla.getOptions && Joomla.getOptions('mod_kunenapoll')) || {};

	const setStatus = (root, text, ok) => {
		const status = root.querySelector('.kpoll-status');

		if (!status) {
			return;
		}

		status.textContent = text || '';
		status.classList.toggle('kpoll-status-error', !ok);
	};

	document.addEventListener('submit', (event) => {
		const form = event.target;

		if (!(form instanceof HTMLFormElement) || !form.matches('.kpoll-form[data-ajax]') || !window.fetch) {
			return;
		}

		const root = form.closest('[data-kpoll]');

		if (!root) {
			return;
		}

		event.preventDefault();

		const button = form.querySelector('.kpoll-submit');

		if (button) {
			button.disabled = true;
		}

		setStatus(root, options.wait || '', true);

		fetch(form.dataset.ajax, {
			method: 'POST',
			body: new FormData(form),
			credentials: 'same-origin',
			headers: { 'X-Requested-With': 'XMLHttpRequest' },
		})
			.then((response) => response.json())
			.then((json) => {
				const data = json && json.data ? json.data : null;

				if (!json || !json.success || !data) {
					throw new Error((json && json.message) || '');
				}

				const body = root.querySelector('.kpoll-body');

				if (data.html && body) {
					body.innerHTML = data.html;
				} else if (button) {
					button.disabled = false;
				}

				setStatus(root, data.message, data.ok);
			})
			.catch((error) => {
				// No answer, or no JSON (com_ajax unavailable): the vote of Kunena itself.
				if (error && (error.name === 'TypeError' || error.name === 'SyntaxError')) {
					form.submit();

					return;
				}

				if (button) {
					button.disabled = false;
				}

				setStatus(root, (error && error.message) || options.error || '', false);
			});
	});
})();
