import axios from 'axios'

export const api = axios.create({
  baseURL: 'http://127.0.0.1:8000',
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json' },
})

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
