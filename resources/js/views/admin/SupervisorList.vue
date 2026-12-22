<template>
  <div>
    <PageHeader
      title="Supervisors"
      subtitle="Supervision workload by project phase"
      breadcrumb="Supervisors"
    />

    <div class="row g-3 mb-3">
      <div class="col-6 col-md-3">
        <div class="summary-card">
          <div class="summary-card__label">Supervisors</div>
          <div class="summary-card__value">{{ supervisors.length }}</div>
        </div>
      </div>
      <div class="col-6 col-md-3">
        <div class="summary-card">
          <div class="summary-card__label">Proposal Groups</div>
          <div class="summary-card__value">{{ totals.proposal }}</div>
        </div>
      </div>
      <div class="col-6 col-md-3">
        <div class="summary-card">
          <div class="summary-card__label">Phase-1 Groups</div>
          <div class="summary-card__value">{{ totals.phase1 }}</div>
        </div>
      </div>
      <div class="col-6 col-md-3">
        <div class="summary-card">
          <div class="summary-card__label">Phase-2 Groups</div>
          <div class="summary-card__value">{{ totals.phase2 }}</div>
        </div>
      </div>
    </div>

    <AppCard title="Filter Supervisors" class="mb-3">
      <div class="row g-3 align-items-end filter-toolbar">
        <div class="col-md-6">
          <label class="form-label">Search</label>
          <input
            v-model="filters.search"
            type="search"
            class="form-control"
            placeholder="Name, email, phone..."
            @keyup.enter="loadSupervisors"
          />
        </div>
        <div class="col-md-3">
          <label class="form-label">Status</label>
          <select v-model="filters.status" class="form-select">
            <option value="">All statuses</option>
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
            <option value="suspended">Suspended</option>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label">Program</label>
          <select v-model="filters.program_id" class="form-select">
            <option value="">All programs</option>
            <option v-for="program in programFilterOptions" :key="program.id" :value="program.id">
              {{ program.name }}
            </option>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label">Quick Filter</label>
          <select v-model="filters.quick" class="form-select">
            <option value="">All supervisors</option>
            <option value="has_projects">Has supervised projects</option>
            <option value="at_capacity">At/near capacity</option>
            <option value="inactive">Inactive or suspended</option>
          </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
          <button type="button" class="btn btn-primary btn-sm" @click="loadSupervisors">Apply</button>
          <button type="button" class="btn btn-outline-secondary btn-sm" @click="resetFilters">Reset</button>
        </div>
      </div>
    </AppCard>

    <DataTable title="All Supervisors" :columns="columns" :rows="supervisors" :mobile-card-view="true" :loading="listLoading" :error="listError" @retry="loadSupervisors">
      <template #cell-name="{ row }">
        <div class="avatar-cell">
          <img :src="avatarUrl(row.name)" :alt="row.name" />
          <div>
            <router-link
              v-if="canViewProjects"
              :to="supervisorProjectsRoute(row)"
              class="name text-decoration-none"
            >
              {{ row.name }}
            </router-link>
            <div v-else class="name">{{ row.name }}</div>
            <div class="email">{{ row.email }}</div>
          </div>
        </div>
      </template>
      <template #cell-program="{ row }">
        <span class="text-muted small">{{ row.program_name || '—' }}</span>
      </template>
      <template #cell-proposal_groups="{ row }">
        <AppBadge variant="primary">{{ row.proposal_groups }}</AppBadge>
      </template>
      <template #cell-phase_1_groups="{ row }">
        <AppBadge variant="info">{{ row.phase_1_groups }}</AppBadge>
      </template>
      <template #cell-phase_2_groups="{ row }">
        <AppBadge variant="success">{{ row.phase_2_groups }}</AppBadge>
      </template>
      <template #cell-total_groups="{ row }">
        <strong>{{ row.total_groups }}</strong>
      </template>
      <template #cell-capacity="{ row }">
        <span class="text-muted small">{{ capacitySummary(row) }}</span>
      </template>
      <template #cell-status="{ row }">
        <AppBadge :variant="statusVariant(row.status)">{{ row.status }}</AppBadge>
      </template>
      <template #cell-actions="{ row }">
        <router-link
          v-if="canViewProjects"
          :to="supervisorProjectsRoute(row)"
          class="action-btn"
          title="View Projects"
        >
          <i class="bi bi-folder2-open"></i>
        </router-link>
        <button
          v-if="canManageLimits"
          type="button"
          class="action-btn"
          title="Edit Limits"
          :aria-label="`Edit limits for ${row.name}`"
          @click="openLimitEditor(row)"
        >
          <i class="bi bi-sliders" aria-hidden="true"></i>
        </button>
      </template>
    </DataTable>

    <EmptyState
      v-if="!supervisors.length"
      title="No supervisors found"
      description="Try changing your filters or add supervisors from Faculty Management."
      icon="bi bi-person-badge"
    />

    <AppModal
      :open="limitEditor.open"
      :track="limitEditor.form"
      :busy="limitEditor.saving"
      @close="closeLimitEditor"
    >
      <template #header="{ titleId }">
        <h5 :id="titleId" class="modal-title">Supervision Limits — {{ limitEditor.supervisor?.name }}</h5>
      </template>
      <template #default="{ close }">
          <form @submit.prevent="saveLimits">
            <div class="modal-body">
              <p class="text-muted small">
                Leave blank to use the default limits from Proposal Settings.
              </p>
              <div v-if="limitEditor.error" class="alert alert-danger py-2" role="alert">{{ limitEditor.error }}</div>
              <div class="row g-3">
                <div class="col-md-4">
                  <label for="sup-limit-proposal" class="form-label">Proposal</label>
                  <input
                    id="sup-limit-proposal"
                    v-model="limitEditor.form.proposal"
                    step="1"
                    inputmode="numeric"
                    type="number"
                    min="0"
                    max="100"
                    class="form-control"
                    placeholder="Default"
                  />
                  <div class="form-text">Current: {{ limitEditor.supervisor?.proposal_groups }}/{{ limitEditor.supervisor?.effective_limit_proposal }}</div>
                </div>
                <div class="col-md-4">
                  <label for="sup-limit-phase_1" class="form-label">Phase-1</label>
                  <input
                    id="sup-limit-phase_1"
                    v-model="limitEditor.form.phase_1"
                    step="1"
                    inputmode="numeric"
                    type="number"
                    min="0"
                    max="100"
                    class="form-control"
                    placeholder="Default"
                  />
                  <div class="form-text">Current: {{ limitEditor.supervisor?.phase_1_groups }}/{{ limitEditor.supervisor?.effective_limit_phase_1 }}</div>
                </div>
                <div class="col-md-4">
                  <label for="sup-limit-phase_2" class="form-label">Phase-2</label>
                  <input
                    id="sup-limit-phase_2"
                    v-model="limitEditor.form.phase_2"
                    step="1"
                    inputmode="numeric"
                    type="number"
                    min="0"
                    max="100"
                    class="form-control"
                    placeholder="Default"
                  />
                  <div class="form-text">Current: {{ limitEditor.supervisor?.phase_2_groups }}/{{ limitEditor.supervisor?.effective_limit_phase_2 }}</div>
                </div>
              </div>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="limitEditor.saving" @click="close">Cancel</button>
              <SubmitButton :loading="limitEditor.saving" size="sm">Save Limits</SubmitButton>
            </div>
          </form>
      </template>
    </AppModal>
  </div>
