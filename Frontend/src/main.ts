import { createApp } from 'vue'
import { createPinia } from 'pinia'

import App from './App.vue'
import router from './router'
import { notify } from './composables/useNotification'
import { useAuthStore } from './stores/auth'
import {
  SESSION_EXPIRED_EVENT,
  type SessionExpirationReason,
} from './services/api'
import './style.css'

const app = createApp(App)
const pinia = createPinia()

app.use(pinia)

const authStore = useAuthStore(pinia)

window.addEventListener(SESSION_EXPIRED_EVENT, (event: Event) => {
  if (!authStore.token) return

  const customEvent = event as CustomEvent<{
    reason?: SessionExpirationReason
  }>

  const reason = customEvent.detail?.reason ?? 'session-expired'
  const currentRoute = router.currentRoute.value

  const isPlatformSession =
    authStore.user?.role === 'platform_owner' ||
    authStore.user?.role === 'platform_admin' ||
    window.location.pathname.startsWith('/platform')

  const loginName = isPlatformSession
    ? 'platform.login'
    : 'login'

  authStore.clearAuth()

  const message = reason === 'account-inactive'
    ? 'Your account has been deactivated. Please contact your platform administrator.'
    : 'Your session has expired. Please sign in again.'

  const redirectToLogin = () => {
    notify.error(message, {
      dedupeKey: 'session-expired',
    })

    if (currentRoute.meta.requiresAuth) {
      void router.replace({
        name: loginName,
        query: { redirect: currentRoute.fullPath },
      })
    }
  }

  if (authStore.isRestoringSession) {
    void router.isReady().then(redirectToLogin, redirectToLogin)
  } else {
    redirectToLogin()
  }
})

app.use(router)

if (authStore.isRestoringSession) {
  const finishRestoration = () => authStore.finishSessionRestoration()
  void router.isReady().then(finishRestoration, finishRestoration)
}

app.mount('#app')
