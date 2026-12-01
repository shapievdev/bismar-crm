<script setup lang="ts">
import { ApiValidationError, messageFromError, type ValidationErrors } from '~/composables/useAuth'
import type { AccessLevel, PermissionOption, StaffAccountDraft, User } from '~/types/auth'
import { formatDate } from '~/utils/numbers'
import { maskPhone, phoneForApi } from '~/utils/phone'

definePageMeta({ middleware: 'auth', permission: 'users.view' })

const route = useRoute()
const router = useRouter()
const memberId = Number(route.params.id)

const {
  fetchStaffMember,
  fetchUsers,
  fetchPermissions,
  updateUser,
  updateAccess,
  dismissUser,
  updateDismissalDate,
  updateRehireRecommendation,
  reinstateUser,
  deleteUser,
} = useAdminApi()
const { can, isAdmin, isSuperAdmin, user: currentUser, workAs } = useAuth()
const { confirm } = useAppDialog()

const canManage = computed(() => can('users.manage'))

/**
 * Вешать теги — своё право, не право на людей.
 *
 * Кадровик размечает штат, не получая при этом власти над учётными записями: то
 * и другое — разные работы, и делают их разные люди.
 */
const canTag = computed(() => can('staff-tags.manage'))

/**
 * Теги сохранились — карточка обновляется на месте, без повторного запроса.
 *
 * Сервер возвращает человека целиком, и перечитывать страницу ради галочки
 * значило бы свернуть открытый план обучения и форму правки заодно.
 */
function onTagsChanged(updated: User): void {
  if (data.value) {
    data.value = { ...data.value, member: updated }
  }
}

/** Ведущему адаптацию — дорога к журналам стажировок прямо из карточки. */
const canSeeOnboarding = computed(() => can('onboarding.manage'))

/**
 * Карточка человека — то, ради чего сюда заходят; каталог прав и список коллег
 * нужны только тому, кто правит доступ, и без права управлять не спрашиваются.
 */
const { data, pending, error, refresh } = await useAsyncData(
  `staff.member.${memberId}`,
  async () => {
    const [member, permissions, colleagues] = await Promise.all([
      fetchStaffMember(memberId),
      canManage.value ? fetchPermissions() : Promise.resolve({ data: [] }),
      canManage.value ? fetchUsers() : Promise.resolve({ data: [] }),
    ])

    return { member: member.data, permissions: permissions.data, colleagues: colleagues.data }
  },
)

const member = computed<User | null>(() => data.value?.member ?? null)

useHead(() => ({ title: member.value?.name ?? 'Сотрудник' }))

const errorMessage = ref<string | null>(null)
const isSaving = ref(false)
const isBusy = ref(false)

/* ---------- Сведения ---------- */

const isDismissed = computed(() => Boolean(member.value?.dismissed_at))

/** Права, отмеченные лично, — подписями из каталога, а не машинными именами. */
const ownPermissionLabels = computed<string[]>(() => {
  const catalogue = new Map(
    (data.value?.permissions ?? []).map((option: PermissionOption) => [option.name, option.label]),
  )

  return (member.value?.own_permissions ?? []).map(name => catalogue.get(name) ?? name)
})

function permissionsCount(user: User): string {
  const count = user.own_permissions.length

  return count === 0
    ? 'без прав'
    : `${count} ${pluralise(count, 'право', 'права', 'прав')}`
}

/* ---------- План обучения ---------- */

/* ---------- Учётная запись ---------- */

/**
 * Правка раскрывается под карточкой, а не заменяет её: видно, кого правишь, и
 * закрыв форму, остаёшься там же, где был.
 */
const isEditing = ref(false)
const formErrors = ref<ValidationErrors>({})
const account = ref<StaffAccountDraft>(blankAccount())

function blankAccount(): StaffAccountDraft {
  return {
    last_name: '', first_name: '', middle_name: '', email: '', phone: '', job_title: '',
    hired_at: '', employment_status: 'working', work_mode: '', mentor_id: '', password: '',
  }
}

function openAccountForm() {
  const person = member.value

  if (!person) {
    return
  }

  isEditingAccess.value = false
  errorMessage.value = null
  formErrors.value = {}
  account.value = {
    last_name: person.last_name ?? '',
    first_name: person.first_name,
    middle_name: person.middle_name ?? '',
    email: person.email ?? '',
    // Хранится «+79990009977», а правится в том же виде, в каком набирается.
    phone: maskPhone(person.phone ?? ''),
    job_title: person.job_title ?? '',

    // Кадровое. Положение «уволен» формой не правится — в списке его нет, и
    // уволенного она открывает как работающего, пока его не вернут в строй.
    hired_at: person.hired_at ?? '',
    employment_status: person.status === 'dismissed' ? 'working' : person.status,
    work_mode: person.work_mode ?? '',
    mentor_id: person.mentor ? String(person.mentor.id) : '',

    // Left blank means "leave the current one alone".
    password: '',
  }
  isEditing.value = true
}

