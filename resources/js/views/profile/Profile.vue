<template>
  <div>
    <PageHeader title="Profile" subtitle="Manage your account information" breadcrumb="Profile" />

    <div class="row g-4">
      <div class="col-12 col-lg-6">
        <AppCard title="Profile Information">
          <form novalidate @submit.prevent="saveProfile">
            <div v-if="profileMessage" class="alert alert-success py-2" role="status">{{ profileMessage }}</div>
            <div v-if="profileErrors.message.value" class="alert alert-danger py-2" role="alert">{{ profileErrors.message.value }}</div>

            <dl v-if="accountDetails.length" class="row small mb-3">
              <template v-for="item in accountDetails" :key="item.label">
                <dt class="col-sm-4 text-muted fw-normal">{{ item.label }}</dt>
                <dd class="col-sm-8 mb-1">{{ item.value }}</dd>
              </template>
            </dl>

            <div class="mb-3">
              <label class="form-label" for="profile-name">Name</label>
              <input
                id="profile-name"
                v-model="profileForm.name"
                type="text"
                class="form-control"
                :class="{ 'is-invalid': profileErrors.has('name') }"
                autocomplete="name"
                required
                @input="profileErrors.clear('name')"
              />
              <div class="invalid-feedback">{{ profileErrors.get('name') }}</div>
            </div>
            <div class="mb-3">
              <label class="form-label" for="profile-email">Email</label>
              <input
                id="profile-email"
                v-model="profileForm.email"
                type="email"
                class="form-control"
                :class="{ 'is-invalid': profileErrors.has('email') }"
                autocomplete="email"
                required
                @input="profileErrors.clear('email')"
              />
              <div class="invalid-feedback">{{ profileErrors.get('email') }}</div>
            </div>
            <div v-if="emailChanged" class="mb-3">
              <label class="form-label" for="profile-email-password">Current Password</label>
              <PasswordInput
                id="profile-email-password"
                v-model="profileForm.current_password"
                :invalid="profileErrors.has('current_password')"
                autocomplete="current-password"
                @update:model-value="profileErrors.clear('current_password')"
              />
              <div class="invalid-feedback d-block">{{ profileErrors.get('current_password') }}</div>
              <div class="form-text">Enter your current password to change your email.</div>
            </div>
            <div class="mb-3">
              <label class="form-label" for="profile-phone">Phone</label>
              <input
                id="profile-phone"
                v-model="profileForm.phone"
                type="text"
                class="form-control"
                :class="{ 'is-invalid': profileErrors.has('phone') }"
                autocomplete="tel"
                @input="profileErrors.clear('phone')"
              />
              <div class="invalid-feedback">{{ profileErrors.get('phone') }}</div>
            </div>
            <button type="submit" class="btn btn-primary" :disabled="savingProfile || !profileDirty">
              <span v-if="savingProfile" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
              {{ savingProfile ? 'Saving…' : 'Save Profile' }}
            </button>
          </form>
        </AppCard>
      </div>

      <div class="col-12 col-lg-6">
        <AppCard title="Change Password">
          <form novalidate @submit.prevent="savePassword">
            <div v-if="passwordMessage" class="alert alert-success py-2" role="status">{{ passwordMessage }}</div>
            <div v-if="passwordErrors.message.value" class="alert alert-danger py-2" role="alert">{{ passwordErrors.message.value }}</div>
            <div class="mb-3">
              <label class="form-label" for="pw-current">Current Password</label>
              <PasswordInput
                id="pw-current"
                v-model="passwordForm.current_password"
                :invalid="passwordErrors.has('current_password')"
                autocomplete="current-password"
                @update:model-value="passwordErrors.clear('current_password')"
              />
              <div class="invalid-feedback d-block">{{ passwordErrors.get('current_password') }}</div>
            </div>
            <div class="mb-3">
              <label class="form-label" for="pw-new">New Password</label>
              <PasswordInput
                id="pw-new"
                v-model="passwordForm.password"
                :invalid="passwordErrors.has('password')"
                autocomplete="new-password"
                @update:model-value="passwordErrors.clear('password')"
              />
              <div class="invalid-feedback d-block">{{ passwordErrors.get('password') }}</div>
              <div class="form-text" :class="{ 'text-success': passwordForm.password.length >= MIN_PASSWORD }">
                At least {{ MIN_PASSWORD }} characters<span v-if="passwordForm.password"> ({{ passwordForm.password.length }})</span>.
              </div>
            </div>
            <div class="mb-3">
              <label class="form-label" for="pw-confirm">Confirm Password</label>
              <PasswordInput
                id="pw-confirm"
                v-model="passwordForm.password_confirmation"
                :invalid="confirmMismatch"
                autocomplete="new-password"
              />
              <div v-if="confirmMismatch" class="invalid-feedback d-block">The passwords do not match.</div>
            </div>
            <button type="submit" class="btn btn-primary" :disabled="savingPassword || !passwordReady">
              <span v-if="savingPassword" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
              {{ savingPassword ? 'Updating…' : 'Update Password' }}
            </button>
          </form>
        </AppCard>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import AppCard from '@/components/ui/AppCard.vue'
