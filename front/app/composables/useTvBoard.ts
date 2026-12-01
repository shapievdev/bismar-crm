import type { TvBoard } from '~/types/tv'

/** Single flight, bounded polling; a failed refresh is never displayed as live data. */
export function useTvBoard() {
  const { $api } = useNuxtApp()
  const parts = new Intl.DateTimeFormat('en', { timeZone: 'Europe/Moscow', year: 'numeric', month: '2-digit' }).formatToParts(new Date())
  const month = ref(`${parts.find(p => p.type === 'year')!.value}-${parts.find(p => p.type === 'month')!.value}`)
  const data = shallowRef<TvBoard | null>(null)
  const error = ref<string | null>(null)
  const loading = ref(false)
  let disposed = false
  let timer: ReturnType<typeof setTimeout> | undefined
  let generation = 0
  let queued = false

  async function refresh() {
    if (disposed) return
    if (loading.value) { queued = true; return }
    clearTimeout(timer)
    const token = ++generation
    const requestedMonth = month.value
    loading.value = true
    try {
      const response = await $api<{ data: TvBoard }>('/api/analytics/race/tv', { query: { period: requestedMonth }, timeout: 60000 })
      if (!disposed && token === generation && requestedMonth === month.value) {
        data.value = response.data
        error.value = null
      }
    }
    catch {
      if (!disposed && requestedMonth === month.value) error.value = 'Не удалось обновить данные. Повторяем подключение автоматически.'
    }
    finally {
      loading.value = false
      if (!disposed) {
        if (queued) { queued = false; void refresh() }
        else timer = setTimeout(() => { void refresh() }, error.value ? 30000 : 300000)
      }
    }
  }
  watch(month, () => {
    generation++
    data.value = null
    error.value = null
    void refresh()
  })
  function visible() { if (document.visibilityState === 'visible') void refresh() }
  function online() { void refresh() }
  onMounted(() => { void refresh(); document.addEventListener('visibilitychange', visible); window.addEventListener('online', online) })
  onBeforeUnmount(() => { disposed = true; generation++; clearTimeout(timer); document.removeEventListener('visibilitychange', visible); window.removeEventListener('online', online) })
  return { month, data, loading, error, refresh }
}
