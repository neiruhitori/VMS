export const LOCAL_API_BASE_URL: string
export const HOSTED_API_BASE_URL: string
export const USE_LOCAL_API_IN_PACKAGED_APP: boolean

export function usesLocalApi(isDevelopment: boolean): boolean
export function getApiBaseUrl(isDevelopment: boolean): string
