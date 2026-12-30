<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->
<template>
	<div class="chat">
		<div ref="scroller" class="chat__scroll" @scroll="onScroll">
			<div v-if="loading" class="chat__center">
				<NcLoadingIcon :size="44" :name="tr('Loading …')" />
			</div>
			<NcEmptyContent
				v-else-if="messages.length === 0"
				class="chat__center"
				:name="tr('How can I help?')"
				:description="tr('Ask a question or attach files from Nextcloud.')">
				<template #icon>
					<AppLogo />
				</template>
			</NcEmptyContent>
			<ol v-else class="chat__messages">
				<li v-for="message in messages" :key="message.key ?? message.id" class="message" :class="['message--' + message.role, { 'message--found': messageId && message.id === messageId }]">
					<span class="hidden-visually">{{ message.role === 'user' ? tr('You') : 'Mammouth' }}</span>
					<ul v-if="message.attachments?.length" class="message__files">
						<li v-for="file in message.attachments" :key="file.fileId">
							<a :href="fileUrl(file.fileId)" target="_blank" rel="noopener">{{ file.name }}</a>
							<span v-if="file.truncated" :title="tr('Only the beginning was used because the file is very long.')"> ({{ tr('truncated') }})</span>
						</li>
					</ul>
					<div v-if="message.role === 'user'" class="message__bubble">{{ message.content }}</div>
					<template v-else>
						<ul v-if="message.steps?.length" class="message__steps">
							<li v-for="(step, index) in message.steps" :key="index">
								<NcIconSvgWrapper :path="step.ok ? mdiMagnify : mdiAlertCircleOutline" :size="16" />
								<span>{{ [step.name, step.detail].filter(Boolean).join(': ') }}</span>
							</li>
						</ul>
						<NcRichText v-if="message.content" class="message__text" :text="message.content" useExtendedMarkdown :autolink="true" :referenceLimit="0" />
						<p v-else-if="!message.id" class="message__waiting" role="status">
							<NcLoadingIcon :size="20" /> {{ waitText }}
						</p>
						<ActionCard v-for="(action, index) in message.actions" :key="action.id" :action="action" @update="message.actions[index] = $event" />
						<p v-if="hints[message.finish]" class="message__hint">{{ hints[message.finish] }}</p>
						<div v-if="message.id" class="message__meta">
							<NcButton v-if="message.content" variant="tertiary" size="small" :aria-label="tr('Copy')" :title="tr('Copy')" @click="copy(message.content)">
								<template #icon><NcIconSvgWrapper :path="mdiContentCopy" :size="18" /></template>
							</NcButton>
							<SaveMenu v-if="message.content" :content="message.content" />
							<NcButton v-if="message.content && features.chat && features.calendar" variant="tertiary" size="small" :aria-label="tr('Add events to the calendar')" :title="tr('Add events to the calendar')" @click="eventsFrom = message.id">
								<template #icon><NcIconSvgWrapper :path="mdiCalendarPlusOutline" :size="18" /></template>
							</NcButton>
							<NcButton v-if="features.chat && message === messages.at(-1) && !busy" variant="tertiary" size="small" :aria-label="tr('Regenerate')" :title="tr('Regenerate')" @click="retry">
								<template #icon><NcIconSvgWrapper :path="mdiRefresh" :size="18" /></template>
							</NcButton>
							<span>{{ [message.model, formatCost(message.cost)].filter(Boolean).join(' · ') }}</span>
						</div>
					</template>
				</li>
			</ol>
			<NcNoteCard v-if="error" :type="errorType" class="chat__error">
				{{ error }}
				<NcButton v-if="canRetry && features.chat" class="chat__retry" @click="retry">{{ tr('Try again') }}</NcButton>
			</NcNoteCard>
		</div>

		<form v-if="features.chat" class="composer" @submit.prevent="send">
			<ul v-if="files.length" class="composer__files">
				<li v-for="file in files" :key="file.fileId">
					<span>{{ file.name }}</span>
					<NcButton variant="tertiary" size="small" :aria-label="tr('Remove') + ' ' + file.name" @click="files = files.filter((f) => f !== file)">
						<template #icon><NcIconSvgWrapper :path="mdiClose" :size="16" /></template>
					</NcButton>
				</li>
			</ul>
			<textarea
				ref="input"
				v-model="draft"
				rows="1"
				:aria-label="tr('Write a message')"
				:placeholder="files.length ? tr('What would you like to know about the files?') : tr('Write a message')"
				@input="resize"
				@keydown.enter.exact="onEnter" />
			<div class="composer__bar">
				<NcButton v-if="features.files" variant="tertiary" :aria-label="tr('Attach files')" :title="tr('Attach files')" @click="pick">
					<template #icon><NcIconSvgWrapper :path="mdiPaperclip" /></template>
				</NcButton>
				<NcActions :aria-label="tr('Templates')" :title="tr('Templates')" forceMenu>
					<template #icon><NcIconSvgWrapper :path="mdiTextBoxMultipleOutline" /></template>
					<NcActionButton v-for="(template, index) in store.templates.own" :key="'own' + index" closeAfterClick @click="insert(template.text)">
						<template #icon><NcIconSvgWrapper :path="mdiTextBoxOutline" /></template>
						{{ template.title }}
					</NcActionButton>
					<NcActionCaption v-if="store.templates.shared.length" :name="tr('Templates for all users')" />
					<NcActionButton v-for="(template, index) in store.templates.shared" :key="'shared' + index" closeAfterClick @click="insert(template.text)">
						<template #icon><NcIconSvgWrapper :path="mdiTextBoxOutline" /></template>
						{{ template.title }}
					</NcActionButton>
					<NcActionSeparator v-if="store.templates.own.length || store.templates.shared.length" />
					<NcActionButton closeAfterClick @click="manageTemplates">
						<template #icon><NcIconSvgWrapper :path="mdiPencilOutline" /></template>
						{{ tr('Manage templates') }}
					</NcActionButton>
				</NcActions>
				<NcActions
					v-if="store.settings.allSources.length"
					:aria-label="tr('Access to Nextcloud')"
					:title="tr('Access to Nextcloud')"
					:variant="store.settings.sources.length ? 'secondary' : 'tertiary'"
					forceMenu>
					<template #icon><NcIconSvgWrapper :path="mdiDatabaseSearchOutline" /></template>
					<NcActionCaption :name="tr('Access to Nextcloud')" />
					<NcActionCheckbox
						v-for="source in store.settings.allSources"
						:key="source.id"
						:modelValue="store.settings.sources.includes(source.id)"
						@update:modelValue="toggleSource(source.id, $event)">
						{{ source.name }}
					</NcActionCheckbox>
					<NcActionText>
						<template #icon><NcIconSvgWrapper :path="mdiInformationOutline" /></template>
						{{ tr('The assistant can search the selected data. What it finds is sent to Mammouth.') }}
					</NcActionText>
					<NcActionText v-if="features.actions">
						<template #icon><NcIconSvgWrapper :path="mdiPencilOutline" /></template>
						{{ tr('It only changes something after you have confirmed it.') }}
					</NcActionText>
				</NcActions>
				<ModelSelect v-model="model" />
				<NcButton v-if="busy" class="composer__send" variant="secondary" :aria-label="tr('Stop')" :title="tr('Stop')" @click="stop">
					<template #icon><NcIconSvgWrapper :path="mdiStop" /></template>
				</NcButton>
				<NcButton v-else class="composer__send" type="submit" variant="primary" :aria-label="tr('Send')" :title="tr('Send')" :disabled="!draft.trim() && !files.length">
					<template #icon><NcIconSvgWrapper :path="mdiArrowUp" /></template>
				</NcButton>
			</div>
		</form>

		<EventsDialog v-if="eventsFrom" :chatId="id" :messageId="eventsFrom" :model="model" @close="eventsFrom = 0" />
		<NcDialog v-if="templatesOpen" :name="tr('Templates')" size="normal" :open="true" @update:open="templatesOpen = false">
			<p class="templates-hint">{{ tr('Select a template in the chat to insert its text into the message.') }}</p>
			<TemplateEditor class="templates-editor" :templates="store.templates.own" :persist="saveTemplates" />
		</NcDialog>
	</div>
