<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->
<template>
	<img :src="imagePath('mammouth_assistant', isDark ? `${type}-dark.svg` : `${type}.svg`)" :alt="type === 'logotype' ? 'Mammouth' : ''" :style="{ height: size + 'px', maxWidth: '100%' }">
</template>

<script setup>
import { imagePath } from '@nextcloud/router'
import { useIsDarkTheme } from '@nextcloud/vue/composables/useIsDarkTheme'

defineProps({
	type: { type: String, default: 'logo' },
	size: { type: Number, default: 64 },
})
const isDark = useIsDarkTheme()
</script>
