<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->
<!-- Eine Änderung, die das Modell vorschlägt. Gezeigt wird genau das, was der Server ausführt. -->
<template>
	<section class="action" :aria-label="action.title">
		<h4><NcIconSvgWrapper :path="icon" :size="20" /> {{ action.title }}</h4>
		<dl>
			<template v-for="(field, index) in action.fields" :key="field.label">
				<dt>{{ field.label }}</dt>
				<!-- Gibt es den Dateinamen schon, vergibt Nextcloud beim Speichern einen anderen. -->
				<!-- Der Fokus erlaubt das Blättern in langem Text mit der Tastatur. -->
				<dd :tabindex="field.value.length > 400 ? 0 : undefined"><template v-if="field.before"><del>{{ field.before }}</del> </template><a v-if="action.fileId && index === 0" :href="fileUrl" target="_blank" rel="noopener">{{ action.path }}</a><template v-else>{{ field.value || '–' }}</template></dd>
			</template>
		</dl>
		<NcNoteCard v-if="error || ['failed', 'running'].includes(action.state)" type="error">{{ error || tr('Unexpected error.') }}</NcNoteCard>
		<div v-if="action.state === 'pending'" class="action__buttons">
			<NcButton variant="primary" :disabled="busy" @click="decide(true)">{{ tr('Confirm') }}</NcButton>
			<NcButton :disabled="busy" @click="decide(false)">{{ tr('Decline') }}</NcButton>
			<NcLoadingIcon v-if="busy" :size="20" />
		</div>
		<p v-else-if="states[action.state]" class="action__state" role="status">{{ states[action.state] }}</p>
	</section>
</template>

<script setup>
import { mdiCheckCircleOutline, mdiCloseCircleOutline, mdiPencilOutline } from '@mdi/js'
import { generateUrl } from '@nextcloud/router'
import { computed, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { api } from '../api.js'
import { tr } from '../l10n.js'

const props = defineProps({ action: { type: Object, required: true } })
const emit = defineEmits(['update'])

const states = { done: tr('Done'), declined: tr('Declined') }
const busy = ref(false)
const error = ref('')
const icon = computed(() => ({ done: mdiCheckCircleOutline, declined: mdiCloseCircleOutline })[props.action.state] ?? mdiPencilOutline)
const fileUrl = computed(() => generateUrl('/f/{fileId}', { fileId: props.action.fileId ?? 0 }))

async function decide(confirm) {
	busy.value = true
	error.value = ''
	try {
		emit('update', await api.post('/actions/' + props.action.id, { confirm }))
	} catch (e) {
		error.value = e.message
	} finally {
		busy.value = false
	}
}
</script>

<style scoped>
.action {
	margin-top: 12px;
	padding: 12px 16px;
	border: 2px solid var(--color-border-dark);
	border-radius: var(--border-radius-large);
}
h4 { display: flex; align-items: center; gap: 8px; margin: 0 0 8px; font-size: 1em; font-weight: bold; }
h4 :deep(.icon-vue) { min-width: 0; min-height: 0; }
dl { display: grid; grid-template-columns: minmax(80px, max-content) minmax(0, 1fr); gap: 6px 16px; margin: 0; }
dt, dd { padding: 0; text-align: start; width: auto; }
dt { color: var(--color-text-maxcontrast); overflow-wrap: anywhere; }
dd { margin: 0; max-height: 240px; overflow-y: auto; white-space: pre-wrap; overflow-wrap: anywhere; }
dd a { text-decoration: underline; }
del { color: var(--color-text-maxcontrast); }
.action__buttons { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-top: 12px; }
.action__state { margin-top: 8px; color: var(--color-text-maxcontrast); }
@media (max-width: 480px) {
	dl { grid-template-columns: minmax(0, 1fr); }
	dd { margin-bottom: 6px; }
}
</style>
