<template>
  <AppModal
    open
    title="Accounts using the default password"
    size="lg"
    scrollable
    :busy="busy"
    :dirty="hasUnsavedPasswords"
    :close-warning="PASSWORDS_CLOSE_WARNING"
    @close="$emit('close')"
  >
    <template #default="{ close }">
        <div class="modal-body">
          <p class="small text-muted">
            Older faculty imports gave every account the password <code>password</code>. This finds every account
            that still uses it and gives each one a new random password. Those users are signed out.
          </p>

          <div v-if="error" class="alert alert-danger py-2">{{ error }}</div>

          <!-- Scan progress -->
          <div v-if="scanning || (!scanned && !result)" class="mb-3">
            <div class="d-flex justify-content-between small mb-1">
              <span>{{ scanning ? 'Checking accounts…' : 'Ready to check all accounts.' }}</span>
              <span v-if="total">{{ scannedCount }} / {{ total }}</span>
            </div>
            <div class="progress" style="height: 6px" role="progressbar" :aria-valuenow="progress" aria-valuemin="0" aria-valuemax="100">
              <div class="progress-bar" :style="{ width: `${progress}%` }"></div>
            </div>
          </div>

          <!-- Matches -->
          <template v-if="scanned && !result">
            <div v-if="!matches.length" class="alert alert-success py-2 mb-0">
              No account uses the default password.
            </div>
            <template v-else>
              <div class="alert alert-warning py-2">
                {{ matches.length }} account(s) still use the default password.
              </div>
              <div v-if="selfMatch" class="alert alert-info py-2 small">
                Your own account uses it too. It is not reset here (you would be signed out); change it from your
                profile.
              </div>
              <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                  <thead>
                    <tr>
                      <th>Name</th>
                      <th>Email</th>
                      <th>Roles</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="item in matches" :key="item.id">
                      <td>{{ item.name }} <span v-if="item.is_self" class="badge bg-secondary ms-1">You</span></td>
                      <td>{{ item.email }}</td>
                      <td class="small">{{ (item.roles || []).map(roleLabel).join(', ') }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </template>
          </template>

          <!-- Reset result -->
          <template v-if="result">
            <div class="alert alert-warning py-2 d-flex flex-wrap align-items-center gap-2">
              <span class="small flex-grow-1">
                {{ result.reset.length }} password(s) reset. The new passwords are shown only now; download them and
                share them with each person.
              </span>
              <button
                v-if="result.reset.length"
                type="button"
                class="btn btn-sm btn-warning"
                @click="downloadResetCredentials"
              >
                Download credentials (CSV)
              </button>
            </div>
            <div v-if="result.reset.length" class="table-responsive mb-3">
              <table class="table table-sm align-middle mb-0">
                <thead>
                  <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Temporary Password</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="item in result.reset" :key="item.email">
                    <td>{{ item.name }}</td>
                    <td>{{ item.email }}</td>
                    <td><code>{{ item.temporary_password }}</code></td>
                  </tr>
                </tbody>
              </table>
            </div>
            <ul v-if="result.skipped.length" class="small text-muted mb-0">
              <li v-for="item in result.skipped" :key="item.id">{{ item.email }}: {{ item.reason }}</li>
            </ul>
          </template>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="close">
            {{ result ? 'Done' : 'Cancel' }}
          </button>
          <button v-if="!scanned" type="button" class="btn btn-primary" :disabled="scanning" @click="scan">
            <span v-if="scanning" class="spinner-border spinner-border-sm me-1"></span>
            Check accounts
          </button>
          <button
            v-else-if="!result && resettable.length"
            type="button"
            class="btn btn-danger"
            :disabled="resetting"
            @click="reset"
          >
            <span v-if="resetting" class="spinner-border spinner-border-sm me-1"></span>
            Reset {{ resettable.length }} password(s)
          </button>
        </div>
    </template>
  </AppModal>
</template>

<script setup>
import AppModal from '@/components/ui/AppModal.vue'
import { computed, ref } from 'vue'
import { scanDefaultPasswords, resetDefaultPasswords } from '@/api/users'
import { downloadCredentialsCsv } from '@/utils/credentials'
import { formatApiError } from '@/utils/apiErrors'
import { roleLabel } from '@/utils/roles'
import { confirmDialog } from '@/composables/useConfirm'
import { PASSWORDS_CLOSE_WARNING } from '@/utils/forms'

defineEmits(['close'])

const scanning = ref(false)
const scanned = ref(false)
const resetting = ref(false)
const matches = ref([])
const total = ref(0)
const scannedCount = ref(0)
const result = ref(null)
const error = ref('')
const credentialsSaved = ref(false)

const hasUnsavedPasswords = computed(() => !credentialsSaved.value && Boolean(result.value?.reset?.length))

const downloadResetCredentials = () => {
  downloadCredentialsCsv(result.value.reset, 'reset-credentials.csv')
  credentialsSaved.value = true
}

const busy = computed(() => scanning.value || resetting.value)
const progress = computed(() => (total.value ? Math.round((scannedCount.value / total.value) * 100) : 0))
const selfMatch = computed(() => matches.value.some((m) => m.is_self))
const resettable = computed(() => matches.value.filter((m) => !m.is_self))

const scan = async () => {
  scanning.value = true
  error.value = ''
  matches.value = []
  let afterId = 0
  try {
    // The server checks a time-boxed batch per request; keep going until done.
    for (;;) {
      const { data } = await scanDefaultPasswords(afterId)
      matches.value.push(...(data.matches || []))
      total.value = data.total_users
      scannedCount.value = data.scanned_up_to
      if (data.done) break
      afterId = data.next_after_id
    }
    scanned.value = true
  } catch (err) {
    error.value = formatApiError(err, 'Could not check accounts.')
  } finally {
    scanning.value = false
  }
}

const reset = async () => {
  const ok = await confirmDialog.confirm({
    title: 'Reset passwords?',
    message: `${resettable.value.length} account(s) will get a new random password and be signed out. You will need to share the new passwords with them.`,
    confirmText: 'Reset passwords',
    variant: 'danger',
  })
  if (!ok) return

  resetting.value = true
  error.value = ''
  try {
    const ids = resettable.value.map((m) => m.id)
    const combined = { reset: [], skipped: [] }
    for (let i = 0; i < ids.length; i += 200) {
      const { data } = await resetDefaultPasswords(ids.slice(i, i + 200))
      combined.reset.push(...data.reset)
      combined.skipped.push(...data.skipped)
    }
    result.value = combined
  } catch (err) {
    error.value = formatApiError(err, 'Could not reset passwords.')
  } finally {
    resetting.value = false
  }
}
</script>
