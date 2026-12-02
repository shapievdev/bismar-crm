<script setup lang="ts">
import { ApiValidationError, type ValidationErrors } from '~/composables/useAuth'
import type { VersionsTarget } from '~/composables/useVersionsApi'
import type { MaterialVersion, QuizPayload } from '~/types/lms'
import type { SurveyPayload } from '~/types/survey'
import type { Group } from '~/types/structure'
import { type FlatDepartment, flattenDepartments } from '~/utils/departments'
import { type UploadedMedia, withoutResolvedMedia } from '~/utils/editor/attachments'
import type { UploadOptions } from '~/utils/upload'

/**
 * Правка одной версии материала — один экран на документ, справочник и урок.
 *
 * У версии своё тело: статья, файлы, проверка, а у версии урока ещё и запись.
 * Всё остальное — заголовок, категория, слова поиска, ответственные, соседи,
 * допуск, место в модуле — общее на материал и правится там же, где правилось
 * всегда.
 *
 * Отдельным экраном, а не вкладкой в редакторе материала: это полноценное
 * тело со своим редактором статьи, своим списком файлов и своим конструктором
 * вопросов, и втискивать второй такой же набор в уже плотный экран значило бы
 * запутать, какой текст сейчас правят.
 */
const props = defineProps<{
  target: VersionsTarget
  /** Название материала и путь назад — их знает вызывающий экран. */
  materialTitle: string
  /** Чем материал называть в тексте: «урок», «документ», «справочник». */
  articlePlaceholder: string
  /** Что означает сдача проверки при этой версии, словами для автора. */
  creditLabel: string
}>()

const api = useVersionsApi(props.target)

const route = useRoute()
const router = useRouter()

const versionId = computed(() => Number(route.params.version))
const isLessonVersion = computed(() => props.target.kind === 'lesson')

const { fetchGroups } = useGroupsApi()
const { fetchStructure } = useStructureApi()

const { data, error, refresh } = await useAsyncData(
  () => `lms.version.${props.target.kind}.${versionId.value}`,
  async () => {
    const [version, groups, structure] = await Promise.all([
      api.read(versionId.value),
      fetchGroups(),
      fetchStructure(),
    ])

    return {
      version: version.data,
      groups: groups.data,
      departments: flattenDepartments(structure.data),
    }
  },
)

if (error.value) {
  throw createError({ statusCode: 404, statusMessage: 'Версия не найдена', fatal: true })
}

const version = computed<MaterialVersion | null>(() => data.value?.version ?? null)
const groups = computed<Group[]>(() => data.value?.groups ?? [])
const departments = computed<FlatDepartment[]>(() => data.value?.departments ?? [])

useHead({ title: () => version.value ? `${version.value.name} — версия` : 'Версия' })

/* ---------- Название, круг групп, закрытость ---------- */

const form = reactive({
  name: '',
  is_private: false,
  groups: [] as number[],
  departments: [] as number[],
  /** Ссылка на запись — только у версии урока; у документа поле не рисуется. */
  video_url: '' as string,
})

// Заполняется один раз на версию, а не при каждом перечитывании записи:
// перечитывают её отсюда и после загрузки файла, и после правки проверки, —
// и набранное название возвращалось бы к сохранённому от любого из них.
watch(() => version.value?.id, () => {
  const value = version.value

  if (!value) {
    return
  }

  form.name = value.name
  form.is_private = value.is_private
  form.groups = (value.groups ?? []).map(group => group.id)
  form.departments = (value.departments ?? []).map(unit => unit.id)

  // Подписанный адрес загруженного файла в поле не кладём: там место ссылке
  // на YouTube, а загруженная запись живёт своей строкой ниже.
  form.video_url = value.video_name ? '' : (value.video_url ?? '')
}, { immediate: true })

/* ---------- Запись версии урока ---------- */

const isUploadingVideo = ref(false)
const videoProgress = ref(0)

/** Загруженная запись версии — у неё есть имя файла; ссылка имени не имеет. */
const uploadedVideo = computed(() => version.value?.video_name ?? null)

async function uploadVideo(event: Event) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]

  if (!file) {
    return
  }

  isUploadingVideo.value = true
  videoProgress.value = 0

  try {
    await api.uploadVideo(versionId.value, file, {
      onProgress: progress => videoProgress.value = progress.percent,
    })

    await refresh()
  }
  catch {
    generalError.value = 'Не удалось загрузить запись.'
  }
  finally {
    isUploadingVideo.value = false
    input.value = ''
  }
}

