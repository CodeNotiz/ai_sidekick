<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->
<template>
	<div class="templates">
		<ul v-if="templates.length">
			<li v-for="(template, index) in templates" :key="index">
				<template v-if="editing !== index">
					<span class="templates__title" :title="template.text">{{ template.title }}</span>
					<template v-if="deleting === index">
						<NcButton size="small" @click="deleting = null">{{ tr('Cancel') }}</NcButton>
						<NcButton size="small" variant="error" :disabled="busy" @click="remove(index)">{{ tr('Delete') }}</NcButton>
					</template>
					<template v-else>
						<NcButton variant="tertiary" :aria-label="tr('Edit') + ' ' + template.title" :title="tr('Edit')" @click="edit(index)">
							<template #icon><NcIconSvgWrapper :path="mdiPencilOutline" /></template>
						</NcButton>
						<NcButton variant="tertiary" :aria-label="tr('Delete') + ' ' + template.title" :title="tr('Delete')" @click="deleting = index">
							<template #icon><NcIconSvgWrapper :path="mdiTrashCanOutline" /></template>
						</NcButton>
					</template>
				</template>
			</li>
		</ul>
		<form v-if="editing !== null" @submit.prevent="store">
			<NcTextField ref="titleField" v-model="title" :label="tr('Title')" maxlength="100" />
			<NcTextArea v-model="text" :label="tr('Text')" resize="vertical" />
			<div class="templates__buttons">
				<NcButton @click="editing = null">{{ tr('Cancel') }}</NcButton>
				<NcButton type="submit" variant="primary" :disabled="busy || !title.trim() || !text.trim()">{{ tr('Save') }}</NcButton>
			</div>
		</form>
		<NcButton v-else-if="templates.length < 50" @click="edit(templates.length)">
			<template #icon><NcIconSvgWrapper :path="mdiPlus" /></template>
			{{ tr('New template') }}
		</NcButton>
	</div>
</template>

<script setup>
import { mdiPencilOutline, mdiPlus, mdiTrashCanOutline } from '@mdi/js'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { nextTick, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { tr } from '../l10n.js'

const props = defineProps({
	templates: { type: Array, required: true },
	/** Speichert die ganze Liste, der Aufrufer aktualisiert danach `templates`. */
	persist: { type: Function, required: true },
})

const editing = ref(null) // Platz in der Liste, bei einer neuen Vorlage der Platz dahinter
const deleting = ref(null)
const title = ref('')
const text = ref('')
const busy = ref(false)
const titleField = ref(null)

async function edit(index) {
	deleting.value = null
	editing.value = index
	title.value = props.templates[index]?.title ?? ''
	text.value = props.templates[index]?.text ?? ''
	await nextTick()
	titleField.value?.focus()
}

async function save(list) {
	busy.value = true
	try {
		await props.persist(list)
		editing.value = null
		deleting.value = null
		showSuccess(tr('Saved'))
	} catch (error) {
		showError(error.message)
	} finally {
		busy.value = false
	}
}

const store = () => save(props.templates.toSpliced(editing.value, 1, { title: title.value.trim(), text: text.value.trim() }))
const remove = (index) => {
	editing.value = null
	return save(props.templates.toSpliced(index, 1))
}
</script>

<style scoped>
.templates { display: flex; flex-direction: column; align-items: flex-start; gap: 12px; }
.templates ul, .templates form { width: 100%; }
.templates li { display: flex; align-items: center; gap: 4px; min-height: 38px; }
.templates li + li { border-top: 1px solid var(--color-border); }
.templates__title { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.templates form { display: flex; flex-direction: column; gap: 12px; }
.templates__buttons { display: flex; justify-content: flex-end; gap: 8px; }
</style>
