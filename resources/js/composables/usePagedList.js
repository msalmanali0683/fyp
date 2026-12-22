import { reactive, ref } from 'vue'
import { formatApiError } from '@/utils/apiErrors'

/**
 * Server-paginated list state for admin tables.
 *
 *   const list = usePagedList((params) => fetchStudents({ ...filters(), ...params }), {
 *     extract: (res) => res.data.users,
 *   })
 *   list.load(1)   // first page (after a filter change)
 *   list.load()    // reload the current page (after an edit)
 */
export function usePagedList(fetcher, { perPage = 25, extract = (res) => res.data?.users || [], errorMessage = 'Could not load the list.' } = {}) {
  const rows = ref([])
  const loading = ref(false)
  const error = ref('')
  const meta = reactive({ current_page: 1, last_page: 1, per_page: perPage, total: 0 })
  let latest = 0

  const load = async (page = meta.current_page) => {
    const requestId = ++latest
    loading.value = true
    error.value = ''

    try {
      const res = await fetcher({ page, per_page: meta.per_page })
      if (requestId !== latest) return

      const pageMeta = res.data?.meta || {}
      rows.value = extract(res) || []
      meta.current_page = pageMeta.current_page ?? page
      meta.last_page = pageMeta.last_page ?? 1
      meta.total = pageMeta.total ?? rows.value.length

      // Deleting the last row on the last page: step back a page.
      if (!rows.value.length && meta.current_page > 1 && meta.current_page > meta.last_page) {
        await load(meta.last_page)
      }
    } catch (err) {
      if (requestId !== latest) return
      error.value = formatApiError(err, errorMessage)
    } finally {
      if (requestId === latest) loading.value = false
    }
  }

  const setPerPage = (value) => {
    meta.per_page = Number(value) || perPage
    return load(1)
  }

  return { rows, meta, loading, error, load, setPerPage }
}
