<template>
  <div v-if="percent !== null" class="upload-progress mt-2" role="status" aria-live="polite">
    <div class="d-flex justify-content-between small text-muted mb-1">
      <span>{{ percent < 100 ? 'Uploading…' : 'Processing…' }}</span>
      <span>{{ percent }}%</span>
    </div>
    <div
      class="progress"
      style="height: 6px"
      role="progressbar"
      :aria-valuenow="percent"
      aria-valuemin="0"
      aria-valuemax="100"
      aria-label="Upload progress"
    >
      <div
        class="progress-bar"
        :class="{ 'progress-bar-striped progress-bar-animated': percent >= 100 }"
        :style="{ width: `${percent}%` }"
      ></div>
    </div>
  </div>
</template>

<script setup>
defineProps({
  // 0–100 while uploading, null when idle.
  percent: { type: Number, default: null },
})
</script>
