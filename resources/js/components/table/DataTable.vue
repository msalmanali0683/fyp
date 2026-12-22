<template>
  <AppCard :title="title" :subtitle="subtitle">
    <template v-if="$slots.header" #header>
      <slot name="header" />
    </template>

    <div v-if="error" class="alert alert-danger d-flex flex-wrap align-items-center gap-2 py-2" role="alert">
      <span class="flex-grow-1">{{ error }}</span>
      <button type="button" class="btn btn-sm btn-outline-danger" @click="$emit('retry')">
        <i class="bi bi-arrow-clockwise me-1"></i> Retry
      </button>
    </div>

    <div class="table-responsive-wrapper" :aria-busy="loading ? 'true' : 'false'">
      <table class="vuexy-table" :class="{ 'mobile-card-view': mobileCardView, 'is-loading': loading && rows.length }">
        <thead>
          <tr>
            <th v-for="col in columns" :key="col.key" scope="col">{{ col.label }}</th>
            <th v-if="$slots.actions" class="text-end" scope="col">Actions</th>
          </tr>
        </thead>
        <tbody>
          <template v-if="loading && !rows.length">
            <tr v-for="n in skeletonRows" :key="`skeleton-${n}`" class="skeleton-row">
              <td v-for="col in totalColumns" :key="col"><span class="skeleton-bar"></span></td>
            </tr>
          </template>
          <tr v-else-if="!rows.length">
            <td :colspan="totalColumns">
              <div class="empty-state">
                <i class="bi bi-inbox"></i>
                <p class="mb-0">{{ error ? 'The list could not be loaded.' : emptyText }}</p>
              </div>
            </td>
          </tr>
          <tr v-for="(row, index) in rows" :key="row.id ?? index">
            <td
              v-for="col in columns"
              :key="col.key"
              :data-label="col.label"
            >
              <slot :name="`cell-${col.key}`" :row="row" :value="row[col.key]">
                {{ row[col.key] }}
              </slot>
            </td>
            <td v-if="$slots.actions" data-label="Actions" class="text-end">
              <slot name="actions" :row="row" />
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div
      v-if="pagination && pagination.total > 0"
      class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 small"
    >
      <div class="text-muted">
        Showing {{ firstItem }}–{{ lastItem }} of {{ pagination.total }}
      </div>
      <div class="d-flex align-items-center gap-2">
        <label class="d-flex align-items-center gap-1 text-muted mb-0">
          Rows
          <select
            class="form-select form-select-sm w-auto"
            :value="pagination.per_page"
            :disabled="loading"
            aria-label="Rows per page"
            @change="$emit('per-page-change', Number($event.target.value))"
          >
            <option v-for="size in perPageOptions" :key="size" :value="size">{{ size }}</option>
          </select>
        </label>
        <nav v-if="pagination.last_page > 1" aria-label="Table pages" class="d-flex align-items-center gap-1">
          <button
            type="button"
            class="btn btn-sm btn-outline-secondary"
            :disabled="loading || pagination.current_page <= 1"
            aria-label="Previous page"
            @click="$emit('page-change', pagination.current_page - 1)"
          >
            <i class="bi bi-chevron-left"></i>
          </button>
          <span class="px-1">Page {{ pagination.current_page }} of {{ pagination.last_page }}</span>
          <button
            type="button"
            class="btn btn-sm btn-outline-secondary"
            :disabled="loading || pagination.current_page >= pagination.last_page"
            aria-label="Next page"
            @click="$emit('page-change', pagination.current_page + 1)"
          >
            <i class="bi bi-chevron-right"></i>
          </button>
        </nav>
      </div>
    </div>
  </AppCard>
</template>

<script setup>
import { computed, useSlots } from 'vue'
import AppCard from '@/components/ui/AppCard.vue'

const props = defineProps({
  title: { type: String, default: 'Data Table' },
  subtitle: { type: String, default: '' },
  columns: { type: Array, required: true },
  rows: { type: Array, default: () => [] },
  mobileCardView: { type: Boolean, default: true },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
  emptyText: { type: String, default: 'No records found' },
  /** { current_page, last_page, per_page, total } from the API; omit for unpaged tables. */
  pagination: { type: Object, default: null },
  perPageOptions: { type: Array, default: () => [25, 50, 100] },
  skeletonRows: { type: Number, default: 5 },
})

defineEmits(['page-change', 'per-page-change', 'retry'])

const slots = useSlots()
const totalColumns = computed(() => props.columns.length + (slots.actions ? 1 : 0))
const firstItem = computed(() =>
  props.pagination ? (props.pagination.current_page - 1) * props.pagination.per_page + 1 : 0,
)
const lastItem = computed(() =>
  props.pagination ? Math.min(props.pagination.current_page * props.pagination.per_page, props.pagination.total) : 0,
)
</script>

<style scoped>
.is-loading tbody {
  opacity: 0.55;
  transition: opacity 0.15s;
}

.skeleton-bar {
  display: block;
  height: 0.75rem;
  border-radius: 4px;
  background: linear-gradient(90deg, rgba(0, 0, 0, 0.06) 25%, rgba(0, 0, 0, 0.12) 50%, rgba(0, 0, 0, 0.06) 75%);
  background-size: 200% 100%;
  animation: skeleton-shimmer 1.2s infinite;
}

@keyframes skeleton-shimmer {
  from {
    background-position: 200% 0;
  }
  to {
    background-position: -200% 0;
  }
}

@media (prefers-reduced-motion: reduce) {
  .skeleton-bar {
    animation: none;
  }
}
</style>
