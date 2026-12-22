<template>
  <div>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <div>
        <h5 class="mb-1">Evaluators</h5>
        <p class="text-muted small mb-0">Only faculty members can be assigned as evaluators.</p>
      </div>
      <div class="d-flex gap-2">
        <router-link to="/admin/evaluators" class="btn btn-outline-secondary btn-sm">
          <i class="bi bi-bar-chart me-1"></i> Workload Overview
        </router-link>
        <button type="button" class="btn btn-primary btn-sm" @click="openCreate">
          <i class="bi bi-plus-lg me-1"></i> Add Evaluator
        </button>
      </div>
    </div>

    <AppCard title="Filter Evaluators" class="mb-3">
      <div class="row g-3 align-items-end filter-toolbar">
        <div class="col-md-6">
          <label for="evaluators-search" class="form-label">Search</label>
          <input
            id="evaluators-search" v-model="filters.search"
            type="search"
            class="form-control"
            placeholder="Name, email, phone..."
            @keyup.enter="applyFilters"
          />
        </div>
        <div class="col-md-3">
          <label for="evaluators-status" class="form-label">Status</label>
          <select id="evaluators-status" v-model="filters.status" class="form-select">
            <option value="">All statuses</option>
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
            <option value="suspended">Suspended</option>
          </select>
        </div>
        <div class="col-md-3">
          <label for="evaluators-program" class="form-label">Program</label>
          <select id="evaluators-program" v-model="filters.program_id" class="form-select">
            <option value="">All programs</option>
            <option v-for="program in programFilterOptions" :key="program.id" :value="program.id">
              {{ program.name }}
            </option>
          </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
          <button type="button" class="btn btn-primary btn-sm" @click="applyFilters">Apply</button>
          <button type="button" class="btn btn-outline-secondary btn-sm" @click="resetFilters">Reset</button>
        </div>
      </div>
    </AppCard>

    <DataTable
      title="All Evaluators"
      :columns="columns"
      :rows="users"
      :mobile-card-view="true"
      :loading="list.loading.value"
      :error="list.error.value"
      :pagination="list.meta"
      @page-change="loadUsers"
      @per-page-change="list.setPerPage"
      @retry="loadUsers()"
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
      <template #cell-is_faculty_member="{ row }">
        <AppBadge :variant="row.is_faculty_member ? 'success' : 'danger'">
          {{ row.is_faculty_member ? 'Faculty Member' : 'Not Faculty' }}
        </AppBadge>
      </template>
      <template #cell-program="{ row }">
        <span class="text-muted small">{{ row.program_name || row.program || '—' }}</span>
      </template>
      <template #cell-roles="{ row }">
        <AppBadge v-for="role in row.roles" :key="role" variant="primary" class="me-1 mb-1">{{ roleLabel(role) }}</AppBadge>
      </template>
      <template #cell-direct_permissions="{ row }">
        <AppBadge
          v-for="perm in (row.direct_permissions || []).slice(0, 2)"
          :key="perm"
          variant="info"
          class="me-1 mb-1"
        >
          {{ perm }}
        </AppBadge>
        <span v-if="(row.direct_permissions || []).length > 2" class="text-muted small">
          +{{ row.direct_permissions.length - 2 }}
        </span>
        <span v-if="!(row.direct_permissions || []).length" class="text-muted">—</span>
      </template>
      <template #cell-status="{ row }">
        <AppBadge :variant="statusVariant(row.status)">{{ row.status }}</AppBadge>
      </template>
      <template #actions="{ row }">
        <button type="button" class="action-btn" title="Edit" :aria-label="`Edit ${row.name}`" @click="openEdit(row)">
          <i class="bi bi-pencil" aria-hidden="true"></i>
        </button>
        <button type="button" class="action-btn danger" title="Delete" :aria-label="`Delete ${row.name}`" @click="removeUser(row)">
          <i class="bi bi-trash" aria-hidden="true"></i>
        </button>
      </template>
    </DataTable>
  </div>

  <AppModal
    :open="showModal"
    :title="editingUser ? 'Edit Evaluator' : 'Add Evaluator'"
    size="lg"
    :track="form"
    :dirty="!editingUser && createMode === 'existing' && !!selectedFacultyId"
    :busy="saving"
    @close="closeModal"
  >
    <template #default="{ close }">
        <form @submit.prevent="saveUser">
          <div class="modal-body">
            <div v-if="formError" class="alert alert-danger py-2" role="alert">{{ formError }}</div>
            <div v-if="!editingUser" class="mb-3">
              <label class="form-label d-block">Assignment Type</label>
              <div class="form-check">
                <input id="evaluator-new" v-model="createMode" class="form-check-input" type="radio" value="new" />
                <label class="form-check-label" for="evaluator-new">Create new faculty evaluator</label>
              </div>
              <div class="form-check">
                <input id="evaluator-existing" v-model="createMode" class="form-check-input" type="radio" value="existing" />
                <label class="form-check-label" for="evaluator-existing">Assign evaluator role to existing faculty</label>
              </div>
            </div>

            <div v-if="!editingUser && createMode === 'existing'" class="mb-3">
              <label for="evaluator-faculty" class="form-label">Faculty Member <span class="text-danger" aria-hidden="true">*</span></label>
              <select id="evaluator-faculty" v-model="selectedFacultyId" class="form-select" required>
                <option :value="null">Select faculty member</option>
                <option v-for="faculty in facultyOptions" :key="faculty.id" :value="faculty.id">
                  {{ faculty.name }} ({{ faculty.email }})
                </option>
              </select>
            </div>

            <template v-if="editingUser || createMode === 'new'">
              <FormField id="evaluator-name" label="Name" required :error="fe.get('name')" v-slot="f">
                <input :id="f.id" v-bind="f.attrs" v-model="form.name" type="text" class="form-control" :class="f.inputClass" maxlength="255" @input="fe.clear('name')" />
              </FormField>
              <FormField id="evaluator-email" label="Email" required :error="fe.get('email')" v-slot="f">
                <input :id="f.id" v-bind="f.attrs" v-model="form.email" type="email" class="form-control" :class="f.inputClass" maxlength="255" @input="fe.clear('email')" />
              </FormField>
              <FormField id="evaluator-phone" label="Phone" :error="fe.get('phone')" :hint="PHONE_HINT" v-slot="f">
                <input :id="f.id" v-bind="f.attrs" v-model="form.phone" type="tel" class="form-control" :class="f.inputClass" maxlength="20" placeholder="03xx-xxxxxxx" @input="fe.clear('phone')" />
              </FormField>
              <FormField v-if="!editingUser" id="evaluator-password" label="Password" required :error="fe.get('password')" hint="At least 8 characters." v-slot="f">
                <PasswordInput :id="f.id" v-model="form.password" :invalid="f.invalid" autocomplete="new-password" required @update:model-value="fe.clear('password')" />
              </FormField>
              <FormField id="evaluator-status" label="Status" v-slot="f">
                <select :id="f.id" v-model="form.status" class="form-select">
                  <option value="active">Active</option>
                  <option value="inactive">Inactive</option>
                  <option value="suspended">Suspended</option>
                </select>
              </FormField>
              <UserAccessFields
                v-model:roles="form.roles"
                v-model:direct-permissions="form.direct_permissions"
                :available-roles="evaluatorRoles"
                :locked-roles="['faculty', 'evaluator']"
                :permission-groups="permissionGroups"
                id-prefix="evaluator-user"
              />
            </template>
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
import AppModal from '@/components/ui/AppModal.vue'
import { fetchAllPages } from '@/utils/fetchAllPages'
import { usePagedList } from '@/composables/usePagedList'
import { avatarDataUrl } from '@/utils/avatar'
import { onMounted, reactive, ref, computed } from 'vue'
import AppCard from '@/components/ui/AppCard.vue'
import DataTable from '@/components/table/DataTable.vue'
import AppBadge from '@/components/ui/AppBadge.vue'
import UserAccessFields from '@/components/admin/UserAccessFields.vue'
import { formatApiError } from '@/utils/apiErrors'
import {
  fetchEvaluatorUsers,
  createEvaluatorUser,
  updateEvaluatorUser,
  deleteEvaluatorUser,
} from '@/api/evaluatorUsers'
import { fetchFacultyUsers } from '@/api/facultyUsers'
import { fetchPermissions } from '@/api/permissions'
import { EVALUATOR_FACULTY_ROLES, roleLabel } from '@/utils/roles'
import { useAuthStore } from '@/stores/auth'
import { toast } from '@/composables/useToast'
import { confirmDialog } from '@/composables/useConfirm'
import { useFormErrors } from '@/composables/useFormErrors'
import FormField from '@/components/ui/FormField.vue'
import SubmitButton from '@/components/ui/SubmitButton.vue'
import PasswordInput from '@/components/ui/PasswordInput.vue'
import { PHONE_HINT, useDebouncedSearch } from '@/utils/forms'

