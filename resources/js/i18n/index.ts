import { createI18n } from 'vue-i18n'
import en from './locales/en.json'
import es from './locales/es.json'

const SUPPORTED_LOCALES = ['en', 'es'] as const
const DEFAULT_LOCALE: Locale = 'en'

type Locale = (typeof SUPPORTED_LOCALES)[number]

function isSupportedLocale(locale: string | undefined): locale is Locale {
    return SUPPORTED_LOCALES.some(supportedLocale => supportedLocale === locale)
}

function getBrowserLanguage(): Locale {
    const browserLang = navigator.language || DEFAULT_LOCALE
    const shortLang = browserLang.split('-')[0]

    return isSupportedLocale(shortLang) ? shortLang : DEFAULT_LOCALE
}

const detectedLocale = getBrowserLanguage()
document.documentElement.setAttribute('lang', detectedLocale)

export const i18n = createI18n({
    legacy: false,
    locale: detectedLocale,
    fallbackLocale: DEFAULT_LOCALE,
    messages: {
        en,
        es,
    },
    globalInjection: true,
})

export default i18n