</template>

<script setup>
import { mdiAlertCircleOutline, mdiArrowUp, mdiCalendarPlusOutline, mdiClose, mdiContentCopy, mdiDatabaseSearchOutline, mdiInformationOutline, mdiMagnify, mdiPaperclip, mdiPencilOutline, mdiRefresh, mdiStop, mdiTextBoxMultipleOutline, mdiTextBoxOutline } from '@mdi/js'
import { getFilePickerBuilder, showError } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActionCaption from '@nextcloud/vue/components/NcActionCaption'
import NcActionCheckbox from '@nextcloud/vue/components/NcActionCheckbox'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcActionSeparator from '@nextcloud/vue/components/NcActionSeparator'
import NcActionText from '@nextcloud/vue/components/NcActionText'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcRichText from '@nextcloud/vue/components/NcRichText'
import ActionCard from './ActionCard.vue'
import AppLogo from './AppLogo.vue'
import EventsDialog from './EventsDialog.vue'
import ModelSelect from './ModelSelect.vue'
import SaveMenu from './SaveMenu.vue'
import TemplateEditor from './TemplateEditor.vue'
import { api } from '../api.js'
import { isSupported, MAX_FILES } from '../filetypes.js'
import { tr } from '../l10n.js'
import { formatCost, loadTemplates, saveTemplates, store, upsertChat } from '../store.js'
import { copy } from '../actions.js'

