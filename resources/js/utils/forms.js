// Small shared helpers for admin forms and list filters.
import { onBeforeUnmount, watch } from 'vue'

export const PHONE_HINT = 'Mobile number, e.g. 0300-1234567.'

// For results pop-ups that show temporary passwords only once.
export const PASSWORDS_CLOSE_WARNING = {
  title: 'Close without the passwords?',
  message: 'The temporary passwords are shown only now. If you close this without downloading them, '
    + 'you will have to reset each new account\'s password to sign them in.',
  confirmText: 'Close anyway',
  cancelText: 'Go back',
}

/**
 * Re-run a list search while the user types (after `delay` ms of quiet),
 * instead of waiting for Enter or Apply. Returns a function that runs it now.
 */
export function useDebouncedSearch(source, run, delay = 300) {
  let timer = null
  const cancel = () => {
    clearTimeout(timer)
    timer = null
  }
  watch(source, () => {
    cancel()
    timer = setTimeout(() => {
      timer = null
      run()
    }, delay)
  })
  onBeforeUnmount(cancel)
  return () => {
    cancel()
    run()
  }
}
