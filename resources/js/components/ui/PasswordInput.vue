<template>
  <div class="input-group" :class="{ 'has-validation': invalid }">
    <input
      :id="id"
      :value="modelValue"
      :type="visible ? 'text' : 'password'"
      class="form-control"
      :class="{ 'is-invalid': invalid }"
      :autocomplete="autocomplete"
      :placeholder="placeholder"
      :required="required"
      @input="$emit('update:modelValue', $event.target.value)"
    />
    <button
      type="button"
      class="btn btn-outline-secondary"
      :aria-label="visible ? 'Hide password' : 'Show password'"
      :aria-pressed="visible"
      @click="visible = !visible"
    >
      <i :class="visible ? 'bi bi-eye-slash' : 'bi bi-eye'" aria-hidden="true"></i>
    </button>
  </div>
</template>

<script setup>
import { ref } from 'vue'

defineProps({
  modelValue: { type: String, default: '' },
  id: { type: String, default: undefined },
  invalid: { type: Boolean, default: false },
  autocomplete: { type: String, default: 'current-password' },
  placeholder: { type: String, default: '' },
  required: { type: Boolean, default: false },
})

defineEmits(['update:modelValue'])

const visible = ref(false)
</script>
