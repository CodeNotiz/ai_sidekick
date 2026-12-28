<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->
<template>
	<div class="page">
		<h2>{{ tr('Generate images') }}</h2>
		<form @submit.prevent="run">
			<label for="ai-sidekick-prompt">{{ tr('Image description') }}</label>
			<textarea id="ai-sidekick-prompt" v-model="prompt" rows="4" :placeholder="tr('For example: a lighthouse by the sea in a storm, oil painting')" @keydown.ctrl.enter="run" />
			<div class="row">
				<ModelSelect v-model="model" type="image" :label="tr('Model')" />
				<NcButton v-if="busy" @click="controller.abort()">{{ tr('Stop') }}</NcButton>
				<NcButton v-else type="submit" variant="primary" :disabled="!prompt.trim()">{{ tr('Generate image') }}</NcButton>
				<span v-if="cost && !busy" class="muted">{{ cost }}</span>
			</div>
		</form>
		<NcNoteCard v-if="error" type="error">{{ error }}</NcNoteCard>
		<p class="muted">{{ tr('New images are saved to the folder {folder} and tagged as AI-generated.', { folder: store.settings.imageFolder }) }}</p>
		<ul class="gallery">
			<li v-if="busy" class="gallery__busy" role="status">
				<NcLoadingIcon :size="36" />
				<span>{{ tr('Generating … {seconds} s', { seconds }) }}</span>
			</li>
			<li v-for="image in images" :key="image.fileId">
				<a :href="generateUrl('/f/{id}', { id: image.fileId })" target="_blank" rel="noopener" :title="image.name">
					<img :src="generateUrl('/core/preview?fileId={id}&x=768&y=768&a=1', { id: image.fileId })" :alt="image.name" loading="lazy">
				</a>
			</li>
		</ul>
	</div>
</template>

<script setup>
import { generateUrl } from '@nextcloud/router'
import { onBeforeUnmount, onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import ModelSelect from './ModelSelect.vue'
import { api } from '../api.js'
import { tr } from '../l10n.js'
import { formatCost, store } from '../store.js'

const prompt = ref('')
const model = ref(store.settings.imageModel)
const images = ref([])
const error = ref('')
const cost = ref('')
const busy = ref(false)
const seconds = ref(0)
let controller = null

onMounted(async () => {
	try {
		images.value = await api.get('/images')
	} catch (e) {
		error.value = e.message
	}
})
onBeforeUnmount(() => controller?.abort())

async function run() {
	if (busy.value || !prompt.value.trim()) {
		return
	}
	busy.value = true
	error.value = ''
	seconds.value = 0
	const timer = setInterval(() => seconds.value++, 1000)
	controller = new AbortController()
	try {
		await api.stream('/images', { prompt: prompt.value, model: model.value }, (event) => {
			if (event.images) {
				images.value = [...event.images, ...images.value]
				cost.value = formatCost(event.cost)
			}
		}, controller.signal)
	} catch (e) {
		if (e.name !== 'AbortError') {
			error.value = e.message
		}
	} finally {
		clearInterval(timer)
		busy.value = false
	}
}
</script>

<style scoped>
.page { max-width: 1200px; margin-inline: auto; padding: 8px 24px 24px; display: flex; flex-direction: column; gap: 16px; }
h2 { margin: 0; padding-inline-start: 36px; line-height: 44px; }
form { display: flex; flex-direction: column; gap: 6px; max-width: 800px; }
label { font-weight: bold; }
textarea { width: 100%; margin: 0; padding: 12px; resize: vertical; }
.row { display: flex; flex-wrap: wrap; gap: 8px; align-items: flex-end; margin-top: 6px; }
.muted { color: var(--color-text-maxcontrast); }
.row .muted { line-height: 34px; }
.gallery { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(240px, 100%), 1fr)); gap: 12px; list-style: none; }
.gallery li { aspect-ratio: 4 / 3; border-radius: var(--border-radius-large); overflow: hidden; background: var(--color-background-dark); }
.gallery a, .gallery img { display: block; width: 100%; height: 100%; }
.gallery img { object-fit: cover; }
.gallery a:focus-visible { outline: 2px solid var(--color-main-text); outline-offset: -2px; }
.gallery__busy { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 12px; color: var(--color-text-maxcontrast); }
</style>
