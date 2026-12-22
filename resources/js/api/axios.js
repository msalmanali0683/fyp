import axios from 'axios'
import { getBaseUrl } from '@/utils/baseUrl'

const api = axios.create({
  baseURL: getBaseUrl(),
  withCredentials: true,
  xsrfCookieName: 'XSRF-TOKEN',
  xsrfHeaderName: 'X-XSRF-TOKEN',
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  },
})

export const csrf = () => api.get('/sanctum/csrf-cookie')

// Several requests can hit an expired CSRF token at once: refresh it only once.
let csrfRefresh = null
const refreshCsrf = () => {
  if (!csrfRefresh) {
    csrfRefresh = csrf().finally(() => { csrfRefresh = null })
  }
  return csrfRefresh
}

api.interceptors.response.use(
  (response) => response,
  async (error) => {
    const status = error.response?.status
    const config = error.config

    // 419 = the CSRF token expired (e.g. the tab was left open for hours).
    // Get a fresh token and send the request again once, so the user's work
    // isn't thrown away with a "Page expired" error.
    if (status === 419 && config && !config._csrfRetried) {
      config._csrfRetried = true
      try {
        await refreshCsrf()
        return await api.request(config)
      } catch (retryError) {
        return Promise.reject(retryError)
      }
    }

    // Login/logout calls answer 401/419 themselves; don't treat them as an expired session.
    const isAuthCall = /\/api\/(login|logout)$/.test(config?.url || '')
    if (status === 401 && !isAuthCall) {
      window.dispatchEvent(new CustomEvent('auth:logout', { detail: { expired: true } }))
    }
    return Promise.reject(error)
  }
)

export default api
