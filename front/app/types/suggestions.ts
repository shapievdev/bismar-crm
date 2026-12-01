export type SuggestionStatus = 'new' | 'reviewing' | 'accepted' | 'declined'
export interface SuggestionAttachment { id: number, name: string, mime_type: string, size: number, is_image: boolean, url: string }
export interface SuggestionReply { id: number, body: string | null, status: SuggestionStatus, status_label: string, created_at: string, author: { id: number, name: string } | null }
export interface EmployeeSuggestion {
  id: number, excerpt: string, body?: string, status: SuggestionStatus, status_label: string,
  author: { id: number, name: string } | null, created_at: string, last_reply_at: string | null,
  has_unread_reply: boolean, attachments_count?: number, replies_count?: number,
  attachments?: SuggestionAttachment[], replies?: SuggestionReply[]
}
export const suggestionStatuses: Record<SuggestionStatus, string> = { new: 'Новое', reviewing: 'На рассмотрении', accepted: 'Принято', declined: 'Отклонено' }
export const suggestionDate = (date: string) => new Date(date).toLocaleDateString('ru-RU', { day: 'numeric', month: 'long', year: 'numeric' })
export const suggestionSize = (size: number) => size < 1024 * 1024 ? `${Math.max(1, Math.round(size / 1024))} КБ` : `${(size / 1024 / 1024).toFixed(1)} МБ`
