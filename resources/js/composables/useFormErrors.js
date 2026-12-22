import { reactive, ref } from 'vue'
import { formatApiError } from '@/utils/apiErrors'

/**
 * Maps a Laravel 422 response onto individual fields, so each input can show
 * its own message (`is-invalid` + `invalid-feedback`) instead of one banner.
 *
 *   const fe = useFormErrors()
 *   try { ... } catch (err) { fe.capture(err, 'Could not save.') }
 *   <input :class="{ 'is-invalid': fe.has('email') }" @input="fe.clear('email')">
 *   <div class="invalid-feedback">{{ fe.get('email') }}</div>
 *   <div v-if="fe.message.value" class="alert alert-danger">{{ fe.message.value }}</div>
 */
export function useFormErrors() {
  const fields = reactive({})
  const message = ref('')

  const reset = () => {
    Object.keys(fields).forEach((key) => delete fields[key])
    message.value = ''
  }

  /**
   * Store the errors from an axios error.
   * `knownFields` (optional) limits which keys are shown inline; errors for any
   * other key are added to the general message so nothing is silently hidden.
   */
  const capture = (error, fallback = 'Request failed.', knownFields = null) => {
    reset()
    const data = error?.response?.data
    const errors = data?.errors

    if (error?.response?.status === 422 && errors && typeof errors === 'object') {
      const leftovers = []
      Object.entries(errors).forEach(([key, msgs]) => {
        const first = Array.isArray(msgs) ? msgs[0] : msgs
        if (!first) return
        if (knownFields && !knownFields.includes(key)) {
          leftovers.push(first)
        } else {
          fields[key] = first
        }
      })
      message.value = leftovers.length
        ? leftovers.join(' ')
        : (Object.keys(fields).length ? '' : (data.message || fallback))
      return
    }

    message.value = formatApiError(error, fallback)
  }

  const has = (key) => Boolean(fields[key])
  const get = (key) => fields[key] || ''
  const clear = (key) => {
    if (key === undefined) {
      reset()
    } else {
      delete fields[key]
    }
  }
  const any = () => Object.keys(fields).length > 0 || Boolean(message.value)

  return { fields, message, capture, has, get, clear, reset, any }
}
