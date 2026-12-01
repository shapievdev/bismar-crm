<script setup lang="ts">
import { messageFromError } from '~/composables/useAuth'
import { referralDate, referralMoney, referralStatus } from '~/types/referrals'
const props = defineProps<{ employeeId: number }>()
const api = useReferralsApi()
const { data, error: loadError, refresh } = await useAsyncData(`referral.employee.${props.employeeId}`, () => api.forEmployee(props.employeeId))
const { data: options } = await useAsyncData('referral.options', api.options)
const selected = ref('')
const busy = ref(false)
const error = ref('')
const people = computed(() => [{ value: '', label: 'Выберите сотрудника' }, ...(options.value?.data.people ?? []).filter(person => person.id !== props.employeeId).map(person => ({ value: String(person.id), label: person.name }))])
async function save() {
  busy.value = true
  error.value = ''
  try { await api.register(props.employeeId, Number(selected.value)); await refresh() }
  catch (caught) { error.value = messageFromError(caught, 'Не удалось сохранить рекомендацию.') }
  finally { busy.value = false }
}
</script>

<template>
  <section class="card referral-panel">
    <h2>Кто привёл сотрудника</h2>
    <p v-if="error || loadError" class="auth-alert" role="alert">{{ error || 'Не удалось загрузить рекомендацию.' }}</p>
    <template v-if="data?.data">
      <p>{{ data.data.referrer?.name ?? 'Сотрудник недоступен' }}</p>
      <p>{{ referralStatus[data.data.status] }} · {{ referralMoney(data.data.bonus_amount) }} · срок {{ referralDate(data.data.due_on) }}</p>
      <p v-if="data.data.cancellation_reason">{{ data.data.cancellation_reason }}</p>
      <NuxtLink to="/staff/referrals">Журнал рекомендаций и выплат →</NuxtLink>
    </template>
    <form v-else-if="options?.data.enabled && !loadError" @submit.prevent="save">
      <label>Пригласивший сотрудник</label>
      <UiSelect v-model="selected" :options="people" searchable />
      <p>Премия {{ referralMoney(options.data.bonus_amount) }} после {{ options.data.months }} мес. работы. Нужна дата приёма в карточке сотрудника.</p>
      <button class="button-primary" :disabled="busy || !selected">{{ busy ? 'Сохраняем…' : 'Зарегистрировать рекомендацию' }}</button>
    </form>
    <p v-else>Рекомендация не зарегистрирована. Программа приостановлена.</p>
  </section>
</template>

<style scoped>
.referral-panel { padding: 1.25rem; margin: 1rem 0; }
h2 { font-size: 1.1rem; margin: 0 0 .75rem; }
form { display: grid; gap: .65rem; max-width: 35rem; }
p { color: var(--color-text-muted); line-height: 1.5; }
button { justify-self: start; }
</style>