const props = defineProps({
	chatId: { type: Number, default: 0 },
	/** Nachricht aus einem Suchtreffer, zu ihr wird gescrollt. */
	messageId: { type: Number, default: 0 },
	initialFiles: { type: Array, default: () => [] },
})
const emit = defineEmits(['created'])

const hints = {
	stopped: tr('Stopped'),
	error: tr('The answer is incomplete because of an error.'),
	length: tr('The answer reached the maximum length. You can increase it in the settings.'),
}

const { features } = store.settings
const id = ref(props.chatId)
const messages = ref([])
const files = ref(features.files ? [...props.initialFiles] : [])
const draft = ref('')
const model = ref(store.settings.chatModel)
const loading = ref(props.chatId !== 0)
const busy = ref(false)
const error = ref('')
const errorType = ref('error')
const canRetry = ref(false)
const waitText = ref('')
const scroller = ref(null)
const input = ref(null)
const templatesOpen = ref(false)
const eventsFrom = ref(0) // Nachricht, aus der Termine übernommen werden
let controller = null
let follow = true

onMounted(async () => {
	if (props.chatId) {
		await load()
	}
	focusInput()
})
onBeforeUnmount(() => controller?.abort())

async function load() {
	try {
		const chat = await api.get('/chats/' + id.value)
		messages.value = chat.messages
		model.value = chat.model || model.value
		canRetry.value = chat.messages.at(-1)?.role === 'user'
		if (canRetry.value) {
			errorType.value = 'info'
			error.value = tr('The last message has not been answered yet.')
		}
	} catch (e) {
		error.value = e.message
	} finally {
		loading.value = false
	}
	await nextTick()
	const found = scroller.value?.querySelector('.message--found')
	if (found) {
		follow = false
		found.scrollIntoView({ block: 'center' })
	} else {
		toBottom(true)
	}
}

/** Einem offenen Dialog nicht den Fokus wegnehmen. */
function focusInput() {
	if (!document.querySelector('[aria-modal="true"]')) {
		input.value?.focus()
	}
}

function onScroll() {
	const el = scroller.value
	follow = el.scrollHeight - el.scrollTop - el.clientHeight < 80
}

async function toBottom(force = false) {
	if (force) {
		follow = true
	}
	await nextTick()
	if (follow && scroller.value) {
		scroller.value.scrollTop = scroller.value.scrollHeight
	}
}

function resize() {
	const el = input.value
	if (!el) {
		return
	}
	el.style.height = 'auto'
	el.style.height = Math.min(el.scrollHeight, 240) + 'px'
}

/** Vorlage an der Schreibmarke einfügen, vorhandener Text bleibt stehen. */
async function insert(text) {
	const { selectionStart: start, selectionEnd: end } = input.value
	draft.value = draft.value.slice(0, start) + text + draft.value.slice(end)
	await nextTick()
	resize()
	// Das Menü gibt den Fokus beim Schließen an seinen Knopf zurück, deshalb erst danach.
	setTimeout(() => {
		input.value?.focus()
		input.value?.setSelectionRange(start + text.length, start + text.length)
	}, 150)
}

async function toggleSource(source, on) {
	const { settings } = store
	const before = settings.sources
	settings.sources = on ? [...before, source] : before.filter((s) => s !== source)
	try {
		await api.put('/settings', { values: { sources: settings.sources } })
	} catch (e) {
		settings.sources = before
		showError(e.message)
	}
}

