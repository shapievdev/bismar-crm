<script setup lang="ts">
definePageMeta({ middleware: 'auth', permission: 'analytics.view' })
useHead({ title: 'Битва отделов — Аналитика' })
</script>
<template><AnalyticsTvBoard /></template>
