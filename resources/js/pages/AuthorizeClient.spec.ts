import { describe, expect, it, vi } from 'vitest'
import { mountWithI18n } from '../testUtils/i18nTestHelper'
import AuthorizeClient from './AuthorizeClient.vue'

vi.mock('@inertiajs/vue3', () => ({ Head: { render: () => null } }))

const props = {
  client: { name: 'Claude' },
  user: { email: 'admin@example.com' },
  redirectOrigin: 'https://claude.ai',
  scopes: ['mcp:use'],
  authToken: 'auth-token',
  csrfToken: 'csrf-token',
}

describe('AuthorizeClient.vue', () => {
  it('names the client, the account and where the user goes back to', () => {
    const wrapper = mountWithI18n(AuthorizeClient, { props })

    expect(wrapper.text()).toContain('Connect Claude to Mia Agent')
    expect(wrapper.text()).toContain('Signed in as admin@example.com')
    expect(wrapper.find('[data-testid="authorize-redirect-origin"]').text()).toBe('https://claude.ai')
    expect(wrapper.find('[data-testid="authorize-scope"]').text()).toContain('Create, edit and delete interviews')
  })

  it('posts the approval and the denial natively with the auth token', () => {
    const wrapper = mountWithI18n(AuthorizeClient, { props })
    const [denyForm, approveForm] = wrapper.findAll('form')

    expect(approveForm?.attributes()).toMatchObject({ action: '/oauth/authorize', method: 'post' })
    expect(approveForm?.find<HTMLInputElement>('input[name="auth_token"]').element.value).toBe('auth-token')
    expect(denyForm?.find<HTMLInputElement>('input[name="_method"]').element.value).toBe('DELETE')
    expect(denyForm?.find<HTMLInputElement>('input[name="_token"]').element.value).toBe('csrf-token')
  })
})
