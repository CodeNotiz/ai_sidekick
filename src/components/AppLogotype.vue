<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->
<template>
	<!-- Das Logo selbst bleibt unverändert, der Zusatz steht als eigener Text darunter. -->
	<div class="app-logotype" dir="ltr">
		<MammouthLogo type="logotype" :size="72" />
		<span dir="auto" :style="{ left: isDark ? '86px' : '80px' }">{{ tr('Assistant') }}</span>
	</div>
</template>

<script setup>
import { useIsDarkTheme } from '@nextcloud/vue/composables/useIsDarkTheme'
import MammouthLogo from './MammouthLogo.vue'
import { tr } from '../l10n.js'

// Bündig mit dem „M“ des Schriftzugs. Die dunkle Fassung hat links einen breiteren Rand.
const isDark = useIsDarkTheme()
</script>

<style scoped>
.app-logotype {
	position: relative;
	width: fit-content;
	margin-bottom: 8px;
}
.app-logotype span {
	position: absolute;
	top: 53px;
	font-size: 18px;
	font-weight: 800;
	line-height: 1.3;
	white-space: nowrap;
	color: var(--color-main-text);
}
</style>