async function manageTemplates() {
	try {
		await loadTemplates() // Stand aus anderen Fenstern nicht überschreiben
		templatesOpen.value = true
	} catch (e) {
		showError(e.message)
	}
}

function onEnter(event) {
	// Auf dem Handy und während der Zeicheneingabe (IME) bleibt Enter ein Zeilenumbruch.
	if (event.isComposing || window.matchMedia('(pointer: coarse)').matches) {
		return
	}
	event.preventDefault()
	send()
}

async function send() {
	const content = draft.value.trim()
	if (busy.value || (!content && !files.value.length)) {
		return
	}
	const sentFiles = files.value
	const accepted = await run(`/chats/${id.value}/messages`, { content, fileIds: sentFiles.map((f) => f.fileId) }, () => {
		draft.value = ''
		files.value = []
		nextTick(resize)
	})
	if (!accepted) {
		canRetry.value = false
	}
}

function retry() {
	const last = messages.value.at(-1)
	if (last?.role === 'assistant') {
		messages.value.pop()
	}
	return run(`/chats/${id.value}/retry`, {})
}

function stop() {
	controller?.abort()
}

/** Antwort streamen. Gibt zurück, ob die Nachricht beim Server angekommen ist. */
async function run(path, body, onAccepted) {
	busy.value = true
	error.value = ''
	errorType.value = 'error'
	canRetry.value = false
	controller = new AbortController()
	const current = controller
	let accepted = !onAccepted
	let answer = null
	let pending = ''
	let frame = 0
	const started = Date.now()
	const addAnswer = () => {
		messages.value.push({ key: 'neu' + started, role: 'assistant', content: '', steps: [] })
		answer = messages.value.at(-1)
		toBottom(true)
	}
	const flush = () => {
		cancelAnimationFrame(frame)
		frame = 0
		if (answer && pending) {
			answer.content += pending
			pending = ''
			toBottom()
		}
	}
	const wait = () => {
		const seconds = Math.round((Date.now() - started) / 1000)
		waitText.value = tr('Generating … {seconds} s', { seconds })
	}
	wait()
	const timer = setInterval(wait, 1000)
	if (accepted) {
		addAnswer()
	}
	try {
		await api.stream(path, { ...body, model: model.value, sources: store.settings.sources, timeZone: Intl.DateTimeFormat().resolvedOptions().timeZone ?? '' }, (event) => {
			if (event.message) {
				accepted = true
				onAccepted?.()
				messages.value.push(event.message)
				addAnswer()
				upsertChat(event.chat)
				if (id.value === 0) {
					id.value = event.chat.id
					emit('created', event.chat.id)
				}
			} else if (event.chat) {
				upsertChat(event.chat) // nachträglich erzeugter Titel
			} else if (event.delta) {
				pending += event.delta
				frame ||= requestAnimationFrame(flush)
			} else if (event.step) {
				flush()
				answer.steps.push(event.step)
				toBottom()
			} else if (event.done) {
				flush()
				Object.assign(answer, event.done)
			}
		}, current.signal)
	} catch (e) {
		flush()
		if (e.name !== 'AbortError') {
			error.value = e.message
		}
		if (answer) {
			if (answer.content) {
				answer.finish = e.name === 'AbortError' ? 'stopped' : 'error'
			} else {
				messages.value = messages.value.filter((m) => m !== answer)
			}
		}
		canRetry.value = accepted
		if (e.name === 'AbortError' && accepted && !answer?.content) {
			errorType.value = 'info'
			error.value = tr('Stopped')
		}
	} finally {
		clearInterval(timer)
		busy.value = false
		toBottom()
		focusInput()
	}
	return accepted
}

async function pick() {
	const picker = getFilePickerBuilder(tr('Attach files'))
		.setMultiSelect(true)
		.allowDirectories(false)
		.setFilter((node) => isSupported(node.mime, node.basename))
		.addButton({ label: tr('Attach'), variant: 'primary', callback: addFiles })
		.build()
	await picker.pick().catch(() => {}) // Abbrechen ist kein Fehler
}

