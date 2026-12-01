<script setup lang="ts">
import type { TvMetric } from '~/types/tv'
defineProps<{ metric: TvMetric }>()
</script>
<template>
  <article class="tv-metric" :class="{ 'tv-metric--missing': metric.value === null }">
    <div class="tv-metric__top"><span>{{ metric.label }}</span><small>{{ metric.code }}</small></div>
    <strong>{{ metric.value === null ? '—' : `${metric.value.toLocaleString('ru-RU', { maximumFractionDigits: metric.unit === 'pp' ? 1 : 0 })}${metric.unit === 'pp' ? ' п.п.' : '%'}` }}</strong>
    <p v-if="metric.name">{{ metric.name }}</p>
    <p v-else-if="metric.reason">{{ metric.reason }}</p>
  </article>
</template>
<style scoped>
.tv-metric { padding:clamp(.9rem,1.6vw,1.5rem); border:1px solid var(--color-border); border-radius:1.3rem; background:var(--color-surface-raised); min-width:0; }
.tv-metric__top { display:flex; justify-content:space-between; gap:.75rem; font-size:clamp(.8rem,1.1vw,1.1rem); }
.tv-metric__top small { color:var(--color-text-muted); font-size:.7rem; white-space:nowrap; }
strong { display:block; font-size:clamp(2.1rem,3.8vw,4.8rem); line-height:1.15; margin:.65rem 0; font-variant-numeric:tabular-nums; }
p { margin:0; color:var(--color-text-muted); font-size:clamp(.72rem,.9vw,.95rem); line-height:1.45; }
.tv-metric--missing strong { color:var(--color-text-muted); }
</style>
