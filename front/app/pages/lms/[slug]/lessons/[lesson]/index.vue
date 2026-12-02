<script setup lang="ts">
import type { SurveyOwner } from '~/composables/useSurveyApi'
import type { MaterialVersion, QuizAttempt, QuizReview } from '~/types/lms'
import type { SurveyAnswer } from '~/types/survey'
import { filesBesideArticle, withResolvedMedia } from '~/utils/editor/attachments'

definePageMeta({ middleware: 'auth', permission: 'courses.view' })

const route = useRoute()
const {
  fetchLesson,
  fetchCourse,
  completeLesson,
  submitQuiz,
  submitVersionQuiz,
  fetchAttempt,
  fetchLessonProgress,
  fetchQuizStatistics,
  fetchLessonAttempt,
} = useLmsApi()
const { can, isAdmin } = useAuth()

const lessonId = computed(() => String(route.params.lesson))
const courseSlug = computed(() => String(route.params.slug))

const { data, error, refresh } = await useAsyncData(
  () => `lms.player.${lessonId.value}`,
  async () => {
    const [lesson, course] = await Promise.all([
      fetchLesson(lessonId.value),
      fetchCourse(courseSlug.value),
    ])

    return { lesson: lesson.data, course: course.data }
  },
)

if (error.value) {
  throw createError({ statusCode: 404, statusMessage: 'Урок не найден', fatal: true })
}

const lesson = computed(() => data.value?.lesson)
const course = computed(() => data.value?.course)

useHead(() => ({ title: lesson.value?.title ?? 'Урок' }))

/* ---------- Версии урока (2026-09-25) ---------- */

/**
 * Тот же урок, рассказанный своим людям: у магазина своя запись и свой бланк.
 *
 * Общая версия — сам урок: она стоит в переключателе первой строкой, а
 * `selectedVersion` при ней пуст. Своя версия открывается сама — её присылает
 * сервер вместе с уроком, и спрашивать его об этом второй раз незачем.
 */
const { fetchVersion } = useLmsApi()

const versions = computed(() => lesson.value?.versions ?? [])
const selectedVersion = ref<MaterialVersion | null>(lesson.value?.version ?? null)
const isSwitchingVersion = ref(false)

/*
 * Перечитали урок — перечитываем и открытую версию: в её теле лежит история
 * попыток, и после сдачи она устаревает вместе с уроком. Подменять открытое
 * на общую тоже нельзя — текст сменился бы под читателем.
 */
watch(lesson, async (value) => {
  const open = selectedVersion.value

  if (open === null) {
    selectedVersion.value = value?.version ?? null

    return
  }

  selectedVersion.value = (value?.versions ?? []).some(one => one.id === open.id)
    ? (await fetchVersion(lessonId.value, open.id)).data
    : null
})

/**
 * Тело страницы: статья, запись, файлы и проверка выбранной версии — или общие,
 * если выбрана общая. Всё остальное (название, соседи, таблица «вопрос —
 * ответ», приложенные документы) у урока одно на всех.
 */
const body = computed(() => selectedVersion.value ?? lesson.value)
const { testActive, testVersion, beginTest, finishTest } = useMaterialTestMode(() => `lesson:${lessonId.value}`)


async function openVersion(versionId: number | null) {
  if (versionId === null) {
    selectedVersion.value = null

    return
  }

  if (selectedVersion.value?.id === versionId) {
    return
  }

  isSwitchingVersion.value = true

  try {
    selectedVersion.value = (await fetchVersion(lessonId.value, versionId)).data
  }
  finally {
    isSwitchingVersion.value = false
  }
}

if (testActive.value) {
  try { await openVersion(testVersion.value) }
  catch { finishTest() }
  if (!body.value?.quiz || lesson.value?.is_completed
    || body.value?.own_attempts?.some(attempt => attempt.review_status === 'pending')) finishTest()
}

const completedIds = computed(() => new Set(course.value?.enrollment?.completed_lesson_ids ?? []))
const isEnrolled = computed(() => Boolean(course.value?.enrollment))
/**
 * Куда вести читателя, пришедшего по ссылке на источник.
 *
 * Консультант ссылается не на урок, а на место в нём: секунду записи или абзац
 * текста. Без этого ссылка означала бы «ищите сами», а урок бывает на десять
 * экранов и на час записи.
 */
const startSeconds = computed(() => {
  const raw = Number(route.query.t)

  return Number.isFinite(raw) && raw > 0 ? raw : null
})

const targetBlock = computed(() => {
  const raw = route.query.block

  return typeof raw === 'string' && raw !== '' ? raw : null
})

/**
 * Чем показывать ссылку на видео: рамкой провайдера или своим проигрывателем.
 *
 * Провайдеров пять — YouTube, Vimeo, ВК, RuTube, Google Диск, — плюс прямая
 * ссылка на файл; неузнанная остаётся ссылкой, как была. См. resolveVideo.
 */
const linkedVideo = computed(() => resolveVideo(body.value?.video_url, startSeconds.value))

