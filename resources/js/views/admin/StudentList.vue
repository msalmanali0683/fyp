<template>
  <div>
    <PageHeader title="Students" subtitle="Manage student accounts and proposal enrollment" breadcrumb="Students">
      <template #actions>
        <button type="button" class="btn btn-primary btn-sm" @click="openCreate">
          <i class="bi bi-plus-lg me-1"></i> Add Student
        </button>
      </template>
    </PageHeader>

    <AppCard title="Filter Students" class="mb-3">
      <div class="row g-3 align-items-end filter-toolbar">
        <div class="col-md-5">
          <label for="students-search" class="form-label">Search</label>
          <input
            id="students-search" v-model="filters.search"
            type="search"
            class="form-control"
            placeholder="Name, email, SAP ID..."
            @keyup.enter="applyFilters"
          />
        </div>
        <div class="col-md-3">
          <label for="students-status" class="form-label">Status</label>
          <select id="students-status" v-model="filters.status" class="form-select">
            <option value="">All statuses</option>
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
            <option value="suspended">Suspended</option>
          </select>
        </div>
        <div class="col-md-2">
          <label for="students-enrolled" class="form-label">Proposal Enrolled</label>
          <select id="students-enrolled" v-model="filters.is_proposal_enrolled" class="form-select">
            <option value="">All</option>
            <option value="1">Enrolled</option>
            <option value="0">Not enrolled</option>
          </select>
        </div>
        <div class="col-md-2">
          <label for="students-team" class="form-label">Team Status</label>
          <select id="students-team" v-model="filters.in_team" class="form-select">
            <option value="">All</option>
            <option value="1">In team</option>
            <option value="0">Not in team</option>
          </select>
        </div>
        <div class="col-md-4">
          <label for="students-program" class="form-label">Program</label>
          <select id="students-program" v-model="filters.program_id" class="form-select">
            <option value="">All programs</option>
            <option v-for="program in programFilterOptions" :key="program.id" :value="program.id">
              {{ program.name }}
            </option>
          </select>
        </div>
        <div class="col-md-4">
          <label for="students-session" class="form-label">Proposal Session</label>
          <select id="students-session" v-model="filters.session" class="form-select">
            <option value="">All sessions</option>
            <option v-for="session in sessionFilterOptions" :key="session.id" :value="session.code">
              {{ session.name }} ({{ session.code }})
            </option>
          </select>
        </div>
        <div class="col-md-12 col-lg-auto d-flex gap-2">
          <button type="button" class="btn btn-primary btn-sm" @click="applyFilters">Apply</button>
          <button type="button" class="btn btn-outline-secondary btn-sm" @click="resetFilters">Reset</button>
        </div>
      </div>
    </AppCard>

    <DataTable
      title="All Students"
      :columns="columns"
      :rows="students"
      :mobile-card-view="true"
      :loading="list.loading.value"
      :error="list.error.value"
      :pagination="list.meta"
      @page-change="loadStudents"
      @per-page-change="list.setPerPage"
      @retry="loadStudents()"
    >
      <template #cell-name="{ row }">
        <div class="avatar-cell">
          <img :src="avatarUrl(row.name)" :alt="row.name" />
          <div>
            <div class="name">{{ row.name }}</div>
            <div class="email">{{ row.email }}</div>
          </div>
        </div>
      </template>
      <template #cell-sap_id="{ row }">
        {{ row.sap_id || row.registration_no || '—' }}
      </template>
      <template #cell-program="{ row }">
        <span class="text-muted small">{{ row.program_name || row.program || '—' }}</span>
      </template>
      <template #cell-session="{ row }">
        <AppBadge v-if="row.session" variant="info">{{ row.session }}</AppBadge>
        <span v-else class="text-muted">—</span>
      </template>
      <template #cell-roles="{ row }">
        <AppBadge v-for="role in row.roles" :key="role" variant="primary" class="me-1 mb-1">{{ roleLabel(role) }}</AppBadge>
      </template>
      <template #cell-is_proposal_enrolled="{ row }">
        <AppBadge :variant="row.is_proposal_enrolled ? 'success' : 'secondary'">
          {{ row.is_proposal_enrolled ? 'Enrolled' : 'Not enrolled' }}
        </AppBadge>
      </template>
      <template #cell-team_status="{ row }">
        <div>
          <AppBadge :variant="teamStatusVariant(row.team_status)">
            {{ row.team_status?.label || 'Not in team' }}
          </AppBadge>
          <div v-if="row.team_status?.project_title" class="text-muted small mt-1">
            {{ row.team_status.project_title }}
          </div>
        </div>
      </template>
      <template #cell-status="{ row }">
        <AppBadge :variant="statusVariant(row.status)">{{ row.status }}</AppBadge>
      </template>
      <template #actions="{ row }">
        <router-link
          v-if="row.team_status?.project_id"
          :to="`/projects/${row.team_status.project_id}`"
          class="action-btn"
          title="View Project"
          :aria-label="`View project of ${row.name}`"
        >
          <i class="bi bi-eye" aria-hidden="true"></i>
        </router-link>
        <button type="button" class="action-btn" title="Edit" :aria-label="`Edit ${row.name}`" @click="openEdit(row)">
          <i class="bi bi-pencil" aria-hidden="true"></i>
        </button>
        <button type="button" class="action-btn danger" title="Delete" :aria-label="`Delete ${row.name}`" @click="removeStudent(row)">
          <i class="bi bi-trash" aria-hidden="true"></i>
        </button>
      </template>
    </DataTable>

    <EmptyState
      v-if="!students.length"
      title="No students found"
      description="Adjust your filters or import students for the active proposal session."
      icon="bi bi-mortarboard"
    />
  </div>

  <AppModal
    :open="showModal"
    :title="editingStudent ? 'Edit Student' : 'Add Student'"
    size="lg"
    :track="form"
    :busy="saving"
    @close="closeModal"
  >
    <template #default="{ close }">
        <form @submit.prevent="saveStudent">
          <div class="modal-body">
            <div v-if="formError" class="alert alert-danger py-2" role="alert">{{ formError }}</div>
            <div class="row g-3">
              <FormField id="student-name" label="Name" required :error="fe.get('name')" wrapper-class="col-md-6" v-slot="f">
                <input :id="f.id" v-bind="f.attrs" v-model="form.name" type="text" class="form-control" :class="f.inputClass" maxlength="255" @input="fe.clear('name')" />
              </FormField>
              <FormField id="student-sap" label="SAP ID (Roll No)" :error="fe.get('registration_no')" wrapper-class="col-md-6" v-slot="f">
                <input :id="f.id" v-bind="f.attrs" v-model="form.registration_no" type="text" class="form-control" :class="f.inputClass" maxlength="50" placeholder="SAP-2024-011" @input="fe.clear('registration_no')" />
              </FormField>
              <FormField id="student-email" label="Email" required :error="fe.get('email')" wrapper-class="col-md-6" v-slot="f">
                <input :id="f.id" v-bind="f.attrs" v-model="form.email" type="email" class="form-control" :class="f.inputClass" maxlength="255" @input="fe.clear('email')" />
              </FormField>
              <FormField id="student-phone" label="Phone" :error="fe.get('phone')" :hint="PHONE_HINT" wrapper-class="col-md-6" v-slot="f">
                <input :id="f.id" v-bind="f.attrs" v-model="form.phone" type="tel" class="form-control" :class="f.inputClass" maxlength="20" placeholder="03xx-xxxxxxx" @input="fe.clear('phone')" />
              </FormField>
              <FormField id="student-father" label="Father Name" :error="fe.get('father_name')" wrapper-class="col-md-6" v-slot="f">
                <input :id="f.id" v-bind="f.attrs" v-model="form.father_name" type="text" class="form-control" :class="f.inputClass" maxlength="255" @input="fe.clear('father_name')" />
              </FormField>
              <div class="col-12">
                <ProgramDepartmentFields
                  v-model:department-id="form.department_id"
                  v-model:program-id="form.program_id"
                  :required="true"
                />
              </div>
              <div class="col-md-6">
                <ProposalSessionPicker
                  v-model="form.session"
                  :options="sessionOptions"
                  :program-id="form.program_id"
                  label="Proposal Session"
                  hint="Choose the proposal session created for this student's program."
                />
              </div>
              <FormField v-if="!editingStudent" id="student-password" label="Password" required :error="fe.get('password')" hint="At least 8 characters." wrapper-class="col-md-6" v-slot="f">
                <PasswordInput :id="f.id" v-model="form.password" :invalid="f.invalid" autocomplete="new-password" required @update:model-value="fe.clear('password')" />
              </FormField>
              <FormField id="student-status" label="Status" wrapper-class="col-md-6" v-slot="f">
                <select :id="f.id" v-model="form.status" class="form-select">
                  <option value="active">Active</option>
                  <option value="inactive">Inactive</option>
                  <option value="suspended">Suspended</option>
                </select>
              </FormField>
              <div class="col-md-6">
                <label class="form-label d-block">Proposal Enrollment</label>
                <div class="form-check form-switch mt-2">
                  <input id="enrolled" v-model="form.is_proposal_enrolled" class="form-check-input" type="checkbox" />
                  <label class="form-check-label" for="enrolled">Enrolled for proposal phase</label>
                </div>
              </div>
            </div>
            <UserAccessFields
              v-model:roles="form.roles"
              v-model:direct-permissions="form.direct_permissions"
              :available-roles="STUDENT_ROLE_OPTIONS"
              :locked-roles="['student']"
              :permission-groups="permissionGroups"
              hide-permissions
              id-prefix="student"
            />
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" :disabled="saving" @click="close">Cancel</button>
            <SubmitButton :loading="saving">Save</SubmitButton>
          </div>
        </form>
    </template>
  </AppModal>
