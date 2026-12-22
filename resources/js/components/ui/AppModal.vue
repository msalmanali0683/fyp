<template>
  <Teleport to="body">
    <div
      v-if="open"
      ref="backdropEl"
      class="modal fade show d-block app-modal"
      tabindex="-1"
      :style="{ zIndex }"
      @mousedown.self="onBackdrop"
      @keydown="onKeydown"
    >
      <div
        class="modal-dialog modal-dialog-centered"
        :class="[sizeClass, { 'modal-dialog-scrollable': scrollable }]"
        role="dialog"
        aria-modal="true"
        :aria-labelledby="title || $slots.header ? titleId : undefined"
        :aria-label="title || $slots.header ? undefined : ariaLabel"
      >
        <div ref="contentEl" class="modal-content border-0 shadow">
          <div v-if="title || $slots.header" class="modal-header">
            <slot name="header" :title-id="titleId">
              <h5 :id="titleId" class="modal-title">{{ title }}</h5>
            </slot>
            <button
              type="button"
              class="btn-close"
              aria-label="Close"
              :disabled="busy"
              @click="requestClose"
            ></button>
          </div>
          <!-- Default slot holds .modal-body / .modal-footer (often wrapped in a <form>). -->
          <slot :close="requestClose" :dirty="isDirty" />
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
/*
 * Shared modal: Esc to close, focus moves into the dialog (first field, or
 * [autofocus]) and is kept there with Tab, focus returns to the opener on
 * close, the page behind doesn't scroll, and it is announced as a dialog.
 *
 * Unsaved changes: pass `:track="form"` (the reactive form object). When the
 * user closes with Esc, ×, the backdrop, or the slot's `close()` after editing,
 * they're asked before the changes are thrown away. Closing by setting `open`
 * to false yourself (e.g. after a successful save) never asks.
 */
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { confirmDialog } from '@/composables/useConfirm'

const props = defineProps({
  open: { type: Boolean, default: false },
  title: { type: String, default: '' },
  ariaLabel: { type: String, default: 'Dialog' },
  size: { type: String, default: '' }, // '', 'sm', 'lg', 'xl'
  scrollable: { type: Boolean, default: false },
  // Reactive object to watch for unsaved edits.
  track: { type: [Object, Array], default: null },
  // Explicit dirty flag, for forms not held in one object.
  dirty: { type: Boolean, default: false },
  // While true (e.g. saving) the dialog can't be closed.
  busy: { type: Boolean, default: false },
  closeOnBackdrop: { type: Boolean, default: false },
  zIndex: { type: Number, default: 1055 },
  // Ask before leaving the page while this modal holds unsaved edits.
  guardRoute: { type: Boolean, default: true },
  // Wording for the "close anyway?" prompt, e.g. { title, message, confirmText }.
  closeWarning: { type: Object, default: null },
})

const emit = defineEmits(['close'])

const titleId = `app-modal-title-${Math.random().toString(36).slice(2, 10)}`
const backdropEl = ref(null)
const contentEl = ref(null)
const snapshot = ref(null)
let opener = null

// Only the top-most open modal reacts to Esc / Tab.
const stack = (window.__appModalStack ||= [])
const token = Symbol('modal')

const sizeClass = computed(() => (props.size ? `modal-${props.size}` : ''))

const serialize = (value) => {
  try {
    return JSON.stringify(value)
  } catch {
    return null
  }
}

const isDirty = computed(() => {
  if (props.dirty) return true
  if (!props.track || snapshot.value === null) return false
  return serialize(props.track) !== snapshot.value
})

const FOCUSABLE = [
  'a[href]',
  'button:not([disabled])',
  'input:not([disabled]):not([type="hidden"])',
  'select:not([disabled])',
  'textarea:not([disabled])',
  '[tabindex]:not([tabindex="-1"])',
].join(',')

const focusables = () =>
  Array.from(contentEl.value?.querySelectorAll(FOCUSABLE) || []).filter(
    (el) => el.offsetParent !== null || el === document.activeElement
  )

const FIRST_FIELD = [
  '.modal-body input:not([disabled]):not([readonly]):not([type="hidden"]):not([type="checkbox"]):not([type="radio"])',
  '.modal-body select:not([disabled])',
  '.modal-body textarea:not([disabled]):not([readonly])',
].join(',')

const focusFirst = () => {
  const root = contentEl.value
  if (!root) return
  const preferred = root.querySelector('[autofocus]')
    || root.querySelector(FIRST_FIELD)
    || root.querySelector('.modal-footer .btn-primary, .modal-footer .btn-danger')
    || focusables()[0]
  ;(preferred || backdropEl.value)?.focus({ preventScroll: true })
}

const isTop = () => stack[stack.length - 1] === token

const requestClose = async () => {
  if (props.busy) return
  if (isDirty.value) {
    const ok = await confirmDialog.confirm({
      title: 'Discard changes?',
      message: 'You have changes in this form that haven’t been saved.',
      confirmText: 'Discard changes',
      cancelText: 'Keep editing',
      variant: 'danger',
      ...(props.closeWarning || {}),
    })
    if (!ok) return
  }
  emit('close')
}

const onBackdrop = () => {
  if (props.closeOnBackdrop) requestClose()
}

const onKeydown = (event) => {
  if (!isTop()) return
  if (event.key === 'Escape') {
    event.stopPropagation()
    event.preventDefault()
    requestClose()
    return
  }
  if (event.key !== 'Tab') return
  const items = focusables()
  if (!items.length) {
    event.preventDefault()
    return
  }
  const first = items[0]
  const last = items[items.length - 1]
  if (event.shiftKey && (document.activeElement === first || !contentEl.value.contains(document.activeElement))) {
    event.preventDefault()
    last.focus()
  } else if (!event.shiftKey && document.activeElement === last) {
    event.preventDefault()
    first.focus()
  }
}

const lockBody = (lock) => {
  document.body.classList.toggle('modal-open', lock)
  document.body.style.overflow = lock ? 'hidden' : ''
}

const onOpened = async () => {
  opener = document.activeElement
  stack.push(token)
  lockBody(true)
  await nextTick()
  // Forms are filled before `open` flips; taken after the fields mount, so any
  // value a child field normalises on mount counts as the "as loaded" state.
  snapshot.value = props.track ? serialize(props.track) : null
  focusFirst()
}

const onClosed = () => {
  const index = stack.indexOf(token)
  if (index !== -1) stack.splice(index, 1)
  if (!stack.length) lockBody(false)
  snapshot.value = null
  const target = opener
  opener = null
  if (target && typeof target.focus === 'function' && document.contains(target)) {
    nextTick(() => target.focus({ preventScroll: true }))
  }
}

watch(
  () => props.open,
  (open, wasOpen) => {
    if (open && !wasOpen) onOpened()
    else if (!open && wasOpen) onClosed()
  },
  { immediate: true }
)

// Leaving the page with an edited, unsaved modal asks first (like full-page forms).
if (props.guardRoute) {
  onBeforeRouteLeave(() => {
    if (!props.open || !isDirty.value) return true
    return window.confirm(props.closeWarning?.message || 'You have unsaved changes in this form. Leave without saving?')
  })
}

onBeforeUnmount(() => {
  if (props.open) onClosed()
})

defineExpose({ requestClose, isDirty })
</script>

<style scoped>
.app-modal {
  background: rgba(0, 0, 0, 0.45);
  overflow-y: auto;
}
</style>
