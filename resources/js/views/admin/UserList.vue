<template>
  <div>
    <PageHeader title="Users" subtitle="Manage admin and committee staff (excluding students, faculty, supervisors, and evaluators)" breadcrumb="Users">
      <template #actions>
        <button
          v-if="authStore.hasRole('admin')"
          type="button"
          class="btn btn-outline-danger btn-sm me-2"
          @click="showDefaultPasswordAudit = true"
        >
          <i class="bi bi-shield-lock me-1"></i> Default passwords
        </button>
        <button type="button" class="btn btn-primary btn-sm" @click="openCreate">
          <i class="bi bi-plus-lg me-1"></i> Add User
        </button>
      </template>
    </PageHeader>

    <DefaultPasswordAudit v-if="showDefaultPasswordAudit" @close="showDefaultPasswordAudit = false" />

    <AppCard title="Filter Users" class="mb-3">
      <div class="row g-3 align-items-end filter-toolbar">
        <div class="col-md-5">
          <label for="users-search" class="form-label">Search</label>
          <input
            id="users-search"
            v-model="filters.search"
            type="search"
            class="form-control"
            placeholder="Name, email, phone..."
            @keyup.enter="applyFilters"
          />
        </div>
        <div class="col-md-3">
          <label for="users-role" class="form-label">Role</label>
          <select id="users-role" v-model="filters.role" class="form-select">
            <option value="">All staff roles</option>
            <option v-for="role in CORE_STAFF_ROLES" :key="role.value" :value="role.value">
              {{ role.label }}
            </option>
          </select>
        </div>
        <div class="col-md-2">
          <label for="users-status" class="form-label">Status</label>
          <select id="users-status" v-model="filters.status" class="form-select">
            <option value="">All statuses</option>
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
            <option value="suspended">Suspended</option>
          </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
          <button type="button" class="btn btn-primary btn-sm" @click="applyFilters">Apply</button>
          <button type="button" class="btn btn-outline-secondary btn-sm" @click="resetFilters">Reset</button>
        </div>
      </div>
    </AppCard>

    <DataTable
      title="Staff Users"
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
      <template #cell-roles="{ row }">
        <AppBadge v-for="role in row.roles" :key="role" variant="primary" class="me-1 mb-1">{{ roleLabel(role) }}</AppBadge>
      </template>
      <template #cell-program="{ row }">
        <span class="text-muted small">{{ row.program_name || row.program || '—' }}</span>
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
    :title="editingUser ? 'Edit User' : 'Add User'"
    size="lg"
    :track="form"
    :busy="saving"
    @close="closeModal"
  >
    <template #default="{ close }">
        <form @submit.prevent="saveUser">
          <div class="modal-body">
            <div v-if="formError" class="alert alert-danger py-2" role="alert">{{ formError }}</div>
            <FormField id="user-name" label="Name" required :error="fe.get('name')" v-slot="f">
              <input :id="f.id" v-bind="f.attrs" v-model="form.name" type="text" class="form-control" :class="f.inputClass" maxlength="255" autocomplete="name" @input="fe.clear('name')" />
            </FormField>
            <FormField id="user-email" label="Email" required :error="fe.get('email')" v-slot="f">
              <input :id="f.id" v-bind="f.attrs" v-model="form.email" type="email" class="form-control" :class="f.inputClass" maxlength="255" autocomplete="email" @input="fe.clear('email')" />
            </FormField>
            <FormField id="user-phone" label="Phone" :error="fe.get('phone')" :hint="PHONE_HINT" v-slot="f">
              <input :id="f.id" v-bind="f.attrs" v-model="form.phone" type="tel" class="form-control" :class="f.inputClass" maxlength="20" autocomplete="tel" placeholder="03xx-xxxxxxx" @input="fe.clear('phone')" />
            </FormField>
            <FormField v-if="!editingUser" id="user-password" label="Password" required :error="fe.get('password')" hint="At least 8 characters." v-slot="f">
              <PasswordInput :id="f.id" v-model="form.password" :invalid="f.invalid" autocomplete="new-password" required @update:model-value="fe.clear('password')" />
            </FormField>
            <ProgramDepartmentFields
              v-model:department-id="form.department_id"
              v-model:program-id="form.program_id"
              :required="programRequired"
            />
            <p v-if="!programRequired" class="form-text mt-2 mb-3">
              Program is optional for global admin accounts. Assign a program for committee staff so they only see their program's data.
            </p>
            <FormField id="user-status" label="Status" wrapper-class="mb-3 mt-3" v-slot="f">
              <select :id="f.id" v-model="form.status" class="form-select">
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
                <option value="suspended">Suspended</option>
              </select>
            </FormField>
            <UserAccessFields
              v-model:roles="form.roles"
              v-model:direct-permissions="form.direct_permissions"
              :available-roles="CORE_STAFF_ROLES"
              :permission-groups="permissionGroups"
              id-prefix="staff"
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
import { onMounted, reactive, ref, computed } from 'vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import AppCard from '@/components/ui/AppCard.vue'
import DataTable from '@/components/table/DataTable.vue'
import AppBadge from '@/components/ui/AppBadge.vue'
import UserAccessFields from '@/components/admin/UserAccessFields.vue'
import DefaultPasswordAudit from '@/components/admin/DefaultPasswordAudit.vue'
import ProgramDepartmentFields from '@/components/admin/ProgramDepartmentFields.vue'
import { formatApiError } from '@/utils/apiErrors'
import { fetchUsers, createUser, updateUser, deleteUser } from '@/api/users'
import { fetchPermissions } from '@/api/permissions'
import { CORE_STAFF_ROLES, roleLabel } from '@/utils/roles'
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
const USER_FIELDS = ['name', 'email', 'phone', 'password']
const showDefaultPasswordAudit = ref(false)

