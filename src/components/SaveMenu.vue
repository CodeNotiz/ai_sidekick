<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->
<template>
	<NcActions :aria-label="tr('Save to Nextcloud')" :title="tr('Save to Nextcloud')" :menuName="named ? tr('Save to Nextcloud') : undefined" :size="named ? 'normal' : 'small'" :variant="named ? 'secondary' : 'tertiary'" :disabled="disabled" forceMenu>
		<template #icon><NcIconSvgWrapper :path="mdiContentSaveOutline" :size="named ? 20 : 18" /></template>
		<NcActionButton closeAfterClick @click="save(content, 'md')">
			<template #icon><NcIconSvgWrapper :path="mdiFileDocumentOutline" /></template>
			{{ tr('Text file (.md)') }}
		</NcActionButton>
		<NcActionButton closeAfterClick @click="save(content, 'docx')">
			<template #icon><NcIconSvgWrapper :path="mdiFileWordOutline" /></template>
			{{ tr('Word document (.docx)') }}
		</NcActionButton>
		<NcActionButton v-if="hasTable" closeAfterClick @click="save(content, 'xlsx')">
			<template #icon><NcIconSvgWrapper :path="mdiFileExcelOutline" /></template>
			{{ tr('Excel spreadsheet (.xlsx)') }}
		</NcActionButton>
	</NcActions>
</template>

<script setup>
import { mdiContentSaveOutline, mdiFileDocumentOutline, mdiFileExcelOutline, mdiFileWordOutline } from '@mdi/js'
import { computed } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import { save } from '../actions.js'
import { tr } from '../l10n.js'

const props = defineProps({
	content: { type: String, required: true },
	/** mit Beschriftung statt nur mit Symbol */
	named: { type: Boolean, default: false },
	disabled: { type: Boolean, default: false },
})

/** Ohne Tabelle ergibt Excel keinen Sinn. Gesucht wird die Trennzeile unter der Kopfzeile. */
const hasTable = computed(() => /\|.*\r?\n[ \t]*\|?[ \t]*:?-+:?[ \t]*(\|[ \t]*:?-+:?[ \t]*)*\|?[ \t]*(\r?\n|$)/.test(props.content))
</script>