async function saveAccount() {
  const person = member.value

  if (!person) {
    return
  }

  isSaving.value = true
  errorMessage.value = null
  formErrors.value = {}

  try {
    await updateUser(person, {
      last_name: account.value.last_name,
      first_name: account.value.first_name,
      middle_name: account.value.middle_name || null,
      // Пустое поле значит «убрать»: почта необязательна, входят по телефону.
      email: account.value.email || null,
      // Скобки и дефисы — дело показа: на сервер уходит одно число.
      phone: phoneForApi(account.value.phone),
      job_title: account.value.job_title || null,

      // Пустое здесь тоже значит «убрать»: дату приёма и наставника снимают
      // тем же движением, каким ставят.
      hired_at: account.value.hired_at || null,
      employment_status: account.value.employment_status,
      work_mode: account.value.work_mode || null,
      mentor_id: account.value.mentor_id ? Number(account.value.mentor_id) : null,

      ...(account.value.password ? { password: account.value.password } : {}),
    })

    await afterChange()
    isEditing.value = false
  }
  catch (caught) {
    if (caught instanceof ApiValidationError) {
      formErrors.value = caught.errors

      // И строкой над формой: подпись под полем, в котором ошиблись, может
      // остаться выше экрана — см. staff/new.vue.
      errorMessage.value = caught.firstMessage
    }
    else {
      errorMessage.value = messageFromError(caught, 'Не удалось сохранить сотрудника.')
    }
  }
  finally {
    isSaving.value = false
  }
}

/* ---------- Доступ ---------- */

const isEditingAccess = ref(false)
const draft = ref<{ level: AccessLevel, permissions: string[] }>({ level: 'user', permissions: [] })
const copyFrom = ref('')

/** An administrator carries everything, so there is nothing left to tick. */
const draftIsAdmin = computed(() => draft.value.level !== 'user')

/** Permissions grouped by area, in the order the server lists them. */
const permissionGroups = computed(() => {
  const groups = new Map<string, { label: string, permissions: PermissionOption[] }>()

  for (const permission of data.value?.permissions ?? []) {
    const bucket = groups.get(permission.group)
      ?? { label: permission.group_label, permissions: [] }

    bucket.permissions.push(permission)
    groups.set(permission.group, bucket)
  }

  return [...groups.entries()].map(([key, group]) => ({ key, ...group }))
})

/**
 * The standings this person may hand out: an administrator appoints
 * administrators, a superadmin appoints anyone, and below that nobody moves
 * anyone. The API re-checks all of it, so this only keeps the form honest.
 */
const appointable = computed<AccessLevel[]>(() => {
  if (isSuperAdmin.value) {
    return ['user', 'admin', 'super-admin']
  }

  return isAdmin.value ? ['user', 'admin'] : []
})

const levels = computed(() => {
  const all: { value: AccessLevel, label: string, hint: string }[] = [
    { value: 'user', label: 'Пользователь', hint: 'Может только то, что отмечено ниже' },
    { value: 'admin', label: 'Администратор', hint: 'Может всё, кроме назначения суперадминистраторов' },
    { value: 'super-admin', label: 'Суперадминистратор', hint: 'Может всё, включая назначение суперадминистраторов' },
  ]

  // The standing already held stays in the list even when it is not on offer:
  // otherwise a superadmin's record would show up as an ordinary user to an
  // administrator reading it.
  return all.filter(level =>
    appointable.value.includes(level.value) || level.value === draft.value.level)
})

/**
 * Кого можно поставить наставником: работающие, кроме самого правимого.
 *
 * Тот же список коллег, что и у переноса прав, но отобран иначе: наставником
 * бывает и администратор, а правами делится кто угодно.
 */
const mentorOptions = computed(() => (data.value?.colleagues ?? [])
  .filter(person => person.id !== memberId && !person.dismissed_at)
  .map(person => ({ id: person.id, name: person.name })))

/** Коллеги — как готовый набор прав, который можно перенести целиком. */
const copyOptions = computed(() => (data.value?.colleagues ?? [])
  .filter(person => person.id !== memberId && person.level === 'user' && !person.dismissed_at)
  .map(person => ({ value: String(person.id), label: person.name, hint: permissionsCount(person) })))

function openAccessEditor() {
  const person = member.value

  if (!person) {
    return
  }

  isEditing.value = false
  errorMessage.value = null
  copyFrom.value = ''
  draft.value = { level: person.level, permissions: [...person.own_permissions] }
  isEditingAccess.value = true
}

function applyCopiedPermissions() {
  const source = (data.value?.colleagues ?? []).find(person => String(person.id) === copyFrom.value)

  if (source) {
    // Copied, not linked: from here the two sets drift apart independently.
    draft.value.permissions = [...source.own_permissions]
  }
}

