<script setup lang="ts">
import { ApiValidationError, messageFromError } from '~/composables/useAuth'
import { suggestionSize } from '~/types/suggestions'
definePageMeta({ middleware: 'auth' })
useHead({ title: 'Оставить предложение' })
const { user, clearSession } = useAuth()
const api = useSuggestionsApi()
const draft = useState<{ body: string, files: File[], token: string }>(`suggestion.draft.${user.value?.id}`, () => ({ body: '', files: [], token: '' }))
const busy = ref(false)
const progress = ref(0)
const error = ref('')
const errors = ref<Record<string, string[]>>({})
const previews = ref<string[]>([])
const copyNotice = ref('')
watch(() => draft.value.files, files => {
  previews.value.forEach(url => { if (url) URL.revokeObjectURL(url) })
  previews.value = files.map(file => file.type.startsWith('image/') ? URL.createObjectURL(file) : '')
}, { immediate: true })
onBeforeUnmount(() => previews.value.forEach(url => { if (url) URL.revokeObjectURL(url) }))
function pick(event: Event) {
  const input = event.target as HTMLInputElement
  const added = Array.from(input.files ?? [])
  input.value = ''
  error.value = ''
  const files = [...draft.value.files]
  for (const file of added) {
    if (!files.some(item => item.name === file.name && item.size === file.size && item.lastModified === file.lastModified)) files.push(file)
  }
  if (files.length > 8) { error.value = 'Можно приложить не больше восьми файлов.'; return }
  if (files.some(file => file.size > 10 * 1024 * 1024)) { error.value = 'Размер одного файла — не больше 10 МБ.'; return }
  if (files.reduce((size, file) => size + file.size, 0) > 30 * 1024 * 1024) { error.value = 'Общий размер вложений — не больше 30 МБ.'; return }
  draft.value.files = files
}
async function copy() {
  try { await navigator.clipboard.writeText(`${window.location.origin}/suggestions/new`); copyNotice.value = 'Ссылка скопирована' }
  catch { copyNotice.value = `Ссылка: ${window.location.origin}/suggestions/new` }
}
async function submit() {
  if (busy.value) return
  busy.value = true; error.value = ''; errors.value = {}; progress.value = 0
  if (!draft.value.token) draft.value.token = crypto.randomUUID()
  const form = new FormData()
  form.append('body', draft.value.body)
  form.append('client_token', draft.value.token)
  draft.value.files.forEach(file => form.append('attachments[]', file))
  try {
    const result = await api.submit(form, { onProgress: value => { progress.value = value.percent } })
    draft.value = { body: '', files: [], token: '' }
    refreshNuxtData('suggestions.summary')
    await navigateTo(`/suggestions/${result.data.id}?sent=1`)
  }
  catch (caught) {
    const failure = caught as { status?: number, response?: { status?: number } }
    if ([401, 419].includes(failure.status ?? failure.response?.status ?? 0)) {
      clearSession()
      await navigateTo({ path: '/login', query: { redirect: '/suggestions/new' } })
      return
    }
    if (caught instanceof ApiValidationError) errors.value = caught.errors
    error.value = messageFromError(caught, 'Не удалось отправить предложение. Текст и вложения сохранены в форме — попробуйте ещё раз.')
  }
  finally { busy.value = false }
}
</script>

