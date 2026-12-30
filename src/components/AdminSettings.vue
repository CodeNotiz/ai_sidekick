<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->
<template>
	<div class="ai-sidekick-admin">
		<NcSettingsSection :name="tr('Assistant (Mammouth.ai API)')">
			<h3>{{ tr('Features') }}</h3>
			<NcFormBox>
				<NcFormBoxSwitch v-model="values.header">{{ tr('Icon in the header') }}</NcFormBoxSwitch>
				<NcFormBoxSwitch v-model="values.chat">{{ tr('Chats') }}</NcFormBoxSwitch>
				<NcFormBoxSwitch v-model="values.files" :disabled="!values.chat">{{ tr('Analyze files') }}</NcFormBoxSwitch>
				<NcFormBoxSwitch v-model="values.calendar" :disabled="!values.chat">{{ tr('Add events to the calendar') }}</NcFormBoxSwitch>
				<NcFormBoxSwitch v-model="values.tools" :disabled="!values.chat">{{ tr('Access to calendar, contacts and files') }}</NcFormBoxSwitch>
				<NcFormBoxSwitch v-model="values.actions" :disabled="!values.chat || !values.tools" :description="tr('Create and change events, create contacts and files. Users have to confirm every change.')">{{ tr('Changes in Nextcloud') }}</NcFormBoxSwitch>
				<NcFormBoxSwitch v-model="values.text">{{ tr('Edit text') }}</NcFormBoxSwitch>
				<NcFormBoxSwitch v-model="values.images">{{ tr('Generate images') }}</NcFormBoxSwitch>
			</NcFormBox>
			<NcNoteCard v-if="!values.header" type="warning">
				{{ tr('Without the icon, the app can only be opened through the Files menu or this address:') }}
				<br><a :href="appUrl"><bdi>{{ appUrl }}</bdi></a>
			</NcNoteCard>
		</NcSettingsSection>

		<NcSettingsSection :name="tr('Defaults')" :description="tr('The defaults apply to users who have not chosen their own settings.')">
			<div class="fields">
				<ModelSelect v-model="values.chatModel" :taggable="modelsFailed" :label="tr('Model for chat and text')" />
				<ModelSelect v-model="values.imageModel" :taggable="modelsFailed" type="image" :label="tr('Model for images')" />
				<NcNoteCard v-if="modelsFailed" type="warning">{{ tr('The list of models could not be loaded.') }}</NcNoteCard>
				<NcTextField v-model="values.maxTokens" type="number" min="256" max="128000" :label="tr('Maximum answer length in tokens')" helperText="256 – 128000" />
				<NcTextField v-model="values.folder" :label="tr('Folder for saved text and images')" />
			</div>
		</NcSettingsSection>

		<NcSettingsSection :name="tr('Allowed models')" :description="tr('If a field is empty, all models are allowed. Otherwise, only the selected models and the default model can be used, and new models from Mammouth have to be added here.')">
			<div class="fields">
				<NcSelect v-model="values.allowedChat" class="allowed" multiple :taggable="modelsFailed" keepOpen :options="store.models.chat" :inputLabel="tr('Allowed models for chat and text')" />
				<NcSelect v-model="values.allowedImage" class="allowed" multiple :taggable="modelsFailed" keepOpen :options="store.models.image" :inputLabel="tr('Allowed models for images')" />
			</div>
		</NcSettingsSection>

		<NcSettingsSection :name="tr('Chats')">
			<div class="fields">
				<div>
					<NcTextArea v-model="values.instructions" :label="tr('Instructions for all chats')" resize="vertical" />
					<p class="hint">{{ tr('They take precedence over the users\' own instructions. {user} is replaced with the display name.') }}</p>
				</div>
				<NcFormBox>
					<NcFormBoxSwitch v-model="values.userInstructions">{{ tr('Allow users to add their own instructions') }}</NcFormBoxSwitch>
					<NcFormBoxSwitch v-model="values.autoTitle" :description="tr('This needs an additional request per chat, paid from the credit of the user.')">{{ tr('Create chat titles automatically') }}</NcFormBoxSwitch>
				</NcFormBox>
				<NcTextArea v-if="values.autoTitle" v-model="values.titleInstructions" :label="tr('Instructions for creating titles')" resize="vertical" />
				<div>
					<NcTextField v-model="values.historyMessages" type="number" min="0" max="1000" :label="tr('Number of recent messages to send')" />
					<p class="hint">{{ tr('0 sends the whole conversation. Fewer messages save credit, but the model no longer knows the earlier ones.') }}</p>
				</div>
			</div>
		</NcSettingsSection>

		<NcSettingsSection :name="tr('Templates for all users')" :description="tr('Select a template in the chat to insert its text into the message.')">
			<TemplateEditor :templates="templates" :persist="saveTemplates" />
		</NcSettingsSection>
	</div>
</template>

<script setup>
import { showError, showSuccess } from '@nextcloud/dialogs'
import { loadState } from '@nextcloud/initial-state'
import { generateUrl } from '@nextcloud/router'
import { onMounted, reactive, ref, watch } from 'vue'
import NcFormBox from '@nextcloud/vue/components/NcFormBox'
import NcFormBoxSwitch from '@nextcloud/vue/components/NcFormBoxSwitch'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcSettingsSection from '@nextcloud/vue/components/NcSettingsSection'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import ModelSelect from './ModelSelect.vue'
import TemplateEditor from './TemplateEditor.vue'
import { api } from '../api.js'
import { tr } from '../l10n.js'
import { store } from '../store.js'

const appUrl = window.location.origin + generateUrl('/apps/ai_sidekick/')
// Vorlagen speichert ihr eigenes Formular, nicht die Automatik für die übrigen Werte.
const { templates: initialTemplates, ...initialValues } = loadState('ai_sidekick', 'admin')
const templates = ref(initialTemplates)
const values = reactive(initialValues)
const modelsFailed = ref(false)
let saved = { ...values }
let timer = 0
let queue = Promise.resolve()

onMounted(async () => {
	try {
		store.models = await api.get('/admin/models')
	} catch {
		// Der Modellname lässt sich dann von Hand eingeben.
		modelsFailed.value = true
	}
})

// Schalter und Auswahl sofort speichern, bei Texten erst nach einer kurzen Pause.
watch(values, () => {
	const instant = Object.keys(values).some((key) => values[key] !== saved[key] && (typeof values[key] === 'boolean' || key.endsWith('Model') || Array.isArray(values[key])))
	clearTimeout(timer)
	timer = setTimeout(() => { queue = queue.then(save) }, instant ? 0 : 1000)
})

async function saveTemplates(list) {
	templates.value = (await api.put('/admin', { values: { templates: list } })).templates
}

async function save() {
	const changed = Object.fromEntries(Object.entries(values).filter(([key, value]) => String(value) !== String(saved[key])))
	if (!Object.keys(changed).length) {
		return
	}
	try {
		await api.put('/admin', { values: changed })
		saved = { ...saved, ...changed }
		showSuccess(tr('Saved'))
	} catch (error) {
		showError(error.message)
	}
}
</script>

<style scoped>
.ai-sidekick-admin :deep(.settings-section) { max-width: 740px; }
.ai-sidekick-admin h3 { margin: 0 0 8px; font-weight: bold; }
.fields { display: flex; flex-direction: column; gap: 16px; }
.fields .model-select, .fields .allowed { width: 100%; }
.hint { margin-top: 4px; color: var(--color-text-maxcontrast); }
a { text-decoration: underline; }
</style>