const authStore = useAuthStore()
const fe = useFormErrors()
const USER_FIELDS = ['name', 'email', 'phone', 'password']

const facultyOptions = ref([])
const permissionGroups = ref([])
const showModal = ref(false)
const editingUser = ref(null)
const saving = ref(false)
const formError = ref('')

const evaluatorRoles = EVALUATOR_FACULTY_ROLES
const createMode = ref('new')
const selectedFacultyId = ref(null)

const filters = reactive({
  search: '',
  status: '',
  program_id: '',
})

const programFilterOptions = computed(() => authStore.accessiblePrograms || [])

const form = reactive({
  name: '',
  email: '',
  phone: '',
  password: '',
  roles: ['faculty', 'evaluator'],
  direct_permissions: [],
  status: 'active',
})

const columns = [
  { key: 'name', label: 'Evaluator' },
  { key: 'program', label: 'Program' },
  { key: 'is_faculty_member', label: 'Faculty' },
  { key: 'roles', label: 'Roles' },
  { key: 'direct_permissions', label: 'Direct Permissions' },
  { key: 'status', label: 'Status' },
]

const avatarUrl = (name) =>
  avatarDataUrl(name)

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

// Server-paginated; loadUsers() reloads the current page, loadUsers(1) the first.
const list = usePagedList((paging) => fetchEvaluatorUsers({ ...buildParams(), ...paging }))
const users = list.rows
const loadUsers = (page) => list.load(page)

