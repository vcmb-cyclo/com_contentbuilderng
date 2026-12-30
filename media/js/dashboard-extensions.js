/**
 * @package     ContentBuilderNG
 * @copyright   Copyright © 2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * Extensions screen: the Status icon switches a plugin on or off without
 * reloading the page, like the Status column of Joomla's Extensions screen.
 */

const options = Joomla.getOptions('com_contentbuilderng.dashboard-extensions') || {};

function setIcon(button, state) {
	const label = Joomla.Text._(state ? 'JPUBLISHED' : 'JUNPUBLISHED');

	button.querySelector('span').className = state ? 'icon-publish' : 'icon-unpublish';
	button.classList.toggle('active', state);
	button.title = label;
	button.setAttribute('aria-pressed', state ? 'true' : 'false');
	button.setAttribute('aria-label', label);
	button.closest('td').dataset.cbSortValue = state ? '1' : '0';
}

async function toggle(button) {
	const body = new URLSearchParams({
		id: button.dataset.pluginId,
		state: button.classList.contains('active') ? '0' : '1',
		[options.token]: '1',
	});

	// The server's own message (missing right, plugin not found...) when it sent one.
	let message = '';

	button.setAttribute('aria-busy', 'true');

	try {
		const response = await fetch(options.url, { method: 'POST', body });
		const result = await response.json();

		if (!response.ok || !result.success) {
			message = result.message || '';
			throw new Error('HTTP ' + response.status);
		}

		setIcon(button, Number(result.data.state) === 1);
	} catch {
		Joomla.renderMessages({
			error: [message || Joomla.Text._('COM_CONTENTBUILDERNG_ABOUT_EXTENSIONS_STATE_ERROR')],
		});
	} finally {
		button.removeAttribute('aria-busy');
	}
}

document.addEventListener('click', (event) => {
	const button = event.target.closest('.js-cb-plugin-state');

	if (!button || button.hasAttribute('aria-busy')) {
		return;
	}

	event.preventDefault();
	toggle(button);
});