async function saveAccess() {
  const person = member.value

  if (!person) {
    return
  }

  isSaving.value = true
  errorMessage.value = null

  try {
    await updateAccess(person, { level: draft.value.level, permissions: draft.value.permissions })
    await afterChange()
    isEditingAccess.value = false
  }
  catch (caught) {
    errorMessage.value = messageFromError(caught, 'Не удалось сохранить доступ.')
  }
  finally {
    isSaving.value = false
  }
}

/* ---------- Увольнение ---------- */

/**
 * Кого этот человек вправе уволить: всех, кроме себя, а суперадминистратора —
 * только другой суперадминистратор. Та же лестница, что и у назначений.
 */
/**
 * Кому предлагать вход под сотрудником.
 *
 * Суперадминистратору — и не под собой, не под другим суперадминистратором и не
 * под уволенным. Те же пять правил спрашивает сервер (WorkAsSomebodyElse);
 * здесь кнопка просто не предлагает того, чего нельзя.
 */
const mayWorkAs = computed(() => {
  const person = member.value

  return Boolean(
    person
    && isSuperAdmin.value
    && person.id !== currentUser.value?.id
    && person.level !== 'super-admin'
    && !person.dismissed_at,
  )
})

/**
 * Перейти в учётную запись сотрудника.
 *
 * Спрашиваем подтверждение: под чужим именем каждое действие записывается на
 * человека, и нажать такую кнопку случайно не должно быть легко.
 */
async function workAsMember() {
  const person = member.value

  if (!person) {
    return
  }

  const agreed = await confirm({
    title: `Войти под ${person.name}?`,
    message: 'Вы увидите приложение его глазами. Всё, что вы сделаете, запишется на него — и попадёт в журнал переходов. Вернуться к себе можно будет полосой наверху экрана.',
    confirmLabel: 'Войти',
  })

  if (!agreed) {
    return
  }

  isBusy.value = true

  try {
    await workAs(person.id)
  }
  catch (caught) {
    errorMessage.value = messageFromError(caught, 'Не удалось войти под сотрудником.')
    isBusy.value = false
  }
}

/**
 * Почему человек уходит — выбирается до нажатия «Уволить».
 *
 * Список закрытый: текстом причины не складываются в доли, а ради них отчёт о
 * движении персонала и смотрят. Пустое значение допустимо — увольнение не
 * должно упираться в невыбранный пункт.
 */
const dismissalReason = ref('')

/**
 * День ухода у уже уволенного — его правят, а не заполняют с нуля.
 *
 * Поле заполняется тем, что стоит в записи, и следит за ней: после сохранения
 * карточка перечитывается, и в поле снова оказывается сохранённое — иначе на
 * экране остался бы набранный день, даже если сервер его не принял.
 */
const dismissalDate = ref('')

watch(member, (person) => {
  dismissalDate.value = person?.dismissed_at?.slice(0, 10) ?? ''
}, { immediate: true })

/** Сегодня в виде, который понимает `input type="date"`, — предел для поля. */
const today = new Date().toLocaleDateString('sv-SE')

/**
 * Сохранять нечего, пока день тот же: кнопка гаснет, чтобы не спрашивать
 * сервер о том, что он и так знает.
 */
const isDismissalDateChanged = computed(
  () => dismissalDate.value !== '' && dismissalDate.value !== member.value?.dismissed_at?.slice(0, 10),
)

function saveDismissalDate() {
  const person = member.value

  return person && isDismissalDateChanged.value
    ? act(() => updateDismissalDate(person, dismissalDate.value), 'Не удалось изменить день увольнения.')
    : undefined
}

const DISMISSAL_REASONS = [
  { value: '', label: 'Причина не указана' },
  { value: 'own', label: 'По собственному' },
  { value: 'agreement', label: 'По соглашению' },
  { value: 'employer', label: 'Инициатива работодателя' },
  { value: 'probation-failed', label: 'Не прошёл испытательный срок' },
  { value: 'no-show', label: 'Не вышел после найма' },
  { value: 'other', label: 'Другое' },
]

const mayDismiss = computed(() => {
  const person = member.value

  if (!person || person.id === currentUser.value?.id) {
    return false
  }

  return isSuperAdmin.value || person.level !== 'super-admin'
})

/** Стаж словами: «1 год 4 месяца» читается, «16» — нет. */
function tenure(months: number): string {
  const years = Math.floor(months / 12)
  const rest = months % 12

  const parts = [
    years > 0 ? `${years} ${pluralise(years, 'год', 'года', 'лет')}` : null,
    rest > 0 || years === 0 ? `${rest} ${pluralise(rest, 'месяц', 'месяца', 'месяцев')}` : null,
  ].filter(Boolean)

  return parts.join(' ')
}