const loadFacultyOptions = async () => {
  const all = await fetchAllPages(fetchFacultyUsers)
  facultyOptions.value = all.filter((user) => !user.is_evaluator)
}

const applyFilters = useDebouncedSearch(
  () => [filters.search, filters.status, filters.program_id],
  () => loadUsers(1)
)

const resetFilters = () => {
  filters.search = ''
  filters.status = ''
  filters.program_id = ''
  // The filter watcher reloads the list.
}

const resetForm = () => {
  form.name = ''
  form.email = ''
  form.phone = ''
  form.password = ''
  form.roles = ['faculty', 'evaluator']
  form.direct_permissions = []
  form.status = 'active'
  formError.value = ''
  fe.reset()
}

const openCreate = () => {
  editingUser.value = null
  resetForm()
  createMode.value = 'new'
  selectedFacultyId.value = null
  loadFacultyOptions()
  showModal.value = true
}

const openEdit = (user) => {
  editingUser.value = user
  form.name = user.name
  form.email = user.email
  form.phone = user.phone || ''
  form.roles = [...(user.roles || ['faculty', 'evaluator'])]
  form.direct_permissions = [...(user.direct_permissions || [])]
  form.status = user.status
  formError.value = ''
  fe.reset()
  showModal.value = true
}

const closeModal = () => {
  showModal.value = false
}

const saveUser = async () => {
  if (!form.roles.includes('evaluator') || !form.roles.includes('faculty')) {
    formError.value = 'Evaluator must be a faculty member.'
    return
  }

  saving.value = true
  formError.value = ''

  if (!editingUser.value && createMode.value === 'existing') {
    if (!selectedFacultyId.value) {
      formError.value = 'Select a faculty member.'
      saving.value = false
      return
    }

    const faculty = facultyOptions.value.find((user) => user.id === selectedFacultyId.value)
    if (!faculty) {
      formError.value = 'Selected faculty member was not found.'
      saving.value = false
      return
    }

    try {
      await updateEvaluatorUser(faculty.id, {
        name: faculty.name,
        email: faculty.email,
        phone: faculty.phone,
        roles: [...new Set([...(faculty.roles || ['faculty']), 'evaluator'])],
        permissions: faculty.direct_permissions || [],
        status: faculty.status,
      })
      toast.success(`${faculty.name} is now an evaluator.`)
      closeModal()
      await loadUsers()
    } catch (err) {
      formError.value = formatApiError(err, 'Save failed.')
    } finally {
      saving.value = false
    }
    return
  }

  const payload = {
    name: form.name,
    email: form.email,
    phone: form.phone,
    roles: form.roles,
    permissions: form.direct_permissions,
    status: form.status,
  }
  try {
    if (editingUser.value) {
      await updateEvaluatorUser(editingUser.value.id, payload)
    } else {
      await createEvaluatorUser({ ...payload, password: form.password })
    }
    toast.success(editingUser.value ? `${form.name} updated.` : `${form.name} added.`)
    closeModal()
    await loadUsers()
  } catch (err) {
    fe.capture(err, 'Save failed.', USER_FIELDS)
    formError.value = fe.message.value
  } finally {
    saving.value = false
  }
}

const removeUser = async (user) => {
  const ok = await confirmDialog.confirm({
    title: 'Delete evaluator account?',
    message: `This deletes ${user.name}'s whole account (${user.email}), not just the evaluator role, and they lose access immediately. `
      + 'This can\'t be undone.',
    confirmText: 'Delete account',
    variant: 'danger',
  })
  if (!ok) return
  try {
    await deleteEvaluatorUser(user.id)
    toast.success(`${user.name} deleted.`)
    await loadUsers()
  } catch (err) {
    toast.error(formatApiError(err, 'Delete failed.'))
  }
}

onMounted(async () => {
  const permsRes = await fetchPermissions()
  permissionGroups.value = permsRes.data.groups || []
  await loadUsers()
})
</script>
