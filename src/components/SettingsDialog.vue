<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->
<template>
	<NcDialog :name="tr('Settings')" size="normal" :open="true" closeOnClickOutside @update:open="$emit('close')">
		<div class="settings">
			<section>
				<h3>{{ tr('API key') }}</h3>
				<p v-if="store.settings.hasKey">
					{{ tr('Saved') }}<template v-if="store.settings.keyHint">: <bdi><code>…{{ store.settings.keyHint }}</code></bdi></template>
					<template v-if="usage"><br>{{ usage }}</template>
				</p>
				<p v-else>
					<a href="https://mammouth.ai/app/account/settings/api" target="_blank" rel="noopener noreferrer">{{ tr('Create an API key in your Mammouth account') }}</a>
				</p>
				<form class="row" @submit.prevent="saveKey(key)">
					<NcPasswordField v-model="key" :label="tr('API key')" autocomplete="off" />
					<NcButton type="submit" variant="primary" :disabled="!key.trim() || busy">{{ tr('Check and save') }}</NcButton>
					<NcButton v-if="store.settings.hasKey" variant="error" :disabled="busy" @click="saveKey('')">{{ tr('Remove') }}</NcButton>
				</form>
				<p class="muted">{{ tr('The key is stored encrypted and only used for your account. Your input and attached files are sent to Mammouth AI.') }}</p>
			</section>
			<form @submit.prevent="saveValues">
				<h3>{{ tr('Defaults') }}</h3>
				<ModelSelect v-model="values.chatModel" :label="tr('Model for chat and text')" />
				<ModelSelect v-if="store.settings.features.images" v-model="values.imageModel" type="image" :label="tr('Model for images')" />
				<NcTextField v-model="values.maxTokens" type="number" min="256" max="128000" :label="tr('Maximum answer length in tokens')" helperText="256 – 128000" />
				<NcTextField v-model="values.folder" :label="tr('Folder for saved text and images')" />
				<NcTextArea v-if="store.settings.features.userInstructions" v-model="values.instructions" :label="tr('Custom instructions for every chat')" resize="vertical" />
				<NcButton type="submit" variant="primary" :disabled="busy">{{ tr('Save') }}</NcButton>
			</form>
			<NcNoteCard v-if="error" type="error">{{ error }}</NcNoteCard>
		</div>
	</NcDialog>
</template>

<script setup>
import { showSuccess } from '@nextcloud/dialogs'
import { onMounted, reactive, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcPasswordField from '@nextcloud/vue/components/NcPasswordField'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import ModelSelect from './ModelSelect.vue'
import { api } from '../api.js'
import { tr } from '../l10n.js'
import { formatCost, loadModels, store } from '../store.js'

const emit = defineEmits(['close'])

const { chatModel, imageModel, maxTokens, folder, instructions } = store.settings
const values = reactive({ chatModel, imageModel, maxTokens: String(maxTokens), folder, instructions })
const key = ref('')
const usage = ref('')
const error = ref('')
const busy = ref(false)

onMounted(loadUsage)

async function loadUsage() {
	usage.value = ''
	if (!store.settings.hasKey) {
		return
	}
	try {
		const { spend, budget } = await api.get('/usage')
		if (spend !== null && budget !== null) {
			usage.value = tr('Used: {spend} of {budget}', { spend: formatCost(spend), budget: formatCost(budget) })
		}
	} catch {
		// Nur eine Zusatzangabe, ohne sie funktioniert alles.
	}
}

async function guarded(fn) {
	busy.value = true
	error.value = ''
	try {
		await fn()
	} catch (e) {
		error.value = e.message
	} finally {
		busy.value = false
	}
}

const saveKey = (value) => guarded(async () => {
	const first = !store.settings.hasKey
	store.settings = await api.put('/key', { key: value })
	key.value = ''
	showSuccess(tr('Saved'))
	await loadModels()
	if (first) {
		emit('close')
	} else {
		await loadUsage()
	}
})

const saveValues = () => guarded(async () => {
	store.settings = await api.put('/settings', { values: { ...values, maxTokens: Number(values.maxTokens) } })
	showSuccess(tr('Saved'))
})
</script>

<style scoped>
.settings, .settings form, .settings section { display: flex; flex-direction: column; gap: 12px; }
.settings { gap: 24px; padding: 4px 4px 16px; }
.settings h3 { margin: 0; font-size: 1.15em; font-weight: bold; }
.settings form.row { flex-flow: row wrap; align-items: flex-end; gap: 8px; }
.settings form.row > :first-child { flex: 1 1 220px; }
.settings a { text-decoration: underline; }
.settings .model-select { width: 100%; }
.muted { color: var(--color-text-maxcontrast); }
</style>
