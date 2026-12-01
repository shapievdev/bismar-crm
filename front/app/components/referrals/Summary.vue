<script setup lang="ts">
import { referralMoney, referralDate, referralStatus } from '~/types/referrals'
const { mine } = useReferralsApi()
const { data, error } = await useAsyncData('referrals.mine', mine)
</script>

<template>
  <section v-if="data && !error && (data.data.program.enabled || data.data.items.length)" class="card referral-summary">
    <h2>{{ data.data.program.title }}</h2>
    <p v-if="data.data.program.enabled">Приведите друга в команду: после {{ data.data.program.months }} мес. его работы вы получите достижение и премию {{ referralMoney(data.data.program.bonus_amount) }}. При оформлении сотрудника HR должен указать вас.</p>
    <p v-else>Программа приостановлена. Ваши зарегистрированные рекомендации сохранены.</p>
    <ul v-if="data.data.items.length">
      <li v-for="item in data.data.items" :key="item.id">
        <strong>{{ item.employee?.name ?? 'Сотрудник недоступен' }}</strong>
        <span>{{ referralStatus[item.status] }} · {{ referralMoney(item.bonus_amount) }}</span>
        <span v-if="item.status === 'waiting'">Срок: {{ referralDate(item.due_on) }}</span>
        <span v-if="item.status === 'ready'">Условия выполнены. HR оформляет премию.</span>
        <span v-if="item.paid_at">Выплачено {{ referralDate(item.paid_at) }}</span>
        <span v-if="item.cancellation_reason">{{ item.cancellation_reason }}</span>
      </li>
    </ul>
  </section>
</template>

<style scoped>
.referral-summary { padding: 1.25rem; margin: 1rem 0; }
h2 { font-size: 1.1rem; margin: 0 0 .6rem; }
p { color: var(--color-text-muted); line-height: 1.6; margin: 0; }
ul { list-style: none; padding: 0; }
li { display: grid; gap: .3rem; padding: .8rem 0; border-top: 1px solid var(--color-border); }
li span { color: var(--color-text-muted); font-size: .9rem; }
</style>
