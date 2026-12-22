<template>
  <AppCard title="Workflow Steps" class="mb-4">
    <div v-if="loading" class="text-muted small">Loading workflow…</div>
    <div v-else-if="loadError" class="alert alert-danger py-2 mb-0">
      {{ loadError }}
      <button type="button" class="btn btn-link btn-sm p-0 ms-2 align-baseline" @click="load">Try again</button>
    </div>
    <template v-else>
      <p class="text-muted small mb-3">
        Choose which review steps this session's proposals and phase deliverables go through. Steps that are off are
        skipped; projects waiting in a step you switch off move on to the next step that is on.
      </p>

      <WorkflowStepsEditor
        ref="editorRef"
        v-model="form"
        :steps="steps"
        :disabled="!canManage || saving"
        id-prefix="session-wf"
      />

      <div v-if="canManage" class="d-flex gap-2 mt-2">
        <SubmitButton
          type="button"
          size="sm"
          :loading="saving"
          :disabled="!dirty || hasErrors"
          @click="save"
        >
          Save steps
        </SubmitButton>
        <button v-if="dirty" type="button" class="btn btn-outline-secondary btn-sm" :disabled="saving" @click="reset">
          Undo changes
        </button>
      </div>
      <div v-else class="text-muted small">Only the Committee Head or someone with “manage workflow” can change these.</div>

      <template v-if="canReopen && reopen?.from_label">
        <hr />
        <h3 class="h6">Reopen previous phase</h3>
        <p class="text-muted small mb-2">
          Step this session back from <strong>{{ reopen.from_label }}</strong> to <strong>{{ reopen.to_label }}</strong>.
          Projects move back with it. Only possible while no project has started work in {{ reopen.from_label }}.
        </p>
        <div v-if="!reopen.can_reopen" class="alert alert-secondary py-2 small mb-2">{{ reopen.blocked_reason }}</div>
        <button
          type="button"
          class="btn btn-outline-warning btn-sm"
          :disabled="!reopen.can_reopen || reopening"
          @click="reopenPhase"
        >
          {{ reopening ? 'Reopening…' : `Reopen ${reopen.to_label}` }}
        </button>
      </template>
    </template>
  </AppCard>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import AppCard from '@/components/ui/AppCard.vue'
import SubmitButton from '@/components/ui/SubmitButton.vue'
import WorkflowStepsEditor from '@/components/admin/WorkflowStepsEditor.vue'
import {
  fetchSessionWorkflow,
  previewSessionWorkflow,
  reopenSessionPhase,
  saveSessionWorkflow,
} from '@/api/proposalSessions'
import { formatApiError } from '@/utils/apiErrors'
import { confirmDialog } from '@/composables/useConfirm'
import { toast } from '@/composables/useToast'

const props = defineProps({
  sessionId: { type: [Number, String], required: true },
})

const emit = defineEmits(['changed'])

const loading = ref(true)
const loadError = ref('')
const saving = ref(false)
const reopening = ref(false)
const steps = ref([])
const saved = ref({})
const form = ref({})
const canManage = ref(false)
const canReopen = ref(false)
const reopen = ref(null)
const editorRef = ref(null)

const PHASE_LABELS = { proposal: 'Proposal', phase_1: 'Phase 1', phase_2: 'Phase 2' }

const dirty = computed(() => JSON.stringify(form.value) !== JSON.stringify(saved.value))
const hasErrors = computed(() => !!editorRef.value?.hasErrors)

const apply = (data) => {
  steps.value = data.steps || []
  saved.value = JSON.parse(JSON.stringify(data.workflow || {}))
  form.value = JSON.parse(JSON.stringify(data.workflow || {}))
  if ('can_manage' in data) canManage.value = !!data.can_manage
  if ('can_reopen' in data) canReopen.value = !!data.can_reopen
  if ('reopen' in data) reopen.value = data.reopen
}

const load = async () => {
  loading.value = true
  loadError.value = ''
  try {
    const res = await fetchSessionWorkflow(props.sessionId)
    apply(res.data || {})
  } catch (err) {
    loadError.value = formatApiError(err, 'Could not load the workflow steps.')
  } finally {
    loading.value = false
  }
}

const reset = () => {
  form.value = JSON.parse(JSON.stringify(saved.value))
}

const save = async () => {
  saving.value = true
  try {
    const preview = await previewSessionWorkflow(props.sessionId, form.value)
    const affected = preview.data?.affected || {}
    const lines = Object.entries(affected)
      .filter(([, projects]) => projects.length)
      .map(([phase, projects]) => `${PHASE_LABELS[phase] || phase}: ${projects.length} project(s)`)

    if (lines.length) {
      const ok = await confirmDialog.confirm({
        title: 'Move waiting projects on?',
        message: `Some projects are waiting in a step you are switching off. They will move on to the next step that is on (or be approved if none is left) — ${lines.join('; ')}.`,
        confirmText: 'Save and move them',
        variant: 'warning',
      })
      if (!ok) return
    }

    const res = await saveSessionWorkflow(props.sessionId, form.value)
    apply(res.data || {})
    toast.success(res.message || 'Workflow steps saved.')
    emit('changed')
  } catch (err) {
    toast.error(formatApiError(err, 'Could not save the workflow steps.'))
  } finally {
    saving.value = false
  }
}

const reopenPhase = async () => {
  const ok = await confirmDialog.confirm({
    title: `Reopen ${reopen.value.to_label}?`,
    message: `The session goes back from ${reopen.value.from_label} to ${reopen.value.to_label}, and ${reopen.value.projects_affected} project(s) move back with it. You can complete the phase again later.`,
    confirmText: `Reopen ${reopen.value.to_label}`,
    variant: 'warning',
  })
  if (!ok) return

  reopening.value = true
  try {
    const res = await reopenSessionPhase(props.sessionId)
    toast.success(res.message || 'Session reopened.')
    emit('changed')
    await load()
  } catch (err) {
    toast.error(formatApiError(err, 'Could not reopen the phase.'))
  } finally {
    reopening.value = false
  }
}

watch(() => props.sessionId, load)
onMounted(load)
</script>