<template>
  <section class="suggestion-form">
    <NuxtLink to="/" class="back">← На главную</NuxtLink>
    <header><span class="eyebrow">Голос команды</span><h1>Что можно сделать лучше?</h1><p>Расскажите о своей идее, неудобстве или предложите решение. Даже небольшое изменение может помочь всей команде.</p></header>
    <form class="card form" @submit.prevent="submit">
      <div class="form__top"><h2>Ваше предложение</h2><button type="button" class="button-ghost" @click="copy">Скопировать ссылку на форму</button></div>
      <p v-if="copyNotice" class="hint" role="status">{{ copyNotice }}</p>
      <label for="suggestion-body">Расскажите подробнее</label>
      <textarea id="suggestion-body" v-model="draft.body" :disabled="busy" rows="12" maxlength="50000" required placeholder="Что вы предлагаете изменить? Как это поможет в работе? Можно написать в свободной форме." :aria-invalid="!!errors.body" />
      <div class="text-meta"><span>Предложение увидят только сотрудники, которые их рассматривают.</span><span>{{ draft.body.length.toLocaleString('ru-RU') }} / 50 000</span></div>
      <p v-if="errors.body" class="field-error">{{ errors.body[0] }}</p>
      <div class="upload">
        <label class="upload__button"><input type="file" multiple accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.odt,.ods" :disabled="busy" @change="pick"><span>＋ Прикрепить изображения или файлы</span></label>
        <p>До 8 файлов: изображения, PDF, документы, таблицы и презентации. До 10 МБ каждый, всего до 30 МБ.</p>
      </div>
      <ul v-if="draft.files.length" class="file-list">
        <li v-for="(file, index) in draft.files" :key="`${file.name}-${index}`"><img v-if="previews[index]" :src="previews[index]" :alt="file.name"><span class="file-info"><strong>{{ file.name }}</strong><small>{{ suggestionSize(file.size) }}</small></span><button type="button" class="button-ghost" :disabled="busy" :aria-label="`Убрать ${file.name}`" @click="draft.files = draft.files.filter((_, position) => position !== index)">×</button></li>
      </ul>
      <div v-if="error || Object.keys(errors).length" class="auth-alert" role="alert"><p v-if="error">{{ error }}</p><p v-for="(messages, field) in errors" :key="field">{{ messages[0] }}</p></div>
      <div class="form__bottom"><button class="button-primary" :disabled="busy || !draft.body.trim()">{{ busy ? `Отправляем… ${Math.round(progress)} %` : 'Отправить предложение' }} <span v-if="!busy" aria-hidden="true">↗</span></button><NuxtLink to="/suggestions">Мои предложения и ответы</NuxtLink></div>
      <p class="hint">Отправляем от вашего имени. Ответ появится в «Моих предложениях», а уведомление придёт в мессенджер.</p>
    </form>
  </section>
</template>

<style scoped>
.suggestion-form { max-width: 56rem; margin: 0 auto; }.back { color: var(--color-text-muted); text-decoration: none; font-size: .9rem; }
header { margin: 2rem 0 1.5rem; }.eyebrow { font-size: .75rem; text-transform: uppercase; letter-spacing: .1em; color: var(--color-accent); }h1 { margin: .6rem 0 .8rem; font-size: clamp(1.8rem, 4vw, 2.5rem); font-weight: 500; letter-spacing: -.04em; line-height: 1.12; }header p { color: var(--color-text-muted); max-width: 40rem; line-height: 1.65; }
.form { padding: clamp(1rem, 3vw, 2rem); display: grid; gap: .8rem; }.form__top, .form__bottom { display: flex; align-items: center; justify-content: space-between; gap: .8rem; flex-wrap: wrap; }.form__top h2 { font-size: 1.1rem; margin: 0; }.form__top { margin-bottom: .7rem; }
textarea { resize: vertical; min-height: 15rem; padding: 1rem; background: var(--color-surface); color: var(--color-text); border: 1px solid var(--color-border); border-radius: var(--radius); font: inherit; line-height: 1.65; width: 100%; box-sizing: border-box; }textarea:focus { outline: 2px solid var(--color-accent); outline-offset: 2px; }
.text-meta { display: flex; justify-content: space-between; flex-wrap: wrap; gap: .5rem; color: var(--color-text-muted); font-size: .75rem; }.upload { margin: .5rem 0; border: 1px dashed var(--color-border); border-radius: var(--radius); padding: 1rem; }.upload__button { display: inline-flex; align-items: center; gap: .5rem; cursor: pointer; font-size: .9rem; }.upload input { width: 1px; height: 1px; position: absolute; opacity: 0; }.upload__button:focus-within { outline: 2px solid var(--color-accent); outline-offset: 4px; }.upload p, .hint { margin: .5rem 0 0; color: var(--color-text-muted); font-size: .8rem; line-height: 1.6; }
.file-list { padding: 0; margin: 0; list-style: none; display: grid; gap: .5rem; }.file-list li { display: flex; align-items: center; gap: .7rem; padding: .6rem .8rem; border: 1px solid var(--color-border); border-radius: var(--radius); min-width: 0; }.file-list img { width: 3rem; height: 3rem; object-fit: cover; border-radius: .5rem; }.file-info { flex: 1; min-width: 0; display: grid; gap: .2rem; }.file-info strong { overflow-wrap: anywhere; font-weight: 500; font-size: .85rem; }small { color: var(--color-text-muted); }.form__bottom { margin-top: .5rem; }.form__bottom a { font-size: .85rem; color: var(--color-text-muted); }.form__bottom button { gap: 1rem; }
</style>
