import axios from 'axios'

export const SESSION_EXPIRED_EVENT = 'senvara:session-expired'

let sessionExpirationDispatched = false

const api = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL,
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
  timeout: 15000,
})

api.interceptors.request.use((config) => {
  const token = sessionStorage.getItem('senvara_access_token')

  if (token) {
    config.headers.Authorization = `Bearer ${token}`
  }

  return config
})

api.interceptors.response.use(
  response => response,
  (error: unknown) => {
    if (axios.isAxiosError(error) && error.response?.status === 401 && error.config) {
      const requestPath = (error.config.url ?? '').split('?')[0].replace(/\/+$/, '')
      const isGuestAuthRequest = /\/auth\/(login|register|logout)$/.test(requestPath)
      const hasAuthorization = Boolean(error.config.headers.get('Authorization'))

      if (hasAuthorization && !isGuestAuthRequest && !sessionExpirationDispatched) {
        sessionExpirationDispatched = true

        if (typeof window !== 'undefined') {
          window.dispatchEvent(new Event(SESSION_EXPIRED_EVENT))
        }
      }
    }

    return Promise.reject(error)
  },
)

export function resetSessionExpirationHandling() {
  sessionExpirationDispatched = false
}

export default api