</template>

<script setup>
import { usePagedList } from '@/composables/usePagedList'
import { avatarDataUrl } from '@/utils/avatar'
import { onMounted, reactive, ref, computed, watch } from 'vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import AppCard from '@/components/ui/AppCard.vue'
import DataTable from '@/components/table/DataTable.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import AppBadge from '@/components/ui/AppBadge.vue'
import UserAccessFields from '@/components/admin/UserAccessFields.vue'
import ProgramDepartmentFields from '@/components/admin/ProgramDepartmentFields.vue'
import ProposalSessionPicker from '@/components/admin/ProposalSessionPicker.vue'
import { formatApiError } from '@/utils/apiErrors'
import { fetchStudents, createStudent, updateStudent, deleteStudent } from '@/api/students'
import { fetchPermissions } from '@/api/permissions'
import { fetchProposalSessionOptions } from '@/api/proposalSessions'
import { STUDENT_ROLE_OPTIONS, roleLabel } from '@/utils/roles'
import { useAuthStore } from '@/stores/auth'
import { toast } from '@/composables/useToast'
import { confirmDialog } from '@/composables/useConfirm'
import { useFormErrors } from '@/composables/useFormErrors'
import AppModal from '@/components/ui/AppModal.vue'
import FormField from '@/components/ui/FormField.vue'
import SubmitButton from '@/components/ui/SubmitButton.vue'
import PasswordInput from '@/components/ui/PasswordInput.vue'
import { PHONE_HINT, useDebouncedSearch } from '@/utils/forms'

