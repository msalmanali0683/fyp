// Client-side upload checks that mirror the server rules, so a student finds
// out a file is too big or the wrong type the moment they pick it — not after
// waiting for a 10 MB upload to finish and fail.
import { ref } from 'vue'

// Keep in step with config/fyp.php and the controllers' `max:` rules (KB).
export const UPLOAD_LIMITS = {
  pdf: { maxKb: 10240, extensions: ['pdf'], label: 'PDF' },
  spreadsheet: { maxKb: 5120, extensions: ['xlsx', 'xls', 'csv'], label: 'Excel or CSV' },
}

export const formatBytes = (bytes) => {
  if (!Number.isFinite(bytes) || bytes < 0) return ''
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`
}

/**
 * Returns an error message for a file that the server would reject, or ''.
 * `kind` is a key of UPLOAD_LIMITS, or an object of the same shape.
 */
export const checkUpload = (file, kind = 'pdf') => {
  if (!file) return ''
  const rule = typeof kind === 'string' ? UPLOAD_LIMITS[kind] : kind
  const ext = String(file.name || '').split('.').pop().toLowerCase()

  if (rule.extensions?.length && !rule.extensions.includes(ext)) {
    return `"${file.name}" is not a ${rule.label} file. Choose a .${rule.extensions.join(', .')} file.`
  }
  if (file.size === 0) {
    return `"${file.name}" is empty. Choose the file again.`
  }
  if (rule.maxKb && file.size > rule.maxKb * 1024) {
    return `"${file.name}" is ${formatBytes(file.size)}; the limit is ${formatBytes(rule.maxKb * 1024)}. Compress it or export a smaller copy.`
  }
  return ''
}

/**
 * Upload progress for one request at a time.
 * Pass `upload.options` as the axios config; read `upload.percent` (null when idle).
 */
export const useUploadProgress = () => {
  const percent = ref(null)

  const options = {
    onUploadProgress: (event) => {
      if (!event.total) return
      percent.value = Math.min(100, Math.round((event.loaded / event.total) * 100))
    },
  }

  const start = () => {
    percent.value = 0
  }
  const done = () => {
    percent.value = null
  }

  return { percent, options, start, done }
}