const embedUrl = computed(() => (linkedVideo.value?.kind === 'embed' ? linkedVideo.value.src : null))
const linkedFileUrl = computed(() => (linkedVideo.value?.kind === 'file' ? linkedVideo.value.src : null))

const uploadedVideo = useTemplateRef<HTMLVideoElement>('uploadedVideo')

/**
 * Загруженная запись перематывается свойством плеера: адрес подписан, и лишний
 * параметр в нём сломал бы подпись.
 */
watch([uploadedVideo, startSeconds], ([player, seconds]) => {
  if (player && seconds !== null) {
    player.currentTime = seconds
  }
})

/**
 * Прокрутка к абзацу.
 *
 * Статью рисует редактор внутри ClientOnly, поэтому нужного узла на момент
 * появления параметра ещё нет — ждём кадр отрисовки. Подсветка снимается сама:
 * она нужна, чтобы глаз нашёл место, а не чтобы остаться в тексте навсегда.
 */
watch(targetBlock, async (blockId) => {
  if (!blockId || !import.meta.client) {
    return
  }

  await nextTick()

  const target = document.querySelector(`[data-block-id="${CSS.escape(blockId)}"]`)

  if (!(target instanceof HTMLElement)) {
    return
  }

  target.scrollIntoView({ behavior: 'smooth', block: 'center' })
  target.classList.add('block--highlighted')

  setTimeout(() => target.classList.remove('block--highlighted'), 2600)
}, { immediate: true })

/**
 * The article with a current address for every picture and video it embeds.
 * The document stores attachment ids; the signatures are minted per request.
 */
const article = computed(() =>
  withResolvedMedia(body.value?.content_json ?? null, body.value?.attachments ?? []),
)

/**
 * Приложенные файлы — те, которых нет в самой статье: вставленную в текст
 * картинку список повторял строкой «Без названия (10).png». Правило общее с
 * документом и новостью, см. filesBesideArticle.
 *
 * Берутся у `body`, то есть у открытой версии урока: у каждой свои файлы.
 */
const documents = computed(() => filesBesideArticle(article.value, body.value?.attachments ?? []))

/** The body is plain text; blank lines separate paragraphs. */
const paragraphs = computed(() =>
  (lesson.value?.content ?? '').split(/\n{2,}/).map(block => block.trim()).filter(Boolean),
)

const isCompleted = computed(() => lesson.value?.is_completed ?? false)

/**
 * Урок, из-за которого этот пока нельзя закрыть: курс проходят по порядку.
 * Считает сервер — он один знает, что уже пройдено, — а экран лишь гасит кнопку
 * и называет причину.
 */
const blockedBy = computed(() => lesson.value?.blocked_by ?? null)
const actionError = ref<string | null>(null)
const isWorking = ref(false)

/**
 * Номер вопроса => выбранные варианты или написанный ответ: у письменного
 * вопроса вариантов нет, а верность проверяет ИИ по схожести с эталоном.
 */
const answers = ref<Record<number, number[] | string | string[][]>>({})
const attempt = ref<QuizAttempt | null>(null)

const attemptsUsed = computed(() => body.value?.own_attempts?.length ?? 0)
const attemptsLeft = computed(() => {
  const max = body.value?.quiz?.max_attempts

  return max === null || max === undefined ? null : Math.max(0, max - attemptsUsed.value)
})

/* ---------- Аттестация ---------- */

const isAttestation = computed(() => body.value?.quiz?.kind === 'attestation')

/**
 * Последняя работа этого человека — свежая с сервера или только что
 * отправленная.
 *
 * Своя нужна потому, что состояние аттестации живёт дольше одного захода:
 * работу отправили вчера, а ответ пришёл сегодня — и человек должен увидеть
 * его, просто открыв урок.
 */
const lastAttempt = computed(() => attempt.value ?? body.value?.own_attempts?.[0] ?? null)

/** Пока работа на проверке, отвечать заново нечего — и незачем. */
const isAwaitingReview = computed(() => lastAttempt.value?.review_status === 'pending')

const answeredCount = computed(() => Object.values(answers.value).filter((answer) => {
  if (typeof answer === 'string') {
    return answer.trim() !== ''
  }

  // Таблица тронута, если заполнена хоть одна ячейка: полноту проверяет сервер.
  if (Array.isArray(answer[0])) {
    return (answer as string[][]).some(row => row.some(cell => cell.trim() !== ''))
  }

  return answer.length > 0
}).length)
const questionCount = computed(() => lesson.value?.quiz?.questions?.length ?? 0)

/** Выбранные варианты: у письменного ответа и у таблицы их нет. */
function chosenOptions(questionId: number): number[] {
  const answer = answers.value[questionId]

  return Array.isArray(answer) && !Array.isArray(answer[0]) ? answer as number[] : []
}

