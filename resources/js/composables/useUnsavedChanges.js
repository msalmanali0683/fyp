import { onBeforeUnmount, onMounted } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

/**
 * Warns before the user leaves a page (browser close/reload or in-app
 * navigation) while `isDirty()` is true.
 *
 * When the session has expired the app sends the user to the login page; we
 * never block that, because they couldn't save anyway (forms that matter keep
 * a draft with useDraft, so nothing is lost).
 */
export function useUnsavedChanges(isDirty, message = 'You have unsaved changes on this page. Leave without saving?') {
  const authStore = useAuthStore()

  const onBeforeUnload = (event) => {
    if (!isDirty()) return
    event.preventDefault()
    event.returnValue = ''
  }

  onMounted(() => window.addEventListener('beforeunload', onBeforeUnload))
  onBeforeUnmount(() => window.removeEventListener('beforeunload', onBeforeUnload))

  onBeforeRouteLeave(() => {
    if (!authStore.isAuthenticated) return true
    if (!isDirty()) return true
    return window.confirm(message)
  })
}
