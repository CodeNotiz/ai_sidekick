<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->
<template>
	<NcSelect
		class="model-select"
		:modelValue="modelValue"
		:options="options"
		:clearable="false"
		:taggable="taggable"
		:labelOutside="!label"
		:inputLabel="label || undefined"
		:aria-label-combobox="label || tr('Model')"
		@update:modelValue="$emit('update:modelValue', $event)">
		<template #no-options>
			{{ tr('No matching model') }}
		</template>
	</NcSelect>
</template>

<script setup>
import { computed } from 'vue'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import { tr } from '../l10n.js'
import { store } from '../store.js'

const props = defineProps({
	modelValue: { type: String, required: true },
	type: { type: String, default: 'chat' },
	label: { type: String, default: '' },
	/** Eigene Eingabe erlauben, z. B. wenn die Modellliste nicht geladen ist. */
	taggable: { type: Boolean, default: false },
})
defineEmits(['update:modelValue'])

// Das gewählte Modell bleibt sichtbar, auch wenn Mammouth es nicht (mehr) auflistet.
const options = computed(() => [...new Set([props.modelValue, ...store.models[props.type]])])
</script>

<style scoped>
.model-select {
	min-width: 0 !important;
	width: 300px;
	max-width: 100%;
	margin: 0 !important;
}
</style>
