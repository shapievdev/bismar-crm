<script setup lang="ts">
import { ApiValidationError, messageFromError } from '~/composables/useAuth'
import { referralMoney } from '~/types/referrals'
definePageMeta({ middleware: 'auth', permission: 'referrals.configure' })
useHead({ title: 'Настройки программы «Приведи друга»' })
const api = useReferralsApi()
const { fetchAchievements } = useAchievementsApi()
const { data, error: loadError } = await useAsyncData('referrals.settings', async () => {
  const [settings, options, achievements] = await Promise.all([api.settings(), api.options(), fetchAchievements()])
  return { settings: settings.data, options: options.data, achievements: achievements.data }
})
const form = ref(data.value ? structuredClone(toRaw(data.value.settings)) : null)
const busy = ref(false)
const error = ref('')
const saved = ref(false)
const peopleSearch = ref('')
const errors = ref<Record<string, string[]>>({})
const people = computed(() => data.value?.options.people.filter(person => person.name.toLocaleLowerCase('ru').includes(peopleSearch.value.toLocaleLowerCase('ru'))) ?? [])
const preview = computed(() => form.value?.employee_message.replaceAll('{employee}', 'Иван Иванов').replaceAll('{referrer}', 'Мария Петрова').replaceAll('{months}', String(form.value.months)).replaceAll('{bonus}', referralMoney(form.value.bonus_amount).replace(/\s*₽/, '')).replaceAll('{date}', '01.03.2027'))
async function save() {
  if (!form.value) return
  busy.value = true; error.value = ''; saved.value = false; errors.value = {}
  try { const result = await api.saveSettings(form.value); form.value = result.data; saved.value = true }
  catch (caught) {
    if (caught instanceof ApiValidationError) errors.value = caught.errors
    error.value = messageFromError(caught, 'Не удалось сохранить настройки.')
  }
  finally { busy.value = false }
}
</script>