function toggleOption(questionId: number, optionId: number, isSingle: boolean) {
  const current = chosenOptions(questionId)

  answers.value[questionId] = isSingle
    ? [optionId]
    : current.includes(optionId)
      ? current.filter(id => id !== optionId)
      : [...current, optionId]
}

function isChosen(questionId: number, optionId: number): boolean {
  return chosenOptions(questionId).includes(optionId)
}

/** Строки таблицы: заполняет их сам компонент таблицы. */
function tableRows(questionId: number): string[][] {
  const answer = answers.value[questionId]

  return Array.isArray(answer) && Array.isArray(answer[0]) ? answer as string[][] : []
}

function setTableRows(questionId: number, rows: string[][]) {
  answers.value[questionId] = rows
}

/** Написанное своими словами — то же поле ответов, только строкой. */
function written(questionId: number): string {
  const answer = answers.value[questionId]

  return typeof answer === 'string' ? answer : ''
}

function write(questionId: number, value: string) {
  answers.value[questionId] = value
}

async function markDone() {
  isWorking.value = true
  actionError.value = null

  try {
    await completeLesson(lessonId.value)
    await refresh()
  }
  catch (caught) {
    const conflict = caught as { data?: { message?: string } }
    actionError.value = conflict.data?.message ?? 'Не удалось отметить урок пройденным.'
  }
  finally {
    isWorking.value = false
  }
}

/* ---------- Опрос ---------- */

/*
 * Опрос об уроке: не что человек понял, а что он думает. Проходят один раз.
 *
 * Обязательный держит зачёт урока: пока он не отправлен, сервер не примет ни
 * «Отметить пройденным», ни зачёт по сданному тесту. Поэтому после отправки урок
 * перечитывается — он мог зачесться ровно сейчас.
 */
const { submitSurvey, fetchSurveySummary } = useSurveyApi()

const survey = computed(() => body.value?.survey ?? null)
/*
 * Опрос спрашивают у того текста, который человеку открыт: у версии он свой,
 * как и проверка.
 */
const surveyOwner = computed<SurveyOwner>(() => selectedVersion.value === null
  ? { kind: 'lesson', id: lessonId.value }
  : { kind: 'lesson-version', lessonId: lessonId.value, versionId: selectedVersion.value.id })

const isSendingSurvey = ref(false)
const surveyError = ref<string | null>(null)
const surveyDone = ref(false)

/**
 * Держит ли опрос зачёт урока прямо сейчас.
 *
 * Кнопку «пройдено» при этом гасим и называем причину — как и с очередью уроков:
 * дать нажать ради отказа с сервера значит показать человеку ошибку там, где
 * можно было объяснить заранее.
 */
const surveyHolds = computed(() => {
  const own = survey.value

  return own !== null
    && own.is_required
    && own.is_open
    && !(surveyDone.value || own.is_answered)
})

async function sendSurvey(answers: Record<number, SurveyAnswer>) {
  isSendingSurvey.value = true
  surveyError.value = null

  try {
    await submitSurvey(surveyOwner.value, answers)
    surveyDone.value = true
    await refresh()
  }
  catch (caught) {
    const failure = caught as { data?: { message?: string, errors?: Record<string, string[]> } }

    surveyError.value = failure.data?.errors?.answers?.[0]
      ?? failure.data?.message
      ?? 'Не удалось отправить ответы.'
  }
  finally {
    isSendingSurvey.value = false
  }
}

async function sendQuiz() {
  isWorking.value = true
  actionError.value = null

  try {
    // Сдают свой текст: у версии проверка своя, и зачёт она ставит тому же
    // уроку — см. CreditMaterial на сервере.
    const { data: result } = selectedVersion.value === null
      ? await submitQuiz(lessonId.value, answers.value)
      : await submitVersionQuiz(lessonId.value, selectedVersion.value.id, answers.value)
    attempt.value = result
    finishTest()
    await refresh()
  }
  catch (caught) {
    const conflict = caught as { data?: { message?: string } }
    actionError.value = conflict.data?.message ?? 'Не удалось отправить ответы.'
  }
  finally {
    isWorking.value = false
  }
}

function retry() {
  attempt.value = null
  answers.value = {}
  beginTest(selectedVersion.value?.id ?? null)
}

function formatSize(bytes: number): string {
  const mb = bytes / 1024 / 1024

  return mb >= 1 ? `${mb.toFixed(1)} МБ` : `${Math.max(1, Math.round(bytes / 1024))} КБ`
}
</script>

