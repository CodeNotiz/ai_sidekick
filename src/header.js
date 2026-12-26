// SPDX-License-Identifier: AGPL-3.0-or-later
// Läuft auf jeder Seite, deshalb ohne Vue und so klein wie möglich.
import { generateUrl, imagePath } from '@nextcloud/router'
import './header.css'

function addHeaderEntry() {
	const bar = document.querySelector('#header .header-end')
	if (!bar || document.getElementById('mammouth-header')) {
		return
	}
	const label = window.t('mammouth_assistant', 'Mammouth Assistant')
	const url = generateUrl('/apps/mammouth_assistant/')

	const link = document.createElement('a')
	link.id = 'mammouth-header'
	link.href = url
	link.title = label
	link.setAttribute('aria-label', label)
	if (window.location.pathname.startsWith(url.replace(/\/$/, ''))) {
		link.setAttribute('aria-current', 'page')
	}
	const image = document.createElement('img')
	// Die Fassung mit weißem Rand bleibt auf jedem Hintergrund der Kopfleiste erkennbar.
	image.src = imagePath('mammouth_assistant', 'logo-dark.svg')
	image.alt = ''
	link.append(image)

	// Links neben der Glocke. Ohne die Benachrichtigungs-App an den Anfang der Leiste.
	const bell = document.getElementById('notifications')
	bar.insertBefore(link, bell?.parentElement === bar ? bell : bar.firstChild)
}

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', addHeaderEntry)
} else {
	addHeaderEntry()
}
