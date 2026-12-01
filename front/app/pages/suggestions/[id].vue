<script setup lang="ts">
import { messageFromError } from '~/composables/useAuth'
import { suggestionStatuses, suggestionDate, suggestionSize, type SuggestionStatus } from '~/types/suggestions'
definePageMeta({ middleware: 'auth' })
const route = useRoute()
const id = computed(() => Number(route.params.id))
const { can } = useAuth()
const api = useSuggestionsApi()
const { data, error: loadError } = await useAsyncData(() => `suggestions.detail.${id.value}`, () => api.show(id.value))
if (loadError.value) throw createError({ statusCode: loadError.value.statusCode ?? 404, statusMessage: 'Предложение недоступно' })
const item = computed(() => data.value?.data)
useHead(() => ({ title: `Предложение №${id.value}` }))
const status = ref<SuggestionStatus>(item.value?.status ?? 'new')
const reply = ref('')
const token = ref('')
const busy = ref(false)
const error = ref('')
const saved = ref(false)
onMounted(() => { void refreshNuxtData('suggestions.summary') })
async function save() {
  if (busy.value) return
  busy.value = true; error.value = ''; saved.value = false
  if (!token.value) token.value = crypto.randomUUID()
  try {
    data.value = await api.review(id.value, { status: status.value, reply: reply.value.trim() || null, client_token: token.value })
    reply.value = ''; token.value = ''; saved.value = true
    void refreshNuxtData('suggestions.summary')
  }
  catch (caught) { error.value = messageFromError(caught, 'Не удалось сохранить ответ. Попробуйте ещё раз.') }
  finally { busy.value = false }
}
</script>

<template>
  <section v-if="item" class="suggestion-detail">
    <NuxtLink :to="can('suggestions.review') ? '/suggestions/inbox' : '/suggestions'" class="back">← {{ can('suggestions.review') ? 'Все предложения' : 'Мои предложения и ответы' }}</NuxtLink>
    <p v-if="route.query.sent === '1'" class="success" role="status">Предложение отправлено. Спасибо, что помогаете сделать компанию лучше! Ответ появится на этой странице.</p>
    <header><span class="eyebrow">Голос команды</span><div class="title"><h1>Предложение №{{ item.id }}</h1><span class="status">{{ item.status_label }}</span></div><p>{{ item.author?.name ?? 'Сотрудник недоступен' }} <span aria-hidden="true">·</span> {{ suggestionDate(item.created_at) }}</p></header>
    <article class="card original"><h2 class="visually-hidden">Текст предложения</h2><p class="long-text">{{ item.body }}</p>
      <div v-if="item.attachments?.length" class="attachments"><h3>Вложения <span>{{ item.attachments.length }}</span></h3><div class="attachment-grid"><a v-for="file in item.attachments" :key="file.id" :href="file.url" target="_blank" rel="noopener noreferrer" class="attachment"><img v-if="file.is_image" :src="file.url" :alt="file.name" loading="lazy"><div v-else class="file-icon" aria-hidden="true">↗</div><span class="file-name">{{ file.name }}</span><small>{{ suggestionSize(file.size) }} · Открыть ↗</small></a></div></div>
    </article>
    <section class="responses"><h2>Рассмотрение и ответы</h2><p v-if="!item.replies?.length" class="muted">Предложение получено. Когда появится ответ, мы сообщим в мессенджере.</p><article v-for="response in item.replies" :key="response.id" class="card response"><header><strong>{{ response.author?.name ?? 'Сотрудник недоступен' }}</strong><time :datetime="response.created_at">{{ suggestionDate(response.created_at) }}</time></header><span class="response-status">{{ response.status_label }}</span><p v-if="response.body" class="long-text">{{ response.body }}</p></article></section>
    <form v-if="can('suggestions.review')" class="card review-form" @submit.prevent="save"><h2>Ответить сотруднику</h2><label for="review-status">Результат рассмотрения</label><select id="review-status" v-model="status" :disabled="busy"><option v-for="(label, value) in suggestionStatuses" :key="value" :value="value">{{ label }}</option></select><label for="suggestion-reply">Ответ</label><textarea id="suggestion-reply" v-model="reply" rows="6" maxlength="20000" :disabled="busy" placeholder="Поблагодарите за идею, расскажите о решении или следующих шагах." /><p class="muted">Ответ и изменение статуса увидит автор. Ему придёт системное уведомление.</p><p v-if="error" class="auth-alert" role="alert">{{ error }}</p><p v-if="saved" class="success" role="status">Изменения сохранены.</p><button class="button-primary" :disabled="busy || (!reply.trim() && status === item.status)">{{ busy ? 'Сохраняем…' : reply.trim() ? 'Отправить ответ' : 'Сохранить статус' }}</button></form>
  </section>
</template>

<style scoped>
.suggestion-detail { max-width: 56rem; margin: 0 auto; }.back { color: var(--color-text-muted); text-decoration: none; font-size: .9rem; }.suggestion-detail > header { margin: 1.8rem 0 1.2rem; }.eyebrow { font-size: .75rem; text-transform: uppercase; letter-spacing: .1em; color: var(--color-accent); }.title { display: flex; align-items: center; gap: 1rem; flex-wrap: wrap; }h1 { font-size: clamp(1.6rem, 3vw, 2.1rem); font-weight: 500; letter-spacing: -.03em; margin: .5rem 0; }header p { color: var(--color-text-muted); margin: .3rem 0; font-size: .85rem; }.status, .response-status { font-size: .75rem; padding: .25rem .65rem; border: 1px solid var(--color-border); border-radius: var(--radius-pill); }.original, .response, .review-form { padding: clamp(1.1rem, 3vw, 1.8rem); }.long-text { white-space: pre-wrap; overflow-wrap: anywhere; line-height: 1.75; margin: 0; }.attachments { margin-top: 1.5rem; border-top: 1px solid var(--color-border); padding-top: 1rem; }h3 { font-size: .85rem; font-weight: 500; }h3 span { color: var(--color-text-muted); margin-left: .5rem; }.attachment-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(9rem, 1fr)); gap: .7rem; }.attachment { display: grid; gap: .4rem; min-width: 0; padding: .7rem; border: 1px solid var(--color-border); border-radius: var(--radius); color: inherit; text-decoration: none; }.attachment img { width: 100%; height: 8rem; object-fit: cover; border-radius: .5rem; }.file-icon { display: grid; place-items: center; min-height: 4rem; color: var(--color-accent); font-size: 2rem; }.file-name { font-size: .8rem; overflow-wrap: anywhere; }small { color: var(--color-text-muted); font-size: .7rem; }.responses { margin: 2rem 0; }h2 { font-size: 1.1rem; font-weight: 500; margin: 0 0 1rem; }.response { margin: .75rem 0; display: grid; gap: 1rem; }.response header { display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap; font-size: .85rem; }.response time { color: var(--color-text-muted); font-size: .75rem; }.response-status { justify-self: start; }.review-form { display: grid; gap: .75rem; }.review-form h2 { margin: 0 0 .4rem; }label { font-size: .85rem; }select, textarea { font: inherit; padding: .75rem; color: var(--color-text); background: var(--color-surface); border: 1px solid var(--color-border); border-radius: var(--radius); }textarea { line-height: 1.65; resize: vertical; }.review-form button { justify-self: start; }.muted { color: var(--color-text-muted); font-size: .85rem; line-height: 1.6; margin: 0; }.success { border-left: 3px solid var(--color-success); background: var(--color-surface); padding: 1rem 1.25rem; border-radius: var(--radius); line-height: 1.6; font-size: .9rem; }.visually-hidden { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0,0,0,0); }
</style>