<template>
  <div v-if="lesson && course" class="player">
    <aside class="sidebar card">
      <NuxtLink :to="`/lms/${courseSlug}`" class="sidebar__course">
        ← {{ course.title }}
      </NuxtLink>

      <UiProgressBar
        v-if="course.enrollment"
        :value="course.enrollment.progress"
        size="sm"
        :label="`${course.enrollment.progress}%`"
        class="sidebar__progress"
      />

      <nav class="outline">
        <div v-for="module in course.modules ?? []" :key="module.id" class="outline__module">
          <p class="outline__title">
            {{ module.title }}
          </p>

          <NuxtLink
            v-for="item in module.lessons ?? []"
            :key="item.id"
            :to="`/lms/${courseSlug}/lessons/${item.id}`"
            class="outline__lesson"
            :class="{ 'outline__lesson--current': String(item.id) === lessonId }"
          >
            <span class="outline__check" :class="{ 'outline__check--done': completedIds.has(item.id) }">
              <template v-if="completedIds.has(item.id)">✓</template>
            </span>
            <span class="outline__label">{{ item.title }}</span>
          </NuxtLink>
        </div>
      </nav>
    </aside>

    <article class="content">
      <!-- Вас просят согласовать урок: решают там, где урок читают. -->
      <ApprovalDecision
        v-if="lesson.review?.awaits_me"
        :review="lesson.review"
        material-label="урок"
        @decided="refresh()"
      />

      <!-- Черновик виден только тому, кто курс ведёт, и тем, кого просят его
           согласовать: людям его ещё не показывают. -->
      <p v-if="lesson.is_published === false" class="alert draft-note">
        Черновик: людям этот урок пока не виден. Выложить его можно в редакторе —
        или отправить на согласование.
      </p>

      <header class="head">
        <div>
          <p class="faint head__eyebrow">
            {{ lesson.course_title }}
          </p>
          <h1 class="page-title">
            {{ lesson.title }}
          </h1>

          <!--
            Версии урока: тот же урок, рассказанный своим людям.

            Общая стоит первой и всегда — она сам урок. Своя версия открыта с
            самого начала, но посмотреть соседнюю не запрещено. Закрытая
            помечена: пересказывать её тому, кого в группу не внесли, не стоит.
          -->
          <nav v-if="!testActive && versions.length" class="versions" aria-label="Версии урока">
            <button
              type="button"
              class="versions__item"
              :class="{ 'versions__item--current': selectedVersion === null }"
              :aria-pressed="selectedVersion === null"
              :disabled="isSwitchingVersion"
              @click="openVersion(null)"
            >
              Общая
            </button>

            <button
              v-for="version in versions"
              :key="version.id"
              type="button"
              class="versions__item"
              :class="{ 'versions__item--current': selectedVersion?.id === version.id }"
              :aria-pressed="selectedVersion?.id === version.id"
              :disabled="isSwitchingVersion"
              @click="openVersion(version.id)"
            >
              {{ version.name }}
              <span v-if="version.is_mine" class="versions__mark">ваша</span>
              <span v-else-if="version.is_private" class="versions__mark">закрытая</span>
            </button>
          </nav>
        </div>

        <div class="head__side">
          <span v-if="isCompleted" class="badge badge--success">Пройден</span>

          <!-- Звезда без слова: в шапке урока она стоит среди кнопок, у
               которых слова есть, и четвёртая подпись сделала бы ряд длиннее
               самого заголовка. -->
          <FavouriteButton
            kind="lesson"
            :material-id="lesson.id"
            :model-value="lesson.is_favourite === true"
          />
          <MaterialShare
            :material="{ kind: 'lesson', id: lesson.id }"
            :title="lesson.title"
            :path="`/lms/${courseSlug}/lessons/${lessonId}`"
          />

          <NuxtLink
            v-if="can('courses.update')"
            :to="`/lms/${courseSlug}/lessons/${lessonId}/edit`"
            class="button-ghost button-sm"
          >
            Редактировать
          </NuxtLink>

          <!-- Как урок проходят и как проходят его тест — администратору, в
               шапке урока, а не двумя полотнами под ним (решение пользователя
               2026-09-20). Разбор теста уехал туда же второй вкладкой: это
               такая же статистика прохождения, и место у неё одно. -->
          <MaterialReaders v-if="can('courses.update')" :endpoint="`/api/lms/lessons/${lessonId}/readership`" kind="lesson" />
          <ProgressMaterialStats
            v-if="isAdmin"
            :key="`progress-${lesson.id}-${selectedVersion?.id ?? 'base'}`"
            :load="async () => (await fetchLessonProgress(lessonId)).data"
            title="Как проходят урок"
            summary-label="Прошли урок"
            done-label="Пройден"
            pending-label="Не пройден"
            :load-quiz="lesson.quiz ? async () => (await fetchQuizStatistics(lessonId)).data : null"
            :load-quiz-review="async id => (await fetchLessonAttempt(lessonId, id)).data.review ?? null"
            :load-survey="survey ? async () => (await fetchSurveySummary(surveyOwner)).data : null"
          />
        </div>
      </header>

      <template v-if="!testActive">
      <div v-if="body?.video_upload_url" class="video">
        <video ref="uploadedVideo" :src="body?.video_upload_url" controls preload="metadata" />
      </div>

      <!-- Ссылка на сам файл: рамка ему не нужна, играем своим проигрывателем. -->
      <div v-else-if="linkedFileUrl" class="video">
        <video :src="linkedFileUrl" controls preload="metadata" />
      </div>

      <div v-else-if="embedUrl" class="video">
        <iframe
          :src="embedUrl"
          title="Видео урока"
          loading="lazy"
          allowfullscreen
          referrerpolicy="strict-origin-when-cross-origin"
        />
      </div>

      <p v-else-if="body?.video_url" class="video-link">
        <a :href="body?.video_url" target="_blank" rel="noopener noreferrer">Открыть видео →</a>
      </p>

      <div class="prose">
        <ClientOnly>
          <EditorRichTextRenderer :content="article" :fallback-text="selectedVersion ? null : lesson.content" />

          <template #fallback>
            <p v-for="(paragraph, index) in paragraphs" :key="index">
              {{ paragraph }}
            </p>
          </template>
        </ClientOnly>
      </div>

      <!-- Правила и справки, приложенные к уроку, — целиком, сразу после
           статьи: читаются они вместе с ней, урок объясняет, как делать, а
           документ говорит, как положено. Раскрываются по нажатию, и статья
           забирается тогда же: приложить можно двадцать, а прочитан будет
           один. -->
      <section v-if="lesson.materials?.length" class="block">
        <h2 class="block__title">
          Что почитать к уроку
        </h2>
        <div class="materials">
          <LessonMaterialArticle
            v-for="item in lesson.materials"
            :key="item.id"
            :lesson-id="lesson.id"
            :material="item"
          />
        </div>
      </section>

      <section v-if="documents.length" class="block">
        <h2 class="block__title">
          Файлы
        </h2>
        <ul class="files">
          <li v-for="file in documents" :key="file.id" class="file">
            <div class="file__row">
              <UiFileIcon :name="file.name" :mime-type="file.mime_type" />

              <div class="file__body">
                <a
                  :href="file.url"
                  class="file__name"
                  :target="file.opens_inline ? '_blank' : undefined"
                  rel="noopener noreferrer"
                >{{ file.name }}</a>
                <span v-if="file.description" class="file__description">{{ file.description }}</span>
              </div>

              <span v-if="file.source !== 'google_drive'" class="faint file__size">{{ formatSize(file.size) }}</span>
            </div>

            <!-- Файл с Диска раскрыт сразу: его затем и прикладывают, чтобы
                 читали здесь, а не уходили за ним в другую вкладку. Рамка стоит
                 под строкой, а не в ней: рядом со значком ей осталась бы
                 колонка в две трети ширины, и лист A4 в ней не прочесть.
                 Грузится лениво — до неё ещё нужно долистать. -->
            <DriveEmbed
              v-if="file.embed_url"
              :src="file.embed_url"
              :title="file.name"
              :open-url="file.url"
            />
          </li>
        </ul>
      </section>

      </template>

      <section v-if="body?.quiz" class="block quiz card" data-material-test>
        <header class="quiz__head">
          <div>
            <h2 class="block__title">
              {{ body?.quiz?.title }}
            </h2>
            <p class="muted quiz__rules">
              <template v-if="isAttestation">
                Работу читает
                {{ body?.quiz?.examiner?.name ?? 'назначенный проверяющий' }}:
                урок зачтётся после его ответа, а не сразу.
              </template>
              <template v-else>
                Для зачёта урока нужно набрать не меньше {{ body.quiz.passing_score }}%.
              </template>
              <template v-if="attemptsLeft !== null">
                Осталось попыток: {{ attemptsLeft }}.
              </template>
            </p>
          </div>

          <span v-if="questionCount && !isCompleted" class="badge">
            {{ answeredCount }} / {{ questionCount }}
          </span>
        </header>

        <!-- У аттестации приговора на месте нет: вместо «сдан/не сдан» — что
             стало с работой и что теперь будет. -->
        <AttestationStatusPanel
          v-if="isAttestation && lastAttempt"
          :attempt="lastAttempt"
          :examiner="body?.quiz?.examiner?.name"
        />

        <div
          v-else-if="attempt"
          class="result"
          :class="attempt.passed ? 'result--pass' : 'result--fail'"
        >
          <strong>{{ attempt.passed ? 'Тест сдан' : 'Тест не сдан' }}</strong>
          <span>Ваш результат — {{ attempt.score }}%</span>
          <button
            v-if="!attempt.passed && (attemptsLeft === null || attemptsLeft > 0)"
            type="button"
            class="button-secondary button-sm"
            :disabled="isWorking"
            @click="retry"
          >
            Пройти ещё раз
          </button>
        </div>

        <!-- Разбор сразу под результатом: «68%, не сдано» без него отправляет
             человека пересдавать с тем же знанием, с каким он пришёл. У
             аттестации разбора нет: работу читает человек, и его слово придёт
             отдельно. -->
        <QuizReviewPanel v-if="!testActive && !isAttestation && attempt?.review" :review="attempt.review" />

        <MaterialTestStart
          v-if="!testActive && !isCompleted && !attempt && !isAwaitingReview"
          :title="body?.quiz?.title"
          :disabled="!isEnrolled || blockedBy !== null || surveyHolds || attemptsLeft === 0"
          :reason="surveyHolds ? 'Сначала заполните обязательный опрос ниже.' : blockedBy !== null ? 'Сначала завершите предыдущий урок.' : attemptsLeft === 0 ? 'Доступные попытки закончились.' : undefined"
          @start="retry"
        />
        <template v-if="testActive && !isCompleted && !attempt?.passed && !isAwaitingReview">
          <div v-for="(question, index) in body?.quiz?.questions ?? []" :key="question.id" class="question">
            <p class="question__text">
              <span class="question__num">{{ index + 1 }}.</span>
              {{ question.text }}
              <span v-if="question.type === 'multiple'" class="badge">неск. ответов</span>
            </p>

            <!-- Письменный ответ: своими словами, верность проверит ИИ по
                 схожести с эталоном автора. -->
            <textarea
              v-if="question.type === 'long_text'"
              class="input written"
              rows="4"
              :value="written(question.id)"
              :disabled="!isEnrolled"
              placeholder="Ответьте своими словами"
              @input="write(question.id, ($event.target as HTMLTextAreaElement).value)"
            />
            <input
              v-else-if="question.type === 'text'"
              class="input written"
              type="text"
              :value="written(question.id)"
              :disabled="!isEnrolled"
              placeholder="Ответьте одной строкой"
              @input="write(question.id, ($event.target as HTMLInputElement).value)"
            >

            <QuizTable
              v-else-if="question.type === 'table' && question.table"
              :table="question.table"
              :model-value="tableRows(question.id)"
              :disabled="!isEnrolled"
              @update:model-value="rows => setTableRows(question.id, rows)"
            />

            <label
              v-for="option in question.type === 'single' || question.type === 'multiple' ? question.options : []"
              :key="option.id"
              class="option"
              :class="{ 'option--chosen': isChosen(question.id, option.id) }"
            >
              <input
                :type="question.type === 'single' ? 'radio' : 'checkbox'"
                :name="`question-${question.id}`"
                :checked="isChosen(question.id, option.id)"
                :disabled="!isEnrolled"
                @change="toggleOption(question.id, option.id, question.type === 'single')"
              >
              <span>{{ option.text }}</span>
            </label>
          </div>

          <button
            type="button"
            class="button-primary quiz__submit"
            :disabled="isWorking || !isEnrolled || answeredCount === 0 || attemptsLeft === 0"
            @click="sendQuiz"
          >
            {{ isWorking ? 'Отправляем…' : isAttestation ? 'Отправить на аттестацию' : 'Отправить ответы' }}
          </button>
        </template>

        <QuizAttemptsHistory v-if="!testActive" :attempts="body?.own_attempts ?? []" />
      </section>

      <div v-else-if="isEnrolled && !isCompleted" class="block">
        <!-- Курс проходят по порядку: пока предыдущий урок открыт, кнопка
             гаснет и говорит, с чего начать, — вместо отказа с сервера после
             нажатия. -->
        <button
          type="button"
          class="button-primary"
          :disabled="isWorking || blockedBy !== null || surveyHolds"
          @click="markDone"
        >
          {{ isWorking ? 'Сохраняем…' : 'Отметить пройденным' }}
        </button>

        <p v-if="surveyHolds" class="muted blocked">
          Сначала ответьте на опрос ниже — он обязательный.
        </p>

        <p v-if="blockedBy" class="muted blocked">
          Сначала пройдите предыдущие уроки — начните с
          <NuxtLink :to="`/lms/${courseSlug}/lessons/${blockedBy.id}`" class="blocked__link">
            «{{ blockedBy.title }}»
          </NuxtLink>.
        </p>
      </div>

      <!-- Опрос об уроке. Стоит после теста и после кнопки «пройдено»: сперва
           урок, потом мнение о нём. -->
      <SurveyRunner
        v-if="!testActive && survey"
        :survey="survey"
        :is-submitting="isSendingSurvey"
        :error-message="surveyError"
        :is-done="surveyDone || survey.is_answered"
        material-label="урок"
        class="block"
        @submit="sendSurvey"
      />

      <p v-if="actionError" class="alert alert--danger" role="alert">
        {{ actionError }}
      </p>

      <!-- Замечание пишут с того урока, на котором споткнулись: автору важно,
           где именно не хватило, а не «где-то в курсе». -->
      <MaterialFeedback v-if="!testActive" :target="{ kind: 'lesson', id: lesson.id }" class="feedback" />

      <nav v-if="!testActive" class="pager">
        <NuxtLink
          v-if="lesson.neighbours?.previous"
          :to="`/lms/${courseSlug}/lessons/${lesson.neighbours.previous.id}`"
          class="pager__link"
        >
          <span class="faint">← Предыдущий</span>
          <span>{{ lesson.neighbours.previous.title }}</span>
        </NuxtLink>
        <span v-else />

        <NuxtLink
          v-if="lesson.neighbours?.next"
          :to="`/lms/${courseSlug}/lessons/${lesson.neighbours.next.id}`"
          class="pager__link pager__link--next"
        >
          <span class="faint">Следующий →</span>
          <span>{{ lesson.neighbours.next.title }}</span>
        </NuxtLink>
      </nav>
    </article>
  </div>
