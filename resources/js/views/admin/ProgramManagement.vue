<template>
  <div>
    <PageHeader
      title="Programs & Departments"
      subtitle="Manage academic departments, programs, and cross-program access"
      breadcrumb="Programs"
    />

    <div class="row g-3 mb-3">
      <div class="col-lg-6">
        <AppCard title="Departments">
          <template #header>
            <button type="button" class="btn btn-primary btn-sm" @click="openDepartmentCreate">
              <i class="bi bi-plus-lg me-1"></i> Add
            </button>
          </template>
          <DataTable :columns="departmentColumns" :rows="departments" :mobile-card-view="true" :loading="deptLoading" :error="deptLoadError" @retry="loadDepartments">
            <template #cell-is_active="{ row }">
              <AppBadge :variant="row.is_active ? 'success' : 'secondary'">
                {{ row.is_active ? 'Active' : 'Inactive' }}
              </AppBadge>
            </template>
            <template #cell-programs_count="{ row }">
              {{ row.programs_count ?? row.programs?.length ?? 0 }}
            </template>
            <template #actions="{ row }">
              <button type="button" class="action-btn" title="Edit" :aria-label="`Edit department ${row.name}`" @click="openDepartmentEdit(row)">
                <i class="bi bi-pencil" aria-hidden="true"></i>
              </button>
            </template>
          </DataTable>
        </AppCard>
      </div>

      <div class="col-lg-6">
        <AppCard title="Programs">
          <template #header>
            <button type="button" class="btn btn-primary btn-sm" @click="openProgramCreate">
              <i class="bi bi-plus-lg me-1"></i> Add
            </button>
          </template>
          <DataTable :columns="programColumns" :rows="programs" :mobile-card-view="true" :loading="programLoading" :error="programLoadError" @retry="loadPrograms">
            <template #cell-department_name="{ row }">
              {{ row.department_name || row.department?.name || '—' }}
            </template>
            <template #cell-is_active="{ row }">
              <AppBadge :variant="row.is_active ? 'success' : 'secondary'">
                {{ row.is_active ? 'Active' : 'Inactive' }}
              </AppBadge>
            </template>
            <template #actions="{ row }">
              <button type="button" class="action-btn" title="Edit" :aria-label="`Edit program ${row.name}`" @click="openProgramEdit(row)">
                <i class="bi bi-pencil" aria-hidden="true"></i>
              </button>
            </template>
          </DataTable>
        </AppCard>
      </div>
    </div>

    <AppCard title="Cross-Program Access Grants">
      <p class="text-muted small mb-3">
        Program heads can grant faculty access to another program. Global admins can manage all grants.
      </p>
      <div class="row g-3 align-items-end mb-3 filter-toolbar">
        <div class="col-md-6">
          <label for="grant-program" class="form-label">Program</label>
          <select id="grant-program" v-model="grantProgramId" class="form-select" @change="loadGrants">
            <option :value="null">Select program</option>
            <option v-for="program in programs" :key="program.id" :value="program.id">
              {{ program.name }}
            </option>
          </select>
        </div>
        <div class="col-md-6">
          <label for="grant-email" class="form-label">Grant access to faculty (email)</label>
          <form class="input-group" @submit.prevent="submitGrant">
            <input
              id="grant-email"
              v-model="grantEmail"
              maxlength="255"
              type="email"
              class="form-control"
              placeholder="faculty@example.com"
              :disabled="!grantProgramId || granting"
            />
            <SubmitButton :loading="granting" loading-text="Granting…" :disabled="!grantProgramId || !grantEmail.trim()">
              Grant
            </SubmitButton>
          </form>
        </div>
      </div>

      <div v-if="grantError" class="alert alert-danger py-2" role="alert">{{ grantError }}</div>

      <DataTable
        v-if="grantProgramId"
        title="Active Grants"
        :columns="grantColumns"
        :rows="grants"
        :mobile-card-view="true"
      >
        <template #cell-grantee="{ row }">
          <div>{{ row.grantee?.name || '—' }}</div>
          <div class="text-muted small">{{ row.grantee?.email }}</div>
        </template>
        <template #cell-granted_by="{ row }">
          {{ row.granted_by?.name || '—' }}
        </template>
        <template #actions="{ row }">
          <button type="button" class="action-btn danger" title="Revoke" :aria-label="`Revoke access for ${row.grantee?.name || row.grantee?.email}`" @click="revokeGrant(row)">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
          </button>
        </template>
      </DataTable>
    </AppCard>

    <AppModal
      :open="showDeptModal"
      :title="editingDepartment ? 'Edit Department' : 'Add Department'"
      :track="deptForm"
      :busy="deptSaving"
      @close="closeDepartmentModal"
    >
      <template #default="{ close }">
          <form @submit.prevent="saveDepartment">
            <div class="modal-body">
              <div v-if="deptFormError" class="alert alert-danger py-2" role="alert">{{ deptFormError }}</div>
              <FormField id="dept-name" label="Name" required :error="deptFe.get('name')" v-slot="f">
                <input :id="f.id" v-bind="f.attrs" v-model="deptForm.name" type="text" class="form-control" :class="f.inputClass" maxlength="255" @input="deptFe.clear('name')" />
              </FormField>
              <div class="form-check form-switch">
                <input id="dept-active" v-model="deptForm.is_active" class="form-check-input" type="checkbox" />
                <label class="form-check-label" for="dept-active">Active</label>
              </div>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-outline-secondary" :disabled="deptSaving" @click="close">Cancel</button>
              <SubmitButton :loading="deptSaving">Save</SubmitButton>
            </div>
          </form>
      </template>
    </AppModal>

    <AppModal
      :open="showProgramModal"
      :title="editingProgram ? 'Edit Program' : 'Add Program'"
      :track="programForm"
      :busy="programSaving"
      @close="closeProgramModal"
    >
      <template #default="{ close }">
          <form @submit.prevent="saveProgram">
            <div class="modal-body">
              <div v-if="programFormError" class="alert alert-danger py-2" role="alert">{{ programFormError }}</div>
              <FormField id="program-department" label="Department" required :error="programFe.get('department_id')" v-slot="f">
                <select :id="f.id" v-bind="f.attrs" v-model="programForm.department_id" class="form-select" :class="f.inputClass" @change="programFe.clear('department_id')">
                  <option :value="null" disabled>Select department</option>
                  <option v-for="dept in departments" :key="dept.id" :value="dept.id">
                    {{ dept.name }}
                  </option>
                </select>
              </FormField>
              <FormField id="program-name" label="Program Name" required :error="programFe.get('name')" v-slot="f">
                <input :id="f.id" v-bind="f.attrs" v-model="programForm.name" type="text" class="form-control" :class="f.inputClass" maxlength="255" @input="programFe.clear('name')" />
              </FormField>
              <FormField id="program-code" label="Code" required :error="programFe.get('code')" hint="Short code for internal use (e.g. CS, DS). Saved in capitals." v-slot="f">
                <input :id="f.id" v-bind="f.attrs" v-model="programForm.code" type="text" class="form-control text-uppercase" :class="f.inputClass" maxlength="20" @input="programFe.clear('code')" />
              </FormField>
              <div class="form-check form-switch">
                <input id="program-active" v-model="programForm.is_active" class="form-check-input" type="checkbox" />
                <label class="form-check-label" for="program-active">Active</label>
              </div>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-outline-secondary" :disabled="programSaving" @click="close">Cancel</button>
              <SubmitButton :loading="programSaving">Save</SubmitButton>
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
import AppCard from '@/components/ui/AppCard.vue'
import DataTable from '@/components/table/DataTable.vue'
import AppBadge from '@/components/ui/AppBadge.vue'
import { formatApiError } from '@/utils/apiErrors'
import {
  fetchDepartments,
  createDepartment,
  updateDepartment,
  fetchPrograms,
  createProgram,
  updateProgram,
  fetchProgramAccessGrants,
  grantProgramAccess,
  revokeProgramAccess,
} from '@/api/programs'
import api from '@/api/axios'
import { toast } from '@/composables/useToast'
import { confirmDialog } from '@/composables/useConfirm'
import { useFormErrors } from '@/composables/useFormErrors'
import FormField from '@/components/ui/FormField.vue'
import SubmitButton from '@/components/ui/SubmitButton.vue'

