// SPDX-License-Identifier: AGPL-3.0-or-later
// Der Assistent als Fenster über der aktuellen Seite. Er läuft in einem eigenen
// Rahmen, damit sich Navigation, Tastenkürzel und Styles der Apps nicht stören.
import closeIcon from '@mdi/svg/svg/close.svg?raw'
import openIcon from '@mdi/svg/svg/open-in-new.svg?raw'
import { generateUrl } from '@nextcloud/router'
import { tr } from './l10n.js'
import './overlay.css'

const page = () => generateUrl('/apps/ai_sidekick/')
let dialog = null
let frame = null

function button(tag, icon, label) {
	const element = document.createElement(tag)
	element.className = 'ai-sidekick-window__button'
	element.title = label
	element.setAttribute('aria-label', label)
	element.innerHTML = icon // fester Inhalt aus dem Paket
	return element
}

function create(hash) {
	dialog = document.createElement('dialog')
	dialog.id = 'ai-sidekick-window'
	dialog.setAttribute('aria-labelledby', 'ai-sidekick-window-title')

	const title = document.createElement('h2')
	title.id = 'ai-sidekick-window-title'
	title.textContent = tr('Assistant (Mammouth.ai API)')
	const full = button('a', openIcon, tr('Open as page'))
	full.href = page()
	full.addEventListener('click', () => {
		// Denselben Chat auf der ganzen Seite öffnen.
		full.href = page() + currentHash()
	})
	const close = button('button', closeIcon, tr('Close'))
	close.type = 'button'
	close.addEventListener('click', () => dialog.close())
	const bar = document.createElement('div')
	bar.className = 'ai-sidekick-window__bar'
	bar.append(title, full, close)

	frame = document.createElement('iframe')
	frame.title = tr('Assistant (Mammouth.ai API)')
	frame.src = page() + '?window=1' + hash
	frame.allow = 'clipboard-write'
	dialog.append(bar, frame)
	// Ein Klick neben das Fenster trifft den Dialog selbst.
	dialog.addEventListener('mousedown', (event) => event.target === dialog && dialog.close())
	window.addEventListener('message', (event) => {
		if (event.origin === window.location.origin && event.source === frame.contentWindow && event.data === 'ai-sidekick-close') {
			dialog.close()
		}
	})
	document.body.append(dialog)
}

function currentHash() {
	try {
		return frame.contentWindow.location.hash
	} catch {
		return ''
	}
}

/**
 * Beim Schließen bleibt der Rahmen bestehen. So laufen Antworten weiter, und
 * beim nächsten Öffnen ist alles, wie es war.
 */
export function openWindow(hash = '') {
	if (!dialog) {
		create(hash)
	} else if (hash) {
		frame.contentWindow.location.replace(page() + '?window=1' + hash)
	}
	if (!dialog.open) {
		dialog.showModal()
	}
	frame.focus()
}
