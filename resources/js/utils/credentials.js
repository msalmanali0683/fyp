/**
 * Imported accounts get a one-time random password. The import result is the
 * only place it is shown, so let the admin save it as a CSV to hand out.
 */
const csvCell = (value) => {
  let text = String(value ?? '')
  // Stop spreadsheet apps treating a cell as a formula.
  if (/^[=+\-@\t\r]/.test(text)) text = `'${text}`
  return `"${text.replace(/"/g, '""')}"`
}

export function rowsWithPasswords(rows) {
  return (rows || []).filter((row) => row.temporary_password)
}

export function downloadCredentialsCsv(rows, filename = 'imported-credentials.csv') {
  const withPasswords = rowsWithPasswords(rows)
  if (!withPasswords.length) return

  const lines = [
    ['SAP ID', 'Name', 'Email', 'Temporary Password'].map(csvCell).join(','),
    ...withPasswords.map((row) =>
      [row.sap_id, row.name, row.email, row.temporary_password].map(csvCell).join(','),
    ),
  ]

  const blob = new Blob([`\uFEFF${lines.join('\r\n')}`], { type: 'text/csv;charset=utf-8' })
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = filename
  document.body.appendChild(link)
  link.click()
  link.remove()
  URL.revokeObjectURL(url)
}
