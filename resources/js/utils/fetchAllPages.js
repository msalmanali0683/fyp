/**
 * Fetch every page of a paginated list endpoint, for dropdowns and pickers
 * that need the full set (lists shown to users should paginate instead).
 */
export async function fetchAllPages(fetcher, extract = (res) => res.data?.users || [], perPage = 500) {
  const all = []
  for (let page = 1; page <= 100; page += 1) {
    const res = await fetcher({ per_page: perPage, page })
    all.push(...(extract(res) || []))
    if (page >= (res.data?.meta?.last_page || 1)) break
  }
  return all
}