const dismissalOpen = ref(false)
const dismissalRehire = ref<'' | 'yes' | 'no'>('')
const rehireEditOpen = ref(false)
const rehireEditChoice = ref<'' | 'yes' | 'no'>('')
function openRehireEditor() {
  rehireEditChoice.value = member.value?.rehire_recommended == null ? '' : member.value.rehire_recommended ? 'yes' : 'no'
  errorMessage.value = null
  rehireEditOpen.value = true
}
async function saveRehireRecommendation() {
  if (!member.value || rehireEditChoice.value === '') return
  await act(() => updateRehireRecommendation(member.value!, rehireEditChoice.value === 'yes'), 'Не удалось сохранить рекомендацию.')
  if (!errorMessage.value) rehireEditOpen.value = false
}

async function dismiss(surveyAction: 'send' | 'failed-internship') {
  if (dismissalRehire.value === '') return
  const person = member.value

  if (!person) {
    return
  }

  const confirmed = await confirm({
    title: `Уволить ${person.name}?`,
    message: surveyAction === 'send'
      ? 'Сотруднику останется доступна только выходная анкета. После её заполнения доступ закроется полностью.'
      : 'Сотрудник будет уволен как не прошедший стажировку. Анкета не назначается, доступ закрывается сразу.',
    confirmLabel: 'Уволить',
    danger: true,
  })

  if (confirmed) {
    await act(() => dismissUser(person, dismissalReason.value, surveyAction, dismissalRehire.value === 'yes'), 'Не удалось уволить сотрудника.')

    dismissalReason.value = ''
    dismissalRehire.value = ''
    dismissalOpen.value = false
  }
}

function reinstate() {
  const person = member.value

  return person
    ? act(() => reinstateUser(person), 'Не удалось вернуть сотрудника в строй.')
    : undefined
}

/** Удалённую карточку больше не открыть — смотреть на неё уже нечего. */
async function remove() {
  const person = member.value

  if (!person) {
    return
  }

  const confirmed = await confirm({
    title: `Удалить ${person.name}?`,
    message: 'Карточка исчезнет из приложения и из отчёта о движении персонала: численность и текучесть прошедших месяцев пересчитаются без этого человека. Прогресс обучения и написанное останутся в базе, а запись можно вернуть — она лежит в списке удалённых.',
    confirmLabel: 'Удалить',
    danger: true,
  })

  if (!confirmed) {
    return
  }

  isBusy.value = true
  errorMessage.value = null

  try {
    await deleteUser(person)
    await router.push('/staff')
  }
  catch (caught) {
    errorMessage.value = messageFromError(caught, 'Не удалось удалить учётную запись.')
    isBusy.value = false
  }
}

async function act(action: () => Promise<unknown>, fallback: string) {
  isEditing.value = false
  isEditingAccess.value = false
  errorMessage.value = null
  isBusy.value = true

  try {
    await action()
    await afterChange()
  }
  catch (caught) {
    errorMessage.value = messageFromError(caught, fallback)
  }
  finally {
    isBusy.value = false
  }
}

/** Changing your own record changes what you may see next. */
async function afterChange() {
  await refresh()

  if (memberId === currentUser.value?.id) {
    await useAuth().fetchUser()
  }
}

</script>

