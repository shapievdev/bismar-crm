<script setup lang="ts">
import type { TvMetric } from '~/types/tv'
const props = defineProps<{ metrics: TvMetric[] }>()
const missing = computed(() => props.metrics.filter(metric => metric.value === null))
</script>
<template>
  <details v-if="missing.length" class="missing">
    <summary>Пока пропущены: {{ missing.map(metric => `${metric.code} · ${metric.label}`).join('; ') }}</summary>
    <p v-for="metric in missing" :key="metric.code"><strong>{{ metric.code }}</strong> · {{ metric.reason }}</p>
  </details>
</template>
<style scoped>
.missing { margin:0 0 1rem; color:var(--color-text-muted); font-size:.75rem; line-height:1.5; }
summary { cursor:pointer; }
p { margin:.4rem 0; }
</style>
