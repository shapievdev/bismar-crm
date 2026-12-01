<script setup lang="ts">
definePageMeta({ middleware: 'auth' })
useHead({ title: 'Мои предложения и ответы' })
</script>
<template><SuggestionsList /></template>
