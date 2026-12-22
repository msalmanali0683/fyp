# FYP Management System — Page & Form Audit

Audit date: 2026-12-22. Scope: all 34 pages under `resources/js/views`, the shared form components, and the
Laravel endpoints behind them. Method: code review of every page and form plus the API rules behind them. The live
site could not be reached from the audit machine (DNS), so visual and mobile checks are still to do.

Priority key:
- **P0** — security hole or data loss. Fix first.
- **P1** — a real bug, or a form that misbehaves.
- **P2** — UX and consistency gap that users will notice.
- **P3** — polish and maintainability.

---

## 1. P0 — Security and data loss

| # | Issue | Where | Fix |
|---|-------|-------|-----|
| 1.1 | **Committee head can make themselves (or anyone) admin.** The `users` API is open to `admin|fyp-committee-head`. `roles.*` accepts any role slug, including `admin`, and nothing checks who is granting it. | `routes/api.php:173-182`, `Concerns/SyncsUserAccess.php` | Only a global admin may grant `admin` / `fyp-committee-head`. A user may not edit their own roles. |
| 1.2 | **No program scoping on user show/update/delete/status.** Only `index` is scoped. A committee head of Program A can view, edit, suspend or delete Program B users by ID. | `UserController.php:160-243` | Add a program-scope check (or a `UserPolicy`) to `show`, `update`, `destroy`, `updateStatus`. |
| 1.3 | **Deleting a student wipes their project.** `projects.student_id` is `cascadeOnDelete` and users are `forceDelete`d. Deleting a team leader deletes the whole project, its phases, evaluator reviews and marks. Deleting an evaluator deletes every review they wrote. It is guarded only by a browser `confirm()`. | `create_projects_table.php:13`, `create_evaluator_reviews_table.php:14`, `UserController::destroy` | Block deleting users who have projects, reviews or invitations (deactivate instead). Or add `SoftDeletes` to `User` and switch FKs to `restrictOnDelete`. |
| 1.4 | **No self-delete / self-suspend guard.** An admin can delete or suspend their own account, or the last admin. | `UserController::destroy`, `updateStatus` | Refuse when the target is the current user, or the last active admin. |
| 1.5 | **System roles can be renamed.** Only `fyp-committee-head` is protected in `RoleController::update`. Renaming `admin`, `student`, `supervisor` etc. breaks every `hasRole('…')` check. | `RoleController.php:43-53` | Block renaming any `FypRoles::systemRoles()`; allow only permission changes. |
| 1.6 | **Login has no rate limit.** `/login` sits outside any throttle, so passwords can be brute-forced. | `routes/api.php:34` | Add `throttle:5,1` (or a `RateLimiter` keyed by email+IP in `LoginRequest`). |
| 1.7 | **Proposal PDFs and session reports are public URLs.** They are stored on the `public` disk and served by `/storage/...` with no auth check. Anyone holding a link (forwarded, browser history) can download student work and mark sheets, forever. | `ProposalDocumentService`, `SessionReportService`, `config/fyp.php:245,310` | Move to the `local` disk and stream through an authenticated controller that checks `canAccessProject`. |
| 1.8 | **`per_page` is uncapped.** `?per_page=1000000` dumps the whole users table in one request. | `UserController.php:87` and other `paginate($request->integer('per_page'))` calls | Clamp to 1–100. |
| 1.9 | **User names are sent to a third party.** Avatars load from `ui-avatars.com?name=<full name>` on 9 pages, leaking every student and staff name and breaking offline use. | `AppNavbar`, `UserList`, `StudentList`, `FacultyList`, `SupervisorList`, `SupervisorUserList`, `EvaluatorList`, `EvaluatorUserList`, `DashboardIndex` | Render initials locally in one small `UserAvatar.vue`. |
| 1.10 | **No security headers.** No CSP, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` or HSTS. | `public/.htaccess`, `deploy/htaccess.production` | Add a `SecurityHeaders` middleware or `Header set` lines. |
| 1.11 | **Upload type is checked by extension only** for phase templates (`required|file`; the service checks the client-supplied extension). | `PhaseTemplateController.php:49`, `PhaseTemplateService.php:106` | Use `mimes:pdf,doc,docx|max:…` so the real MIME type is checked. |
| 1.12 | **Student import sheet carries plain-text passwords** (required `Password` column). Faculty import uses the fixed default `password`. | `SessionStudentImportService.php:63`, `FacultyImportService::DEFAULT_PASSWORD` | Generate random passwords and send a "set your password" link (needs SMTP, see 6.1). |

## 2. P1 — Bugs and broken form behaviour

| # | Issue | Where | Fix |
|---|-------|-------|-----|
| 2.1 | **Admin lists silently stop at 100–200 rows.** Users, Students, Faculty, Supervisors and Evaluators all request `per_page: 100/200` and have no pagination UI. With more than 100 students the rest simply never appear, and search is the only way to find them. | `UserList.vue:217`, `StudentList.vue:312`, `FacultyList.vue:355`, `SupervisorUserList.vue:252`, `EvaluatorUserList.vue:251`, `ProposalSessionDetail.vue:698,711` | Add server pagination to `DataTable` (page, per-page, total), the way `ProjectList` / `ActivityLogIndex` already do. |
| 2.2 | **Profile → "Save Profile" has no error handling.** There is no `try/catch`: a duplicate email or a validation error gives no message (an unhandled promise). Neither profile button has a loading or disabled state, so double-submit is possible. | `views/profile/Profile.vue` | Wrap in `try/catch`, show field errors, add `saving` flags. |
| 2.3 | **Password change shows only `message`**, not *why* it failed (e.g. the password rules). The fields have no strength hint or show/hide toggle. | `Profile.vue` `savePassword` | Use `formatApiError`, or the per-field errors from 2.6; add the toggle the Login page already has. |
| 2.4 | **Proposal Settings: every "Save" button saves all four cards.** Unsaved edits in another card get saved too. Errors show only in the first card (often off-screen), and there is no success message. | `admin/ProposalSettings.vue` | Either one Save for the page, or send only that card's fields; show a success toast and the error next to the card. |
| 2.5 | **Proposal Settings: a failed load shows default values (3/5/2/3…) as if they were real.** Pressing Save then overwrites the real settings with defaults. | `ProposalSettings.vue` `onMounted` | On load error, show the error and disable the forms. |
| 2.6 | **No per-field validation errors anywhere.** `formatApiError` joins every 422 message into one banner or toast, so users can't tell which field is wrong. Only 1 of 34 pages reads `errors`. | `utils/apiErrors.js`, all forms | Add a `useFormErrors()` composable that maps `errors.<field>` to `is-invalid` + `invalid-feedback` under each input. |
| 2.7 | **Session expiry loses work.** `SESSION_LIFETIME=120`. A 401 triggers `auth:logout` and redirects to the login page, discarding long forms (evaluator marks, proposal form, feedback). A CSRF `419` is not handled at all. | `api/axios.js`, `.env` | Handle 419 by refreshing the CSRF cookie and retrying once; on 401 keep the draft (2.8) and return to the page after login; consider a longer lifetime. |
| 2.8 | **No unsaved-changes warning or draft saving.** Not one page uses `beforeunload` / `onBeforeRouteLeave`. Closing a modal or navigating away discards typed evaluator answers, proposal descriptions and comments. | `ProposalWorkflow.vue`, `EvaluatorAnswerForm.vue`, all modals | Add a dirty-form guard. Autosave evaluator answers to `localStorage` keyed by project+phase. |
| 2.9 | **Dashboard: one failing widget blanks the whole dashboard.** It uses `Promise.all` with `finally` only, so there is no error message and every card stays empty. | `DashboardIndex.vue:268-287` | Use `Promise.allSettled`; show each card's error individually. |
| 2.10 | **Many pages swallow load errors.** `loadUsers` / `loadStudents` / `onMounted` have no `catch`, so a 500 gives an empty table that says "No records found". This affects `UserList`, `StudentList`, `FacultyList`, `SupervisorUserList`, `EvaluatorUserList`, `PermissionList`, `ProgramManagement`, `SupervisorList`, `EvaluatorList` and `EvaluatorAssignmentIndex` (sessions and settings). | listed files | Show a load-error alert with a "Retry" button. |
| 2.11 | **`DataTable` shows "No records found" while still loading.** It has no `loading` prop, so every list flashes the empty state first. | `components/table/DataTable.vue` | Add `loading` (skeleton rows) and `error` props. |
| 2.12 | **Question bank edits rewrite history.** Changing a question's `max_marks` or text after evaluators have answered changes the meaning of old marks (9/10 becomes 9/5). Answers don't store the max or text at the time of answering. Delete is protected; edit is not. | `QuestionBankService::update`, `evaluator_review_answers` table | Lock `max_marks` / `text` once answers exist (allow deactivate only), or snapshot `max_marks` + `question_text` onto each answer row. |
| 2.13 | **SAP ID (`registration_no`) is not unique.** Two students can share one SAP ID, which breaks imports, search and reports. | `UserController` store/update rules, `users` migration | Add `unique:users,registration_no` (ignoring self on update) plus a DB unique index. |
| 2.14 | **No client-side file-size check before upload.** Uploads allow 10 MB. A larger PDF (or one over Hostinger's `upload_max_filesize`) uploads fully and then fails with a vague 413/422. There is no progress bar either. | `ProposalWorkflow.vue:2351,2365`, `PhaseDeliverablePanel.vue`, `PhaseTemplatesIndex.vue` | Check `file.size` before upload and show "PDF, max 10 MB"; use axios `onUploadProgress`. |
| 2.15 | **Auto-assign evaluators runs without confirmation.** One click assigns evaluators to every pending project in the session. | `EvaluatorAssignmentIndex.vue:239` | Show the preview count in a confirm dialog first. |
| 2.16 | **"Send to All Users" has no confirmation or recipient count.** | `NotificationBroadcast.vue` | Show "This will notify N users" and confirm. |
| 2.17 | **Scheduler not running in production.** `routes/console.php` schedules `proposal-sessions:sync-submissions` every minute, but the Hostinger cron runs only `deploy/post-deploy.sh`. Deadlines are still checked lazily on read, so nothing breaks today, but scheduled state sync never runs. | Hostinger cron | Add an every-minute cron for `php artisan schedule:run` (via a small script because of the 255-char limit). |

## 3. P2 — Form UX and consistency

### 3.1 Applies to every form
- **Labels aren't linked to inputs.** Only 34 of 214 `<label>`s have `for=`. Clicking a label doesn't focus its field, and screen readers can't name the inputs. Add `id`/`for`.
- **Required fields aren't marked.** Add an asterisk, or mark the optional fields.
- **`maxlength` is missing on text inputs and textareas** even though the backend enforces `max:255` / `max:1000` / `max:2000`, so users type long text and then get rejected. Add `maxlength` plus a character counter on comment fields.
- **Some backend text fields have no maximum at all** (`description`, `feedback`, `comments`, `message` in `ProjectController`, `ProposalWorkflowController`, `CategoryController`, `RecordController`). Add `max:` rules.
- **Two confirmation styles.** 7 pages use the browser `confirm()` (`UserList`, `StudentList`, `FacultyList`, `RoleList`, `ProgramManagement`, `SupervisorUserList`, `EvaluatorUserList`), while the rest use `AppConfirmModal`. Switch them all to `confirmDialog`, with wording that explains the consequences ("This will also delete …").
- **Missing success feedback.** Saving a user, student, role, program or profile closes the modal silently. Add `toast.success`.
- **Missing button loading states.** Many Save buttons only disable and never show a spinner. Make it consistent: spinner plus "Saving…".
- **Modals:** no Esc-to-close, no focus trap and no autofocus on the first field. A shared `AppModal.vue` would fix all of these at once.
- **Search on admin lists needs Enter or Apply.** Add debounced search (300 ms) like `ActivityLogIndex` has.
- **Filters aren't kept in the URL** except on `ProjectList` and `SupervisorProfile`. Refreshing or going Back loses the filters on Users, Students, Faculty and similar pages.
- **Phone fields** use `type="text"` with no format hint. Use `type="tel"` plus a pattern hint (e.g. `03xx-xxxxxxx`).
- **Number inputs** (limits, max marks) accept typed values outside min/max. The evaluator form now clamps, so do the same in `ProposalSettings` and `QuestionBank`.
- **`min ≤ max` isn't checked on the client** for members and evaluators in Proposal Settings. The backend has `gte`, but the user only learns after saving.

### 3.2 Page by page

**Login (`auth/Login.vue`)**
- "Remember me" is ticked by default. On shared lab PCs this keeps sessions open, so default it to off.
- There is no Caps Lock warning on the password field.
- A suspended or inactive account should get a clear message, not just "Invalid email or password".

**Forgot / Reset password**
- There is no password-strength meter, and the Reset page doesn't list the rules.
- Reset emails are never sent while `MAIL_MAILER=log` (see 6.1), so the page tells users "link sent" when nothing went out.

**Profile**
- Also see 2.2 and 2.3.
- Students can't see their SAP ID, program or session (add read-only fields).
- Changing the email should require the current password.
- Save isn't disabled while nothing has changed.

**Dashboard**
- Also see 2.9.
- Cards have no refresh button and no "last updated" time.
- There is no skeleton while loading; the page shows only a spinner.

**Projects / Committee Workbench / Supervised / Evaluator lists (`ProjectList.vue`)**
- There is no bulk select apart from "Approve All". Allow ticking specific rows.
- "Approve All" should list the projects it will approve inside the confirm dialog.
- Columns can't be sorted.
- CSV export exists only in some contexts.

**Proposal Workflow (`ProposalWorkflow.vue`, 3,839 lines)**
- Proposal submission has no "review before submit" summary step.
- File inputs show no size limit text.
- There is no PDF preview before upload.
- The Feedback, "Request Revision" and team-action modals don't require a minimum comment length. Some backend rules are `nullable`, so a rejection can carry no reason.
- The evaluator form has no running total ("Total: 34 / 50") before Save.
- There is no "save draft" before the final Submit.
- After a stage change the page reloads everything, and scroll position and the open section are lost.
- The file is too big to maintain safely; see 5.1.

**Users / Students / Faculty / Supervisors / Evaluators (admin)**
- Also see 1.2–1.4, 2.1, 2.10 and 2.13.
- Admins can't reset another user's password or send a reset link.
- There is no bulk status change (activate or suspend many at once).
- Delete should warn about everything attached to the user (projects, reviews).
- Rows can't be sorted.
- Student import doesn't preview rows or errors before committing, and doesn't report which rows failed.

**Roles / Permissions**
- Also see 1.5.
- Permission names are shown raw (`manage supervisor invitations`). Group them and add descriptions.
- Deleting a role doesn't show how many users hold it.

**Programs (`ProgramManagement.vue`)**
- Revoking a grant uses the browser `confirm()`.
- Granting access means typing the exact faculty email. Use the existing search picker instead.
- Departments and programs can't be deleted or archived. Check whether this is intended.

**Proposal Sessions / Session Detail**
- `ProposalSessionDetail.vue` is 1,087 lines; split each tab into its own component.
- Deadline inputs don't show a timezone. Validate on the client that later deadlines come after earlier ones.
- For extensions, show the current effective deadline next to the input.

**Question Bank**
- Also see 2.12.
- Questions can't be re-ordered (the `order` column exists but isn't used in the UI).
- The question bank is global, not per program. Confirm this is intended.
- Warn when the marks total changes while a session is mid-evaluation.

**Phase Templates**
- There is no "replace existing template" action.
- There is no file-size hint.

**Notifications / Send Notification**
- Also see 2.16.
- The unread badge loads once and never refreshes. Poll every 60 s, or refresh on window focus.
- Notifications can't be deleted or cleared.
- There is no email delivery option (needs SMTP).

**Queries**
- The thread doesn't auto-refresh, and there are no attachments.
- The status filter isn't kept in the URL.

**Activity Log**
- There is no date-range filter and no export.

**Transfer / Supervisor-change requests**
- Make a reason required when rejecting.

**Guidelines**
- The content is hard-coded in the `.vue` file. Moving it to the DB or Markdown would let the committee edit it without a deploy.

## 4. P2 — Accessibility
- Icon-only buttons (edit, delete, remove-chip) have a `title` but no `aria-label`. Most admin pages have 0 `aria-*` attributes.
- Toasts need `role="status"` / `aria-live` so screen readers announce them.
- Modals need `role="dialog"`, `aria-modal`, a labelled title and focus return on close.
- Check contrast on the `secondary` / `info` badge variants.
- The mobile card view of the tables at 375 px wasn't verified visually.

## 5. P3 — Code quality and maintainability
1. **`ProposalWorkflow.vue` is 3,839 lines.** Split it per stage (submit form, supervisor panel, evaluator panel, committee panel, head panel, team card, feedback modal). The recent evaluator-form bug was hidden by this size.
2. **There is no frontend lint or test tooling** (no ESLint, Prettier or Vitest in `package.json`). ESLint with `plugin:vue/recommended` would have caught the `const reactive` + `v-model` bug. Add a few Vitest tests for the forms.
3. **The same list and form logic is copied** across `UserList`, `StudentList`, `FacultyList`, `SupervisorUserList` and `EvaluatorUserList`. Pull out a `UserFormModal` and a `useUserList` composable.
4. **Validation lives inline in controllers.** Move it to FormRequest classes (only `Auth/*` use them today).
5. **Use Policies** (`UserPolicy`, `ProjectPolicy`) instead of checks scattered across services; this is how 1.2 slipped through.
6. **The browser tab says "| FYP Admin" for every role, students included** (`router/index.js:427`).
7. **`.env.example` has `APP_DEBUG=true` and `LOG_LEVEL=debug`.** Confirm production uses `APP_DEBUG=false`.

## 6. Configuration / operations
1. **SMTP is not configured** (`MAIL_MAILER=log`). Password reset silently does nothing.
2. **Add a scheduler cron** (see 2.17).
3. **Rotate the DB password** that was shared in chat.
4. **Back up `persist/`** (uploads) and the database on a schedule.
5. **Production 500s are invisible.** Add an error alert (a log channel or email).

---

## Suggested order of work
1. **Security batch:** 1.1–1.6 and 1.8. Backend only, with tests.
2. **Private documents:** 1.7 (includes moving existing files off the public disk).
3. **Form foundation:** `useFormErrors` (2.6), `AppModal`, and `DataTable` loading/error/pagination (2.1, 2.10, 2.11), then roll them out page by page.
4. **Data integrity:** 2.12 and 2.13.
5. **Work-loss fixes:** 2.7 and 2.8.
6. **Page-specific UX** from section 3.2.
7. **Refactor and tooling:** section 5.