async function dropVideo() {
  isUploadingVideo.value = true

  try {
    await api.removeVideo(versionId.value)
    await refresh()
  }
  catch {
    generalError.value = 'Не удалось убрать запись.'
  }
  finally {
    isUploadingVideo.value = false
  }
}

/**
 * Статья версии. Адреса вложенных картинок живут час, а текст — годы: версия
 * хранит номера, а адрес подставляется на пути к редактору. Написанное
 * переживает перечитывание записи — см. useArticleDocument.
 */
const { document, isDirty: hasArticleEdits } = useArticleDocument(version, value => ({
  content: value.content_json ?? null,
  attachments: value.attachments ?? [],
}))

const isDirty = computed(() => {
  const saved = version.value

  if (!saved) {
    return false
  }

  return hasArticleEdits.value
    || form.name !== saved.name
    || form.is_private !== saved.is_private
    || form.groups.join(',') !== (saved.groups ?? []).map(group => group.id).join(',')
    || form.departments.join(',') !== (saved.departments ?? []).map(unit => unit.id).join(',')
})

const errors = ref<ValidationErrors>({})
const generalError = ref<string | null>(null)
const isSaving = ref(false)
const articleReady = ref(false)

async function save() {
  if (!articleReady.value) {
    generalError.value = 'Содержимое статьи ещё не загружено. Сохранение отменено, чтобы не потерять текст.'
    return
  }

  isSaving.value = true
  errors.value = {}
  generalError.value = null

  try {
    await api.update(versionId.value, {
      name: form.name,
      is_private: form.is_private,
      groups: form.groups,
      departments: form.departments,
      content_json: withoutResolvedMedia(document.value),
      ...isLessonVersion.value ? { video_url: form.video_url } : {},
    })

    await router.push(api.materialPath())
  }
  catch (caught) {
    if (caught instanceof ApiValidationError) {
      errors.value = caught.errors
    }
    else {
      generalError.value = 'Не удалось сохранить версию.'
    }
  }
  finally {
    isSaving.value = false
  }
}

function toggleGroup(id: number) {
  form.groups = form.groups.includes(id)
    ? form.groups.filter(one => one !== id)
    : [...form.groups, id]
}

function toggleDepartment(id: number) {
  form.departments = form.departments.includes(id)
    ? form.departments.filter(one => one !== id)
    : [...form.departments, id]
}

/* ---------- Проверка при версии ---------- */

const quizErrors = ref<ValidationErrors>({})
const isSavingQuiz = ref(false)
const showQuizBuilder = ref(false)

watch(() => version.value?.id, () => showQuizBuilder.value = Boolean(version.value?.quiz), { immediate: true })

async function persistQuiz(payload: QuizPayload) {
  isSavingQuiz.value = true
  quizErrors.value = {}

  try {
    await api.saveQuiz(versionId.value, payload)
    await refresh()
  }
  catch (caught) {
    if (caught instanceof ApiValidationError) {
      quizErrors.value = caught.errors
    }
    else {
      generalError.value = 'Не удалось сохранить проверку.'
    }
  }
  finally {
    isSavingQuiz.value = false
  }
}

/* ---------- Опрос версии ---------- */

/*
 * Опрос у версии свой, как и проверка: у версии свой текст, и спросить о нём
 * стоит своё. Обязательный держит отметку об ознакомлении — ту же одну на
 * человека, на которой версия остаётся пометкой.
 */
const { saveSurvey, deleteSurvey } = useSurveyApi()

const surveyOwner = computed(() => api.surveyOwner(versionId.value))

const surveyErrors = ref<ValidationErrors>({})
const isSavingSurvey = ref(false)
const showSurveyBuilder = ref(false)

watch(() => version.value?.id, () => showSurveyBuilder.value = Boolean(version.value?.survey), { immediate: true })

async function persistSurvey(payload: SurveyPayload) {
  isSavingSurvey.value = true
  surveyErrors.value = {}

  try {
    await saveSurvey(surveyOwner.value, payload)
    await refresh()
  }
  catch (caught) {
    if (caught instanceof ApiValidationError) {
      surveyErrors.value = caught.errors
    }
    else {
      generalError.value = 'Не удалось сохранить опрос.'
    }
  }
  finally {
    isSavingSurvey.value = false
  }
}

async function dropSurvey() {
  isSavingSurvey.value = true

  try {
    await deleteSurvey(surveyOwner.value)
    showSurveyBuilder.value = false
    await refresh()
  }
  catch {
    generalError.value = 'Не удалось удалить опрос.'
  }
  finally {
    isSavingSurvey.value = false
  }
}

