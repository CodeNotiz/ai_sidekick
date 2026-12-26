// SPDX-License-Identifier: AGPL-3.0-or-later
import { getRequestToken } from '@nextcloud/auth'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { tr } from './l10n.js'

const url = (path) => generateUrl('/apps/mammouth_assistant/api' + path)

async function call(method, path, data) {
	try {
		return (await axios({ method, url: url(path), data })).data
	} catch (error) {
		throw new Error(message(error.response?.status, error.response?.data))
	}
}

function message(status, data) {
	if (data?.error) {
		return data.error
	}
	if (status === 429) {
		return tr('Too many requests. Please wait a moment.')
	}
	if (status === 401 || status === 412) {
		return tr('Your session has expired. Please reload the page.')
	}
	return status ? `${tr('Unexpected error.')} (${status})` : tr('The connection was interrupted.')
}

export const api = {
	get: (path) => call('get', path),
	put: (path, data) => call('put', path, data),
	post: (path, data) => call('post', path, data),
	delete: (path) => call('delete', path),

	/** Liest die Antwort zeilenweise und meldet jedes Ereignis sofort. */
	async stream(path, body, onEvent, signal) {
		let response
		try {
			response = await fetch(url(path), {
				method: 'POST',
				signal,
				headers: { 'Content-Type': 'application/json', requesttoken: getRequestToken() ?? '' },
				body: JSON.stringify(body),
			})
		} catch (error) {
			throw error.name === 'AbortError' ? error : new Error(message())
		}
		if (!response.ok) {
			throw new Error(message(response.status, await response.json().catch(() => null)))
		}
		const reader = response.body.pipeThrough(new TextDecoderStream()).getReader()
		let buffer = ''
		let finished = false
		const handle = (line) => {
			if (!line.trim()) {
				return
			}
			const event = JSON.parse(line)
			if (event.error) {
				throw new Error(event.error)
			}
			if (event.done || event.images) {
				finished = true
			}
			if (!event.ping) {
				onEvent(event)
			}
		}
		for (;;) {
			let chunk
			try {
				chunk = await reader.read()
			} catch (error) {
				throw error.name === 'AbortError' ? error : new Error(tr('The connection was interrupted.'))
			}
			buffer += chunk.value ?? ''
			const lines = buffer.split('\n')
			buffer = lines.pop()
			lines.forEach(handle)
			if (chunk.done) {
				break
			}
		}
		handle(buffer)
		if (!finished) {
			throw new Error(tr('The connection was interrupted.'))
		}
	},
}
