<template>
  <button
    :type="type"
    class="btn"
    :class="variantClass"
    :disabled="loading || disabled"
    :aria-busy="loading ? 'true' : undefined"
  >
    <span v-if="loading" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
    <slot v-if="!loading" />
    <template v-else>{{ loadingText }}</template>
  </button>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
  loading: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  loadingText: { type: String, default: 'Saving…' },
  variant: { type: String, default: 'primary' },
  type: { type: String, default: 'submit' },
  size: { type: String, default: '' }, // '', 'sm', 'lg'
})

const variantClass = computed(() => [`btn-${props.variant}`, props.size ? `btn-${props.size}` : ''])
</script>