<template>
  <section>
    <NuxtLink to="/staff" class="back">
      ← Сотрудники
    </NuxtLink>

    <p v-if="pending" class="muted">
      Загрузка…
    </p>

    <p v-else-if="error || !member" class="auth-alert" role="alert">
      Такого сотрудника нет — возможно, его запись удалили.
    </p>

    <template v-else>
      <header class="profile card">
        <UserAvatar :name="member.name" :src="member.avatar_url" :size="72" />

        <div class="profile__about">
          <h1 class="profile__name">
            {{ member.name }}
          </h1>
          <p v-if="member.job_title" class="profile__title">
            {{ member.job_title }}
          </p>

          <div class="profile__marks">
            <NuxtLink v-if="member.exit_survey_status" to="/analytics/exit-surveys" class="badge badge--warning">
              {{ member.exit_survey_status === 'pending' ? 'Ожидается выходная анкета' : member.exit_survey_status === 'submitted' ? 'Выходная анкета заполнена' : 'Выходная анкета отменена' }}
            </NuxtLink>
            <span v-if="!member.exit_survey_status && member.dismissed_at && member.dismissal_reason === 'probation-failed'" class="badge">Не прошёл стажировку · без анкеты</span>
            <span v-if="member.dismissed_at" class="badge badge--warning">
              Уволен {{ formatDate(member.dismissed_at) }}
            </span>
            <span v-else class="badge" :class="{ 'badge--highlight': member.level !== 'user' }">
              {{ member.level_label }}
            </span>
            <span v-if="member.dismissed_at" class="badge rehire-status">Рекомендован к повторному трудоустройству: {{ member.rehire_recommended == null ? 'Не указано' : member.rehire_recommended ? 'Да' : 'Нет' }}</span>
            <button v-if="member.dismissed_at && canManage && isAdmin && mayDismiss" type="button" class="button-secondary button-sm" :disabled="isBusy" @click="openRehireEditor">{{ member.rehire_recommended == null ? 'Указать рекомендацию' : 'Изменить рекомендацию' }}</button>
          </div>
        </div>

        <div v-if="canManage || canSeeOnboarding" class="profile__actions">
          <NuxtLink
            v-if="canSeeOnboarding"
            to="/onboarding/manage/people"
            class="button-secondary"
          >
            Адаптация
          </NuxtLink>

          <!-- У уволенного одна дорога — обратно в строй: пока он не вернулся,
               править ему карточку и права незачем. -->
          <template v-if="canManage && member.dismissed_at">
            <!-- День ухода: кнопка «Уволить» ставит сегодняшний, а оформляют
                 обычно позже. Отчёт о движении персонала считает по этой дате,
                 поэтому поправить её важнее, чем кажется. -->
            <label class="dismissal-day">
              <span class="field-label">Уволен</span>
              <input
                v-model="dismissalDate"
                type="date"
                class="input"
                :max="today"
                :disabled="isBusy"
              >
            </label>
            <button
              type="button"
              class="button-secondary"
              :disabled="isBusy || !isDismissalDateChanged"
              @click="saveDismissalDate"
            >
              Сохранить день
            </button>

            <button type="button" class="button-secondary" :disabled="isBusy" @click="reinstate">
              Вернуть в строй
            </button>
            <button v-if="isSuperAdmin" type="button" class="button-danger" :disabled="isBusy" @click="remove">
              Удалить
            </button>
          </template>

          <template v-else-if="canManage">
            <!--
              Войти под сотрудником (2026-09-30): суперадминистратор смотрит
              приложение его глазами, не выходя из себя и не спрашивая пароль.
              Всё сделанное при этом запишется на сотрудника — об этом и
              предупреждает окно.
            -->
            <button v-if="mayWorkAs" type="button" class="button-secondary" :disabled="isBusy" @click="workAsMember">
              Войти под ним
            </button>

            <button type="button" class="button-secondary" :disabled="isBusy" @click="openAccountForm">
              Изменить
            </button>
            <button type="button" class="button-secondary" :disabled="isBusy" @click="openAccessEditor">
              Доступ
            </button>
            <!-- Себя не увольняют, а суперадминистратора увольняет один
                 суперадминистратор. API проверяет то же самое — здесь кнопка
                 просто не предлагает того, чего нельзя. -->

            <template v-if="mayDismiss">
              <button type="button" class="button-secondary" :disabled="isBusy" @click="dismissalOpen = !dismissalOpen">
                Уволить
              </button>
              <AppSheet :open="dismissalOpen" title="Увольнение сотрудника" @close="dismissalOpen = false">
                <fieldset class="rehire-choice"><legend>Рекомендован к повторному трудоустройству?</legend><label><input v-model="dismissalRehire" type="radio" name="rehire-on-dismissal" value="yes"> Да</label><label><input v-model="dismissalRehire" type="radio" name="rehire-on-dismissal" value="no"> Нет</label></fieldset>
                <p>Назначить сотруднику выходную анкету?</p>
                <UiSelect v-model="dismissalReason" :options="DISMISSAL_REASONS" auto />
                <div class="actions" style="margin-top: 12px; display: flex; gap: 12px; flex-wrap: wrap">
                  <button class="button-primary" :disabled="isBusy || dismissalRehire === ''" @click="dismiss('send')">Выслать анкету</button>
                  <button class="button-secondary" :disabled="isBusy || dismissalRehire === ''" @click="dismiss('failed-internship')">Не прошёл стажировку</button>
                  <button class="button-secondary" :disabled="isBusy" @click="dismissalOpen = false">Отмена</button>
                </div>
              </AppSheet>
            </template>
          </template>
        </div>
      </header>
      <ReferralsEmployeePanel v-if="canManage && member" :employee-id="member.id" />

      <AppSheet :open="rehireEditOpen" title="Повторное трудоустройство" @close="!isBusy && (rehireEditOpen = false)">
        <p>{{ member.name }}</p>
        <fieldset class="rehire-choice"><legend>Рекомендован к повторному трудоустройству?</legend><label><input v-model="rehireEditChoice" type="radio" name="rehire-edit" value="yes" :disabled="isBusy"> Да</label><label><input v-model="rehireEditChoice" type="radio" name="rehire-edit" value="no" :disabled="isBusy"> Нет</label></fieldset>
        <p v-if="errorMessage" role="alert" class="auth-alert">{{ errorMessage }}</p>
        <button type="button" class="button-primary" :disabled="isBusy || rehireEditChoice === ''" @click="saveRehireRecommendation">{{ isBusy ? 'Сохраняем…' : 'Сохранить рекомендацию' }}</button>
      </AppSheet>

      <p v-if="errorMessage" class="auth-alert" role="alert">
        {{ errorMessage }}
      </p>

      <div class="cards">
        <section class="card panel">
          <h2 class="panel__title">
            Сведения
          </h2>

          <dl class="facts">
            <div class="facts__row">
              <dt>Почта</dt>
              <dd>
                <a v-if="member.email" :href="`mailto:${member.email}`">{{ member.email }}</a>
                <span v-else class="muted">не указана</span>
              </dd>
            </div>

            <div class="facts__row">
              <dt>Телефон</dt>
              <dd>
                <a v-if="member.phone" :href="`tel:${member.phone}`">{{ maskPhone(member.phone) }}</a>
                <span v-else class="muted">не указан</span>
              </dd>
            </div>

            <div class="facts__row">
              <dt>Должность</dt>
              <dd>
                <span v-if="member.job_title">{{ member.job_title }}</span>
                <span v-else class="muted">не указана</span>
              </dd>
            </div>

            <!--
              Кадровое стоит рядом с должностью, а не отдельной панелью: это
              ответы на один вопрос — кто этот человек в компании.
            -->
            <div class="facts__row">
              <dt>Принят</dt>
              <dd>
                <template v-if="member.hired_at">
                  {{ formatDate(member.hired_at) }}
                  <span v-if="member.tenure_months !== null" class="muted">· {{ tenure(member.tenure_months) }}</span>
                </template>
                <span v-else class="muted">не указан — не попадёт в отчёт о движении персонала</span>
              </dd>
            </div>

            <div v-if="member.status !== 'working'" class="facts__row">
              <dt>Положение</dt>
              <dd>
                <span class="badge" :class="member.status === 'dismissed' ? 'badge--warning' : 'badge--accent'">
                  {{ member.status_label }}
                </span>
                <span v-if="member.dismissal_reason_label" class="muted">· {{ member.dismissal_reason_label }}</span>
              </dd>
            </div>

            <div v-if="member.work_mode_label" class="facts__row">
              <dt>Режим работы</dt>
              <dd>{{ member.work_mode_label }}</dd>
            </div>

            <!-- Теги стоят среди кадрового, а не среди прав: «кадровый резерв»
                 описывает человека, а не то, что ему открыто. -->
            <div v-if="canTag || member.tags?.length" class="facts__row">
              <dt>Теги</dt>
              <dd>
                <StaffTagPicker
                  :person="member"
                  :editable="canTag"
                  @changed="onTagsChanged"
                />
              </dd>
            </div>

            <div v-if="member.mentor" class="facts__row">
              <dt>Наставник</dt>
              <dd>
                <NuxtLink :to="`/staff/${member.mentor.id}`">{{ member.mentor.name }}</NuxtLink>
              </dd>
            </div>

            <div class="facts__row">
              <dt>В системе с</dt>
              <dd>{{ member.created_at ? formatDate(member.created_at) : '—' }}</dd>
            </div>

            <!-- Написать коллеге — то же действие, что и позвонить, и стоит
                 рядом с телефоном, а не среди распоряжений о человеке. -->
            <div v-if="!member.dismissed_at && member.id !== currentUser?.id" class="facts__row">
              <dt>Сообщение</dt>
              <dd>
                <NuxtLink :to="`/messenger?write=${member.id}`">
                  Написать в мессенджере
                </NuxtLink>
              </dd>
            </div>
          </dl>
        </section>

        <section class="card panel">
          <h2 class="panel__title">
            {{ member.dismissed_at ? 'Права при восстановлении' : 'Что доступно' }}
          </h2>
          <p v-if="member.dismissed_at" class="muted">
            {{ member.exit_survey_status === 'pending' ? 'Сейчас доступна только анкета при увольнении.' : 'Сейчас доступ к платформе закрыт.' }}
          </p>

          <p v-if="member.level !== 'user'" class="muted">
            {{ member.level_label }} — доступно всё, отмечать права по отдельности не нужно.
          </p>

          <template v-else-if="member.own_permissions.length === 0">
            <p class="muted">
              Прав не отмечено: платформа открывается, но внутри ничего не доступно.
            </p>
          </template>

          <ul v-else-if="ownPermissionLabels.length" class="rights">
            <li v-for="label in ownPermissionLabels" :key="label" class="badge">
              {{ label }}
            </li>
          </ul>

          <p v-else class="muted">
            {{ permissionsCount(member) }}
          </p>
        </section>

        <!--
          Достижения — то, что человек заработал, а не то, что ему выдали:
          карточка показывает их наравне с должностью и правами. Выдачи и
          отзыва здесь нет — значки приходят от закрытых шагов маршрута.
        -->
        <section v-if="member.achievements?.length" class="card panel panel--wide">
          <h2 class="panel__title">
            Достижения
          </h2>

          <AchievementsShelf :achievements="member.achievements" />
        </section>
      </div>

      <form v-if="isEditing" class="card panel form" novalidate @submit.prevent="saveAccount">
        <h2 class="panel__title">
          Учётная запись
        </h2>

        <StaffAccountFields v-model="account" mode="edit" :errors="formErrors" :colleagues="mentorOptions" />

        <p class="muted">
          Права меняются отдельно — кнопкой «Доступ».
        </p>

        <div class="panel__actions">
          <button type="submit" class="button-primary" :disabled="isSaving">
            {{ isSaving ? 'Сохраняем…' : 'Сохранить' }}
          </button>
          <button type="button" class="button-secondary" :disabled="isSaving" @click="isEditing = false">
            Отмена
          </button>
        </div>
      </form>

      <section v-if="isEditingAccess" class="card panel">
        <h2 class="panel__title">
          Доступ
        </h2>

        <div class="access__section">
          <h3 class="access__section-title">
            Кто это в системе
          </h3>

          <div class="access__levels">
            <label
              v-for="option in levels"
              :key="option.value"
              class="access__level"
              :class="{ 'access__level--on': draft.level === option.value }"
            >
              <input v-model="draft.level" type="radio" :value="option.value">
              <span>
                <span class="access__level-name">{{ option.label }}</span>
                <span class="muted">{{ option.hint }}</span>
              </span>
            </label>
          </div>
        </div>

        <p v-if="draftIsAdmin" class="muted">
          Администратору доступно всё — отмечать права по отдельности не нужно.
        </p>

        <div v-else class="access__section">
          <h3 class="access__section-title">
            Что доступно
          </h3>

          <div v-if="copyOptions.length" class="access__copy">
            <label class="field-label" for="copy_from">Скопировать права у</label>
            <UiSelect
              id="copy_from"
              v-model="copyFrom"
              :options="copyOptions"
              placeholder="Выберите сотрудника"
              auto
            />
            <button
              type="button"
              class="button-secondary button-sm"
              :disabled="!copyFrom"
              @click="applyCopiedPermissions"
            >
              Подставить
            </button>
          </div>

          <div class="access__groups">
            <fieldset v-for="group in permissionGroups" :key="group.key" class="access__group">
              <legend class="access__group-title">
                {{ group.label }}
              </legend>

              <label
                v-for="permission in group.permissions"
                :key="permission.name"
                class="access__permission"
              >
                <input v-model="draft.permissions" type="checkbox" :value="permission.name">
                <span>{{ permission.label }}</span>
              </label>
            </fieldset>
          </div>
        </div>

        <div class="panel__actions">
          <button type="button" class="button-primary" :disabled="isSaving" @click="saveAccess">
            {{ isSaving ? 'Сохраняем…' : 'Сохранить доступ' }}
          </button>
          <button type="button" class="button-secondary" :disabled="isSaving" @click="isEditingAccess = false">
            Отмена
          </button>
        </div>
      </section>
    </template>
  </section>
