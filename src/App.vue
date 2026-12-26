<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->
<template>
	<NcContent appName="mammouth_assistant">
		<NcAppNavigation :aria-label="tr('Mammouth Assistant')">
			<template #list>
				<NcAppNavigationItem v-if="features.chat" :name="tr('New chat')" :active="view === 'chat' && !chatId" @click.prevent="go('neu')">
					<template #icon><NcIconSvgWrapper :path="mdiPlus" /></template>
				</NcAppNavigationItem>
				<NcAppNavigationItem v-if="features.text" :name="tr('Edit text')" :active="view === 'texte'" @click.prevent="go('texte')">
					<template #icon><NcIconSvgWrapper :path="mdiTextBoxEditOutline" /></template>
				</NcAppNavigationItem>
				<NcAppNavigationItem v-if="features.images" :name="tr('Generate images')" :active="view === 'bilder'" @click.prevent="go('bilder')">
					<template #icon><NcIconSvgWrapper :path="mdiImageOutline" /></template>
				</NcAppNavigationItem>
				<NcAppNavigationCaption v-if="store.chats.length" :name="tr('Chats')" />
				<NcAppNavigationItem
					v-for="chat in store.chats"
					:key="chat.id"
					:name="chat.title"
					:title="chat.title"
					:active="view === 'chat' && chatId === chat.id"
					editable
					:editLabel="tr('Rename')"
					@click.prevent="go('chat/' + chat.id)"
					@update:name="rename(chat, $event)">
					<template #actions>
						<NcActionButton closeAfterClick @click="toDelete = chat">
							<template #icon><NcIconSvgWrapper :path="mdiTrashCanOutline" /></template>
							{{ tr('Delete') }}
						</NcActionButton>
					</template>
				</NcAppNavigationItem>
			</template>
			<template #footer>
				<ul class="nav-footer">
					<NcAppNavigationItem :name="tr('Settings')" @click.prevent="settingsOpen = true">
						<template #icon><NcIconSvgWrapper :path="mdiCogOutline" /></template>
					</NcAppNavigationItem>
				</ul>
			</template>
		</NcAppNavigation>

		<NcAppContent>
			<NcEmptyContent
				v-if="!store.settings.hasKey"
				class="setup"
				:name="tr('Connect Mammouth')"
				:description="tr('Enter your own API key to get started.')">
				<template #icon><AppLogotype /></template>
				<template #action><NcButton variant="primary" @click="settingsOpen = true">{{ tr('Enter API key') }}</NcButton></template>
			</NcEmptyContent>
			<template v-else>
				<NcNoteCard v-if="store.modelsError" class="models-error" type="warning">{{ tr('The list of models could not be loaded.') }} {{ store.modelsError }}</NcNoteCard>
				<NcEmptyContent v-if="!allowed" class="setup" :name="tr('This feature has been disabled by the administration.')">
					<template #icon><MammouthLogo :size="64" /></template>
				</NcEmptyContent>
				<TextView v-else-if="view === 'texte'" />
				<ImageView v-else-if="view === 'bilder'" />
				<ChatView v-else :key="viewKey" :chatId="chatId" :initialFiles="initialFiles" @created="onCreated" />
			</template>
		</NcAppContent>

		<SettingsDialog v-if="settingsOpen" @close="settingsOpen = false" />
		<NcDialog v-if="toDelete" :name="tr('Delete chat?')" :open="true" :buttons="deleteButtons" :message="tr('{title} will be permanently deleted. Saved files are kept.', { title: toDelete.title })" @update:open="toDelete = null" />
	</NcContent>
</template>

<script setup>
import { mdiCogOutline, mdiImageOutline, mdiPlus, mdiTextBoxEditOutline, mdiTrashCanOutline } from '@mdi/js'
import { showError } from '@nextcloud/dialogs'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationCaption from '@nextcloud/vue/components/NcAppNavigationCaption'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import ChatView from './components/ChatView.vue'
import ImageView from './components/ImageView.vue'
import AppLogotype from './components/AppLogotype.vue'
import MammouthLogo from './components/MammouthLogo.vue'
import SettingsDialog from './components/SettingsDialog.vue'
import TextView from './components/TextView.vue'
import { api } from './api.js'
import { tr } from './l10n.js'
import { loadChats, loadModels, store } from './store.js'

const { features } = store.settings
const view = ref('chat')
// Gespeicherte Chats bleiben lesbar, auch wenn der Chat abgeschaltet ist.
const allowed = computed(() => ({ texte: features.text, bilder: features.images })[view.value] ?? (features.chat || chatId.value !== 0))
const chatId = ref(0)
const viewKey = ref(0)
const initialFiles = ref([])
const settingsOpen = ref(false)
const toDelete = ref(null)

const deleteButtons = [
	{ label: tr('Cancel'), callback: () => {} },
	{ label: tr('Delete'), variant: 'error', callback: () => remove() },
]

function readHash() {
	const [, name = '', rest = ''] = window.location.hash.match(/^#\/([a-z]+)(?:\/(.*))?$/) ?? []
	initialFiles.value = []
	view.value = ['texte', 'bilder'].includes(name) ? name : 'chat'
	if (!name && !features.chat) {
		view.value = features.text ? 'texte' : features.images ? 'bilder' : 'chat'
	}
	chatId.value = name === 'chat' ? Number(rest) || 0 : 0
	if (name === 'neu' && rest) {
		try {
			initialFiles.value = JSON.parse(decodeURIComponent(rest)).filter((f) => Number.isInteger(f.fileId)).slice(0, 10)
		} catch {
			// Unbrauchbarer Link, dann eben ein leerer Chat.
		}
		// Beim Neuladen sollen die Dateien nicht noch einmal auftauchen.
		history.replaceState(null, '', '#/neu')
	}
	viewKey.value++
}

function go(path) {
	const target = '#/' + path
	if (window.location.hash === target) {
		readHash()
	} else {
		window.location.hash = target
	}
}

/** Neuer Chat hat seine Nummer bekommen: Adresse anpassen, ohne die Ansicht neu zu laden. */
function onCreated(id) {
	chatId.value = id
	history.replaceState(null, '', '#/chat/' + id)
}

onMounted(async () => {
	window.addEventListener('hashchange', readHash)
	readHash()
	loadModels()
	try {
		await loadChats()
	} catch (error) {
		showError(error.message)
	}
})
onBeforeUnmount(() => window.removeEventListener('hashchange', readHash))

async function rename(chat, title) {
	try {
		Object.assign(chat, await api.put('/chats/' + chat.id, { title }))
	} catch (error) {
		showError(error.message)
	}
}

async function remove() {
	const chat = toDelete.value
	try {
		await api.delete('/chats/' + chat.id)
		store.chats = store.chats.filter(({ id }) => id !== chat.id)
		if (chatId.value === chat.id) {
			go('neu')
		}
	} catch (error) {
		showError(error.message)
	}
}
</script>

<style scoped>
.setup { height: 100%; }
.setup :deep(.empty-content__icon) { width: auto; height: auto; opacity: 1; }
.models-error { margin: 8px 16px 0 56px !important; }
.nav-footer { padding: 4px; }
</style>