const deptFe = useFormErrors()
const programFe = useFormErrors()

const departments = ref([])
const programs = ref([])
const grants = ref([])

const showDeptModal = ref(false)
const showProgramModal = ref(false)
const editingDepartment = ref(null)
const editingProgram = ref(null)
const deptSaving = ref(false)
const programSaving = ref(false)
const deptFormError = ref('')
const programFormError = ref('')

const grantProgramId = ref(null)
const grantEmail = ref('')
const grantError = ref('')
const granting = ref(false)

const deptForm = reactive({ name: '', is_active: true })
const programForm = reactive({
  department_id: null,
  name: '',
  code: '',
  is_active: true,
})

const departmentColumns = [
  { key: 'name', label: 'Department' },
  { key: 'programs_count', label: 'Programs' },
  { key: 'is_active', label: 'Status' },
]

const programColumns = [
  { key: 'name', label: 'Program' },
  { key: 'department_name', label: 'Department' },
  { key: 'code', label: 'Code' },
  { key: 'is_active', label: 'Status' },
]

const grantColumns = [
  { key: 'grantee', label: 'Faculty' },
  { key: 'granted_by', label: 'Granted By' },
  { key: 'created_at', label: 'Date' },
]

const deptLoading = ref(false)
const deptLoadError = ref('')
const programLoading = ref(false)
const programLoadError = ref('')

const loadDepartments = async () => {
  deptLoading.value = true
  deptLoadError.value = ''
  try {
    const res = await fetchDepartments()
    departments.value = res.data?.departments || []
  } catch (err) {
    deptLoadError.value = formatApiError(err, 'Could not load the departments.')
  } finally {
    deptLoading.value = false
  }
}