</template>

<style scoped>
.rehire-status { white-space: normal; line-height: 1.5; max-width: 100%; }
.rehire-choice { border: 1px solid var(--color-border); border-radius: 16px; padding: 18px; margin: 16px 0 24px; display: flex; gap: 24px; flex-wrap: wrap; }
.rehire-choice legend { padding: 0 6px; font-size: 14px; line-height: 1.5; }
.rehire-choice label { display: flex; align-items: center; gap: 8px; font-size: 14px; cursor: pointer; }

/* Полка значков читается в ряд, а не в колонку рядом с «что доступно»: на
   широком экране она занимает всю ширину сетки карточек. */
.panel--wide {
  grid-column: 1 / -1;
}

.back {
  display: inline-block;
  margin-bottom: 0.9rem;
  color: var(--color-text-muted);
  font-size: 0.85rem;
  text-decoration: none;
}

.back:hover {
  color: var(--color-text);
}

.muted {
  margin: 0;
  color: var(--color-text-muted);
  font-size: 0.85rem;
}

/* Аватар, имя и распоряжения о человеке — одной строкой; на узком экране
   складываются в столбец, чтобы кнопки не выдавливали имя. */
.profile {
  display: flex;
  align-items: center;
  gap: 1.1rem;
  padding: 1.25rem 1.4rem;
  margin-bottom: 1rem;
}