function addFiles(nodes) {
	const known = new Set(files.value.map((f) => f.fileId))
	const added = nodes.map((n) => ({ fileId: Number(n.fileid), name: n.basename, mime: n.mime })).filter((f) => !known.has(f.fileId))
	files.value = [...files.value, ...added]
	if (files.value.length > MAX_FILES) {
		files.value = files.value.slice(0, MAX_FILES)
		showError(tr('No more than %s files at a time.').replace('%s', MAX_FILES))
	}
}

const fileUrl = (fileId) => generateUrl('/f/{fileId}', { fileId })
</script>

<style scoped>
.chat {
	display: flex;
	flex-direction: column;
	height: 100%;
}
.chat__scroll {
	flex: 1;
	min-height: 0;
	overflow-y: auto;
	padding: 56px 16px 16px;
}
.chat__center {
	height: 100%;
	display: flex;
	align-items: center;
	justify-content: center;
	margin: 0 !important;
}
.chat__center :deep(.empty-content__icon) { opacity: 1; }
.chat__messages, .chat__error, .composer {
	width: 100%;
	max-width: 800px;
	margin-inline: auto !important;
}
.chat__messages {
	display: flex;
	flex-direction: column;
	gap: 24px;
	list-style: none;
}
.chat__retry { margin-top: 8px; }
.message { min-width: 0; }
.message--user {
	align-self: flex-end;
	max-width: 85%;
}
.message--found { outline: 2px solid var(--color-primary-element); outline-offset: 6px; border-radius: var(--border-radius-large); }
.templates-hint { color: var(--color-text-maxcontrast); margin-bottom: 12px; }
.templates-editor { padding-bottom: 16px; }
.message__bubble {
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
	border-radius: var(--border-radius-large);
	padding: 10px 14px;
	white-space: pre-wrap;
	overflow-wrap: anywhere;
}
.message__files, .composer__files {
	display: flex;
	flex-wrap: wrap;
	gap: 6px;
	margin-bottom: 6px;
	list-style: none;
}
.message--user .message__files { justify-content: flex-end; }
.message__files li, .composer__files li {
	display: flex;
	align-items: center;
	gap: 4px;
	max-width: 280px;
	border: 1px solid var(--color-border-dark);
	border-radius: var(--border-radius-element);
	padding: 2px 8px;
}
.message__files a, .composer__files span {
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}
.message__files a:hover { text-decoration: underline; }
.message__text { overflow-wrap: anywhere; }
.message__text :deep(pre) {
	overflow-x: auto;
	padding: 10px 14px;
	border-radius: var(--border-radius-element);
	background: var(--color-background-dark);
}
.message__text :deep(pre code) { background: none; padding: 0; }
.message__text :deep(table) {
	display: block;
	width: fit-content;
	max-width: 100%;
	overflow-x: auto;
	border: none;
	border-collapse: collapse;
}
.message__text :deep(th), .message__text :deep(td) {
	border: 1px solid var(--color-border-dark);
	padding: 6px 12px;
}
.message__text :deep(th) { font-weight: bold; }
.message__steps { display: flex; flex-direction: column; gap: 2px; margin-bottom: 8px; color: var(--color-text-maxcontrast); font-size: var(--font-size-small, 13px); }
.message__steps li { display: flex; align-items: center; gap: 6px; overflow-wrap: anywhere; }
.message__waiting {
	display: flex;
	align-items: center;
	gap: 8px;
	color: var(--color-text-maxcontrast);
}
.message__hint { color: var(--color-text-maxcontrast); margin-top: 8px; }
.message__meta {
	display: flex;
	align-items: center;
	flex-wrap: wrap;
	margin-top: 6px;
	margin-inline-start: -6px;
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-small, 13px);
}
.message__meta span:last-child { margin-inline-start: 6px; }
.composer {
	border: 2px solid var(--color-border-maxcontrast);
	border-radius: var(--border-radius-container-large, 16px);
	padding: 8px;
	margin-bottom: 16px !important;
	background: var(--color-main-background);
	max-width: min(800px, calc(100% - 24px));
}
.composer:focus-within { border-color: var(--color-main-text); }
.composer textarea {
	display: block;
	width: 100%;
	min-height: 40px;
	max-height: 240px;
	margin: 0;
	padding: 8px;
	border: none !important;
	box-shadow: none !important;
	outline: none !important;
	background: transparent;
	resize: none;
	overflow-y: auto;
}
.composer__bar {
	display: flex;
	align-items: center;
	gap: 8px;
}
.composer__send { margin-inline-start: auto; }
</style>