const authStore = useAuthStore()
const fe = useFormErrors()
const STUDENT_FIELDS = ['name', 'email', 'phone', 'password', 'registration_no', 'father_name']

const permissionGroups = ref([])
const sessionOptions = ref([])
const showModal = ref(false)
const editingStudent = ref(null)
const saving = ref(false)
const formError = ref('')

const filters = reactive({
  search: '',
  status: '',
  is_proposal_enrolled: '',
  in_team: '',
  program_id: '',
  session: '',
})

const programFilterOptions = computed(() => authStore.accessiblePrograms || [])
const sessionFilterOptions = ref([])

const form = reactive({
  name: '',
  email: '',
  phone: '',
  password: '',
  registration_no: '',
  father_name: '',
  program: '',
  department: '',
  department_id: null,
  program_id: null,
  session: '',
  is_proposal_enrolled: false,
  roles: ['student'],
  direct_permissions: [],
  status: 'active',
})

const columns = [
  { key: 'name', label: 'Student' },
  { key: 'sap_id', label: 'SAP ID' },
  { key: 'program', label: 'Program' },
  { key: 'session', label: 'Session' },
  { key: 'roles', label: 'Roles' },
  { key: 'is_proposal_enrolled', label: 'Proposal' },
  { key: 'team_status', label: 'Team' },
  { key: 'status', label: 'Status' },
]

const avatarUrl = (name) =>
  avatarDataUrl(name)

const statusVariant = (status) => ({
  active: 'success',
  inactive: 'secondary',
  suspended: 'danger',
}[status] || 'secondary')

const teamStatusVariant = (teamStatus) => {
  if (teamStatus?.team_role === 'leader') return 'primary'
  if (teamStatus?.team_role === 'member') return 'info'
  return 'secondary'
}

const buildParams = () => {
  const params = {}
  if (filters.search.trim()) params.search = filters.search.trim()
  if (filters.status) params.status = filters.status
  if (filters.is_proposal_enrolled !== '') params.is_proposal_enrolled = filters.is_proposal_enrolled
  if (filters.in_team !== '') params.in_team = filters.in_team
  if (filters.program_id) params.program_id = filters.program_id
  if (filters.session) params.session = filters.session
  return params
}