</template>

<style scoped>
/* Пометка о черновике — спокойная: это состояние работы, а не отказ. */
.draft-note {
  margin-bottom: 1rem;
}

/* Переключатель версий — тот же, что на странице документа: правила у них
   общие, и выглядеть по-разному им незачем. */
.versions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
  margin-top: 0.9rem;
}

.versions__item {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.35rem 0.8rem;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-pill);
  background: var(--color-surface);
  color: var(--color-text-muted);
  font: inherit;
  font-size: 0.87rem;
  cursor: pointer;
}

.versions__item:hover:not(:disabled) {
  border-color: var(--color-border-strong);
  color: var(--color-text);
}

.versions__item:disabled {
  cursor: progress;
}

/* Выбранная — заливкой, а не одним цветом текста: вкладок бывает пять, и
   разницу в оттенке между ними глазом не поймать. */
.versions__item--current {
  border-color: var(--color-accent);
  background: var(--color-accent-soft);
  color: var(--color-accent);
  font-weight: 550;
}

.versions__mark {
  color: var(--color-text-faint);
  font-size: 0.75rem;
}

.versions__item--current .versions__mark {
  color: inherit;
  opacity: 0.75;
}

.written {
  width: 100%;
  margin-top: 0.35rem;
}

.blocked {
  margin-top: 0.6rem;
}

