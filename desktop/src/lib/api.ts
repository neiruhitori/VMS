import axios from 'axios'
import { getApiBaseUrl } from '../../api.config.js'

export const api = axios.create({
  baseURL: getApiBaseUrl(import.meta.env.DEV),
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json' },
})

export async function prepareCsrf(): Promise<void> {
  await api.get('/sanctum/csrf-cookie')
  const response = await api.get<{ csrf_token: string }>('/api/csrf-token')
  api.defaults.headers.common['X-CSRF-TOKEN'] = response.data.csrf_token
}

export function apiError(error: unknown, fallback: string): string {
  if (axios.isAxiosError(error)) {
    const errors = error.response?.data?.errors as Record<string, string[]> | undefined
    const firstError = errors ? Object.values(errors).flat()[0] : undefined
    if (firstError) return firstError
    if (error.response?.status === 429) return 'Terlalu banyak percobaan. Coba lagi beberapa saat.'
    if (error.response?.status === 419) return 'Sesi keamanan tidak valid. Muat ulang aplikasi lalu coba lagi.'
    if (error.response && error.response.status >= 500) return 'Server mengalami kesalahan. Periksa log Laravel untuk detailnya.'
  }
  return fallback
}
