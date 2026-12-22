<template>
  <div>
    <PageHeader title="Roles" subtitle="Manage roles and assign permissions" breadcrumb="Roles">
      <template #actions>
        <button type="button" class="btn btn-primary btn-sm" @click="openCreate">
          <i class="bi bi-plus-lg me-1"></i> Add Role
        </button>
      </template>
    </PageHeader>

    <div v-if="loadError" class="alert alert-danger">{{ loadError }}</div>

    <DataTable title="All Roles" :columns="columns" :rows="roles">
      <template #cell-name="{ row }">
        {{ roleLabel(row.name) }}
      </template>
      <template #cell-permissions="{ row }">
        <AppBadge v-for="perm in (row.permissions || []).slice(0, 3)" :key="perm" variant="info" class="me-1 mb-1">
          {{ perm }}
        </AppBadge>
        <span v-if="(row.permissions || []).length > 3" class="text-muted small">
          +{{ row.permissions.length - 3 }} more
        </span>
      </template>
      <template #actions="{ row }">
        <button type="button" class="action-btn" title="Edit" :aria-label="`Edit role ${roleLabel(row.name)}`" @click="openEdit(row)">
          <i class="bi bi-pencil" aria-hidden="true"></i>
        </button>
        <button
          v-if="!isSystemRole(row.name)"
          type="button"
          class="action-btn danger"
          title="Delete"
          :aria-label="`Delete role ${roleLabel(row.name)}`"
          @click="removeRole(row)"
        >
          <i class="bi bi-trash" aria-hidden="true"></i>
        </button>
      </template>
    </DataTable>

    <AppModal
      :open="showModal"
      :title="editingRole ? 'Edit Role' : 'Add Role'"
      size="lg"
      :track="form"
      :busy="saving"
      @close="closeModal"
    >
      <template #default="{ close }">
          <form @submit.prevent="saveRole">
            <div class="modal-body">
              <div v-if="formError" class="alert alert-danger py-2" role="alert">{{ formError }}</div>
              <FormField
                id="role-name"
                label="Role Name"
                required
                :error="fe.get('name')"
                :hint="editingRole && isSystemRole(editingRole.name) ? 'Built-in roles can\'t be renamed.' : 'Lowercase with dashes, e.g. lab-coordinator.'"
                v-slot="f"
              >
                <input
                  :id="f.id"
                  v-bind="f.attrs"
                  v-model="form.name"
                  type="text"
                  class="form-control"
                  :class="f.inputClass"
                  maxlength="255"
                  :disabled="editingRole && isSystemRole(editingRole.name)"
                  @input="fe.clear('name')"
                />
              </FormField>
              <PermissionPicker
                v-model="form.permissions"
                :groups="permissionGroups"
                title="Permissions"
                :show-search="true"
                id-prefix="role"
              />
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-outline-secondary" :disabled="saving" @click="close">Cancel</button>
              <SubmitButton :loading="saving">Save</SubmitButton>
            </div>
          </form>
      </template>
    </AppModal>
  </div>
</template>

<script setup>
import AppModal from '@/components/ui/AppModal.vue'
import { onMounted, reactive, ref } from 'vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import DataTable from '@/components/table/DataTable.vue'
import AppBadge from '@/components/ui/AppBadge.vue'
import PermissionPicker from '@/components/admin/PermissionPicker.vue'
import { formatApiError } from '@/utils/apiErrors'
import { fetchRoles, createRole, updateRole, deleteRole } from '@/api/roles'
import { toast } from '@/composables/useToast'
import { fetchPermissions } from '@/api/permissions'
import { SYSTEM_ROLES, roleLabel } from '@/utils/roles'
import { confirmDialog } from '@/composables/useConfirm'
import { useFormErrors } from '@/composables/useFormErrors'
import FormField from '@/components/ui/FormField.vue'
import SubmitButton from '@/components/ui/SubmitButton.vue'

const fe = useFormErrors()

const roles = ref([])
const permissionGroups = ref([])
const showModal = ref(false)
const editingRole = ref(null)
const saving = ref(false)
const formError = ref('')

const form = reactive({
  name: '',
  permissions: [],
})

const columns = [
  { key: 'name', label: 'Role' },
  { key: 'permissions', label: 'Permissions' },
]

const isSystemRole = (name) => SYSTEM_ROLES.includes(name)

const loadError = ref('')

const loadData = async () => {
  loadError.value = ''
  try {
    const [rolesRes, permsRes] = await Promise.all([fetchRoles(), fetchPermissions()])
    roles.value = rolesRes.data
    permissionGroups.value = permsRes.data.groups || []
  } catch (err) {
    loadError.value = formatApiError(err, 'Could not load roles.')
  }
}

const openCreate = () => {
  editingRole.value = null
  form.name = ''
  form.permissions = []
  formError.value = ''
  fe.reset()
  showModal.value = true
}

const openEdit = (role) => {
  editingRole.value = role
  form.name = role.name
  form.permissions = [...(role.permissions || [])]
  formError.value = ''
  fe.reset()
  showModal.value = true
}

const closeModal = () => {
  showModal.value = false
}

const saveRole = async () => {
  saving.value = true
  formError.value = ''
  try {
    if (editingRole.value) {
      await updateRole(editingRole.value.id, { name: form.name, permissions: form.permissions })
    } else {
      await createRole({ name: form.name, permissions: form.permissions })
    }
    toast.success(editingRole.value ? `Role ${form.name} updated.` : `Role ${form.name} added.`)
    closeModal()
    await loadData()
  } catch (err) {
    fe.capture(err, 'Save failed.', ['name'])
    formError.value = fe.message.value
  } finally {
    saving.value = false
  }
}

const removeRole = async (role) => {
  const ok = await confirmDialog.confirm({
    title: 'Delete role?',
    message: `Everyone who has the role "${roleLabel(role.name)}" loses the permissions it gives them, straight away. This can't be undone.`,
    confirmText: 'Delete role',
    variant: 'danger',
  })
  if (!ok) return
  try {
    await deleteRole(role.id)
    toast.success(`Role ${roleLabel(role.name)} deleted.`)
    await loadData()
  } catch (err) {
    toast.error(formatApiError(err, 'Delete failed.'))
  }
}

onMounted(loadData)
</script>