.profile__about {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
  min-width: 0;
}

.profile__name {
  margin: 0;
  font-size: 1.4rem;
  line-height: 1.2;
}

.profile__title {
  margin: 0;
  color: var(--color-text-muted);
}

.profile__marks {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
}

/* Поле дня ухода стоит в одной строке с кнопками, но со своей подписью: без
   неё дата в ряду кнопок читается как неизвестно что. */
.dismissal-day {
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
}

.dismissal-day .input {
  width: auto;
}

.profile__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  margin-left: auto;
}

/* Сведения и права — две равные карточки, пока для них есть ширина. */
.cards {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(18rem, 1fr));
  gap: 1rem;
  align-items: start;
  margin-bottom: 1rem;
}

.panel {
  display: flex;
  flex-direction: column;
  gap: 1rem;
  padding: 1.25rem 1.4rem;
}

.panel__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
}

.panel__title {
  margin: 0;
  font-size: 1.05rem;
  font-weight: 600;
}

.panel__actions {
  display: flex;
  gap: 0.5rem;
}

.facts {
  display: flex;
  flex-direction: column;
  gap: 0.7rem;
  margin: 0;
}

/*
 * Подпись и значение в две колонки: подпись узкая и одинаковой ширины у всех
 * строк, значение занимает остальное. Так глаз читает список сверху вниз по
 * одному краю, а не ищет каждое значение заново.
 */
