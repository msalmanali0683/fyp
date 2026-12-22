<template>
  <div :class="wrapperClass">
    <label v-if="label" :for="id" class="form-label">
      {{ label }}
      <span v-if="required" class="text-danger" aria-hidden="true">*</span>
      <span v-if="required" class="visually-hidden">(required)</span>
    </label>
    <!--
      Slot props: bind them on the control so the label, error and hint are wired up:
      <FormField id="u-name" label="Name" required :error="fe.get('name')" v-slot="f">
        <input :id="f.id" v-bind="f.attrs" v-model="form.name" class="form-control" :class="f.inputClass" />
      </FormField>
    -->
    <slot
      :id="id"
      :invalid="Boolean(error)"
      :input-class="{ 'is-invalid': Boolean(error) }"
      :attrs="controlAttrs"
    />
    <div v-if="error" :id="`${id}-error`" class="invalid-feedback d-block">{{ error }}</div>
    <div v-if="hint || (maxlength && showCount)" class="d-flex justify-content-between gap-2">
      <div v-if="hint" :id="`${id}-hint`" class="form-text">{{ hint }}</div>
      <div
        v-if="maxlength && showCount"
        class="form-text ms-auto text-nowrap"
        :class="{ 'text-danger': length >= maxlength }"
      >
        {{ length }} / {{ maxlength }}
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
  id: { type: String, required: true },
  label: { type: String, default: '' },
  required: { type: Boolean, default: false },
  error: { type: String, default: '' },
  hint: { type: String, default: '' },
  // Max length for the control; with `showCount`, "n / max" appears under it (pass `value`).
  maxlength: { type: Number, default: 0 },
  value: { type: [String, Number], default: '' },
  showCount: { type: Boolean, default: false },
  wrapperClass: { type: [String, Array, Object], default: 'mb-3' },
})

const length = computed(() => String(props.value ?? '').length)

const controlAttrs = computed(() => {
  const describedBy = [props.error ? `${props.id}-error` : '', props.hint ? `${props.id}-hint` : '']
    .filter(Boolean)
    .join(' ')
  return {
    required: props.required || undefined,
    'aria-required': props.required ? 'true' : undefined,
    'aria-invalid': props.error ? 'true' : undefined,
    'aria-describedby': describedBy || undefined,
    maxlength: props.maxlength || undefined,
  }
})
</script>
