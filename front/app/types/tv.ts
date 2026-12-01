export interface TvMetric {
  code: string
  label: string
  value: number | null
  unit: 'percent' | 'pp'
  reason: string | null
  name?: string | null
}
export interface TvEntry {
  id: string
  name: string
  completion: number | null
  month_completion?: number | null
  rank?: number | null
  status?: 'ahead' | 'on-track' | 'behind' | 'unknown'
}
export interface TvBoard {
  period: string
  generated_at: string
  refresh_seconds: number
  slide_seconds: number
  channels: { id: string, label: string, completion: number | null, rank: number | null, status: string }[]
  freshness: { loaded_at: string | null, last_receipt_at: string | null, stale: boolean }
  company: { metrics: TvMetric[] }
  retail: { metrics: TvMetric[], departments: TvEntry[], consultants: TvEntry[], records: TvMetric[] }
  corp: { metrics: TvMetric[], managers: TvEntry[] }
  opt: { metrics: TvMetric[], teams: TvEntry[], representatives: TvEntry[], source: { available: boolean, folder: string, people: string[], has_orders: boolean, loaded_at: string | null, basis: 'shipments', shipments_available: boolean, has_shipments: boolean, shipments_loaded_at: string | null } }
  notes: string[]
}
