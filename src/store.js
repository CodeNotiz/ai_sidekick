// SPDX-License-Identifier: AGPL-3.0-or-later
import { loadState } from '@nextcloud/initial-state'
import { reactive } from 'vue'
import { api } from './api.js'
import { locale } from './l10n.js'

export const store = reactive({
	// Auf der Administrationsseite gibt es diesen Zustand nicht.
	settings: loadState('mammouth_assistant', 'settings', {}),
	models: { chat: [], image: [] },
	modelsError: '',
	chats: [],
	templates: { own: [], shared: [] },
})

export async function loadModels() {
	store.modelsError = ''
	if (!store.settings.hasKey) {
		store.models = { chat: [], image: [] }
		return
	}
	try {
		store.models = await api.get('/models')
	} catch (error) {
		store.modelsError = error.message
	}
}

export async function loadChats() {
	store.chats = await api.get('/chats')
}

export async function loadTemplates() {
	store.templates = await api.get('/templates')
}

export async function saveTemplates(templates) {
	store.templates = await api.put('/templates', { templates })
}

export function upsertChat(chat) {
	store.chats = [chat, ...store.chats.filter(({ id }) => id !== chat.id)]
}

export const formatCost = (cost) => typeof cost === 'number'
	? new Intl.NumberFormat(locale, { style: 'currency', currency: 'USD', minimumFractionDigits: 2, maximumFractionDigits: cost < 0.01 ? 5 : 3 }).format(cost)
	: ''
