<script setup lang="ts">
import { messageFromError } from '~/composables/useAuth'
import { referralMoney, referralDate, referralStatus, type EmployeeReferral } from '~/types/referrals'
definePageMeta({ middleware: 'auth' })
useHead({ title: 'Приведи друга — рекомендации и выплаты' })
const { can } = useAuth()
const api = useReferralsApi()
const dialog = useAppDialog()
const status = ref('')
const search = ref('')
const appliedSearch = ref('')
const page = ref(1)
const { data, error: loadError, refresh } = await useAsyncData('referrals.journal', () => api.journal({ status: status.value || undefined, search: appliedSearch.value || undefined, page: page.value }), { watch: [status, appliedSearch, page] })
watch([status, appliedSearch], () => { page.value = 1 })
const busy = ref(false)
const error = ref('')
const notes = reactive<Record<number, string>>({})
async function pay(item: EmployeeReferral) {
  if (!await dialog.confirm({ title: 'Отметить премию выплаченной?', message: `${item.referrer?.name ?? 'Сотрудник'} — ${referralMoney(item.bonus_amount)} за ${item.employee?.name ?? 'приглашённого'}. Подтвердите после фактической выплаты.`, confirmLabel: 'Выплата оформлена' })) return
  busy.value = true; error.value = ''
  try { await api.pay(item.id, notes[item.id] ?? ''); await refresh() }
  catch (caught) { error.value = messageFromError(caught, 'Не удалось отметить выплату.') }
  finally { busy.value = false }
}
async function cancel(item: EmployeeReferral) {
  const reason = await dialog.prompt({ title: 'Отменить рекомендацию', label: 'Причина отмены', message: `${item.referrer?.name} → ${item.employee?.name}. Достижение и премия по этой рекомендации начисляться не будут.`, confirmLabel: 'Отменить рекомендацию' })
  if (!reason) return
  busy.value = true; error.value = ''
  try { await api.cancel(item.id, reason); await refresh() }
  catch (caught) { error.value = messageFromError(caught, 'Не удалось отменить рекомендацию.') }
  finally { busy.value = false }
}
</script>

<template>
  <section>
    <header class="journal-header">
      <div><h1>Приведи друга</h1><p class="muted">Рекомендации сотрудников и премии за приглашённых коллег</p></div>
      <NuxtLink v-if="can('referrals.configure')" class="button-secondary" to="/staff/referrals/settings">Настройки программы</NuxtLink>
    </header>
    <p v-if="loadError" class="auth-alert" role="alert">Журнал недоступен. Нужны полномочия HR или право оформления премий.</p>
    <p v-if="error" class="auth-alert" role="alert">{{ error }}</p>
    <template v-if="data">
      <div class="summary"><div class="card"><span>К выплате по выбранному списку</span><strong>{{ referralMoney(data.summary.ready_amount) }}</strong><span>{{ data.summary.ready }} премий</span></div><div class="card"><span>Ожидают выполнения условий</span><strong>{{ data.summary.waiting }}</strong></div></div>
      <form class="filters" @submit.prevent="appliedSearch = search.trim()">
        <label>Состояние<select v-model="status"><option value="">Все</option><option v-for="(label, value) in referralStatus" :key="value" :value="value">{{ label }}</option></select></label>
        <label>Приглашённый или пригласивший<input v-model="search" type="search" placeholder="Имя сотрудника"></label>
        <button class="button-secondary">Найти</button>
        <button type="button" class="button-secondary" @click="refresh()">Обновить</button>
      </form>
      <p class="muted">Стаж проверяется автоматически каждый час. Условия и сумма фиксируются при регистрации рекомендации. Запись «Выплачено» ведёт учёт фактически оформленной HR премии.</p>
      <p v-if="!data.data.length" class="card empty">Рекомендаций по выбранным условиям пока нет. При создании сотрудника укажите, кто его привёл, или зарегистрируйте рекомендацию в его карточке.</p>
      <article v-for="item in data.data" :key="item.id" class="card referral">
        <header><strong>{{ item.referrer?.name ?? 'Сотрудник недоступен' }}</strong><span class="state" :class="{ ready: item.status === 'ready' }">{{ referralStatus[item.status] }}</span></header>
        <p>Привёл: <NuxtLink v-if="item.employee && can('users.view')" :to="`/staff/${item.employee.id}`">{{ item.employee.name }}</NuxtLink><span v-else>{{ item.employee?.name ?? 'Сотрудник недоступен' }}</span></p>
        <div class="facts"><span>Премия <strong>{{ referralMoney(item.bonus_amount) }}</strong></span><span>Приём {{ referralDate(item.hired_on) }}</span><span>Срок {{ item.months }} мес. · {{ referralDate(item.due_on) }}</span><span v-if="item.achievement">Достижение «{{ item.achievement.title }}»</span></div>
        <p v-if="item.status === 'paid'" class="muted">Оформил: {{ item.paid_by ?? 'Сотрудник недоступен' }} · {{ referralDate(item.paid_at) }}<span v-if="item.payment_note"> · {{ item.payment_note }}</span></p>
        <p v-if="item.cancellation_reason" class="muted">{{ item.cancellation_reason }}</p>
        <div v-if="item.status === 'ready'" class="payment">
          <label>Комментарий к выплате<input v-model="notes[item.id]" maxlength="1000" placeholder="Например: ведомость № 12"></label>
          <button type="button" class="button-primary" :disabled="busy" @click="pay(item)">Отметить выплаченным</button>
        </div>
        <button v-if="item.status === 'waiting'" type="button" class="button-ghost" :disabled="busy" @click="cancel(item)">Отменить рекомендацию</button>
      </article>
      <nav v-if="data.meta.last_page > 1" class="pagination" aria-label="Страницы рекомендаций"><button class="button-secondary" :disabled="page === 1" @click="page--">Назад</button><span>{{ page }} / {{ data.meta.last_page }}</span><button class="button-secondary" :disabled="page === data.meta.last_page" @click="page++">Далее</button></nav>
    </template>
  </section>
</template>

<style scoped>
.journal-header, .referral header { display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; }
h1 { font-size: 1.5rem; margin: 0 0 .4rem; }.muted { color: var(--color-text-muted); font-size: .9rem; line-height: 1.6; }
.summary { display: grid; grid-template-columns: repeat(auto-fit, minmax(15rem, 1fr)); gap: 1rem; margin: 1.25rem 0; }.summary .card { display: grid; gap: .45rem; padding: 1.25rem; }.summary strong { font-size: 1.6rem; }
.filters, .payment { display: flex; flex-wrap: wrap; align-items: end; gap: .75rem; margin: 1rem 0; }
label { display: grid; gap: .4rem; font-size: .9rem; }input, select { font: inherit; color: var(--color-text); background: var(--color-surface); border: 1px solid var(--color-border); border-radius: var(--radius); padding: .6rem; }
.referral { padding: 1.25rem; margin: .8rem 0; }.facts { display: flex; flex-wrap: wrap; gap: .65rem 1.5rem; font-size: .9rem; color: var(--color-text-muted); }
.state { border: 1px solid var(--color-border); border-radius: var(--radius-pill); padding: .3rem .7rem; font-size: .85rem; }.ready { color: var(--color-accent); }
.empty { padding: 1.5rem; line-height: 1.6; }.pagination { display: flex; align-items: center; gap: 1rem; margin-top: 1rem; }
</style>
