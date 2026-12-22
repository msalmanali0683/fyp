<template>
  <div>
    <PageHeader title="Proposal Settings" subtitle="Team size, workload limits, evaluator visibility and default workflow steps" breadcrumb="Proposal Settings" />

    <div v-if="loading" class="text-center py-5">
      <div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading…</span></div>
    </div>

    <div v-else-if="loadError" class="alert alert-danger d-flex align-items-center justify-content-between gap-3" role="alert">
      <span>{{ loadError }} The settings below are hidden so the defaults can't overwrite your real settings.</span>
      <button type="button" class="btn btn-sm btn-outline-danger" @click="loadSettings">Retry</button>
    </div>

    <div v-else class="row g-4">
      <div class="col-12 col-lg-6">
        <AppCard title="Group Size Limits" subtitle="Minimum and maximum students per proposal group">
          <form novalidate @submit.prevent="saveSection('team')">
            <div v-if="errors.team.message.value" class="alert alert-danger py-2" role="alert">{{ errors.team.message.value }}</div>
            <div class="row g-3">
              <div v-for="field in TEAM_FIELDS" :key="field.key" class="col-md-6">
                <label class="form-label" :for="`team-${field.key}`">{{ field.label }}</label>
                <input
                  :id="`team-${field.key}`"
                  v-model.number="form.team[field.key]"
                  type="number"
                  :min="field.min"
                  :max="field.max"
                  class="form-control"
                  :class="{ 'is-invalid': errors.team.has(field.key) }"
                  required
                  @input="errors.team.clear(field.key)"
                />
                <div class="invalid-feedback">{{ errors.team.get(field.key) }}</div>
              </div>
            </div>
            <SectionActions :dirty="isDirty('team')" :saving="savingKey === 'team'" :disabled="Boolean(savingKey)" label="Save Group Limits" @discard="discard('team')" />
          </form>
        </AppCard>
      </div>

      <div v-for="limit in LIMIT_SECTIONS" :key="limit.key" class="col-12 col-lg-6">
        <AppCard :title="limit.title" :subtitle="limit.subtitle">
          <form novalidate @submit.prevent="saveSection(limit.key)">
            <div v-if="errors[limit.key].message.value" class="alert alert-danger py-2" role="alert">{{ errors[limit.key].message.value }}</div>
            <div class="row g-3">
              <div v-for="phase in PHASES" :key="phase.key" class="col-md-4">
                <label class="form-label" :for="`${limit.key}-${phase.key}`">{{ phase.short }}</label>
                <input
                  :id="`${limit.key}-${phase.key}`"
                  v-model.number="form[limit.key][phase.key]"
                  type="number"
                  min="0"
                  max="100"
                  class="form-control"
                  :class="{ 'is-invalid': errors[limit.key].has(`${limit.key}.${phase.key}`) }"
                  required
                  @input="errors[limit.key].clear(`${limit.key}.${phase.key}`)"
                />
                <div class="invalid-feedback">{{ errors[limit.key].get(`${limit.key}.${phase.key}`) }}</div>
              </div>
            </div>
            <SectionActions :dirty="isDirty(limit.key)" :saving="savingKey === limit.key" :disabled="Boolean(savingKey)" :label="`Save ${limit.short}`" @discard="discard(limit.key)" />
          </form>
        </AppCard>
      </div>

      <div v-for="phase in PHASES" :key="phase.key" class="col-12">
        <AppCard
          :title="`Evaluator Visibility — ${phase.label}`"
          subtitle="Control who can see an evaluator's identity and marks/comments for this phase only"
        >
          <form novalidate @submit.prevent="saveSection('visibility', phase.key)">
            <div v-if="errors[`visibility_${phase.key}`].message.value" class="alert alert-danger py-2" role="alert">
              {{ errors[`visibility_${phase.key}`].message.value }}
            </div>
            <div class="table-responsive">
              <table class="table table-sm align-middle mb-0">
                <thead>
                  <tr>
                    <th></th>
                    <th v-for="col in VISIBILITY_COLUMNS" :key="col.suffix" class="text-center">{{ col.label }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="who in VISIBILITY_ROWS" :key="who.prefix">
                    <th class="text-nowrap">{{ who.label }}</th>
                    <td v-for="col in VISIBILITY_COLUMNS" :key="col.suffix" class="text-center">
                      <input
                        v-model="form.evaluator_visibility[phase.key][`${who.prefix}_${col.suffix}`]"
                        type="checkbox"
                        class="form-check-input"
                        :aria-label="`${who.label}: ${col.label} (${phase.label})`"
                      />
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <small class="text-muted d-block mt-2">
              "During Review" applies while {{ phase.label }} is still being evaluated. "After Decision" applies once {{ phase.label }} has been fully approved.
              Admin and FYP Committee always see everything regardless of this setting.
            </small>
            <SectionActions
              :dirty="isDirty('visibility', phase.key)"
              :saving="savingKey === `visibility_${phase.key}`"
              :disabled="Boolean(savingKey)"
              :label="`Save ${phase.label} Visibility`"
              @discard="discard('visibility', phase.key)"
            />
          </form>
        </AppCard>
      </div>
      <div class="col-12">
        <AppCard
          title="Default Workflow Steps"
          subtitle="Review steps a new session starts with. Each session can change its own steps on its session page."
        >
          <div v-if="workflowError" class="alert alert-danger py-2" role="alert">{{ workflowError }}</div>
          <div v-if="!workflowLoaded && !workflowError" class="text-muted small">Loading…</div>
          <form v-else-if="workflowLoaded" novalidate @submit.prevent="saveWorkflowDefaultsAction">
            <WorkflowStepsEditor
              ref="workflowEditor"
              v-model="workflowForm"
              :steps="workflowSteps"
              :disabled="!canManageWorkflowDefaults || workflowSaving"
              id-prefix="default-wf"
            />
            <small class="text-muted d-block">
              Changing these does not affect sessions that already exist.
            </small>
            <SectionActions
              v-if="canManageWorkflowDefaults"
              :dirty="workflowDirty"
              :saving="workflowSaving"
              :disabled="Boolean(savingKey) || workflowSaving || Boolean(workflowEditor?.hasErrors)"
              label="Save Default Steps"
              @discard="workflowForm = clone(workflowSaved)"
            />
          </form>
        </AppCard>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, defineComponent, h, onMounted, reactive, ref } from 'vue'