.blocked__link {
  color: inherit;
}

.player {
  display: grid;
  grid-template-columns: 1fr;
  gap: 1.25rem;
}

@media (min-width: 62rem) {
  .player {
    grid-template-columns: 17rem 1fr;
    align-items: start;
  }

  .sidebar {
    position: sticky;
    top: calc(var(--header-height) + 1rem);
    max-height: calc(100vh - var(--header-height) - 3rem);
    overflow-y: auto;
  }
}

.sidebar {
  padding: 1rem;
}

.sidebar__course {
  display: block;
  margin-bottom: 0.6rem;
  font-size: 0.88rem;
  font-weight: 500;
  text-decoration: none;
}

.sidebar__progress {
  margin-bottom: 1rem;
}

.outline__module + .outline__module {
  margin-top: 1rem;
}

.outline__title {
  margin: 0 0 0.35rem;
  color: var(--color-text-faint);
  font-size: 0.75rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.05em;
}

.outline__lesson {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.4rem 0.5rem;
  border-radius: var(--radius-sm);
  color: var(--color-text-muted);
  font-size: 0.87rem;
  text-decoration: none;
}

.outline__lesson:hover {
  background: var(--color-surface-sunken);
  color: var(--color-text);
}

.outline__lesson--current {
  background: var(--color-accent-soft);
  color: var(--color-accent);
  font-weight: 500;
}