const loadPrograms = async () => {
  programLoading.value = true
  programLoadError.value = ''
  try {
    const res = await fetchPrograms({ all: true, active_only: false })
    programs.value = res.data?.programs || []
  } catch (err) {
    programLoadError.value = formatApiError(err, 'Could not load the programs.')
  } finally {
    programLoading.value = false
  }
}

const loadGrants = async () => {
  grantError.value = ''
  grants.value = []
  if (!grantProgramId.value) return
  try {
    const res = await fetchProgramAccessGrants(grantProgramId.value)
    grants.value = res.data?.grants || []
  } catch (err) {
    grantError.value = formatApiError(err, 'Could not load grants.')
  }
}

const openDepartmentCreate = () => {
  editingDepartment.value = null
  deptForm.name = ''
  deptForm.is_active = true
  deptFormError.value = ''
  deptFe.reset()
  showDeptModal.value = true
}

const openDepartmentEdit = (dept) => {
  editingDepartment.value = dept
  deptForm.name = dept.name
  deptForm.is_active = dept.is_active !== false
  deptFormError.value = ''
  deptFe.reset()
  showDeptModal.value = true
}

const closeDepartmentModal = () => {
  showDeptModal.value = false
}

const saveDepartment = async () => {
  deptSaving.value = true
  deptFormError.value = ''
  try {
    if (editingDepartment.value) {
      await updateDepartment(editingDepartment.value.id, deptForm)
    } else {
      await createDepartment(deptForm)
    }
    toast.success(editingDepartment.value ? `Department ${deptForm.name} updated.` : `Department ${deptForm.name} added.`)
    closeDepartmentModal()
    await loadDepartments()
    await loadPrograms()
  } catch (err) {
    deptFe.capture(err, 'Save failed.', ['name'])
    deptFormError.value = deptFe.message.value
  } finally {
    deptSaving.value = false
  }
}

const openProgramCreate = () => {
  editingProgram.value = null
  programForm.department_id = departments.value[0]?.id ?? null
  programForm.name = ''
  programForm.code = ''
  programForm.is_active = true
  programFormError.value = ''
  programFe.reset()
  showProgramModal.value = true
}

const openProgramEdit = (program) => {
  editingProgram.value = program
  programForm.department_id = program.department_id || program.department?.id || null
  programForm.name = program.name
  programForm.code = program.code
  programForm.is_active = program.is_active !== false
  programFormError.value = ''
  programFe.reset()
  showProgramModal.value = true
}

const closeProgramModal = () => {
  showProgramModal.value = false
}

const saveProgram = async () => {
  programSaving.value = true
  programFormError.value = ''
  try {
    if (editingProgram.value) {
      await updateProgram(editingProgram.value.id, programForm)
    } else {
      await createProgram(programForm)
    }
    toast.success(editingProgram.value ? `Program ${programForm.name} updated.` : `Program ${programForm.name} added.`)
    closeProgramModal()
    await loadPrograms()
    await loadDepartments()
  } catch (err) {
    programFe.capture(err, 'Save failed.', ['department_id', 'name', 'code'])
    programFormError.value = programFe.message.value
  } finally {
    programSaving.value = false
  }
}

const findFacultyByEmail = async (email) => {
  const { data } = await api.get('/api/users', {
    params: { search: email, only_role: 'faculty', per_page: 10 },
  })
  const users = data.data?.users || []
  return users.find((u) => u.email?.toLowerCase() === email.toLowerCase())
}

const submitGrant = async () => {
  granting.value = true
  grantError.value = ''
  try {
    const faculty = await findFacultyByEmail(grantEmail.value.trim())
    if (!faculty) {
      grantError.value = 'No faculty member found with that email.'
      return
    }
    await grantProgramAccess(grantProgramId.value, faculty.id)
    grantEmail.value = ''
    toast.success(`${faculty.name} can now access this program.`)
    await loadGrants()
  } catch (err) {
    grantError.value = formatApiError(err, 'Could not grant access.')
  } finally {
    granting.value = false
  }
}

const revokeGrant = async (grant) => {
  const who = grant.grantee?.name || grant.grantee?.email || 'This faculty member'
  const program = programs.value.find((p) => p.id === grantProgramId.value)?.name || 'this program'
  const ok = await confirmDialog.confirm({
    title: 'Revoke program access?',
    message: `${who} will no longer see ${program}'s projects and data. You can grant access again later.`,
    confirmText: 'Revoke access',
    variant: 'danger',
  })
  if (!ok) return
  try {
    await revokeProgramAccess(grantProgramId.value, grant.id)
    toast.success(`Access revoked for ${who}.`)
    await loadGrants()
  } catch (err) {
    grantError.value = formatApiError(err, 'Could not revoke access.')
  }
}

onMounted(() => Promise.all([loadDepartments(), loadPrograms()]))
</script>
