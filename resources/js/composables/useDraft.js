import { onBeforeUnmount, watch } from 'vue'

const PREFIX = 'fyp:draft:'
const MAX_AGE_MS = 14 * 24 * 60 * 60 * 1000

const storage = () => {
  try {
    return window.localStorage
  } catch {
    return null
  }
}

/** Drop drafts older than two weeks so localStorage doesn't fill up. */
const pruneOld = () => {
  const store = storage()
  if (!store) return
  const now = Date.now()
  for (let i = store.length - 1; i >= 0; i -= 1) {
    const key = store.key(i)
    if (!key?.startsWith(PREFIX)) continue
    try {
      const saved = JSON.parse(store.getItem(key))
      if (!saved?.savedAt || now - Date.parse(saved.savedAt) > MAX_AGE_MS) store.removeItem(key)
    } catch {
      store.removeItem(key)
    }
  }
}

let pruned = false

/**
 * Keeps a copy of a form in localStorage while the user types, so a page
 * reload, an expired session or a closed tab doesn't lose the work.
 *
 *   const draft = useDraft({
 *     key: () => project.value ? `eval:${userId}:${project.value.id}` : null,
 *     read: () => ({ answers: answers.value, comment: comment.value }),
 *     write: (data) => { answers.value = data.answers; comment.value = data.comment },
 *     isEmpty: (data) => !data.comment && !Object.keys(data.answers).length,
 *   })
 *   draft.restore()   // after the form has been (re)initialised
 *   draft.clear()     // after a successful submit
 */
export function useDraft({ key, read, write, isEmpty = () => false, delay = 600 }) {
  if (!pruned) {
    pruned = true
    pruneOld()
  }

  let timer = null
  const fullKey = () => {
    const k = typeof key === 'function' ? key() : key
    return k ? PREFIX + k : null
  }

  const save = () => {
    window.clearTimeout(timer)
    timer = null
    const k = fullKey()
    const store = storage()
    if (!k || !store) return
    const data = read()
    if (isEmpty(data)) return
    try {
      store.setItem(k, JSON.stringify({ v: 1, savedAt: new Date().toISOString(), data }))
    } catch {
      // Storage full or disabled: drafts are a convenience, never block the form.
    }
  }

  const stop = watch(read, () => {
    window.clearTimeout(timer)
    timer = window.setTimeout(save, delay)
  }, { deep: true })

  /** Put a saved draft back into the form. Returns the save time, or null. */
  const restore = () => {
    const k = fullKey()
    const store = storage()
    if (!k || !store) return null
    try {
      const saved = JSON.parse(store.getItem(k))
      if (!saved?.data || isEmpty(saved.data)) return null
      write(saved.data)
      return saved.savedAt ? new Date(saved.savedAt) : new Date()
    } catch {
      return null
    }
  }

  const clear = () => {
    window.clearTimeout(timer)
    timer = null
    const k = fullKey()
    if (k) storage()?.removeItem(k)
  }

  // Write any pending change straight away when the page is being left.
  const flush = () => { if (timer) save() }
  window.addEventListener('pagehide', flush)

  onBeforeUnmount(() => {
    flush()
    stop()
    window.removeEventListener('pagehide', flush)
  })

  return { restore, clear, save: flush }
}

/** Remove every draft (used on sign-out so the next person on a shared PC can't see them). */
export function clearAllDrafts() {
  const store = storage()
  if (!store) return
  for (let i = store.length - 1; i >= 0; i -= 1) {
    const key = store.key(i)
    if (key?.startsWith(PREFIX)) store.removeItem(key)
  }
}