</template>

<script setup>
import AppModal from '@/components/ui/AppModal.vue'
import SubmitButton from '@/components/ui/SubmitButton.vue'
import { confirmDialog } from '@/composables/useConfirm'
import { avatarDataUrl } from '@/utils/avatar'
import { computed, onMounted, reactive, ref } from 'vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import AppCard from '@/components/ui/AppCard.vue'
import DataTable from '@/components/table/DataTable.vue'
import AppBadge from '@/components/ui/AppBadge.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import { fetchSupervisorOverview } from '@/api/supervisors'
import { updateSupervisorLimits } from '@/api/proposals'
import { useAuthStore } from '@/stores/auth'
import { formatApiError } from '@/utils/apiErrors'
import { toast } from '@/composables/useToast'

const authStore = useAuthStore()
const supervisors = ref([])
const canManageLimits = computed(() => authStore.canManageProposalSettings)
const canViewProjects = computed(() => authStore.canViewAllProjects)

const limitEditor = reactive({
  open: false,
  saving: false,
  error: '',
  supervisor: null,
  form: {
    proposal: '',
    phase_1: '',
    phase_2: '',
  },
})

const filters = reactive({
  search: '',
  status: '',
  program_id: '',
  quick: '',
})

const programFilterOptions = computed(() => authStore.accessiblePrograms || [])

const columns = computed(() => {
  const base = [
    { key: 'name', label: 'Supervisor' },
    { key: 'program', label: 'Program' },
    { key: 'proposal_groups', label: 'Proposal' },
    { key: 'phase_1_groups', label: 'Phase-1' },
    { key: 'phase_2_groups', label: 'Phase-2' },
    { key: 'total_groups', label: 'Total Groups' },
    { key: 'capacity', label: 'Capacity' },
    { key: 'status', label: 'Status' },
  ]

  if (canViewProjects.value || canManageLimits.value) {
    base.push({ key: 'actions', label: 'Actions' })
  }

  return base
})

const supervisorProjectsRoute = (row) => ({
  name: 'admin-supervisor-projects',
  params: { supervisorId: row.id },
  query: { name: row.name },
})

const totals = computed(() =>
  supervisors.value.reduce(
    (acc, row) => ({
      proposal: acc.proposal + row.proposal_groups,
      phase1: acc.phase1 + row.phase_1_groups,
      phase2: acc.phase2 + row.phase_2_groups,
    }),
    { proposal: 0, phase1: 0, phase2: 0 }
  )
)

const avatarUrl = (name) =>
  avatarDataUrl(name)

