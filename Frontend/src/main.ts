import { createApp } from 'vue'
import { createPinia } from 'pinia'

import App from './App.vue'
import router from './router'
import { notify } from './composables/useNotification'
import { useAuthStore } from './stores/auth'
import { SESSION_EXPIRED_EVENT } from './services/api'
import './style.css'

const app = createApp(App)
const pinia = createPinia()

app.use(pinia)

const authStore = useAuthStore(pinia)

window.addEventListener(SESSION_EXPIRED_EVENT, () => {
  if (!authStore.token) return

  authStore.clearAuth()

  const showSessionExpiredNotice = () => {
    notify.error('Your session has expired. Please sign in again.', {
      dedupeKey: 'session-expired',
    })
  }

  if (authStore.isRestoringSession) {
    void router.isReady().then(showSessionExpiredNotice, showSessionExpiredNotice)
  }
  else {
    showSessionExpiredNotice()
  }

  const currentRoute = router.currentRoute.value
  if (currentRoute.meta.requiresAuth && currentRoute.name !== 'login') {
    void router.replace({
      name: 'login',
      query: { redirect: currentRoute.fullPath },
    })
  }
})

app.use(router)

if (authStore.isRestoringSession) {
  const finishRestoration = () => authStore.finishSessionRestoration()
  void router.isReady().then(finishRestoration, finishRestoration)
}

app.mount('#app')
