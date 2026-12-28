// SPDX-License-Identifier: AGPL-3.0-or-later
import { createApp } from 'vue'
import App from './App.vue'

if (window.parent !== window) {
	// Im Fenster über einer anderen Seite. Escape schließt zuerst offene Menüs und Dialoge.
	let nested = false
	const isOpen = () => document.querySelector('[aria-modal="true"], .v-popper__popper--shown, .vs--open') !== null
	window.addEventListener('keydown', (event) => { nested = event.key === 'Escape' && isOpen() }, true)
	window.addEventListener('keydown', (event) => {
		if (event.key === 'Escape' && !nested && !event.defaultPrevented) {
			window.parent.postMessage('mammouth-close', window.location.origin)
		}
	})
}

createApp(App).mount('#mammouth-assistant')
