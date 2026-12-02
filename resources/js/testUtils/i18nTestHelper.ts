import { mount } from '@vue/test-utils'
import type { ComponentMountingOptions } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '../i18n/locales/en.json'

export const i18n = createI18n({
    legacy: false,
    locale: 'en',
    fallbackLocale: 'en',
    messages: {
        en,
    },
})

export function mountWithI18n<T>(component: T, options: ComponentMountingOptions<T> = {}) {
    return mount(component, {
        ...options,
        global: {
            ...options.global,
            plugins: [i18n, ...(options.global?.plugins ?? [])],
        },
    })
}
