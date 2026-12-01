<script setup lang="ts">
import { suggestionStatuses, suggestionDate } from '~/types/suggestions'
const props = withDefaults(defineProps<{ inbox?: boolean }>(), { inbox: false })
const { can } = useAuth()
const api = useSuggestionsApi()
const status = ref('')
const search = ref('')
const appliedSearch = ref('')
const page = ref(1)
const { data, error, pending, refresh } = await useAsyncData(`suggestions.list.${props.inbox ? 'inbox' : 'mine'}`, () => api.list(props.inbox, { status: status.value || undefined, search: appliedSearch.value || undefined, page: page.value }), { watch: [status, appliedSearch, page] })
watch([status, appliedSearch], () => { page.value = 1 })
</script>

<template>
  <section class="suggestions-list">
    <NuxtLink to="/" class="back">← На главную</NuxtLink>
    <header class="head"><div><span class="eyebrow">Голос команды</span><h1>{{ inbox ? 'Предложения сотрудников' : 'Мои предложения и ответы' }}</h1><p>{{ inbox ? 'Читайте идеи команды, отвечайте и отмечайте результаты рассмотрения.' : 'Здесь сохраняются ваши идеи, статусы рассмотрения и ответы.' }}</p></div><NuxtLink to="/suggestions/new" class="button-primary">Оставить предложение ↗</NuxtLink></header>
    <div class="views"><NuxtLink v-if="inbox" to="/suggestions" class="button-secondary">Мои предложения</NuxtLink><NuxtLink v-else-if="can('suggestions.review')" to="/suggestions/inbox" class="button-secondary">Входящие предложения</NuxtLink></div>
    <form class="filters" @submit.prevent="appliedSearch = search.trim()"><label>Статус<select v-model="status"><option value="">Все статусы</option><option v-for="(label, value) in suggestionStatuses" :key="value" :value="value">{{ label }}</option></select></label><label>Поиск<input v-model="search" type="search" :placeholder="inbox ? 'Текст предложения или имя сотрудника' : 'Текст предложения'"></label><button class="button-secondary">Найти</button><button type="button" class="button-ghost" @click="refresh()">Обновить</button></form>
    <p v-if="error" class="auth-alert" role="alert">Не удалось загрузить предложения. Попробуйте обновить список.</p>
    <p v-else-if="pending && !data" class="muted" role="status">Загружаем предложения…</p>
    <div v-else-if="!data?.data.length" class="card empty"><h2>{{ inbox ? 'Пока нет предложений' : 'Ваша первая идея — впереди' }}</h2><p>{{ inbox ? 'Новые обращения сотрудников появятся здесь.' : 'Расскажите, что можно улучшить. Ответ будет ждать вас здесь.' }}</p><NuxtLink v-if="!inbox" to="/suggestions/new" class="button-secondary">Оставить предложение</NuxtLink></div>
    <div v-else class="items">
      <NuxtLink v-for="item in data.data" :key="item.id" :to="`/suggestions/${item.id}`" class="card suggestion" :class="{ 'suggestion--unread': item.has_unread_reply }">
        <div class="suggestion__top"><span class="status" :class="`status--${item.status}`">{{ item.status_label }}</span><span v-if="item.has_unread_reply" class="unread">Есть ответ</span><time :datetime="item.created_at">{{ suggestionDate(item.created_at) }}</time></div>
        <h2>Предложение №{{ item.id }}</h2><p class="excerpt">{{ item.excerpt }}</p>
        <div class="suggestion__bottom"><span v-if="inbox">{{ item.author?.name ?? 'Сотрудник недоступен' }}</span><span v-if="item.attachments_count">Вложений: {{ item.attachments_count }}</span><span>{{ item.replies_count ? `Обновлений: ${item.replies_count}` : 'Ожидает рассмотрения' }}</span><span class="arrow" aria-hidden="true">↗</span></div>
      </NuxtLink>
    </div>
    <nav v-if="data && data.meta.last_page > 1" class="pagination" aria-label="Страницы предложений"><button type="button" class="button-secondary" :disabled="page === 1" @click="page--">Назад</button><span>{{ page }} / {{ data.meta.last_page }}</span><button type="button" class="button-secondary" :disabled="page === data.meta.last_page" @click="page++">Далее</button></nav>
  </section>
</template>

<style scoped>
.suggestions-list { max-width: 70rem; margin: 0 auto; }.back { color: var(--color-text-muted); text-decoration: none; font-size: .9rem; }.head { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; margin: 1.5rem 0 1rem; }.eyebrow { color: var(--color-accent); text-transform: uppercase; letter-spacing: .1em; font-size: .75rem; }h1 { font-weight: 500; font-size: clamp(1.6rem, 3vw, 2.2rem); letter-spacing: -.03em; margin: .45rem 0; }.head p, .muted { color: var(--color-text-muted); line-height: 1.6; }.head p { margin: .4rem 0; }.views { display: flex; gap: .75rem; }.filters { display: flex; flex-wrap: wrap; align-items: end; gap: .6rem; margin: 1.5rem 0; }label { display: grid; gap: .4rem; font-size: .8rem; }input, select { font: inherit; padding: .6rem .8rem; border: 1px solid var(--color-border); border-radius: var(--radius); background: var(--color-surface); color: var(--color-text); }input { min-width: min(20rem, 65vw); }.items { display: grid; gap: .8rem; }.suggestion { display: grid; gap: .8rem; padding: 1.25rem 1.5rem; color: inherit; text-decoration: none; border: 1px solid transparent; }.suggestion:hover { border-color: var(--color-border); }.suggestion--unread { border-left: 3px solid var(--color-accent); }.suggestion__top, .suggestion__bottom { display: flex; align-items: center; gap: .75rem; flex-wrap: wrap; }.suggestion__top time { margin-left: auto; font-size: .75rem; color: var(--color-text-muted); }h2 { margin: 0; font-size: 1.05rem; font-weight: 500; }.excerpt { margin: 0; color: var(--color-text-muted); white-space: pre-wrap; overflow-wrap: anywhere; line-height: 1.6; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }.suggestion__bottom { color: var(--color-text-muted); font-size: .8rem; }.arrow { margin-left: auto; font-size: 1.2rem; }.status { padding: .25rem .6rem; border-radius: var(--radius-pill); font-size: .75rem; background: var(--color-surface); border: 1px solid var(--color-border); }.status--accepted { color: var(--color-success); }.unread { color: var(--color-accent); font-size: .75rem; }.empty { padding: 2rem; text-align: center; }.empty p { color: var(--color-text-muted); }.pagination { display: flex; align-items: center; gap: 1rem; margin: 1rem 0; }
</style>
