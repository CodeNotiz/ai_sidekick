// SPDX-License-Identifier: AGPL-3.0-or-later
import icon from '@mdi/svg/svg/creation-outline.svg?raw'
import { FileType, Permission, registerFileAction } from '@nextcloud/files'
import { generateUrl } from '@nextcloud/router'
import { tr } from './l10n.js'
import { isSupported, MAX_FILES } from './filetypes.js'

function open(nodes) {
	const files = nodes.map((node) => ({ fileId: Number(node.fileid), name: node.basename, mime: node.mime }))
	window.location.href = generateUrl('/apps/mammouth_assistant/') + '#/neu/' + encodeURIComponent(JSON.stringify(files))
}

registerFileAction({
	id: 'mammouth-assistant-ask',
	displayName: () => tr('Ask Mammouth'),
	iconSvgInline: () => icon,
	order: 50,
	enabled: ({ nodes, view }) => !['trashbin', 'files.public'].includes(view.id)
		&& nodes.length > 0 && nodes.length <= MAX_FILES
		&& nodes.every((node) => node.type === FileType.File
			&& (node.permissions & Permission.READ) !== 0
			&& isSupported(node.mime, node.basename)),
	async exec({ nodes }) {
		open(nodes)
		return null
	},
	async execBatch({ nodes }) {
		open(nodes)
		return nodes.map(() => null)
	},
})
