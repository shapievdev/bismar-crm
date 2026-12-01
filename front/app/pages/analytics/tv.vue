<script setup lang="ts">
definePageMeta({ middleware: 'auth', permission: ['analytics.view', 'analytics.tv.view'], layout: false })
useHead({ title: 'Битва отделов — ТВ-экран' })
</script>
<template><AnalyticsTvBoard standalone /></template>
