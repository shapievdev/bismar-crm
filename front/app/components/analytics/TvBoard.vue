<script setup lang="ts">
import type { TvMetric } from '~/types/tv'
function available(metrics: TvMetric[]) { return metrics.filter(metric => metric.value !== null) }
const props = defineProps<{ standalone?: boolean }>()
const { month, data, loading, error, refresh } = useTvBoard()
const slides = ['Компания', 'Розница', 'Корпоративный отдел', 'Опт']
const slide = ref(0)
const paused = ref(false)
const remaining = ref(20)
const screen = useTemplateRef<HTMLElement>('screen')
const fullScreen = ref(false)
const screenError = ref('')
let nextAt = 0
let tick: ReturnType<typeof setInterval> | undefined
const { can } = useAuth()
const months = computed(() => {
  const date = new Date()
  return Array.from({ length: 24 }, (_, index) => {
    const item = new Date(date.getFullYear(), date.getMonth() - index, 1)
    return { value: `${item.getFullYear()}-${String(item.getMonth() + 1).padStart(2, '0')}`, label: item.toLocaleDateString('ru-RU', { month: 'long', year: 'numeric' }) }
  })
})
function resetClock() { nextAt = Date.now() + 20000; remaining.value = 20 }
function choose(index: number) { slide.value = (index + 4) % 4; resetClock() }
function togglePause() { paused.value = !paused.value; resetClock() }
function updateClock() {
  if (paused.value) return
  const now = Date.now()
  if (now >= nextAt) {
    const steps = Math.floor((now - nextAt) / 20000) + 1
    slide.value = (slide.value + steps) % 4
    nextAt += steps * 20000
  }
  remaining.value = Math.max(0, Math.ceil((nextAt - now) / 1000))
}
function key(event: KeyboardEvent) {
  const target = event.target as HTMLElement | null
  if (target?.closest('input,select,textarea,button,a,[role="combobox"],[contenteditable="true"]') || event.altKey || event.ctrlKey || event.metaKey) return
  if (event.key === 'ArrowRight') { event.preventDefault(); choose(slide.value + 1) }
  if (event.key === 'ArrowLeft') { event.preventDefault(); choose(slide.value - 1) }
  if (event.code === 'Space') { event.preventDefault(); togglePause() }
}
async function fullscreen() {
  screenError.value = ''
  try {
    if (document.fullscreenElement) await document.exitFullscreen()
    else if (screen.value?.requestFullscreen) await screen.value.requestFullscreen()
    else screenError.value = 'Полноэкранный режим недоступен в этом браузере. Откройте ТВ-режим в отдельной вкладке.'
  }
  catch { screenError.value = 'Браузер не разрешил полноэкранный режим. Можно открыть ТВ-режим отдельно.' }
}
function fullscreenChanged() { fullScreen.value = !!document.fullscreenElement }
function time(value: string | null | undefined) {
  if (!value) return 'нет данных'
  return new Date(value.includes('T') ? value : `${value.replace(' ', 'T')}+03:00`).toLocaleString('ru-RU', { timeZone: 'Europe/Moscow', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })
}
onMounted(() => {
  resetClock()
  tick = setInterval(updateClock, 500)
  document.addEventListener('keydown', key)
  document.addEventListener('fullscreenchange', fullscreenChanged)
})
onBeforeUnmount(() => {
  clearInterval(tick)
  document.removeEventListener('keydown', key)
  document.removeEventListener('fullscreenchange', fullscreenChanged)
})
</script>
<template>
  <div ref="screen" class="tv-board" :class="{ 'tv-board--standalone': props.standalone || fullScreen }">
    <header class="board-head">
      <div><p class="eyebrow">BISMAR · КОМАНДНЫЙ РЕЗУЛЬТАТ</p><h1>Битва отделов</h1></div>
      <div class="controls">
        <UiSelect v-model="month" :options="months" auto aria-label="Месяц ТВ-экрана" />
        <button type="button" class="button-secondary" :disabled="loading" @click="refresh">{{ loading ? 'Обновляем…' : 'Обновить' }}</button>
        <NuxtLink v-if="!props.standalone" to="/analytics/tv" class="button-secondary">ТВ-режим</NuxtLink>
        <NuxtLink v-else-if="can('analytics.view')" to="/analytics/race" class="button-secondary">В CRM</NuxtLink>
        <button type="button" class="button-secondary" @click="fullscreen">{{ fullScreen ? 'Выйти из полного экрана' : 'На весь экран' }}</button>
      </div>
    </header>
    <p v-if="screenError" class="warning" role="status">{{ screenError }}</p>
    <div v-if="data" class="channel-strip" aria-label="Выполнение плана месяца по каналам">
      <div v-for="channel in data.channels" :key="channel.id" class="channel">
        <span>{{ channel.label }}</span><strong>{{ channel.completion === null ? '—' : `${channel.completion}%` }}</strong>
        <small>{{ channel.completion === null ? 'Показатель не подключён' : 'План месяца' }}</small>
        <div class="channel__line"><span :style="{ width: `${Math.max(0, Math.min(100, channel.completion ?? 0))}%` }" /></div>
      </div>
    </div>
    <nav class="slide-nav" aria-label="Слайды ТВ-экрана">
      <div class="tabs"><button v-for="(label,index) in slides" :key="label" type="button" :aria-current="slide === index ? 'step' : undefined" :class="{ active: slide === index }" @click="choose(index)"><span>{{ index + 1 }}</span>{{ label }}</button></div>
      <button type="button" class="rotation" :aria-pressed="paused" @click="togglePause">{{ paused ? '▶ Продолжить' : `Ⅱ Пауза · ${remaining} с` }}</button>
    </nav>
    <div class="rotation-progress" aria-hidden="true"><span :style="{ width: `${(20 - remaining) * 5}%` }" /></div>
    <p v-if="error" role="alert" class="warning warning--error">{{ error }}<span v-if="data"> На экране предыдущий ответ от {{ time(data.generated_at) }}.</span></p>
    <p v-if="data?.freshness.stale" role="status" class="warning">Данные источника устарели или время загрузки неизвестно. Последняя загрузка: {{ time(data.freshness.loaded_at) }}.</p>
    <p v-if="!data && loading" class="initial" role="status">Подключаем показатели…</p>
    <p v-if="data" class="calculation-note">{{ slide === 3 ? 'Опт: фактические отгрузки по заказам ответственных из папки «ОПТ-отдел» в 1С.' : 'Предварительный расчёт: канал по папке клиента в 1С. Требуется сверка.' }}</p>
    <main v-if="data" class="slide" :class="{ 'slide--retail': slide === 1 }" :aria-label="slides[slide]">
      <template v-if="slide === 0">
        <div class="slide-title"><div><p class="eyebrow">01 / КОМПАНИЯ</p><h2>Три канала. Одна цель.</h2></div><p>Места определяет выполнение плана</p></div>
        <div class="metrics metrics--company"><AnalyticsTvMetric v-for="metric in available(data.company.metrics)" :key="metric.code" :metric="metric" /></div>
        <AnalyticsTvMissing :metrics="data.company.metrics" />
      </template>
      <template v-else-if="slide === 1">
        <div class="slide-title"><div><p class="eyebrow">02 / РОЗНИЦА</p><h2>Каждый чек — шаг к цели</h2></div><p>Сравнение с прошлой неделей — на то же время</p></div>
        <div class="metrics"><AnalyticsTvMetric v-for="metric in available(data.retail.metrics)" :key="metric.code" :metric="metric" /></div>
        <AnalyticsTvMissing :metrics="data.retail.metrics" />
        <div class="rankings">
          <AnalyticsTvRanking title="Отделы зала · план дня" :entries="data.retail.departments" ranked month empty="Нет подтверждённых планов отделов." />
          <AnalyticsTvRanking title="Консультанты · топ-10 месяца" :entries="data.retail.consultants" ranked empty="Нет личных планов, однозначно сопоставленных с действующими сотрудниками." />
        </div>
        <div class="metrics"><AnalyticsTvMetric v-for="metric in data.retail.records" :key="metric.code" :metric="metric" /></div>
      </template>
      <template v-else-if="slide === 2">
        <div class="slide-title"><div><p class="eyebrow">03 / КОРПОРАТИВНЫЙ ОТДЕЛ</p><h2>Большие сделки. Общий результат.</h2></div><p>Месячный план · АМ и хантеры отдельно</p></div>
        <div class="metrics metrics--company"><AnalyticsTvMetric v-for="metric in available(data.corp.metrics)" :key="metric.code" :metric="metric" /></div>
        <AnalyticsTvMissing :metrics="data.corp.metrics" />
        <AnalyticsTvRanking title="АМ · личный план оплат (К6)" :entries="data.corp.managers" empty="Нет подтверждённых АМ с личным планом оплат. Рейтинг продаж К5 появится после подключения его плана и факта." />
        <p class="footnote">Планы отдельных АМ не складываются вместо утверждённого плана канала. Показатель оплат не используется как рейтинг продаж.</p>
      </template>
      <template v-else>
        <div class="slide-title"><div><p class="eyebrow">04 / ОПТ</p><h2>Сильные команды. Сильный опт.</h2></div><p>Супервайзеры и торговые представители</p></div>
        <section v-if="data.opt.source?.available" class="source-ready">
          <h3>Источник опта подключён</h3>
          <p>Действующие записи папки «{{ data.opt.source.folder }}» в 1С и заказы покупателей, где они ответственные.</p>
          <p>Факт для выполнения плана — проведённые реализации по этим заказам, за вычетом связанных возвратов. Учитывается дата реализации, а не дата создания заказа.</p>
          <p>{{ !data.opt.source.shipments_available ? 'Источник отгрузок временно недоступен.' : data.opt.source.has_shipments ? 'Отгрузки за выбранный месяц найдены.' : 'Связанных отгрузок за выбранный месяц пока нет.' }} Процент выполнения появится после подключения утверждённого плана.</p>
          <p>Возвраты без связи с заказом пока не распределяются между каналами.</p>
          <p>Загрузка отгрузок: {{ data.opt.source.shipments_loaded_at ? time(data.opt.source.shipments_loaded_at) : 'время загрузки неизвестно' }} · заказы: {{ time(data.opt.source.loaded_at) }}.</p>
          <p>Служебные учётные записи учитываются в опте, но не выдаются за имена сотрудников.</p>
          <details><summary>Сотрудники опта из 1С</summary><div class="source-people"><span v-for="(name,index) in data.opt.source.people" :key="index">{{ name }}</span></div></details>
        </section>
        <div class="metrics metrics--company"><AnalyticsTvMetric v-for="metric in available(data.opt.metrics)" :key="metric.code" :metric="metric" /></div>
        <AnalyticsTvMissing :metrics="data.opt.metrics" />
        <div class="rankings"><AnalyticsTvRanking title="Команды · план месяца (О4)" :entries="data.opt.teams" ranked empty="Не подключены утверждённые планы команд и справочник ТП → супервайзер." /><AnalyticsTvRanking title="Торговые представители · топ-10 (О5)" :entries="data.opt.representatives" ranked empty="Не подключены личные планы продаж ТП." /></div>
      </template>
    </main>
    <footer v-if="data" class="board-footer"><span>Ответ сервера: {{ time(data.generated_at) }} · обновление каждые 5 минут</span><span>Слайд {{ slide + 1 }} из 4 · {{ paused ? 'на паузе' : 'смена каждые 20 секунд' }}</span></footer>
    <details v-if="data && !props.standalone && !fullScreen" class="data-notes"><summary>Какие данные подключены и что пропущено</summary><p v-for="note in data.notes" :key="note">{{ note }}</p></details>
  </div>
