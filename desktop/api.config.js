// npm run dev and Vite development builds use the local Laragon backend.
// Packaged production builds use the hosted API.
export const LOCAL_API_BASE_URL = 'http://127.0.0.1:8000'
export const HOSTED_API_BASE_URL = 'https://apivms.velunastore.my.id'

// Keep true while using the local Laragon backend.
// Set false again when the hosted API is available.
export const USE_LOCAL_API_IN_PACKAGED_APP = true

export function usesLocalApi(isDevelopment) {
  return isDevelopment || USE_LOCAL_API_IN_PACKAGED_APP
}

export function getApiBaseUrl(isDevelopment) {
  return usesLocalApi(isDevelopment) ? LOCAL_API_BASE_URL : HOSTED_API_BASE_URL
}
