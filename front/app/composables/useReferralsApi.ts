import type { ResourceResponse } from '~/types/auth'
import type { EmployeeReferral, ReferralJournal, ReferralOptions, ReferralProgram } from '~/types/referrals'
import { toValidationError } from '~/composables/useAuth'

export function useReferralsApi() {
  const { $api } = useNuxtApp()
  return {
    options: () => $api<ResourceResponse<ReferralOptions>>('/api/referrals/options'),
    settings: () => $api<ResourceResponse<ReferralProgram>>('/api/referrals/settings'),
    saveSettings: (body: ReferralProgram) => $api<ResourceResponse<ReferralProgram>>('/api/referrals/settings', { method: 'PUT', body }).catch(toValidationError),
    mine: () => $api<ResourceResponse<{ program: Pick<ReferralProgram, 'enabled' | 'title' | 'months' | 'bonus_amount'>, items: EmployeeReferral[] }>>('/api/referrals/mine'),
    forEmployee: (id: number) => $api<ResourceResponse<EmployeeReferral | null>>(`/api/referrals/employees/${id}`),
    register: (id: number, referrerId: number) => $api<ResourceResponse<EmployeeReferral>>(`/api/referrals/employees/${id}`, { method: 'POST', body: { referrer_id: referrerId } }).catch(toValidationError),
    journal: (query: { status?: string, search?: string, page?: number }) => $api<ReferralJournal>('/api/referrals', { query }),
    pay: (id: number, paymentNote: string) => $api<ResourceResponse<EmployeeReferral>>(`/api/referrals/${id}/payment`, { method: 'PUT', body: { payment_note: paymentNote || null } }).catch(toValidationError),
    cancel: (id: number, reason: string) => $api<ResourceResponse<EmployeeReferral>>(`/api/referrals/${id}/cancellation`, { method: 'POST', body: { reason } }).catch(toValidationError),
  }
}
