<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->
<template>
	<NcDialog :name="tr('Add events to the calendar')" size="normal" :open="true" @update:open="$emit('close')">
		<div class="events">
			<NcLoadingIcon v-if="loading" :size="44" :name="tr('Loading …')" />
			<NcNoteCard v-else-if="error" type="error">{{ error }}</NcNoteCard>
			<NcNoteCard v-else-if="!events.length" type="info">{{ tr('No events with a date were found.') }}</NcNoteCard>
			<template v-else>
				<NcNoteCard type="info">{{ tr('Please check the details. The model can make mistakes.') }}</NcNoteCard>
				<fieldset v-for="event in events" :key="event.key" :disabled="saving">
					<legend class="hidden-visually">{{ event.title }}</legend>
					<div class="events__row">
						<NcTextField v-model="event.title" :label="tr('Title')" maxlength="255" />
						<NcButton variant="tertiary" :aria-label="tr('Remove') + ' ' + event.title" :title="tr('Remove')" @click="events = events.filter((e) => e !== event)">
							<template #icon><NcIconSvgWrapper :path="mdiClose" /></template>
						</NcButton>
					</div>
					<NcCheckboxRadioSwitch :modelValue="event.allDay" @update:modelValue="setAllDay(event, $event)">{{ tr('All day') }}</NcCheckboxRadioSwitch>
					<div class="events__row">
						<NcTextField v-model="event.start" class="events__date" :label="tr('Start')" :type="event.allDay ? 'date' : 'datetime-local'" />
						<NcTextField v-model="event.end" class="events__date" :label="tr('End')" :type="event.allDay ? 'date' : 'datetime-local'" />
					</div>
					<p v-if="!isValid(event) && event.start && event.end" class="events__error" role="alert">{{ tr('The end must be after the start.') }}</p>
					<NcTextField v-model="event.location" :label="tr('Location')" maxlength="500" />
					<NcTextArea v-model="event.description" :label="tr('Description')" maxlength="5000" resize="vertical" />
					<p v-if="event.error" class="events__error" role="alert">{{ event.error }}</p>
				</fieldset>
				<NcNoteCard v-if="!calendars.length" type="warning">{{ tr('There is no calendar you can write to.') }}</NcNoteCard>
				<NcSelect v-else v-model="calendar" :options="calendars" label="name" :clearable="false" :inputLabel="tr('Calendar')" />
			</template>
			<p v-if="cost" class="events__cost">{{ formatCost(cost) }}</p>
		</div>
		<template #actions>
			<NcButton @click="$emit('close')">{{ tr('Cancel') }}</NcButton>
			<NcButton v-if="events.length" variant="primary" :disabled="saving || !calendar || !events.every((e) => e.title.trim() && isValid(e))" @click="add">
				{{ tr('Add events to the calendar') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script setup>
import { mdiClose } from '@mdi/js'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { onBeforeUnmount, onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { api } from '../api.js'
import { tr } from '../l10n.js'
import { formatCost } from '../store.js'

const props = defineProps({
	chatId: { type: Number, required: true },
	messageId: { type: Number, required: true },
	model: { type: String, required: true },
})
const emit = defineEmits(['close'])

const timeZone = Intl.DateTimeFormat().resolvedOptions().timeZone ?? ''
const loading = ref(true)
const saving = ref(false)
const error = ref('')
const events = ref([])
const cost = ref(null)
const calendars = ref([])
const calendar = ref(null)
const controller = new AbortController()

onMounted(async () => {
	try {
		const search = api.stream('/events/find', { ...props, timeZone }, ({ done }) => {
			if (done) {
				events.value = done.events.map((event, key) => ({ ...event, key }))
				cost.value = done.cost
			}
		}, controller.signal)
		const list = api.get('/calendars').then((found) => {
			calendars.value = found
			calendar.value = found[0] ?? null
		})
		await Promise.all([search, list])
	} catch (e) {
		if (e.name !== 'AbortError') {
			error.value = e.message
		}
	} finally {
		loading.value = false
	}
})
onBeforeUnmount(() => controller.abort())

// Gleich lange Texte im selben Format lassen sich direkt vergleichen.
const isValid = ({ start, end, allDay }) => Boolean(start && end) && (allDay ? end >= start : end > start)

function setAllDay(event, allDay) {
	event.allDay = allDay
	event.start = event.start && event.start.slice(0, 10) + (allDay ? '' : 'T09:00')
	event.end = event.end && event.end.slice(0, 10) + (allDay ? '' : 'T10:00')
}

async function add() {
	saving.value = true
	try {
		const { results } = await api.post('/events', { calendar: calendar.value.uri, events: events.value, timeZone })
		// Eingetragene Termine verschwinden, damit ein zweiter Versuch sie nicht verdoppelt.
		const left = events.value.filter((event, index) => {
			event.error = results[index]
			return event.error
		})
		if (left.length < events.value.length) {
			showSuccess(tr('Added to {calendar}', { calendar: calendar.value.name }))
		}
		events.value = left
		if (!left.length) {
			emit('close')
		}
	} catch (e) {
		showError(e.message)
	} finally {
		saving.value = false
	}
}
</script>

<style scoped>
.events { display: flex; flex-direction: column; gap: 16px; padding-bottom: 8px; }
.events fieldset { display: flex; flex-direction: column; gap: 8px; min-width: 0; padding-bottom: 16px; border-bottom: 1px solid var(--color-border); }
.events__row { display: flex; align-items: flex-end; gap: 8px; }
.events__row:has(.events__date) { flex-wrap: wrap; }
.events__row > :first-child { flex: 1; min-width: 0; }
.events__row > .events__date { flex: 1 1 200px; }
.events__error { color: var(--color-text-error, var(--color-error-text)); }
.events__cost { color: var(--color-text-maxcontrast); font-size: var(--font-size-small, 13px); }
</style>