.outline__check {
  display: grid;
  place-items: center;
  width: 1.05rem;
  height: 1.05rem;
  flex-shrink: 0;
  border: 1.5px solid var(--color-border-strong);
  border-radius: var(--radius-pill);
  font-size: 0.6rem;
}

.outline__check--done {
  background: var(--color-success);
  border-color: var(--color-success);
  color: #fff;
}

.outline__label {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.content {
  min-width: 0;
}

.head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 1rem;
  margin-bottom: 1.25rem;
}

.head__eyebrow {
  margin: 0 0 0.2rem;
  font-size: 0.82rem;
}

.head__side {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.notice {
  display: flex;
  gap: 0.5rem;
}

.video {
  aspect-ratio: 16 / 9;
  margin-bottom: 1.5rem;
  border-radius: var(--radius-lg);
  overflow: hidden;
  background: #000;
}

.video iframe,
.video video {
  width: 100%;
  height: 100%;
  border: 0;
  display: block;
}

.video-link {
  margin-bottom: 1.25rem;
}

/*
 * Место, на которое сослался консультант.
 *
 * Подсветка, а не прокрутка молча: читатель пришёл проверить одно утверждение,
 * и середина экрана сама по себе не говорит, какой именно абзац имелся в виду.
 * Гаснет через пару секунд — глаз уже нашёл, а насовсем крашеный абзац читать
 * мешает.
 *
 * :deep, потому что абзац рисует редактор внутри своего поддерева, куда
 * scoped-стили страницы не достают.
 */
:deep(.block--highlighted) {
  animation: block-found 2.6s ease-out;
  border-radius: 0.35rem;
}

/*
 * Мягкий фон, а не акцент: лаймовый акцент закреплён за активной вкладкой, и
 * подсвеченный им абзац читался бы как выбранный раздел. К тому же в светлой
 * теме акцент почти чёрный — подсветкой ему не быть.
 */
@keyframes block-found {
  0%, 55% {
    background: var(--color-accent-soft);
    box-shadow: 0 0 0 0.4rem var(--color-accent-soft);
  }
  100% {
    background: transparent;
    box-shadow: 0 0 0 0.4rem transparent;
  }
}

@media (prefers-reduced-motion: reduce) {
  :deep(.block--highlighted) {
    animation: none;
    background: var(--color-accent-soft);
    box-shadow: 0 0 0 0.4rem var(--color-accent-soft);
  }
}

.prose {
  max-width: 44rem;
}

.prose p {
  margin: 0 0 1.05rem;
  white-space: pre-wrap;
}

.block {
  margin-top: 2rem;
}

/* Панель отзыва — такой же раздел урока, как материалы и тест, и отступает от
   предыдущего на столько же: без этого она лежала на тесте вплотную и читалась
   его же продолжением. */
.feedback {
  margin-top: 2rem;
}

.block__title {
  margin: 0;
  font-size: 1.08rem;
  font-weight: 600;
}

.files {
  margin: 0.6rem 0 0;
  padding: 0;
  list-style: none;
  max-width: 34rem;
}

/*
 * Приложенные документы — карточками одна под другой: каждая держит внутри
 * целую статью, и волосяной линии, которой хватало списку ссылок, здесь мало —
 * чужой текст сливался бы со следующим.
 *
 * Ширина не урезана до колонки статьи: внутри бывают таблицы и картинки, и им
 * нужно столько же места, сколько на собственной странице документа.
 */
.materials {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
  margin-top: 0.6rem;
}

.file {
  padding: 0.6rem 0.8rem;
  border: 1px solid var(--color-border);
  border-radius: var(--radius);
  margin-bottom: 0.4rem;
}

/* Значок, имя и размер — в ряд; рамка просмотра, если она есть, — под ними во
   всю ширину. */
.file__row {
  display: flex;
  align-items: center;
  gap: 0.8rem;
}

.file__body {
  display: flex;
  flex-direction: column;
  flex: 1;
  min-width: 0;
  gap: 0.1rem;
}

.file__name {
  color: inherit;
  font-size: 0.92rem;
  font-weight: 500;
  text-decoration: none;
}

.file__name:hover {
  color: var(--color-accent);
  text-decoration: underline;
}

.file__description {
  color: var(--color-text-muted);
  font-size: 0.85rem;
}

.file__size {
  font-size: 0.82rem;
  white-space: nowrap;
}

.quiz {
  padding: 1.25rem;
  max-width: 44rem;
}

.quiz__head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 1rem;
}