import { useUnsavedChanges } from '@/composables/useUnsavedChanges'
import PageHeader from '@/components/ui/PageHeader.vue'
import AppCard from '@/components/ui/AppCard.vue'
import WorkflowStepsEditor from '@/components/admin/WorkflowStepsEditor.vue'
import { fetchWorkflowDefaults, saveWorkflowDefaults } from '@/api/proposalSessions'
import { fetchProposalSettings, updateProposalSettings } from '@/api/proposals'
import { formatApiError } from '@/utils/apiErrors'
import { useFormErrors } from '@/composables/useFormErrors'
import { toast } from '@/composables/useToast'

const PHASES = [
  { key: 'proposal', label: 'Proposal', short: 'Proposal' },
  { key: 'phase_1', label: 'Phase 1', short: 'Phase-1' },
  { key: 'phase_2', label: 'Phase 2', short: 'Phase-2' },
]

const TEAM_FIELDS = [
  { key: 'min_members', label: 'Minimum Members', min: 2, max: 20 },
  { key: 'max_members', label: 'Maximum Members', min: 2, max: 20 },
  { key: 'min_evaluators', label: 'Minimum Evaluators', min: 1, max: 10 },
  { key: 'max_evaluators', label: 'Maximum Evaluators', min: 1, max: 10 },
]

