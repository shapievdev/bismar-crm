import { ApiValidationError, toValidationError } from '~/composables/useAuth'
import { UploadError } from '~/utils/upload'
import type { ResourceResponse } from '~/types/auth'
import type { PaginatedResponse } from '~/types/lms'
import type { EmployeeSuggestion, SuggestionStatus } from '~/types/suggestions'

export function useSuggestionsApi() {
  const { $api, $upload } = useNuxtApp()
  return {
    summary: () => $api<ResourceResponse<{ unread_replies: number, new_suggestions: number | null }>>('/api/suggestions/summary'),
    list: (inbox: boolean, query: { status?: string, search?: string, page?: number }) => $api<PaginatedResponse<EmployeeSuggestion>>(inbox ? '/api/suggestions/inbox' : '/api/suggestions', { query }),
    show: (id: number) => $api<ResourceResponse<EmployeeSuggestion>>(`/api/suggestions/${id}`),
    submit: (body: FormData, options: UploadOptions = {}) => $upload<ResourceResponse<EmployeeSuggestion>>('/api/suggestions', body, options).catch(error => {
      if (error instanceof UploadError && error.status === 422) {
        throw new ApiValidationError(error.data?.message ?? 'Проверьте поля формы.', error.data?.errors ?? {})
      }
      return toValidationError(error)
    }),
    review: (id: number, body: { status: SuggestionStatus, reply: string | null, client_token: string }) => $api<ResourceResponse<EmployeeSuggestion>>(`/api/suggestions/${id}/review`, { method: 'POST', body }).catch(toValidationError),
  }
}
