// SPDX-License-Identifier: AGPL-3.0-or-later
import { showError, showSuccess } from '@nextcloud/dialogs'
import { api } from './api.js'
import { tr } from './l10n.js'

export async function copy(text) {
	try {
		await navigator.clipboard.writeText(text)
		showSuccess(tr('Copied'))
	} catch {
		showError(tr('Copying requires an HTTPS connection.'))
	}
}

export async function save(content, format) {
	const name = content.split('\n').map((line) => line.replace(/[#*`_|>-]/g, '').trim()).find(Boolean) ?? tr('Text')
	try {
		const file = await api.post('/save', { name, content, format })
		showSuccess(tr('Saved to {path}', { path: file.path }))
	} catch (error) {
		showError(error.message)
	}
}
