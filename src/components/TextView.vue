<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->
<template>
	<div class="page">
		<h2>{{ tr('Edit text') }}</h2>
		<div class="tabs" role="group">
			<NcButton v-for="(label, key) in actions" :key="key" :variant="action === key ? 'primary' : 'secondary'" :aria-pressed="String(action === key)" @click="action = key">
				{{ label }}
			</NcButton>
		</div>
		<div class="options">
			<NcSelect v-if="action === 'translate'" v-model="language" class="options__select" :options="languages" :clearable="false" :inputLabel="tr('Target language')" />
			<NcSelect v-if="action === 'rewrite'" v-model="style" class="options__select" :options="styles" :clearable="false" :inputLabel="tr('Style')" />
			<ModelSelect v-model="model" :label="tr('Model')" />
		</div>
		<div class="panes">
			<section>
				<label for="ai-sidekick-text">{{ tr('Your text') }}</label>
				<textarea id="ai-sidekick-text" v-model="text" />
				<div class="row">
					<NcButton v-if="busy" @click="controller.abort()">{{ tr('Stop') }}</NcButton>
					<NcButton v-else variant="primary" :disabled="!text.trim()" @click="run">{{ actions[action] }}</NcButton>
				</div>
			</section>
			<section aria-live="off">
				<label for="ai-sidekick-result">{{ tr('Result') }}</label>
				<textarea id="ai-sidekick-result" v-model="result" :readonly="busy" :placeholder="busy ? tr('Loading …') : ''" />
				<div class="row">
					<NcButton :disabled="!result || busy" @click="copy(result)">{{ tr('Copy') }}</NcButton>
					<NcButton :disabled="!result || busy" @click="save(result)">{{ tr('Save to Nextcloud') }}</NcButton>
					<span class="cost">{{ cost }}</span>
				</div>
			</section>
		</div>
		<NcNoteCard v-if="error" type="error">{{ error }}</NcNoteCard>
	</div>
</template>

<script setup>
import { onBeforeUnmount, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import ModelSelect from './ModelSelect.vue'
import { copy, save } from '../actions.js'
import { api } from '../api.js'
import { languages, tr } from '../l10n.js'
import { formatCost, store } from '../store.js'

const actions = { translate: tr('Translate'), rewrite: tr('Rewrite'), correct: tr('Correct'), summarize: tr('Summarize') }
const styles = [
	{ id: 'neutral', label: tr('Factual') },
	{ id: 'formal', label: tr('Formal') },
	{ id: 'friendly', label: tr('Friendly') },
	{ id: 'short', label: tr('Shorter') },
	{ id: 'simple', label: tr('Plain language') },
]

const action = ref('translate')
const language = ref(languages[0])
const style = ref(styles[0])
const model = ref(store.settings.chatModel)
const text = ref('')
const result = ref('')
const cost = ref('')
const error = ref('')
const busy = ref(false)
let controller = null
onBeforeUnmount(() => controller?.abort())

async function run() {
	busy.value = true
	error.value = ''
	result.value = ''
	cost.value = ''
	controller = new AbortController()
	try {
		await api.stream('/text', {
			action: action.value,
			option: { translate: language.value.id ?? language.value.label ?? language.value, rewrite: style.value.id }[action.value] ?? '',
			text: text.value,
			model: model.value,
		}, (event) => {
			result.value += event.delta ?? ''
			if (event.done) {
				cost.value = formatCost(event.done.cost)
				if (event.done.finish === 'length') {
					error.value = tr('The answer reached the maximum length. You can increase it in the settings.')
				}
			}
		}, controller.signal)
	} catch (e) {
		if (e.name !== 'AbortError') {
			error.value = e.message
		}
	} finally {
		busy.value = false
	}
}
</script>

<style scoped>
.page { max-width: 1200px; margin-inline: auto; padding: 8px 24px 24px; min-height: 100%; display: flex; flex-direction: column; gap: 16px; }
h2 { margin: 0; padding-inline-start: 36px; line-height: 44px; }
.tabs, .options, .row { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.options { align-items: flex-end; }
.options__select { min-width: 200px !important; margin: 0 !important; }
.panes { flex: 1; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(320px, 100%), 1fr)); gap: 16px; min-height: 340px; }
section { display: flex; flex-direction: column; gap: 6px; }
label { font-weight: bold; }
textarea { flex: 1; width: 100%; min-height: 220px; resize: vertical; margin: 0; padding: 12px; }
.cost { color: var(--color-text-maxcontrast); }
</style>
