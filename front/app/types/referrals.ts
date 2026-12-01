export interface ReferralPerson { id: number, name: string }
export interface ReferralProgram {
  enabled: boolean
  title: string
  months: number
  bonus_amount: string | number
  achievement_id: number
  require_employed_referrer: boolean
  employee_message: string
  hr_message: string
  hr_user_ids: number[]
  hr_department_ids: number[]
}
export interface EmployeeReferral {
  id: number
  employee_id: number
  referrer_id: number
  employee: ReferralPerson | null
  referrer: ReferralPerson | null
  months: number
  bonus_amount: string
  status: 'waiting' | 'ready' | 'paid' | 'cancelled'
  hired_on: string | null
  due_on: string | null
  qualified_at: string | null
  paid_at: string | null
  paid_by: string | null
  payment_note: string | null
  cancellation_reason: string | null
  achievement: { id: number, title: string } | null
}
export interface ReferralOptions {
  enabled: boolean, title: string, months: number, bonus_amount: string
  people: ReferralPerson[], departments: ReferralPerson[]
}
export interface ReferralJournal {
  data: EmployeeReferral[]
  summary: { waiting: number, ready: number, ready_amount: string }
  meta: { current_page: number, last_page: number, total: number }
}
export const referralStatus = { waiting: 'Ожидается', ready: 'К выплате', paid: 'Выплачено', cancelled: 'Отменено' }
export const referralMoney = (value: string | number) => new Intl.NumberFormat('ru-RU', { style: 'currency', currency: 'RUB', maximumFractionDigits: 2 }).format(Number(value))
export const referralDate = (value: string | null) => value ? new Date(value).toLocaleDateString('ru-RU') : '—'