async function dropQuiz() {
  isSavingQuiz.value = true

  try {
    await api.deleteQuiz(versionId.value)
    showQuizBuilder.value = false
    await refresh()
  }
  catch {
    generalError.value = 'Не удалось удалить проверку.'
  }
  finally {
    isSavingQuiz.value = false
  }
}

/**
 * Вставленное в статью хранится обычным вложением этой же версии: так у
 * картинки есть номер, переживающий подписанную ссылку, и уходит она вместе с
 * версией.
 */
async function uploadInline(file: File, options: UploadOptions, label: string): Promise<UploadedMedia> {
  const { data: attachment } = await api.uploadAttachment(versionId.value, file, label, options)

  void refresh()

  return { id: attachment.id, url: attachment.url }
}
</script>

<template>
  <section v-if="version" class="version-editor">
    <header class="page-header">
      <div>
        <p class="faint">
          <NuxtLink :to="api.materialPath()">
            ← {{ materialTitle }}
          </NuxtLink>
        </p>
        <h1 class="page-title">
          Версия «{{ version.name }}»
        </h1>
        <p class="page-subtitle">
          Своё тело: статья, файлы и проверка. Всё остальное — общее на весь
          {{ api.materialLabel }}.
        </p>
      </div>
    </header>

    <p v-if="generalError" class="alert alert--danger" role="alert">
      {{ generalError }}
    </p>

    <section class="card editor-panel">
      <div class="field">
        <label class="field-label" for="version-name">Название версии</label>
        <input id="version-name" v-model.trim="form.name" class="input" maxlength="120">
        <p v-if="errors.name?.length" class="field-error">
          {{ errors.name[0] }}
        </p>
      </div>

      <div class="field">
        <span class="field-label">Для кого — отделы</span>
        <p class="faint field-hint">
          Отмеченный отдел охватывает и всё, что под ним.
        </p>
        <ul v-if="departments.length" class="picker picker--tree">
          <li v-for="unit in departments" :key="unit.id" :style="{ paddingLeft: `${unit.depth}rem` }">
            <label class="choice">
              <input
                type="checkbox"
                :checked="form.departments.includes(unit.id)"
                @change="toggleDepartment(unit.id)"
              >
              {{ unit.name }}
            </label>
          </li>
        </ul>
        <p v-else class="faint">
          Структура компании пока не заведена.
        </p>
      </div>

      <div class="field">
        <span class="field-label">Для кого — группы</span>
        <p class="faint field-hint">
          Кому эти адресаты подошли — тот открывает эту версию первой.
        </p>
        <ul v-if="groups.length" class="picker">
          <li v-for="group in groups" :key="group.id">
            <label class="choice">
              <input
                type="checkbox"
                :checked="form.groups.includes(group.id)"
                @change="toggleGroup(group.id)"
              >
              {{ group.name }}
              <span class="faint">· {{ group.people_count }}</span>
            </label>
          </li>
        </ul>
        <p v-else class="faint">
          Групп пока нет — заведите их в разделе «Сотрудники».
        </p>
        <p v-if="errors.groups?.length" class="field-error">
          {{ errors.groups[0] }}
        </p>
      </div>

      <!-- Закрытая видна только своим группам; у открытой группы решают лишь
           то, кому она откроется первой. -->
      <label class="choice">
        <input v-model="form.is_private" type="checkbox">
        Закрытая — видна только выбранным отделам и группам
      </label>

      <!-- Запись версии — только у урока: у розницы своё видео, у офиса своё.
           Ссылка и загруженный файл не складываются: заводят одно из двух. -->
      <template v-if="isLessonVersion">
        <div class="field">
          <label class="field-label" for="version-video">Ссылка на запись</label>
          <input
            id="version-video"
            v-model.trim="form.video_url"
            class="input"
            type="url"
            placeholder="https://www.youtube.com/watch?v=…"
            :disabled="Boolean(uploadedVideo)"
          >
          <p class="faint field-hint">
            YouTube, ВК Видео, RuTube, Vimeo или Google Диск. Если запись загружена файлом, ссылка не нужна.
          </p>
          <p v-if="errors.video_url?.length" class="field-error">
            {{ errors.video_url[0] }}
          </p>
        </div>

        <div class="field">
          <span class="field-label">Или загрузите запись</span>

          <p v-if="uploadedVideo" class="version-video">
            <span>{{ uploadedVideo }}</span>
            <button
              type="button"
              class="button-ghost button-sm"
              :disabled="isUploadingVideo"
              @click="dropVideo"
            >
              Убрать
            </button>
          </p>

          <template v-else>
            <input type="file" accept="video/*" :disabled="isUploadingVideo" @change="uploadVideo">
            <p v-if="isUploadingVideo" class="faint field-hint">
              Загружаем… {{ videoProgress }}%
            </p>
          </template>
        </div>
      </template>

      <div class="field">
        <span class="field-label">Статья версии</span>
        <ClientOnly>
          <EditorRichTextEditor
            v-model="document"
            @ready="articleReady = $event"
            :placeholder="articlePlaceholder"
            :upload-image="(file, options) => uploadInline(file, options, 'Изображение в версии')"
            :upload-video="(file, options) => uploadInline(file, options, 'Видео в версии')"
          />
        </ClientOnly>
      </div>
    </section>

    <!-- Файлы версии: свой бланк расчёта у каждой. Правка подписи и удаление
         идут общими адресами документа — файл при нём и лежит. -->
    <AttachmentManager
      :attachments="version.attachments ?? []"
      :upload-file="(file, description, options) => api.uploadAttachment(versionId, file, description, options)"
      :rename-file="(id, description) => api.renameAttachment(id, description)"
      :remove-file="(id) => api.removeAttachment(id)"
      :attach-drive-file="(file) => api.attachDriveFile(versionId, file)"
      @changed="refresh"
    />

    <section v-if="!showQuizBuilder" class="card editor-panel add-quiz">
      <div>
        <h2 class="editor-panel__title">
          Проверка версии
        </h2>
        <p class="faint">
          Своя у каждой версии. Сдал — {{ creditLabel }}: отметка одна на
          человека, и версия остаётся на ней пометкой.
        </p>
      </div>

      <button type="button" class="button-secondary" @click="showQuizBuilder = true">
        Добавить проверку
      </button>
    </section>

    <QuizBuilder
      v-else
      :quiz="version.quiz ?? null"
      :errors="quizErrors"
      :is-submitting="isSavingQuiz"
      :default-passing-score="100"
      @save="persistQuiz"
      @remove="dropQuiz"
    />

    <section v-if="!showSurveyBuilder" class="card editor-panel add-quiz">
      <div>
        <h2 class="editor-panel__title">
          Опрос версии
        </h2>
        <p class="faint">
          Мнение о тексте этой версии: правильных ответов нет, проходят один раз.
          Обязательный опрос держит отметку так же, как проверка.
        </p>
      </div>

      <button type="button" class="button-secondary" @click="showSurveyBuilder = true">
        Добавить опрос
      </button>
    </section>

    <SurveyBuilder
      v-else
      :survey="version.survey ?? null"
      :errors="surveyErrors"
      :is-submitting="isSavingSurvey"
      :material-label="api.materialLabel"
      credit-label="не отметится ознакомленным"
      @save="persistSurvey"
      @remove="dropSurvey"
    />

    <p v-if="version.survey" class="faint">
      Ответы сотрудников доступны на странице материала: «Аналитика → Результаты опроса».
    </p>

    <div class="actions">
      <button type="button" class="button-primary" :disabled="isSaving || !articleReady" @click="save">
        {{ isSaving ? 'Сохраняем…' : 'Сохранить версию' }}
      </button>
      <span v-if="isDirty" class="faint">Есть несохранённые правки</span>
    </div>
  </section>
