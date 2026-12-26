// SPDX-License-Identifier: AGPL-3.0-or-later
// Muss zu lib/Service/FileService.php passen.
const EXTENSIONS = /\.(docx|xlsx|pptx|odt|ods|odp)$/i
const MIMES = ['image/png', 'image/jpeg', 'image/webp', 'image/gif', 'application/pdf', 'application/json', 'application/xml',
	'application/javascript', 'application/x-php', 'application/yaml', 'application/x-yaml', 'application/toml', 'application/sql',
	'application/x-sh', 'application/x-shellscript', 'application/x-tex', 'application/x-perl', 'application/x-httpd-php', 'message/rfc822']

export const MAX_FILES = 10
export const isSupported = (mime, name) => !!mime && (mime.startsWith('text/') || MIMES.includes(mime) || EXTENSIONS.test(name ?? ''))