const LIMIT_SECTIONS = [
  {
    key: 'supervisor_limits',
    title: 'Default Supervisor Limits',
    subtitle: 'Maximum active groups each supervisor can handle per phase',
    short: 'Supervisor Limits',
  },
  {
    key: 'evaluator_limits',
    title: 'Default Evaluator Limits',
    subtitle: 'Maximum projects each evaluator can be assigned per phase',
    short: 'Evaluator Limits',
  },
]

const VISIBILITY_ROWS = [
  { prefix: 'supervisor', label: 'Supervisor' },
  { prefix: 'student', label: 'Student (team)' },
]

const VISIBILITY_COLUMNS = [
  { suffix: 'view_identity_during_review', label: 'Identity — During Review' },
  { suffix: 'view_identity_after_decision', label: 'Identity — After Decision' },
  { suffix: 'view_marks_during_review', label: 'Marks/Comments — During Review' },
  { suffix: 'view_marks_after_decision', label: 'Marks/Comments — After Decision' },
]

// Save / Discard row shown under each card.
const SectionActions = defineComponent({
  props: { dirty: Boolean, saving: Boolean, disabled: Boolean, label: String },
  emits: ['discard'],
  setup(props, { emit }) {
    return () => h('div', { class: 'd-flex align-items-center gap-2 mt-3' }, [
      h('button', {
        type: 'submit',
        class: 'btn btn-primary btn-sm',
        disabled: props.disabled || !props.dirty,
      }, [
        props.saving ? h('span', { class: 'spinner-border spinner-border-sm me-1', 'aria-hidden': 'true' }) : null,
        props.saving ? 'Saving…' : props.label,
      ]),
      props.dirty && !props.saving
        ? h('button', { type: 'button', class: 'btn btn-link btn-sm text-muted', onClick: () => emit('discard') }, 'Discard')
        : null,
      props.dirty && !props.saving
        ? h('span', { class: 'badge text-bg-warning' }, 'Unsaved changes')
        : null,
    ])
  },
})

const clone = (value) => JSON.parse(JSON.stringify(value))

const VISIBILITY_DEFAULTS = {
  supervisor_view_identity_during_review: true,
  supervisor_view_identity_after_decision: true,
  supervisor_view_marks_during_review: true,
  supervisor_view_marks_after_decision: true,
  student_view_identity_during_review: false,
  student_view_identity_after_decision: false,
  student_view_marks_during_review: true,
  student_view_marks_after_decision: true,
}

/** Turn a settings API response (GET or PUT) into the page's state shape. */
const normalize = (data = {}) => {
  const team = data.team_limits || data
  const limits = (source) => Object.fromEntries(PHASES.map((p) => [p.key, Number(source?.[p.key] ?? 5)]))
  return {
    team: {
      min_members: Number(team.min_members),
      max_members: Number(team.max_members),
      min_evaluators: Number(team.min_evaluators),
      max_evaluators: Number(team.max_evaluators),
    },
    supervisor_limits: limits(data.default_supervisor_limits),
    evaluator_limits: limits(data.default_evaluator_limits),
    evaluator_visibility: Object.fromEntries(PHASES.map((p) => [
      p.key,
      { ...VISIBILITY_DEFAULTS, ...(data.evaluator_visibility?.[p.key] || {}) },
    ])),
  }
}

const toPayload = (state) => ({
  ...state.team,
  supervisor_limits: state.supervisor_limits,
  evaluator_limits: state.evaluator_limits,
  evaluator_visibility: state.evaluator_visibility,
})

const loading = ref(true)
const loadError = ref('')
const savingKey = ref('')
const saved = ref(null)
const form = reactive(normalize({}))

const errors = {
  team: useFormErrors(),
  supervisor_limits: useFormErrors(),
  evaluator_limits: useFormErrors(),
  ...Object.fromEntries(PHASES.map((p) => [`visibility_${p.key}`, useFormErrors()])),
}

const sectionOf = (state, section, phase) =>
  section === 'visibility' ? state.evaluator_visibility[phase] : state[section]

