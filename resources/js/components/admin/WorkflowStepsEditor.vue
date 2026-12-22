<template>
  <div class="table-responsive">
    <table class="table table-sm align-middle mb-2 workflow-steps-table">
      <caption class="visually-hidden">Review steps for each phase</caption>
      <thead>
        <tr>
          <th scope="col">Step</th>
          <th v-for="phase in PHASES" :key="phase.key" scope="col" class="text-center">{{ phase.label }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="step in steps" :key="step.key">
          <th scope="row" class="fw-normal">
            {{ step.label }}
            <div class="text-muted small">{{ STEP_HINTS[step.key] }}</div>
          </th>
          <td v-for="phase in PHASES" :key="phase.key" class="text-center">
            <div class="form-check form-switch d-inline-block m-0">
              <input
                :id="`${idPrefix}-${phase.key}-${step.key}`"
                class="form-check-input"
                type="checkbox"
                role="switch"
                :checked="!!modelValue?.[phase.key]?.[step.key]"
                :disabled="disabled"
                :aria-label="`${step.label} for ${phase.label}`"
                @change="toggle(phase.key, step.key, $event.target.checked)"
              />
            </div>
          </td>
        </tr>
      </tbody>
    </table>
    <div v-for="phase in phasesWithoutApprover" :key="phase.key" class="text-danger small" role="alert">
      {{ phase.label }}: keep Committee final decision or Committee Head approval on, so someone approves the work.
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
  modelValue: { type: Object, default: () => ({}) },
  steps: { type: Array, default: () => [] },
  disabled: { type: Boolean, default: false },
  idPrefix: { type: String, default: 'wf' },
})

const emit = defineEmits(['update:modelValue'])

const PHASES = [
  { key: 'proposal', label: 'Proposal' },
  { key: 'phase_1', label: 'Phase 1' },
  { key: 'phase_2', label: 'Phase 2' },
]

const STEP_HINTS = {
  supervisor: 'Proposal: only the supervisor’s check of a revised proposal. Phases: every submission.',
  evaluation: 'Committee assigns evaluators and they review.',
  committee_final: 'Committee approves or returns the work.',
  head_approval: 'Committee Head (or someone given the permission) gives final approval.',
}

const toggle = (phase, step, value) => {
  const next = JSON.parse(JSON.stringify(props.modelValue || {}))
  next[phase] = { ...(next[phase] || {}), [step]: value }
  emit('update:modelValue', next)
}

const phasesWithoutApprover = computed(() =>
  PHASES.filter((phase) => {
    const steps = props.modelValue?.[phase.key] || {}
    return steps.committee_final === false && steps.head_approval === false
  })
)

defineExpose({ hasErrors: computed(() => phasesWithoutApprover.value.length > 0) })
</script>

<style scoped>
.workflow-steps-table th[scope='row'] {
  min-width: 14rem;
}
</style>
