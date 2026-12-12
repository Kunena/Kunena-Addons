/**
 * Kunena Help Suggestions: suggests the help pages of the site while the subject of a new topic is written in a chosen category
 * of the forum (plg_system_kunenadocs).
 *
 * The subject is sent to com_ajax after a pause in the typing, from 3 words or 12 characters, and only while the chosen
 * category is one of those of the plugin. The answer is text: it is put in the page with textContent only. Nothing is
 * kept: closing the suggestions hides them until the page is loaded again.
 *
 * @copyright  (C) 2026 Kunena Team
 * @license    GNU General Public License version 3 or later
 */

(function () {
	'use strict';

	const WAIT = 450;
	const MIN_LENGTH = 12;
	const MIN_WORDS = 3;
	const MAX_LENGTH = 120;
	const SVG = 'http://www.w3.org/2000/svg';

	const icon = (path, className) => {
		const svg = document.createElementNS(SVG, 'svg');
		const shape = document.createElementNS(SVG, 'path');

		svg.setAttribute('viewBox', '0 0 24 24');
		svg.setAttribute('aria-hidden', 'true');
		svg.setAttribute('focusable', 'false');
		svg.setAttribute('class', className);
		shape.setAttribute('d', path);
		svg.appendChild(shape);

		return svg;
	};

	const start = () => {
		const options = (window.Joomla && Joomla.getOptions) ? Joomla.getOptions('plg_system_kunenadocs') : null;
		const subject = document.getElementById('subject');
		const form = document.getElementById('postform');

		if (!options || !options.url || !subject || subject.disabled || !form) {
			return;
		}

		const categories = (options.categories || []).map(String);

		// The category of the topic: the list of the form, else the hidden field of a fixed category.
		const category = () => {
			const field = document.getElementById('postcatid') || form.querySelector('[name="catid"]');

			return field ? String(field.value) : '';
		};

		// The suggestions, under the row of the subject.
		const row = document.createElement('div');
		const column = document.createElement('div');
		const box = document.createElement('section');
		const head = document.createElement('div');
		const title = document.createElement('h2');
		const close = document.createElement('button');
		const list = document.createElement('ul');
		const status = document.createElement('div');

		row.className = 'form-group row kdocs-suggest-row';
		row.hidden = true;
		column.className = 'col-md-10 offset-sm-2';
		box.className = 'kdocs-suggest';
		box.setAttribute('aria-labelledby', 'kdocs-suggest-title');
		head.className = 'kdocs-suggest__head';
		title.className = 'kdocs-suggest__title';
		title.id = 'kdocs-suggest-title';
		title.textContent = options.heading;
		close.type = 'button';
		close.className = 'kdocs-suggest__close';
		close.setAttribute('aria-label', options.dismiss);
		close.title = options.dismiss;
		close.appendChild(icon('M6 6l12 12M18 6L6 18', 'kdocs-suggest__x'));
		list.className = 'kdocs-suggest__list';

		// The live region exists before it speaks: it says how many pages were found, not all of them.
		status.className = 'visually-hidden';
		status.setAttribute('role', 'status');
		status.setAttribute('aria-live', 'polite');

		head.append(icon('M4 5.5A2.5 2.5 0 0 1 6.5 3H20v15H6.5A2.5 2.5 0 0 0 4 20.5zM4 20.5A2.5 2.5 0 0 0 6.5 23H20v-5', 'kdocs-suggest__book'), title, close);
		box.append(head, list);
		column.appendChild(box);
		row.appendChild(column);

		const subjectRow = subject.closest('.form-group') || subject.parentElement;
		subjectRow.after(row);
		row.after(status);

		let timer = null;
		let controller = null;
		let last = '';
		let shown = '';
		let dismissed = false;

		const hide = () => {
			row.hidden = true;
			list.replaceChildren();
			shown = '';
			status.textContent = '';
		};

		const show = (pages) => {
			if (dismissed || !pages.length) {
				hide();

				return;
			}

			const key = pages.map((page) => page.url).join('\n');

			if (key === shown) {
				return;
			}

			shown = key;
			list.replaceChildren();

			pages.forEach((page) => {
				const item = document.createElement('li');
				const link = document.createElement('a');
				const name = document.createElement('span');
				const hint = document.createElement('span');
				const summary = document.createElement('p');

				link.className = 'kdocs-suggest__link';
				link.href = page.url;
				link.target = '_blank';
				link.rel = 'noopener';
				name.textContent = page.title;
				hint.className = 'visually-hidden';
				hint.textContent = ' ' + options.newTab;
				link.append(name, hint, icon('M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5', 'kdocs-suggest__out'));

				summary.className = 'kdocs-suggest__summary';
				summary.textContent = page.summary;
				summary.title = page.summary;

				item.append(link);

				if (page.summary) {
					item.append(summary);
				}

				list.appendChild(item);
			});

			row.hidden = false;
			status.textContent = pages.length === 1 ? options.found1 : options.foundN.replace('%d', pages.length);
		};

		const search = async () => {
			const text = subject.value.replace(/\s+/g, ' ').trim().slice(0, MAX_LENGTH);
			const words = text ? text.split(' ').length : 0;

			if (dismissed || !categories.includes(category()) || (text.length < MIN_LENGTH && words < MIN_WORDS)) {
				hide();
				last = '';

				return;
			}

			if (text === last) {
				return;
			}

			last = text;

			if (controller) {
				controller.abort();
			}

			controller = new AbortController();

			try {
				const response = await fetch(options.url + '&q=' + encodeURIComponent(text), {
					credentials: 'same-origin',
					headers: {'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json'},
					signal: controller.signal,
				});

				if (!response.ok) {
					last = '';

					return;
				}

				const json = await response.json();
				const answer = Array.isArray(json.data) ? json.data.find((part) => part && Array.isArray(part.pages)) : null;
				// Only the addresses of a web page: no "javascript:" link can come through.
				const pages = answer ? answer.pages.filter((page) => page && typeof page.title === 'string'
					&& typeof page.url === 'string' && /^(https?:\/\/|\/(?!\/))/i.test(page.url)) : [];

				show(pages);
			} catch (e) {
				// A help, not a part of the form: a failed search shows nothing and may be asked again.
				if (e.name !== 'AbortError') {
					last = '';
				}
			}
		};

		const later = () => {
			window.clearTimeout(timer);
			timer = window.setTimeout(search, WAIT);
		};

		const dismiss = () => {
			const inside = box.contains(document.activeElement);

			dismissed = true;
			window.clearTimeout(timer);

			if (controller) {
				controller.abort();
			}

			hide();

			// The focus does not fall on the body: it goes back to the subject.
			if (inside) {
				subject.focus();
			}
		};

		subject.addEventListener('input', later);
		close.addEventListener('click', dismiss);
		box.addEventListener('keydown', (event) => {
			if (event.key === 'Escape') {
				event.preventDefault();
				dismiss();
			}
		});

		const select = document.getElementById('postcatid');

		if (select) {
			select.addEventListener('change', () => {
				last = '';
				search();
			});
		}

		// A subject which is already there (a draft, a post which was refused).
		search();
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
