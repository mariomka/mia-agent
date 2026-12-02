<script setup lang="ts">
import { Head } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps<{
  client: { name: string }
  user: { email: string | null }
  redirectOrigin: string
  scopes: string[]
  authToken: string
  csrfToken: string
}>()

const { t } = useI18n()

const scopeLabels = computed<Record<string, string>>(() => ({
  'mcp:use': t('authorize.scope_mcp_use'),
}))

type Decision = 'approve' | 'deny'

const submittedDecision = ref<Decision | null>(null)
const isSubmitted = computed(() => submittedDecision.value !== null)
const authorizeUrl = '/oauth/authorize'
</script>

<template>
  <Head :title="t('authorize.head_title')" />

  <main class="flex h-full items-center justify-center overflow-y-auto p-4">
    <div
      class="w-full max-w-md space-y-6 rounded-2xl border border-indigo-100 bg-white/90 p-6 shadow-md backdrop-blur-sm"
    >
      <div class="space-y-2 text-center">
        <img src="/images/mia-agent-logo-squared.png" alt="" class="mx-auto h-14 w-14" />
        <h1 class="text-xl font-semibold text-gray-900">{{ t('authorize.title', { client: props.client.name }) }}</h1>
        <p class="text-sm text-gray-600">{{ t('authorize.description', { client: props.client.name }) }}</p>
      </div>

      <div class="space-y-2 rounded-lg border border-gray-200 p-4 text-sm">
        <p class="font-medium text-gray-900">{{ t('authorize.scopes_heading') }}</p>
        <ul class="list-inside list-disc space-y-1 text-gray-700">
          <li v-for="scope in props.scopes" :key="scope" data-testid="authorize-scope">
            {{ scopeLabels[scope] ?? scope }}
          </li>
        </ul>
      </div>

      <div class="space-y-1 text-center text-sm text-gray-600">
        <p v-if="props.user.email">{{ t('authorize.signed_in_as', { email: props.user.email }) }}</p>
        <p>
          {{ t('authorize.redirect_notice') }}
          <span class="font-medium break-all text-gray-900" data-testid="authorize-redirect-origin">
            {{ props.redirectOrigin }}
          </span>
        </p>
      </div>

      <div class="grid grid-cols-2 gap-3">
        <form :action="authorizeUrl" method="post" @submit="submittedDecision = 'deny'">
          <input type="hidden" name="_method" value="DELETE" />
          <input type="hidden" name="_token" :value="props.csrfToken" />
          <input type="hidden" name="auth_token" :value="props.authToken" />
          <button
            type="submit"
            class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50"
            :disabled="isSubmitted"
            data-testid="authorize-deny"
          >
            {{ t('authorize.deny') }}
          </button>
        </form>

        <form :action="authorizeUrl" method="post" @submit="submittedDecision = 'approve'">
          <input type="hidden" name="_token" :value="props.csrfToken" />
          <input type="hidden" name="auth_token" :value="props.authToken" />
          <button
            type="submit"
            class="w-full rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50"
            :disabled="isSubmitted"
            data-testid="authorize-approve"
          >
            {{ t('authorize.approve') }}
          </button>
        </form>
      </div>
    </div>
  </main>
</template>