.facts__row {
  display: grid;
  grid-template-columns: 8rem minmax(0, 1fr);
  gap: 0.6rem;
  align-items: baseline;
}

.facts dt {
  color: var(--color-text-muted);
  font-size: 0.85rem;
}

.facts dd {
  margin: 0;
  min-width: 0;
  overflow-wrap: anywhere;
}

.facts a {
  color: inherit;
  text-decoration: none;
}

.facts a:hover {
  text-decoration: underline;
}

.rights {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.access__section {
  display: flex;
  flex-direction: column;
  gap: 0.6rem;
}

.access__section-title {
  margin: 0;
  font-size: 0.8rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: var(--color-text-muted);
}

/* Три standing side by side on a wide screen, stacked when they stop
   fitting — never a ragged row with one card stranded on its own line. */
.access__levels {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(17rem, 1fr));
  gap: 0.6rem;
}

.access__level {
  display: flex;
  align-items: flex-start;
  gap: 0.6rem;
  padding: 0.75rem 0.9rem;
  border: 1px solid transparent;
  border-radius: var(--radius);
  background: var(--color-surface-raised);
  cursor: pointer;
  transition: border-color 0.15s ease;
}

.access__level:hover {
  border-color: var(--color-border-strong);
}

/*
 * The chosen standing, marked the same way a ticked box is.
 *
 * Подсветка легла слоем поверх подложки, а не смешанным с ней цветом: слоями
 * умеет любой браузер, а смешивать — только начиная с Safari 16.2.
 */
.access__level--on {
  border-color: var(--color-highlight-strong);
  background-color: var(--color-surface-raised);
  background-image: linear-gradient(rgba(var(--color-highlight-rgb), 0.12), rgba(var(--color-highlight-rgb), 0.12));
}

.access__level--on:hover {
  border-color: var(--color-highlight-strong);
}

.access__level > span {
  display: flex;
  flex-direction: column;
  gap: 0.1rem;
}

.access__level-name {
  font-size: 0.94rem;
  font-weight: 550;
}

.access__copy {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
}

/*
 * Columns of a fixed measure rather than auto-fit stretching: every group is a
 * short list, and letting them size themselves left one lonely column trailing
 * under the others.
 */
.access__groups {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr));
  gap: 1rem;
  align-items: start;
}

.access__group {
  display: flex;
  flex-direction: column;
  gap: 0.1rem;
  margin: 0;
  padding: 0.85rem 1rem;
  border: 0;
  border-radius: var(--radius);
  background: var(--color-surface-raised);
}

.access__group-title {
  padding: 0;
  margin-bottom: 0.45rem;
  font-size: 0.8rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: var(--color-text-muted);
}

/*
 * Aligned to the first line, not to the middle of the block: a two-line label
 * with a centred box beside it is what made the list look scattered.
 */
.access__permission {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  align-items: start;
  gap: 0.55rem;
  padding: 0.3rem 0;
  font-size: 0.9rem;
  line-height: 1.35;
  cursor: pointer;
}

.access__permission input {
  /* Nudged down so the box sits on the text baseline rather than above it. */
  margin-top: 0.15rem;
}

@media (max-width: 48rem) {
  .profile {
    flex-direction: column;
    align-items: flex-start;
  }

  /* Поле дня ухода стоит в одной строке с кнопками, но со своей подписью: без
   неё дата в ряду кнопок читается как неизвестно что. */
.dismissal-day {
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
}

.dismissal-day .input {
  width: auto;
}

.profile__actions {
    margin-left: 0;
  }

  .facts__row {
    grid-template-columns: minmax(0, 1fr);
    gap: 0.15rem;
  }
}
</style>