</template>

<style scoped>
.version-editor {
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

.page-header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 1rem;
  flex-wrap: wrap;
}

.page-header a {
  text-decoration: none;
}

/*
 * Панель и поля — свои, а не занятые у редактора документа: его стили
 * скоуплены, и снаружи от них остаётся одна разметка без отступов.
 */
.editor-panel {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
  padding: 1.1rem 1.25rem;
  align-items: flex-start;
}

.editor-panel__title {
  margin: 0;
  font-size: 1.05rem;
  font-weight: 500;
}

.field {
  width: 100%;
}

.choice {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.9rem;
}

.field-hint {
  margin: 0 0 0.35rem;
  font-size: 0.85rem;
}

.picker {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem 1rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

/* Отделы — столбцом: отступ показывает, чей это отдел, а в строку вперемешку
   вложенность не прочитать. Без переноса: с ограниченной высотой колоночный
   flex сворачивает список во вторую колонку, и отступы начинают врать. */
.picker--tree {
  flex-direction: column;
  flex-wrap: nowrap;
  gap: 0.2rem;
  max-height: 14rem;
  overflow-y: auto;
}

.add-quiz {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  flex-wrap: wrap;
}

/* Загруженная запись версии: имя файла и кнопка «убрать» одной строкой. */
.version-video {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  margin: 0;
  padding: 0.5rem 0.7rem;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
}

.actions {
  display: flex;
  align-items: center;
  gap: 0.75rem;
}
</style>