import PasswordInput from '@/components/ui/PasswordInput.vue'
import { useAuthStore } from '@/stores/auth'
import { updateProfile, updatePassword } from '@/api/auth'
import { useFormErrors } from '@/composables/useFormErrors'

const MIN_PASSWORD = 8

const authStore = useAuthStore()
const profileMessage = ref('')
const passwordMessage = ref('')
const savingProfile = ref(false)
const savingPassword = ref(false)
const profileErrors = useFormErrors()
const passwordErrors = useFormErrors()

const profileForm = reactive({
  name: '',
  email: '',
  phone: '',
  current_password: '',
})

const passwordForm = reactive({
  current_password: '',
  password: '',
  password_confirmation: '',
})

const fillProfile = (user) => {
  profileForm.name = user?.name || ''
  profileForm.email = user?.email || ''
  profileForm.phone = user?.phone || ''
  profileForm.current_password = ''
}

watch(() => authStore.user, (user) => { if (user) fillProfile(user) }, { immediate: true })

const emailChanged = computed(() => {
  const current = (authStore.user?.email || '').trim().toLowerCase()
  return profileForm.email.trim().toLowerCase() !== current
})

const profileDirty = computed(() => {
  const user = authStore.user || {}
  return profileForm.name !== (user.name || '')
    || profileForm.email !== (user.email || '')
    || profileForm.phone !== (user.phone || '')
})

const accountDetails = computed(() => {
  const user = authStore.user || {}
  return [
    { label: 'SAP ID', value: user.sap_id },
    { label: 'Role', value: (user.roles || []).map((r) => r.replace(/[_-]/g, ' ')).join(', ') },
    { label: 'Program', value: user.program_name },
    { label: 'Department', value: user.department_name },
    { label: 'Session', value: user.session },
  ].filter((item) => item.value)
})

const confirmMismatch = computed(() =>
  passwordForm.password_confirmation.length > 0 && passwordForm.password !== passwordForm.password_confirmation
)

const passwordReady = computed(() =>
  passwordForm.current_password.length > 0
  && passwordForm.password.length >= MIN_PASSWORD
  && passwordForm.password === passwordForm.password_confirmation
)

const saveProfile = async () => {
  if (savingProfile.value) return
  profileMessage.value = ''
  profileErrors.reset()

  if (emailChanged.value && !profileForm.current_password) {
    profileErrors.fields.current_password = 'Enter your current password to change your email.'
    return
  }

  savingProfile.value = true
  try {
    const payload = { name: profileForm.name, email: profileForm.email, phone: profileForm.phone }
    if (emailChanged.value) payload.current_password = profileForm.current_password
    const response = await updateProfile(payload)
    // Keep relations (program, department…) that the update response doesn't include.
    authStore.user = { ...authStore.user, ...response.data.user }
    fillProfile(authStore.user)
    profileMessage.value = response.message || 'Profile updated.'
  } catch (err) {
    profileErrors.capture(err, 'Could not save your profile.', ['name', 'email', 'phone', 'current_password'])
  } finally {
    savingProfile.value = false
  }
}

const savePassword = async () => {
  if (savingPassword.value || !passwordReady.value) return
  passwordMessage.value = ''
  passwordErrors.reset()
  savingPassword.value = true
  try {
    const response = await updatePassword({ ...passwordForm })
    passwordMessage.value = response.message || 'Password updated.'
    passwordForm.current_password = ''
    passwordForm.password = ''
    passwordForm.password_confirmation = ''
  } catch (err) {
    passwordErrors.capture(err, 'Password update failed.', ['current_password', 'password'])
  } finally {
    savingPassword.value = false
  }
}
</script>
