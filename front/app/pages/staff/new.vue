<script setup lang="ts">
import { ApiValidationError, messageFromError, type ValidationErrors } from '~/composables/useAuth'
import type { StaffAccountDraft } from '~/types/auth'
import { phoneForApi } from '~/utils/phone'

definePageMeta({ middleware: 'auth', permission: 'users.manage' })
useHead({ title: 'Новый сотрудник' })

const { createUser } = useAdminApi()
const router = useRouter()
const { options: fetchReferralOptions } = useReferralsApi()
const { data: referralOptions } = await useAsyncData('referral.options', fetchReferralOptions)
const referrerId = ref('')
const referrers = computed(() => [{ value: '', label: 'Никто / не указан' }, ...(referralOptions.value?.data.people ?? []).map(person => ({ value: String(person.id), label: person.name }))])

const draft = ref<StaffAccountDraft>({
  last_name: '',
  first_name: '',
  middle_name: '',
  email: '',
  phone: '',
  job_title: '',
  hired_at: '',
  employment_status: 'working',
  work_mode: '',
  mentor_id: '',
  password: '',
})

const errors = ref<ValidationErrors>({})
const generalError = ref<string | null>(null)
const isSaving = ref(false)

/**
 * Заведённый сотрудник открывается сразу: права ему ещё не отмечены, и делают
 * это на его же экране — там, где видно, кто он и что ему уже доступно.
 */
async function save() {
  isSaving.value = true
  errors.value = {}
  generalError.value = null

  try {
    const { data } = await createUser({
      last_name: draft.value.last_name,
      first_name: draft.value.first_name,
      middle_name: draft.value.middle_name || null,
      // Пустое поле — «почты нет»: входят по телефону, а адрес есть не у всех.
      email: draft.value.email || null,
      // Скобки и дефисы — дело показа: на сервер уходит одно число.
      phone: phoneForApi(draft.value.phone),
      job_title: draft.value.job_title || null,

      // День приёма спрашивается сразу: заполненный потом, задним числом, он не
      // заполняется почти никогда.
      hired_at: draft.value.hired_at || null,
      work_mode: draft.value.work_mode || null,

      password: draft.value.password,
      referrer_id: referrerId.value ? Number(referrerId.value) : null,
    })

    await router.push(`/staff/${data.id}`)
  }
  catch (caught) {
    if (caught instanceof ApiValidationError) {
      errors.value = caught.errors

      // Ещё и строкой над формой: на телефоне поля идут одной колонкой, и
      // подпись под тем, в котором ошиблись, остаётся выше экрана — человек
      // жмёт «Завести» и не видит, чтобы что-нибудь изменилось. Над формой —
      // первая причина, под полями — все.
      generalError.value = caught.firstMessage
    }
    else {
      generalError.value = messageFromError(caught, 'Не удалось завести сотрудника.')
    }
  }
  finally {
    isSaving.value = false
  }
}
</script>

<template>
  <section>
    <header class="page-header">
      <NuxtLink to="/staff" class="back">
        ← Сотрудники
      </NuxtLink>

      <h1>Новый сотрудник</h1>
      <p class="muted">
        Прав у него пока нет: их отмечают на его карточке, отдельным решением.
      </p>
    </header>

    <p v-if="generalError" class="auth-alert" role="alert">
      {{ generalError }}
    </p>

    <form class="card panel" novalidate @submit.prevent="save">
      <StaffAccountFields v-model="draft" mode="create" :errors="errors" />

      <div v-if="referralOptions?.data.enabled" class="field">
        <label class="field-label">Кто привёл сотрудника</label>
        <UiSelect v-model="referrerId" :options="referrers" searchable />
        <p class="muted">Укажите сотрудника, который порекомендовал новичка. Для отсчёта срока заполните дату приёма.</p>
        <p v-if="errors.referrer_id" class="field-error">{{ errors.referrer_id[0] }}</p>
      </div>

      <div class="panel__actions">
        <button type="submit" class="button-primary" :disabled="isSaving">
          {{ isSaving ? 'Заводим…' : 'Завести' }}
        </button>
        <NuxtLink to="/staff" class="button-secondary">
          Отмена
        </NuxtLink>
      </div>
    </form>
  </section>
</template>

<style scoped>
.page-header {
  margin-bottom: 1.5rem;
}

.page-header h1 {
  margin: 0 0 0.25rem;
  font-size: 1.5rem;
}

.back {
  display: inline-block;
  margin-bottom: 0.6rem;
  color: var(--color-text-muted);
  font-size: 0.85rem;
  text-decoration: none;
}

.back:hover {
  color: var(--color-text);
}

.muted {
  margin: 0;
  color: var(--color-text-muted);
  font-size: 0.85rem;
}

.panel {
  display: flex;
  flex-direction: column;
  gap: 1rem;
  padding: 1.25rem 1.4rem;
}

.panel__actions {
  display: flex;
  gap: 0.5rem;
  align-items: center;
}
</style>