const permissionGroups = ref([])
const showModal = ref(false)
const editingUser = ref(null)
const saving = ref(false)
const formError = ref('')

const filters = reactive({
  search: '',
  role: '',
  status: '',
})

const form = reactive({
  name: '',
  email: '',
  phone: '',
  password: '',
  role: 'admin',
  roles: ['admin'],
  department_id: null,
  program_id: null,
  direct_permissions: [],
  status: 'active',
})

const programRequired = computed(() =>
  form.roles.some((role) => ['fyp-committee-head', 'fyp-committee-member'].includes(role))
)

const columns = [
  { key: 'name', label: 'User' },
  { key: 'program', label: 'Program' },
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
  const params = { exclude_roles: 'student,faculty,supervisor,evaluator' }
  if (filters.search.trim()) params.search = filters.search.trim()
  if (filters.role) params.role = filters.role
  if (filters.status) params.status = filters.status
  return params
}

// Server-paginated; loadUsers() reloads the current page, loadUsers(1) the first.
const list = usePagedList((paging) => fetchUsers({ ...buildParams(), ...paging }))
const users = list.rows
const loadUsers = (page) => list.load(page)

const applyFilters = useDebouncedSearch(
  () => [filters.search, filters.role, filters.status],
  () => loadUsers(1)
)

const resetFilters = () => {
  filters.search = ''
  filters.role = ''
  filters.status = ''
  // The filter watcher reloads the list.
}

const resetForm = () => {
  form.name = ''
  form.email = ''
  form.phone = ''
  form.password = ''
  form.role = 'admin'
  form.roles = ['admin']
  form.department_id = authStore.user?.department_id || null
  form.program_id = authStore.user?.program_id || null
  form.direct_permissions = []
  form.status = 'active'
  formError.value = ''
  fe.reset()
}

const openCreate = () => {
  editingUser.value = null
  resetForm()
  showModal.value = true
}

const openEdit = (user) => {
  editingUser.value = user
  form.name = user.name
  form.email = user.email
  form.phone = user.phone || ''
  form.role = user.roles?.[0] || 'admin'
  form.roles = [...(user.roles || ['admin'])]
  form.department_id = user.department_id || null
  form.program_id = user.program_id || null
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
  if (!form.roles.length) {
    formError.value = 'Select at least one role.'
    return
  }

  if (programRequired.value && !form.program_id) {
    formError.value = 'Program is required for committee staff.'
    return
  }

  saving.value = true
  formError.value = ''
  fe.reset()
  const payload = {
    name: form.name,
    email: form.email,
    phone: form.phone,
    department_id: form.department_id,
    program_id: form.program_id,
    roles: form.roles,
    permissions: form.direct_permissions,
    status: form.status,
  }
  try {
    if (editingUser.value) {
      await updateUser(editingUser.value.id, payload)
    } else {
      await createUser({ ...payload, password: form.password })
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
    title: 'Delete user?',
    message: `${user.name} (${user.email}) will lose access immediately. This can't be undone.`,
    confirmText: 'Delete user',
    variant: 'danger',
  })
  if (!ok) return
  try {
    await deleteUser(user.id)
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
