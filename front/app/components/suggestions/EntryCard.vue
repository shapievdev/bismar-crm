<script setup lang="ts">
const { can } = useAuth()
const api = useSuggestionsApi()
const { data } = await useAsyncData('suggestions.summary', api.summary)
const copyNotice = ref('')
async function copy() {
  try { await navigator.clipboard.writeText(`${window.location.origin}/suggestions/new`); copyNotice.value = 'Ссылка скопирована' }
  catch { copyNotice.value = `Ссылка на форму: ${window.location.origin}/suggestions/new` }
}
</script>

<template>
  <article class="idea-entry" aria-labelledby="idea-entry-title">
    <div class="idea-entry__top">
      <span class="idea-entry__eyebrow"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18h6m-5 3h4M8.1 14.5a6 6 0 1 1 7.8 0c-.9.8-.9 1.5-.9 2.5H9c0-1 0-1.7-.9-2.5Z" /></svg> Голос команды</span>
      <button type="button" class="idea-entry__copy" title="Скопировать ссылку на форму" aria-label="Скопировать ссылку на форму" @click="copy">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2" /><path d="M15 9V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h3" /></svg>
      </button>
    </div>
    <div class="idea-entry__content">
      <h2 id="idea-entry-title">Есть идея?</h2>
      <p>Расскажите, что улучшить. Мы прочитаем и ответим.</p>
    </div>
    <div class="idea-entry__actions">
      <NuxtLink to="/suggestions/new" class="button-primary">Оставить предложение <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m7 17 10-10M7 7h10v10" /></svg></NuxtLink>
      <NuxtLink to="/suggestions" class="idea-entry__secondary">Мои предложения и ответы <span v-if="data?.data.unread_replies" class="idea-entry__count">{{ data.data.unread_replies }}</span></NuxtLink>
    </div>
    <div v-if="can('suggestions.review') || copyNotice" class="idea-entry__bottom">
      <NuxtLink v-if="can('suggestions.review')" to="/suggestions/inbox">Входящие предложения <span v-if="data?.data.new_suggestions">· {{ data.data.new_suggestions }}</span> <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m-5-5 5 5-5 5" /></svg></NuxtLink>
      <span v-if="copyNotice" role="status">{{ copyNotice }}</span>
    </div>
  </article>
</template>

<style scoped>
.idea-entry { overflow: hidden; display: flex; flex-direction: column; gap: .65rem; padding: 1rem 1.15rem; border-radius: var(--radius); background: radial-gradient(ellipse at 100% 0%, color-mix(in srgb, var(--color-accent) 32%, transparent), transparent 65%), #1d272e; color: #fff; box-shadow: 0 6px 16px #1720260c; min-width: 0; }
.idea-entry svg { display: block; flex-shrink: 0; width: 1rem; height: 1rem; }
.idea-entry__top { display: flex; align-items: center; justify-content: space-between; gap: .75rem; }
.idea-entry__eyebrow { display: inline-flex; align-items: center; gap: .45rem; color: #ffffffb3; font-size: .65rem; letter-spacing: .06em; text-transform: uppercase; }
.idea-entry__eyebrow svg { color: #ffffffb3; }
.idea-entry__copy { display: grid; place-items: center; flex-shrink: 0; width: 1.75rem; height: 1.75rem; padding: 0; border-radius: 50%; border: 1px solid #ffffff26; color: #ffffffa6; background: transparent; cursor: pointer; }
.idea-entry__copy:hover { color: #fff; background: #ffffff15; }
h2 { margin: 0 0 .35rem; font-size: 1.2rem; line-height: 1.2; font-weight: 500; letter-spacing: -.025em; }
p { margin: 0; color: #ffffffb3; font-size: .8rem; line-height: 1.45; }
.idea-entry__actions { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem .8rem; }
.idea-entry__actions > a { text-decoration: none; font-size: .75rem; }
.idea-entry__actions .button-primary { display: inline-flex; align-items: center; justify-content: center; gap: .65rem; padding: .5rem .85rem; background: #fff; color: #1d272e; border-color: #fff; }
.idea-entry__actions .button-primary:hover { background: #edf1f2; }
.idea-entry__secondary { display: inline-flex; gap: .4rem; align-items: center; color: #fff; text-underline-offset: .25rem; }
.idea-entry__secondary:hover { text-decoration: underline; }
.idea-entry__count { min-width: 1.2rem; padding: .1rem .25rem; border-radius: 1rem; background: #fff; color: #1d272e; font-size: .7rem; text-align: center; }
.idea-entry__bottom { display: grid; gap: .4rem; padding-top: .5rem; border-top: 1px solid #ffffff20; font-size: .7rem; color: #ffffffa6; overflow-wrap: anywhere; }
.idea-entry__bottom a { display: inline-flex; align-items: center; justify-self: start; gap: .4rem; color: inherit; text-decoration: none; }
.idea-entry__bottom a:hover { color: #fff; }
</style>