.quiz__rules {
  margin: 0.25rem 0 0;
  font-size: 0.86rem;
}

.quiz__submit {
  margin-top: 1.25rem;
}

.result {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.75rem;
  padding: 0.8rem 1rem;
  margin: 1rem 0;
  border-radius: var(--radius);
}

.result--pass {
  background: var(--color-success-soft);
  color: var(--color-success);
}

.result--fail {
  background: var(--color-danger-soft);
  color: var(--color-danger);
}

.question {
  margin-top: 1.4rem;
}

.question__text {
  margin: 0 0 0.55rem;
  font-weight: 500;
}

.question__num {
  color: var(--color-text-faint);
  margin-right: 0.2rem;
}

.option {
  display: flex;
  align-items: flex-start;
  gap: 0.6rem;
  padding: 0.5rem 0.7rem;
  margin-bottom: 0.35rem;
  border: 1px solid var(--color-border);
  border-radius: var(--radius);
  font-size: 0.93rem;
  cursor: pointer;
}

.option:hover {
  border-color: var(--color-border-strong);
}

.option--chosen {
  border-color: var(--color-accent);
  background: var(--color-accent-soft);
}

.pass { color: var(--color-success); }
.fail { color: var(--color-danger); }

.pager {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.75rem;
  margin-top: 2.5rem;
  padding-top: 1.25rem;
  border-top: 1px solid var(--color-border);
}

.pager__link {
  display: flex;
  flex-direction: column;
  gap: 0.15rem;
  padding: 0.7rem 0.9rem;
  border: 1px solid var(--color-border);
  border-radius: var(--radius);
  color: inherit;
  font-size: 0.9rem;
  text-decoration: none;
}

.pager__link:hover {
  border-color: var(--color-border-strong);
}

.pager__link--next {
  text-align: right;
}

@media (max-width: 48rem) {
  .head {
    flex-direction: column;
    align-items: flex-start;
    gap: 0.6rem;
  }

  /* One link per row: two half-width cards leave no room for a lesson title. */
  .pager {
    grid-template-columns: minmax(0, 1fr);
  }

  .pager__link--next {
    text-align: left;
  }

  .quiz {
    padding: 1rem;
  }

  .files li {
    flex-wrap: wrap;
  }

  .sidebar {
    /* Collapsed by default on a phone: the outline is a whole screen of links
       standing between the reader and the lesson. */
    max-height: 13rem;
    overflow-y: auto;
  }
}
</style>
