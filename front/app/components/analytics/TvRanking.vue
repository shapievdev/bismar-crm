<script setup lang="ts">
import type { TvEntry } from '~/types/tv'
defineProps<{ title: string, entries: TvEntry[], empty: string, ranked?: boolean, month?: boolean }>()
</script>
<template>
  <section class="ranking">
    <h2>{{ title }}</h2>
    <p v-if="!entries.length" class="empty">{{ empty }}</p>
    <ol v-else>
      <li v-for="entry in entries" :key="entry.id" :class="{ unranked: !ranked }">
        <span v-if="ranked" class="place">{{ entry.rank ?? '—' }}</span>
        <div class="person"><span>{{ entry.name }}</span><small v-if="month">Месяц {{ entry.month_completion === null ? '—' : `${entry.month_completion}%` }}</small></div>
        <strong>{{ entry.completion === null ? '—' : `${entry.completion}%` }}</strong>
        <span v-if="entry.status && entry.status !== 'unknown'" class="state">{{ ({ ahead: 'Впереди', 'on-track': 'В графике', behind: 'Догоняет', unknown: 'Темп не подключён' })[entry.status] }}</span>
        <div v-if="entry.completion !== null" class="track"><span :style="{ width: `${Math.max(0, Math.min(100, entry.completion / 1.5))}%` }" /></div>
      </li>
    </ol>
  </section>
</template>
<style scoped>
.ranking { padding:clamp(1rem,2vw,1.7rem); background:var(--color-surface-raised); border:1px solid var(--color-border); border-radius:1.3rem; min-width:0; }
h2 { font-size:clamp(1rem,1.6vw,1.5rem); margin:0 0 1rem; }
ol { list-style:none; padding:0; margin:0; display:grid; gap:.8rem; }
li { display:grid; grid-template-columns:auto 1fr auto; align-items:center; gap:.4rem .8rem; }
.unranked { grid-template-columns:1fr auto; }
.place { display:grid; place-items:center; background:var(--color-surface-sunken); border-radius:.7rem; width:2.2rem; height:2.2rem; font-weight:600; }
.person { min-width:0; font-size:clamp(.85rem,1.3vw,1.2rem); }
.person small,.state { display:block; color:var(--color-text-muted); font-size:.72rem; }
strong { font-size:clamp(1.1rem,2vw,1.7rem); font-variant-numeric:tabular-nums; }
.state { grid-column:2 / -1; }
.track { height:.35rem; border-radius:1rem; background:var(--color-surface-sunken); grid-column:1 / -1; overflow:hidden; }
.track span { height:100%; display:block; background:var(--color-accent); border-radius:inherit; }
.empty { color:var(--color-text-muted); line-height:1.55; }
</style>