const isDirty = (section, phase) => {
  if (!saved.value) return false
  return JSON.stringify(sectionOf(form, section, phase)) !== JSON.stringify(sectionOf(saved.value, section, phase))
}

// Default workflow steps: their own endpoint, loaded and saved apart from the settings above.
const workflowLoaded = ref(false)
const workflowError = ref('')
const workflowSaving = ref(false)
const workflowSteps = ref([])
const workflowSaved = ref({})
const workflowForm = ref({})
const workflowEditor = ref(null)
const canManageWorkflowDefaults = ref(false)
const workflowDirty = computed(
  () => workflowLoaded.value && JSON.stringify(workflowForm.value) !== JSON.stringify(workflowSaved.value)
)

const applyWorkflow = (data) => {
  workflowSteps.value = data.steps || workflowSteps.value
  workflowSaved.value = clone(data.workflow || {})
  workflowForm.value = clone(data.workflow || {})
  if ('can_manage' in data) canManageWorkflowDefaults.value = !!data.can_manage
}

const loadWorkflowDefaults = async () => {
  workflowError.value = ''
  try {
    const res = await fetchWorkflowDefaults()
    applyWorkflow(res.data || {})
    workflowLoaded.value = true
  } catch (err) {
    workflowError.value = formatApiError(err, 'Could not load the default workflow steps.')
  }
}

const saveWorkflowDefaultsAction = async () => {
  if (workflowSaving.value) return
  workflowSaving.value = true
  workflowError.value = ''
  try {
    const res = await saveWorkflowDefaults(workflowForm.value)
    applyWorkflow(res.data || {})
    toast.success(res.message || 'Default workflow steps saved.')
  } catch (err) {
    workflowError.value = formatApiError(err, 'Could not save the default workflow steps.')
  } finally {
    workflowSaving.value = false
  }
}

const anyDirty = computed(() =>
  ['team', 'supervisor_limits', 'evaluator_limits'].some((s) => isDirty(s))
  || PHASES.some((p) => isDirty('visibility', p.key))
  || workflowDirty.value
)

const copySection = (target, source, section, phase) => {
  if (section === 'visibility') {
    target.evaluator_visibility[phase] = clone(source.evaluator_visibility[phase])
  } else {
    target[section] = clone(source[section])
  }
}

const discard = (section, phase) => {
  copySection(form, saved.value, section, phase)
  errors[section === 'visibility' ? `visibility_${phase}` : section].reset()
}

const loadSettings = async () => {
  loading.value = true
  loadError.value = ''
  try {
    const res = await fetchProposalSettings()
    const state = normalize(res.data)
    saved.value = state
    Object.assign(form, clone(state))
  } catch (err) {
    saved.value = null
    loadError.value = formatApiError(err, 'Could not load the proposal settings.')
  } finally {
    loading.value = false
  }
}

/**
 * Save one card. The API takes the whole settings object, so we send the last
 * saved values for every other card: their unsaved edits stay on screen but
 * are not written.
 */
const saveSection = async (section, phase) => {
  if (savingKey.value || !saved.value) return
  const key = section === 'visibility' ? `visibility_${phase}` : section
  const next = clone(saved.value)
  copySection(next, form, section, phase)

  errors[key].reset()
  savingKey.value = key
  try {
    const res = await updateProposalSettings(toPayload(next))
    const fresh = normalize(res.data)
    // Keep the saved snapshot for other cards as it was, update only this one.
    copySection(saved.value, fresh, section, phase)
    copySection(form, fresh, section, phase)
    toast.success(res.message || 'Settings saved.')
  } catch (err) {
    errors[key].capture(err, 'Failed to save settings.')
  } finally {
    savingKey.value = ''
  }
}

useUnsavedChanges(() => anyDirty.value)

onMounted(() => {
  loadSettings()
  loadWorkflowDefaults()
})
</script>