</template>
<style scoped>
.tv-board { --tv-accent:var(--color-accent); color:var(--color-text); min-width:0; }
.tv-board--standalone { padding:clamp(1rem,2vw,2.5rem); min-height:100dvh; background:var(--color-bg); overflow:auto; }
.tv-board:fullscreen { width:100%; height:100%; }
.board-head,.slide-title,.board-footer { display:flex; justify-content:space-between; align-items:center; gap:1rem; flex-wrap:wrap; }
h1 { margin:0; font-size:clamp(1.6rem,2.5vw,2.8rem); letter-spacing:-.04em; }
.eyebrow { margin:0 0 .4rem; font-size:.68rem; letter-spacing:.15em; color:var(--color-text-muted); font-weight:600; }
.controls { display:flex; align-items:center; gap:.4rem; flex-wrap:wrap; font-size:.78rem; }
.channel-strip { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:.75rem; margin:1.3rem 0; }
.channel { display:grid; grid-template-columns:1fr auto; gap:.4rem; border:1px solid var(--color-border); padding:.8rem 1rem; background:var(--color-surface-raised); border-radius:1rem; }
.channel span { font-size:clamp(.75rem,1.2vw,1.1rem); }
.channel strong { font-size:clamp(1.2rem,1.8vw,1.8rem); font-variant-numeric:tabular-nums; }
.channel small { color:var(--color-text-muted); font-size:.7rem; grid-column:1 / -1; }
.channel__line { grid-column:1 / -1; height:.25rem; background:var(--color-surface-sunken); border-radius:1rem; overflow:hidden; }
.channel__line span { height:100%; display:block; background:var(--tv-accent); }
.slide-nav { display:flex; align-items:center; justify-content:space-between; gap:1rem; margin-bottom:.6rem; }
.tabs { display:flex; gap:.4rem; overflow:auto; }
.tabs button,.rotation { border:0; cursor:pointer; font:inherit; font-size:.8rem; color:var(--color-text-muted); border-radius:2rem; padding:.6rem .85rem; background:var(--color-surface-raised); white-space:nowrap; }
.tabs button span { margin-right:.5rem; font-size:.7rem; opacity:.7; }
.tabs button.active { background:var(--tv-accent); color:var(--color-accent-text); }
.rotation { flex-shrink:0; }
.rotation-progress { height:2px; background:var(--color-border); margin-bottom:1.3rem; }
.rotation-progress span { background:var(--tv-accent); display:block; height:100%; }
.slide-title { margin-bottom:1.2rem; align-items:flex-end; }
.slide-title h2 { margin:0; font-size:clamp(1.25rem,2.2vw,2.1rem); letter-spacing:-.025em; }
.slide-title > p,.footnote { color:var(--color-text-muted); font-size:.8rem; margin:0; }
.metrics { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:.75rem; margin-bottom:1rem; }
.metrics:empty { display:none; }
.metrics--company { grid-template-columns:repeat(3,minmax(0,1fr)); }
.rankings { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:1rem; margin-bottom:1rem; }
.warning { padding:.65rem 1rem; margin:0 0 1rem; border:1px solid var(--color-border); border-radius:.8rem; color:var(--color-text-muted); font-size:.78rem; line-height:1.5; }
.warning--error { color:var(--color-danger,#b42318); }
.calculation-note { color:var(--color-text-muted); font-size:.7rem; margin:0 0 .7rem; }
.source-ready { padding:1rem 1.2rem; border:1px solid var(--color-border); border-radius:1rem; background:var(--color-surface-raised); margin-bottom:1rem; }
.source-ready h3 { margin:0 0 .6rem; font-size:1.15rem; }
.source-ready p,.source-ready details { color:var(--color-text-muted); font-size:.85rem; line-height:1.5; }
.source-ready summary { cursor:pointer; }
.source-people { display:flex; flex-wrap:wrap; gap:.5rem 1.2rem; padding-top:.7rem; }
.initial { text-align:center; padding:4rem 1rem; }
.board-footer { color:var(--color-text-muted); font-size:.7rem; margin:1rem 0; }
.data-notes { font-size:.8rem; color:var(--color-text-muted); line-height:1.6; }
.data-notes summary { cursor:pointer; }
.footnote { margin:1rem 0; }
@media(min-width:1000px) {
  .tv-board--standalone { padding:1.1rem 2rem; }
  .tv-board--standalone .channel small { display:none; }
  .tv-board--standalone :deep(.ranking h2) { font-size:1.1rem; margin-bottom:.7rem; }
  .tv-board--standalone .board-head h1 { font-size:2rem; }
  .tv-board--standalone .channel-strip { margin:.7rem 0; }
  .tv-board--standalone .channel { padding:.6rem 1rem; }
  .tv-board--standalone .slide-title { margin-bottom:.8rem; }
  .tv-board--standalone .slide-title h2 { font-size:1.6rem; }
  .tv-board--standalone .slide--retail > .slide-title + .metrics { grid-template-columns:repeat(5,minmax(0,1fr)); }
  .tv-board--standalone :deep(.tv-metric) { padding:1rem; }
  .tv-board--standalone :deep(.tv-metric strong) { font-size:2.7rem; margin:.35rem 0; }
  .tv-board--standalone :deep(.tv-metric__top) { font-size:.85rem; }
  .tv-board--standalone :deep(.ranking) { padding:1rem; }
  .tv-board--standalone :deep(.ranking ol) { grid-template-columns:repeat(2,minmax(0,1fr)); gap:.6rem 1.2rem; }
  .tv-board--standalone :deep(.ranking .person) { font-size:.85rem; }
  .tv-board--standalone :deep(.ranking .place) { width:1.5rem; height:1.5rem; }
  .tv-board--standalone :deep(.ranking strong) { font-size:1.3rem; }
  .tv-board--standalone .rotation-progress { margin-bottom:.8rem; }
}
@media(max-width:900px) { .metrics,.metrics--company { grid-template-columns:repeat(2,minmax(0,1fr)); } .rankings { grid-template-columns:1fr; } .channel { padding:.6rem; } .channel-strip { gap:.4rem; } }
@media(max-width:520px) { .slide-nav { align-items:flex-start; flex-direction:column; gap:.5rem; } .tabs { width:100%; } .channel { grid-template-columns:1fr; } .channel strong { font-size:1.4rem; } .channel small { font-size:.6rem; } .channel span { font-size:.7rem; } .controls { width:100%; } }
</style>