const capacitySummary = (row) => {
  const parts = [
    `P ${row.proposal_groups}/${row.effective_limit_proposal ?? '—'}`,
    `1 ${row.phase_1_groups}/${row.effective_limit_phase_1 ?? '—'}`,
    `2 ${row.phase_2_groups}/${row.effective_limit_phase_2 ?? '—'}`,
  ]

  return parts.join(' · ')
}

const statusVariant = (status) => ({
  active: 'success',
  inactive: 'secondary',
  suspended: 'danger',
}[status] || 'secondary')

const buildParams = () => {
  const params = {}
  if (filters.search.trim()) params.search = filters.search.trim()
  if (filters.status) params.status = filters.status
  if (filters.program_id) params.program_id = filters.program_id
  return params
}

const listLoading = ref(false)
const listError = ref('')

const loadSupervisors = async () => {
  listLoading.value = true
  listError.value = ''
  let res
  try {
    res = await fetchSupervisorOverview(buildParams())
  } catch (err) {
    listError.value = err?.response?.data?.message || 'Could not load the supervisors.'
    return
  } finally {
    listLoading.value = false
  }
  let rows = res.data || []

  if (filters.quick === 'has_projects') {
    rows = rows.filter((row) => row.total_groups > 0)
  } else if (filters.quick === 'at_capacity') {
    rows = rows.filter((row) =>
      row.total_groups >= (row.effective_limit_proposal || 999)
      || row.proposal_groups >= (row.effective_limit_proposal || 999)
    )
  } else if (filters.quick === 'inactive') {
    rows = rows.filter((row) => row.status !== 'active')
  }

  supervisors.value = rows
}

const resetFilters = () => {
  filters.search = ''
  filters.status = ''
  filters.program_id = ''
  filters.quick = ''
  loadSupervisors()
}

const openLimitEditor = (row) => {
  limitEditor.supervisor = row
  limitEditor.form.proposal = row.supervision_limit_proposal ?? ''
  limitEditor.form.phase_1 = row.supervision_limit_phase_1 ?? ''
  limitEditor.form.phase_2 = row.supervision_limit_phase_2 ?? ''
  limitEditor.error = ''
  limitEditor.open = true
}

const closeLimitEditor = () => {
  limitEditor.open = false
  limitEditor.supervisor = null
  limitEditor.error = ''
}

const parseLimit = (value) => {
  if (value === '' || value === null || value === undefined) {
    return null
  }

  return Number(value)
}

const saveLimits = async () => {
  if (!limitEditor.supervisor) return

  const fields = [
    { key: 'proposal', label: 'Proposal', current: Number(limitEditor.supervisor?.proposal_groups ?? 0) },
    { key: 'phase_1', label: 'Phase-1', current: Number(limitEditor.supervisor?.phase_1_groups ?? 0) },
    { key: 'phase_2', label: 'Phase-2', current: Number(limitEditor.supervisor?.phase_2_groups ?? 0) },
  ]
  const invalid = fields.find(({ key }) => {
    const value = limitEditor.form[key]
    if (value === '' || value === null || value === undefined) return false
    const number = Number(value)
    return !Number.isInteger(number) || number < 0 || number > 100
  })
  if (invalid) {
    limitEditor.error = `${invalid.label} limit must be a whole number from 0 to 100, or blank for the default.`
    return
  }
  const below = fields.filter(({ key, current }) => {
    const limit = parseLimit(limitEditor.form[key])
    return limit !== null && limit < current
  })
  if (below.length) {
    const ok = await confirmDialog.confirm({
      title: 'Limit below current load?',
      message: below.map(({ label, current, key }) => `${label}: already has ${current}, new limit ${parseLimit(limitEditor.form[key])}.`).join('\n')
        + '\nExisting projects stay assigned; no new ones can be added until the count drops below the limit.',
      confirmText: 'Save anyway',
      variant: 'warning',
    })
    if (!ok) return
  }

  limitEditor.saving = true
  limitEditor.error = ''

  try {
    const res = await updateSupervisorLimits(limitEditor.supervisor.id, {
      supervision_limit_proposal: parseLimit(limitEditor.form.proposal),
      supervision_limit_phase_1: parseLimit(limitEditor.form.phase_1),
      supervision_limit_phase_2: parseLimit(limitEditor.form.phase_2),
    })

    const index = supervisors.value.findIndex((row) => row.id === limitEditor.supervisor.id)
    if (index >= 0) {
      supervisors.value[index] = res.data
    }

    closeLimitEditor()
    toast.success('Supervision limits updated.')
  } catch (error) {
    limitEditor.error = formatApiError(error)
  } finally {
    limitEditor.saving = false
  }
}

onMounted(loadSupervisors)
</script>

<style scoped>
.summary-card {
  background: #fff;
  border: 1px solid #ebe9f1;
  border-radius: 0.428rem;
  padding: 1rem 1.15rem;
}

.summary-card__label {
  color: #6e6b7b;
  font-size: 0.82rem;
  margin-bottom: 0.25rem;
}

.summary-card__value {
  color: #5e5873;
  font-size: 1.35rem;
  font-weight: 700;
}
</style>