const loadSessionFilterOptions = async () => {
  try {
    const res = await fetchProposalSessionOptions({ include_all: 1 })
    sessionFilterOptions.value = res.data?.sessions || []
  } catch {
    sessionFilterOptions.value = []
  }
}

// Server-paginated; loadStudents() reloads the current page, loadStudents(1) the first.
const list = usePagedList((paging) => fetchStudents({ ...buildParams(), ...paging }))
const students = list.rows
const loadStudents = (page) => list.load(page)

const applyFilters = useDebouncedSearch(
  () => [filters.search, filters.status, filters.is_proposal_enrolled, filters.in_team, filters.program_id, filters.session],
  () => loadStudents(1)
)

const resetFilters = () => {
  filters.search = ''
  filters.status = ''
  filters.is_proposal_enrolled = ''
  filters.in_team = ''
  filters.program_id = ''
  filters.session = ''
  // The filter watcher reloads the list.
}

const resetForm = () => {
  form.name = ''
  form.email = ''
  form.phone = ''
  form.password = ''
  form.registration_no = ''
  form.father_name = ''
  form.program = ''
  form.department = ''
  form.department_id = authStore.user?.department_id || null
  form.program_id = authStore.user?.program_id || null
  form.session = ''
  form.is_proposal_enrolled = false
  form.roles = ['student']
  form.direct_permissions = []
  form.status = 'active'
  formError.value = ''
  fe.reset()
}

const loadSessionOptions = async (programId = null) => {
  try {
    const params = programId ? { program_id: programId } : {}
    const res = await fetchProposalSessionOptions(params)
    sessionOptions.value = res.data?.sessions || []
  } catch {
    sessionOptions.value = []
  }
}

const openCreate = () => {
  editingStudent.value = null
  resetForm()
  showModal.value = true
  loadSessionOptions(form.program_id)
}

const openEdit = (student) => {
  editingStudent.value = student
  form.name = student.name
  form.email = student.email
  form.phone = student.phone || ''
  form.registration_no = student.registration_no || student.sap_id || ''
  form.father_name = student.father_name || ''
  form.program = student.program || ''
  form.department = student.department || ''
  form.department_id = student.department_id || null
  form.program_id = student.program_id || null
  form.session = student.session || ''
  form.is_proposal_enrolled = !!student.is_proposal_enrolled
  form.roles = ['student']
  form.direct_permissions = []
  form.status = student.status
  formError.value = ''
  fe.reset()
  showModal.value = true
  loadSessionOptions(form.program_id)
}

const closeModal = () => {
  showModal.value = false
}

const saveStudent = async () => {
  if (!form.roles.length) {
    formError.value = 'Student role is required.'
    return
  }

  if (!form.program_id) {
    formError.value = 'Program is required.'
    return
  }

  saving.value = true
  formError.value = ''
  const payload = {
    name: form.name,
    email: form.email,
    phone: form.phone,
    registration_no: form.registration_no,
    father_name: form.father_name,
    program: form.program,
    department: form.department,
    department_id: form.department_id,
    program_id: form.program_id,
    session: form.session,
    is_proposal_enrolled: form.is_proposal_enrolled,
    roles: form.roles,
    permissions: form.direct_permissions,
    status: form.status,
  }
  try {
    if (editingStudent.value) {
      await updateStudent(editingStudent.value.id, payload)
    } else {
      await createStudent({ ...payload, password: form.password })
    }
    toast.success(editingStudent.value ? `${form.name} updated.` : `${form.name} added.`)
    closeModal()
    await loadStudents()
  } catch (err) {
    fe.capture(err, 'Save failed.', STUDENT_FIELDS)
    formError.value = fe.message.value
  } finally {
    saving.value = false
  }
}

const removeStudent = async (student) => {
  const team = student.team_status?.project_title
  const ok = await confirmDialog.confirm({
    title: 'Delete student?',
    message: `${student.name} (${student.registration_no || student.email}) will lose access immediately.`
      + (team ? ` They are a member of "${team}".` : '')
      + ' This can\'t be undone.',
    confirmText: 'Delete student',
    variant: 'danger',
  })
  if (!ok) return
  try {
    await deleteStudent(student.id)
    toast.success(`${student.name} deleted.`)
    await loadStudents()
  } catch (err) {
    toast.error(formatApiError(err, 'Delete failed.'))
  }
}

onMounted(async () => {
  const permsRes = await fetchPermissions()
  permissionGroups.value = permsRes.data.groups || []
  await Promise.all([loadSessionFilterOptions(), loadStudents()])
})

watch(
  () => form.program_id,
  (programId) => {
    if (!showModal.value) {
      return
    }

    loadSessionOptions(programId)
  }
)
</script>
