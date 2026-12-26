// SPDX-License-Identifier: AGPL-3.0-or-later
import { getCanonicalLocale, getLanguage, translate } from '@nextcloud/l10n'

/** Übersetzen ohne HTML-Maskierung, die übernimmt Vue. Sonst stünde „&amp;“ in Chat-Titeln. */
export const tr = (text, vars = {}) => translate('mammouth_assistant', text, vars, undefined, { escape: false, sanitize: false })

export const locale = getCanonicalLocale()

const CODES = ['en', 'de', 'fr', 'es', 'it', 'pt-BR', 'pt-PT', 'nl', 'da', 'sv', 'nb', 'fi', 'is', 'et', 'lv', 'lt', 'pl', 'cs', 'sk', 'sl', 'hr', 'sr', 'bs', 'mk', 'bg',
	'ro', 'hu', 'el', 'sq', 'tr', 'uk', 'ru', 'be', 'ka', 'hy', 'ar', 'fa', 'he', 'ur', 'hi', 'bn', 'ta', 'th', 'vi', 'id', 'ms', 'fil', 'ja', 'ko', 'zh-Hans', 'zh-Hant',
	'ca', 'gl', 'eu', 'ga', 'cy', 'lb', 'mt', 'sw', 'af', 'la', 'eo']

function names(language) {
	try {
		return new Intl.DisplayNames([language, 'en'], { type: 'language' })
	} catch {
		return new Intl.DisplayNames(['en'], { type: 'language' })
	}
}

/** Zielsprachen: Anzeige in der Sprache des Nutzers, an das Modell geht der englische Name. */
const own = getLanguage().split(/[_-]/)[0]
const local = names(getLanguage().replace(/_/g, '-').replace('@latin', '-Latn'))
const english = names('en')
const first = own === 'en' ? 'de' : 'en'
const all = CODES.map((code) => ({ code, id: english.of(code), label: local.of(code) }))
export const languages = [
	all.find(({ code }) => code === first),
	...all.filter(({ code }) => code !== first).sort((a, b) => a.label.localeCompare(b.label, locale)),
]