<template>
  <section class="referral-settings">
    <NuxtLink to="/staff/referrals">← Рекомендации и выплаты</NuxtLink>
    <h1>Настройки программы рекомендаций</h1>
    <p v-if="loadError" class="auth-alert" role="alert">Не удалось загрузить настройки.</p>
    <p v-if="error" class="auth-alert" role="alert">{{ error }}</p>
    <p v-if="saved" role="status">Настройки сохранены.</p>
    <form v-if="form && data" @submit.prevent="save">
      <section class="card block">
        <h2>Условия участия</h2>
        <label class="check"><input v-model="form.enabled" type="checkbox"> Программа включена</label>
        <p class="hint">При выключении новые рекомендации не регистрируются, проверка ожидающих приостанавливается. Уже начисленные премии остаются в журнале.</p>
        <label>Название программы<input v-model.trim="form.title" required maxlength="120"></label>
        <div class="grid">
          <label>Срок работы приглашённого, месяцев<input v-model.number="form.months" type="number" min="1" max="36" required></label>
          <label>Премия за каждого приглашённого, ₽<input v-model="form.bonus_amount" type="number" min="0" max="10000000" step="0.01" required></label>
        </div>
        <label class="check"><input v-model="form.require_employed_referrer" type="checkbox"> Пригласивший сотрудник должен работать в компании на момент начисления</label>
        <p class="hint">Срок считается от даты приёма календарными месяцами. Если приглашённый уволился раньше срока, рекомендация отменяется. Премия — за каждого друга, значок — один на сотрудника.</p>
        <p class="hint">Изменение срока, суммы, значка и текстов действует на новые рекомендации. У зарегистрированных сохраняются условия на момент регистрации. Исправление даты приёма пересчитывает срок ожидающей рекомендации.</p>
      </section>
      <section class="card block">
        <h2>Достижение</h2>
        <label>Значок за рекомендацию
          <select v-model="form.achievement_id" required>
            <option v-for="badge in data.achievements" :key="badge.id" :value="badge.id">{{ badge.title }}</option>
          </select>
        </label>
        <p class="hint">Пока значок выбран здесь или ожидает выдачи по зарегистрированной рекомендации, его можно редактировать, но нельзя спрятать или удалить.</p>
        <NuxtLink to="/onboarding/manage/achievements">Каталог достижений →</NuxtLink>
      </section>
      <section class="card block">
        <h2>Сообщения от системы</h2>
        <p class="hint">Подстановки: {employee} — приглашённый, {referrer} — пригласивший, {months} — срок, {bonus} — сумма без знака ₽, {date} — дата выполнения условий. Сообщения приходят в системную ленту мессенджера.</p>
        <label>Пригласившему сотруднику<textarea v-model="form.employee_message" rows="4" required maxlength="2000" /></label>
        <p class="preview">{{ preview }}</p>
        <label>HR о готовой премии<textarea v-model="form.hr_message" rows="4" required maxlength="2000" /></label>
      </section>
      <section class="card block">
        <h2>Кто оформляет премии</h2>
        <p class="hint">Выбранные сотрудники и участники выбранных отделов получают HR-уведомления и доступ к журналу выплат. Отдел выбирается целиком, без вложенных подразделений. При пустом выборе уведомления получают сотрудники с правом управления сотрудниками или оформления премий.</p>
        <fieldset>
          <legend>Отделы HR</legend>
          <div v-if="form.hr_department_ids.length" class="selected">
            <button v-for="id in form.hr_department_ids" :key="id" type="button" class="button-ghost" @click="form.hr_department_ids = form.hr_department_ids.filter(value => value !== id)">{{ data.options.departments.find(item => item.id === id)?.name ?? `Недоступный отдел #${id}` }} ×</button>
          </div>
          <label v-for="department in data.options.departments" :key="department.id" class="check"><input v-model="form.hr_department_ids" type="checkbox" :value="department.id">{{ department.name }}</label>
        </fieldset>
        <fieldset>
          <legend>Отдельные сотрудники</legend>
          <div v-if="form.hr_user_ids.length" class="selected">
            <button v-for="id in form.hr_user_ids" :key="id" type="button" class="button-ghost" @click="form.hr_user_ids = form.hr_user_ids.filter(value => value !== id)">{{ data.options.people.find(item => item.id === id)?.name ?? `Недоступный сотрудник #${id}` }} ×</button>
          </div>
          <input v-model="peopleSearch" placeholder="Поиск по имени" aria-label="Найти получателя HR-уведомлений">
          <div class="people">
            <label v-for="person in people" :key="person.id" class="check"><input v-model="form.hr_user_ids" type="checkbox" :value="person.id">{{ person.name }}</label>
          </div>
        </fieldset>
        <p class="hint">Доступ к настройкам выдаётся отдельно правом «Настройка программы рекомендаций». Права «Управление пользователями» и «Оформление премий за рекомендации» также открывают журнал выплат.</p>
      </section>
      <ul v-if="Object.keys(errors).length" class="auth-alert"><li v-for="(messages, field) in errors" :key="field">{{ messages[0] }}</li></ul>
      <button class="button-primary" :disabled="busy">{{ busy ? 'Сохраняем…' : 'Сохранить настройки' }}</button>
    </form>
  </section>
</template>

<style scoped>
.referral-settings { max-width: 62rem; }
h1 { font-size: 1.5rem; } h2 { font-size: 1.1rem; margin: 0; }
form, .block { display: grid; gap: 1rem; }
.block { padding: 1.25rem; }
.grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr)); gap: 1rem; }
label { display: grid; gap: .45rem; }
input:not([type=checkbox]), select, textarea { width: 100%; box-sizing: border-box; padding: .65rem; font: inherit; border: 1px solid var(--color-border); border-radius: var(--radius); background: var(--color-surface); color: var(--color-text); }
.check { display: flex; align-items: center; gap: .6rem; padding: .3rem 0; }
.hint { color: var(--color-text-muted); font-size: .9rem; line-height: 1.6; margin: 0; }
fieldset { border: 1px solid var(--color-border); border-radius: var(--radius); padding: 1rem; }
.people { max-height: 18rem; overflow: auto; margin-top: .5rem; }
.selected { display: flex; flex-wrap: wrap; gap: .4rem; margin-bottom: .75rem; }
.preview { padding: 1rem; border-left: 3px solid var(--color-accent); margin: 0; line-height: 1.6; }
button { justify-self: start; }
</style>
