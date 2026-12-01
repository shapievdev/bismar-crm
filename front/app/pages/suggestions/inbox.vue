<script setup lang="ts">
definePageMeta({ middleware: 'auth', permission: 'suggestions.review' })
useHead({ title: 'Предложения сотрудников' })
</script>
<template><SuggestionsList inbox /></template>
