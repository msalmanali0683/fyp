<template>
  <!-- Sits above any open form modal so "Discard changes?" appears in front of it. -->
  <AppModal
    :open="confirmDialog.state.open"
    :title="confirmDialog.state.title"
    :z-index="1075"
    :guard-route="false"
    close-on-backdrop
    @close="confirmDialog.handleCancel"
  >
    <form @submit.prevent="confirmDialog.handleConfirm">
      <div class="modal-body">
        <p class="mb-0" style="white-space: pre-line">{{ confirmDialog.state.message }}</p>
        <div v-if="confirmDialog.state.prompt" class="mt-3">
          <label :for="promptId" class="form-label">
            {{ confirmDialog.state.promptLabel }}
            <span v-if="confirmDialog.state.promptRequired" class="text-danger" aria-hidden="true">*</span>
          </label>
          <textarea
            :id="promptId"
            v-model="confirmDialog.state.promptValue"
            class="form-control"
            rows="3"
            maxlength="2000"
            autofocus
            :required="confirmDialog.state.promptRequired"
            :aria-required="confirmDialog.state.promptRequired ? 'true' : undefined"
          ></textarea>
          <div class="form-text text-end">{{ confirmDialog.state.promptValue.length }} / 2000</div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" @click="confirmDialog.handleCancel">
          {{ confirmDialog.state.cancelText }}
        </button>
        <button
          type="submit"
          class="btn btn-sm"
          :class="confirmButtonClass"
          :autofocus="!confirmDialog.state.prompt"
          :disabled="confirmDialog.state.promptRequired && !confirmDialog.state.promptValue.trim()"
        >
          {{ confirmDialog.state.confirmText }}
        </button>
      </div>
    </form>
  </AppModal>
</template>

<script setup>
import { computed } from 'vue'
import AppModal from '@/components/ui/AppModal.vue'
import { confirmDialog } from '@/composables/useConfirm'

const promptId = 'app-confirm-prompt'

const confirmButtonClass = computed(() => ({
  primary: 'btn-primary',
  danger: 'btn-danger',
  warning: 'btn-warning',
}[confirmDialog.state.variant] || 'btn-primary'))
</script>
