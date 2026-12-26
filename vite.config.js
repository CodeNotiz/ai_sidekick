import { createAppConfig } from '@nextcloud/vite-config'

export default createAppConfig({
	main: 'src/main.js',
	files: 'src/files.js',
	header: 'src/header.js',
}, {
	inlineCSS: { relativeCSSInjection: true },
	minify: true,
	extractLicenseInformation: { includeSourceMaps: false },
	config: { build: { sourcemap: false } },
})
