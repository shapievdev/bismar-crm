<?php

declare(strict_types=1);

use App\Enums\MaterialKind;
use App\Enums\Permission;
use App\Http\Controllers\Api\AchievementController;
use App\Http\Controllers\Api\Ai\ConsultantController;
use App\Http\Controllers\Api\Ai\QuestionLogController;
use App\Http\Controllers\Api\Ai\SettingsController;
use App\Http\Controllers\Api\Analytics\CustomerController as AnalyticsCustomerController;
use App\Http\Controllers\Api\Analytics\DepartmentSalesController as AnalyticsDepartmentSalesController;
use App\Http\Controllers\Api\Analytics\DirectoryController as AnalyticsDirectoryController;
use App\Http\Controllers\Api\Analytics\EmployeeController as AnalyticsEmployeeController;
use App\Http\Controllers\Api\Analytics\LearningController as AnalyticsLearningController;
use App\Http\Controllers\Api\Analytics\ProductController as AnalyticsProductController;
use App\Http\Controllers\Api\Analytics\RaceController as AnalyticsRaceController;
use App\Http\Controllers\Api\Analytics\SalesController as AnalyticsSalesController;
use App\Http\Controllers\Api\Analytics\SharedStaffReportController;
use App\Http\Controllers\Api\Analytics\StaffController;
use App\Http\Controllers\Api\Analytics\StaffExportController;
use App\Http\Controllers\Api\Analytics\StaffLinkController;
use App\Http\Controllers\Api\Analytics\TvBoardController;
use App\Http\Controllers\Api\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Api\Auth\AuthenticatedUserController;
use App\Http\Controllers\Api\Auth\ImpersonationController;
use App\Http\Controllers\Api\Auth\PasswordResetController;
use App\Http\Controllers\Api\Chat\ContactController;
use App\Http\Controllers\Api\Chat\ConversationController;
use App\Http\Controllers\Api\Chat\ConversationMarkController;
use App\Http\Controllers\Api\Chat\ForwardController;
use App\Http\Controllers\Api\Chat\LinkPreviewController;
use App\Http\Controllers\Api\Chat\MaterialCardController;
use App\Http\Controllers\Api\Chat\MessageController;
use App\Http\Controllers\Api\Chat\MessageSearchController;
use App\Http\Controllers\Api\Chat\ParticipantController;
use App\Http\Controllers\Api\Chat\PinnedMessageController;
use App\Http\Controllers\Api\Chat\ReactionController;
use App\Http\Controllers\Api\Exams\ExamController;
use App\Http\Controllers\Api\Exams\ManageExamController;
use App\Http\Controllers\Api\ExitSurveyController;
use App\Http\Controllers\Api\GroupController;
use App\Http\Controllers\Api\GroupMemberController;
use App\Http\Controllers\Api\Integrations\GoogleController;
use App\Http\Controllers\Api\Lms\AppealController;
use App\Http\Controllers\Api\Lms\ApprovalController;
use App\Http\Controllers\Api\Lms\AttestationController;
use App\Http\Controllers\Api\Lms\CategoryController;
use App\Http\Controllers\Api\Lms\CourseAccessController;
use App\Http\Controllers\Api\Lms\CourseController;
use App\Http\Controllers\Api\Lms\CourseExpertController;
use App\Http\Controllers\Api\Lms\CourseStructureController;
use App\Http\Controllers\Api\Lms\FavouriteController;
use App\Http\Controllers\Api\Lms\LearningController;
use App\Http\Controllers\Api\Lms\LessonAnswerController;
use App\Http\Controllers\Api\Lms\LessonAttachmentController;
use App\Http\Controllers\Api\Lms\LessonMaterialController;
use App\Http\Controllers\Api\Lms\LessonTranscriptController;
use App\Http\Controllers\Api\Lms\LessonVersionController;
use App\Http\Controllers\Api\Lms\ProgressController;
use App\Http\Controllers\Api\Lms\QuizController;
use App\Http\Controllers\Api\Lms\ReadershipController;
use App\Http\Controllers\Api\Lms\RegulationAcknowledgementController;
use App\Http\Controllers\Api\Lms\RegulationAttachmentController;
use App\Http\Controllers\Api\Lms\RegulationCategoryController;
use App\Http\Controllers\Api\Lms\RegulationController;
use App\Http\Controllers\Api\Lms\RegulationLinkController;
use App\Http\Controllers\Api\Lms\RegulationPeopleController;
use App\Http\Controllers\Api\Lms\RegulationQuestionController;
use App\Http\Controllers\Api\Lms\RegulationQuizController;
use App\Http\Controllers\Api\Lms\RegulationVersionController;
use App\Http\Controllers\Api\Lms\SurveyController;
use App\Http\Controllers\Api\Lms\TrashController;
use App\Http\Controllers\Api\News\NewsAcknowledgementController;
use App\Http\Controllers\Api\News\NewsAttachmentController;
use App\Http\Controllers\Api\News\NewsController;
use App\Http\Controllers\Api\News\NewsQuizController;
use App\Http\Controllers\Api\Onboarding\JourneyController as OnboardingJourneyController;
use App\Http\Controllers\Api\Onboarding\ManageJourneyController as OnboardingManageJourneyController;
use App\Http\Controllers\Api\Onboarding\ManageTemplateController as OnboardingManageTemplateController;
use App\Http\Controllers\Api\Onboarding\MeetingController as OnboardingMeetingController;
use App\Http\Controllers\Api\Onboarding\ReportController as OnboardingReportController;
use App\Http\Controllers\Api\Onboarding\TaskController as OnboardingTaskController;
use App\Http\Controllers\Api\PermissionController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\Push\BroadcastController;
use App\Http\Controllers\Api\PushSubscriptionController;
use App\Http\Controllers\Api\Sales\PlanController as SalesPlanController;
use App\Http\Controllers\Api\Sales\SellerController as SalesSellerController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Api\Staff\StaffTagController;
use App\Http\Controllers\Api\Staff\UserStaffTagController;
use App\Http\Controllers\Api\Structure\DepartmentController;
use App\Http\Controllers\Api\Structure\DepartmentMemberController;
use App\Http\Controllers\Api\UserController;
use App\Http\Middleware\EnsureAdministrator;
use App\Http\Middleware\EnsureAnyPermission;
use App\Http\Middleware\EnsureCourseAccess;
use App\Http\Middleware\EnsureEmployed;
use App\Http\Middleware\EnsureMaterialKind;
use App\Support\Analytics\ProductReport;
use App\Support\Analytics\SalesReport;
use Illuminate\Support\Facades\Route;

/*
 * Записаться самому нельзя: учётную запись заводит администратор (см.
 * UserController::store). Платформа внутренняя, и человек в ней — сотрудник, а
 * не посетитель: пускать в неё всякого, кто нашёл адрес, значило бы открыть
 * ему базу знаний компании ещё до того, как кто-нибудь узнал его имя.
 */
Route::prefix('auth')->as('auth.')->group(function (): void {
    Route::post('login', [AuthenticatedSessionController::class, 'store'])->name('login');

    /*
     * Забытый пароль. До входа, и потому без прав — защищает их предел частоты.
     *
     * Он здесь строже обычного и считается по адресу просящего: первый адрес
     * рассылает письма чужим людям, второй перебирает токены. Своя защита есть
     * и у каждого: ответ формы одинаков на любую просьбу, второй ссылки подряд
     * одному человеку не выдаётся (config/auth.php), а токен живёт час и
     * срабатывает один раз.
     */
    Route::middleware('throttle:6,1')->group(function (): void {
        Route::post('password/forgot', [PasswordResetController::class, 'store'])->name('password.forgot');
        Route::post('password/reset', [PasswordResetController::class, 'update'])->name('password.reset');
    });

    Route::middleware(['auth:sanctum', EnsureEmployed::class.':yes'])->group(function (): void {
        Route::get('user', [AuthenticatedUserController::class, 'show'])->name('user');
        Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

        /*
         * Работа от чужого имени (решение пользователя 2026-09-30).
         *
         * Права на маршруте нет: «кому это можно» — уровень доступа, а не право
         * с галочкой, и спрашивается он вместе с остальными правилами в
         * действии (см. WorkAsSomebodyElse). Возврат отдельным адресом и без
         * номера: вернуться можно только туда, откуда пришёл, и выбирать тут
         * нечего.
         */
        Route::post('impersonate/{user}', [ImpersonationController::class, 'store'])->middleware(EnsureEmployed::class)->name('impersonate');
        Route::delete('impersonate', [ImpersonationController::class, 'destroy'])->name('impersonate.stop');
    });
});

// EnsureCourseAccess закрывает всю группу разом: право на маршруте говорит,
// что человек умеет делать, но не с каким курсом, — а приватный курс закрыт от
// всех, кого в него не пускали, вплоть до администратора.
//
// Запрета «по одному курсу за раз» здесь больше нет: план обучения уступил
// место маршруту адаптации (2026-10-25), а тот запирает свои этапы, не трогая
// базу знаний, — читать её стажёру можно и нужно.
Route::middleware([
    'auth:sanctum',
    EnsureEmployed::class,
    EnsureCourseAccess::class,
])->prefix('lms')->as('lms.')->group(function (): void {
    $view = 'can:'.Permission::ViewCourses->value;
    $create = 'can:'.Permission::CreateCourses->value;
    $update = 'can:'.Permission::UpdateCourses->value;
    $delete = 'can:'.Permission::DeleteCourses->value;

    /*
     * Консультант отвечает по всей базе знаний, а разделов в ней три, и права
     * у них свои. Поэтому спрашивать вправе тот, кому открыт хоть один раздел:
     * потребовать здесь право курсов значило бы закрыть консультанта от
     * продавца, которому открыты одни справочники, — хотя отвечать ему было бы
     * чем.
     *
     * Что попадёт в ответ, решает не это: корпус отбирается по разделам,
     * открытым спрашивающему, и ссылка не может привести туда, куда его не
     * пустят (см. App\Support\Ai\KnowledgeBase).
     */
    $asks = EnsureAnyPermission::of(
        Permission::ViewCourses,
        Permission::ViewDocuments,
        Permission::ViewHandbooks,
    );

    Route::post('ask', [ConsultantController::class, 'ask'])->middleware($asks)->name('ask');

    // Своя переписка, и только своя: отбор идёт по спрашивавшему, а не по
    // тому, что попросил клиент.
    Route::get('ask/history', [ConsultantController::class, 'history'])->middleware($asks)->name('ask.history');
    Route::delete('ask/history', [ConsultantController::class, 'forget'])->middleware($asks)->name('ask.forget');

    // Что сотрудник думает о полученном ответе и просьба дописать его.
    // Ставится только на свой вопрос — проверяет контроллер.
    Route::post('ask/{question}/feedback', [ConsultantController::class, 'feedback'])
        ->middleware($asks)
        ->name('ask.feedback');
    Route::post('ask/{question}/request', [ConsultantController::class, 'requestFollowUp'])
        ->middleware($asks)
        ->name('ask.request');

    Route::get('statuses', [CourseController::class, 'statuses'])->middleware($view)->name('statuses');
    Route::get('categories', [CategoryController::class, 'index'])->middleware($view)->name('categories.index');

    /*
     * Документы — правила, по которым работают, — и справочники: ответы на
     * ситуацию, за которыми заходят посреди разговора с клиентом.
     *
     * У каждого раздела свои четыре права (решение пользователя 2026-09-11;
     * прежде оба отвечали правам на курсы). Берутся они не отсюда, а у самого
     * вида — см. App\Enums\MaterialKind: раздел ходит по приложению видом, и
     * третий вид должен добавляться случаем перечисления, а не обходом
     * маршрутов.
     *
     * Оба вида ведут одни и те же контроллеры: устроены они одинаково до
     * последней мелочи, и разница — только в разделе, в котором материал живёт.
     * Вид едет умолчанием маршрута; по нему же связывается `{regulation}` — см.
     * AppServiceProvider, — так что адрес документа в разделе справочников
     * отвечает «не найдено», а не открывает чужой раздел.
     *
     * Закрытость проверяет RegulationPolicy, а не EnsureCourseAccess: у
     * материала нет частей, за которые пришлось бы отвечать на входе, — есть
     * он сам, и его политика спрашивается прямо в контроллере.
     */
    $materials = function (string $prefix, MaterialKind $kind): void {
        $view = 'can:'.$kind->viewPermission()->value;
        $create = 'can:'.$kind->createPermission()->value;
        $update = 'can:'.$kind->updatePermission()->value;
        $delete = 'can:'.$kind->deletePermission()->value;

        Route::prefix($prefix)->as($prefix.'.')->middleware(EnsureMaterialKind::class.':'.$kind->value)->group(function () use ($view, $create, $update, $delete): void {
            // Раньше `{regulation}`, иначе «categories» уедет в подстановку адреса.
            Route::get('categories', [RegulationCategoryController::class, 'index'])->middleware($view)->name('categories.index');

            Route::middleware($update)->group(function (): void {
                Route::post('categories', [RegulationCategoryController::class, 'store'])->name('categories.store');
                Route::put('categories/{category}', [RegulationCategoryController::class, 'update'])->name('categories.update');
                Route::delete('categories/{category}', [RegulationCategoryController::class, 'destroy'])->name('categories.destroy');
            });

            Route::get('/', [RegulationController::class, 'index'])->middleware($view)->name('index');
            Route::post('/', [RegulationController::class, 'store'])->middleware($create)->name('store');

            Route::get('{regulation}', [RegulationController::class, 'show'])->middleware($view)->name('show');
            Route::put('{regulation}', [RegulationController::class, 'update'])->middleware($update)->name('update');
            Route::delete('{regulation}', [RegulationController::class, 'destroy'])->middleware($delete)->name('destroy');

            // Прочитал — весь прогресс, какой у регламента бывает.
            Route::middleware($view)->group(function (): void {
                Route::post('{regulation}/acknowledge', [RegulationAcknowledgementController::class, 'store'])
                    ->name('acknowledge');

                // Проверка при документе: сдал — значит ознакомился. Заводит её
                // тот, кто правит документ; проходит — любой, кто его читает.
                Route::post('{regulation}/quiz/submit', [RegulationQuizController::class, 'submit'])
                    ->name('quiz.submit');

                // Опрос при материале — рядом с проверкой, но о другом: что
                // человек думает, а не что он понял. Проходят один раз.
                Route::post('{regulation}/survey/submit', [SurveyController::class, 'submit'])
                    ->name('survey.submit');

                // «Ответа не хватило» и «здесь написано неверно» — письмом
                // тому, кто материал правит. То же, что и у курса.
                Route::get('{regulation}/appeal/recipients', [AppealController::class, 'materialRecipients'])
                    ->name('appeal.recipients');
                Route::post('{regulation}/appeal', [AppealController::class, 'fromMaterial'])->name('appeal');
            });

            Route::middleware($update)->group(function (): void {
                /*
                 * Согласование материала перед публикацией (решение пользователя
                 * 2026-09-30).
                 *
                 * Право здесь на правку: отправить на согласование — часть работы
                 * над материалом, а не должность. Решают согласующие своими
                 * маршрутами, см. api/lms/approvals.
                 */
                Route::post('{regulation}/approval', [RegulationController::class, 'submitForApproval'])
                    ->name('approval.store');
                Route::delete('{regulation}/approval', [RegulationController::class, 'withdrawApproval'])
                    ->name('approval.destroy');

                Route::put('{regulation}/quiz', [RegulationQuizController::class, 'save'])->name('quiz.save');
                Route::delete('{regulation}/quiz', [RegulationQuizController::class, 'destroy'])->name('quiz.destroy');

                Route::put('{regulation}/survey', [SurveyController::class, 'save'])->name('survey.save');
                Route::delete('{regulation}/survey', [SurveyController::class, 'destroy'])->name('survey.destroy');

                /*
                 * Сводка ответов — тому, кто ведёт материал, а не только
                 * администратору: разбор теста говорит о том, чего люди не
                 * поняли, и потому лежит в статистике прохождения, а опрос
                 * говорит о самом материале — это работа автора.
                 */
                Route::get('{regulation}/survey/summary', [SurveyController::class, 'summary'])
                    ->name('survey.summary');
            });

            /*
             * Версии — то же правило, написанное для своих людей (решение
             * пользователя 2026-09-12).
             *
             * Общей версии здесь нет ни одним адресом: она — сам документ, и
             * читается теми же маршрутами, что и до всякого разделения. Права
             * у версии не свои: ведёт её тот, кто правит материал, читает —
             * тот, кому она открыта.
             */
            Route::prefix('{regulation}/versions')->as('versions.')->group(function () use ($view, $update): void {
                // Раньше подстановки `{version}`, иначе «order» уедет в неё и
                // ответит «не найдено» — тот же случай, что и с «categories».
                Route::put('order', [RegulationVersionController::class, 'reorder'])
                    ->middleware($update)
                    ->name('order');

                Route::get('/', [RegulationVersionController::class, 'index'])
                    ->middleware($update)
                    ->name('index');
                Route::post('/', [RegulationVersionController::class, 'store'])
                    ->middleware($update)
                    ->name('store');

                // Одну версию читает всякий, кому она открыта: переключатель
                // на странице документа ходит сюда же.
                Route::get('{version}', [RegulationVersionController::class, 'show'])
                    ->middleware($view)
                    ->name('show');

                Route::put('{version}', [RegulationVersionController::class, 'update'])
                    ->middleware($update)
                    ->name('update');
                Route::delete('{version}', [RegulationVersionController::class, 'destroy'])
                    ->middleware($update)
                    ->name('destroy');

                // Проверка при версии: своя у каждой, а сдача по-прежнему
                // означает ознакомление с документом.
                Route::post('{version}/quiz/submit', [RegulationQuizController::class, 'submitForVersion'])
                    ->middleware($view)
                    ->name('quiz.submit');

                // Опрос при версии — свой, как и проверка: у версии свой текст,
                // и спросить о нём стоит своё.
                Route::post('{version}/survey/submit', [SurveyController::class, 'submit'])
                    ->middleware($view)
                    ->name('survey.submit');

                Route::middleware($update)->group(function (): void {
                    Route::put('{version}/quiz', [RegulationQuizController::class, 'saveForVersion'])
                        ->name('quiz.save');
                    Route::delete('{version}/quiz', [RegulationQuizController::class, 'destroyForVersion'])
                        ->name('quiz.destroy');

                    Route::put('{version}/survey', [SurveyController::class, 'save'])->name('survey.save');
                    Route::delete('{version}/survey', [SurveyController::class, 'destroy'])
                        ->name('survey.destroy');
                    Route::get('{version}/survey/summary', [SurveyController::class, 'summary'])
                        ->name('survey.summary');

                    // Файлы версии — свой бланк расчёта у каждой.
                    Route::post('{version}/attachments', [RegulationAttachmentController::class, 'storeForVersion'])
                        ->name('attachments.store');
                    Route::post('{version}/attachments/drive', [RegulationAttachmentController::class, 'storeFromDriveForVersion'])
                        ->name('attachments.drive');
                });

                // Разбор проверки при версии — там же, где и разбор проверки
                // документа: администратору.
                Route::middleware(EnsureAdministrator::class)->group(function (): void {
                    Route::get('{version}/quiz/statistics', [RegulationQuizController::class, 'statisticsForVersion'])
                        ->name('quiz.statistics');
                    Route::get('{version}/quiz/attempts/{attempt}', [RegulationQuizController::class, 'attemptForVersion'])
                        ->name('quiz.attempt');
                });
            });

            /*
             * Как документ проходят — то же, что у курса, и по той же причине
             * под тем же средством: администратору и суперадминистратору
             * (решение пользователя 2026-09-12). Разбор проверки переехал сюда
             * из редактора вместе с разбором теста урока.
             */
            Route::get('{regulation}/readership', [ReadershipController::class, 'material'])->name('readership');

            Route::middleware(EnsureAdministrator::class)->group(function (): void {
                Route::get('{regulation}/progress', [ProgressController::class, 'material'])
                    ->name('progress');

                Route::get('{regulation}/quiz/statistics', [RegulationQuizController::class, 'statistics'])
                    ->name('quiz.statistics');

                // Разбор чужой попытки: не только «какой вопрос заваливают», но и
                // что отправил конкретный человек.
                Route::get('{regulation}/quiz/attempts/{attempt}', [RegulationQuizController::class, 'attempt'])
                    ->name('quiz.attempt');
            });
            Route::get('{regulation}/acknowledgements', [RegulationAcknowledgementController::class, 'index'])
                ->middleware($update)
                ->name('acknowledgements');

            // Кого пускать в закрытый регламент. Права на курсы здесь ни при чём:
            // список ведёт автор — см. RegulationPolicy::manageAccess.
            Route::get('{regulation}/access', [RegulationPeopleController::class, 'members'])->name('access.show');
            Route::put('{regulation}/access', [RegulationPeopleController::class, 'updateMembers'])->name('access.update');
            Route::get('{regulation}/access/options', [RegulationPeopleController::class, 'pickerOptions'])->name('access.options');
            Route::get('{regulation}/access/candidates', [RegulationPeopleController::class, 'memberCandidates'])
                ->name('access.candidates');

            // Кто отвечает за регламент — право редакторское: назначить
            // ответственного значит сказать, к кому идти с вопросом.
            Route::middleware($update)->group(function (): void {
                Route::get('{regulation}/experts', [RegulationPeopleController::class, 'experts'])->name('experts.show');
                Route::put('{regulation}/experts', [RegulationPeopleController::class, 'updateExperts'])->name('experts.update');
                Route::get('{regulation}/experts/candidates', [RegulationPeopleController::class, 'expertCandidates'])
                    ->name('experts.candidates');

                // Соседние документы — «рядом по теме». Право редакторское:
                // поставить документ рядом значит сказать, что читать следом.
                // Читателю отдельного адреса не нужно — соседи едут вместе с самим
                // документом.
                Route::get('{regulation}/related', [RegulationLinkController::class, 'index'])->name('related.show');
                Route::put('{regulation}/related', [RegulationLinkController::class, 'update'])->name('related.update');
                Route::get('{regulation}/related/candidates', [RegulationLinkController::class, 'candidates'])
                    ->name('related.candidates');

                // «Частые вопросы» — тот же список руками, но односторонний и
                // без границы разделов. Читателю своего адреса не нужно: они
                // едут вместе с самим материалом.
                Route::get('{regulation}/questions', [RegulationQuestionController::class, 'index'])
                    ->name('questions.show');
                Route::put('{regulation}/questions', [RegulationQuestionController::class, 'update'])
                    ->name('questions.update');
                Route::get('{regulation}/questions/candidates', [RegulationQuestionController::class, 'candidates'])
                    ->name('questions.candidates');

                Route::post('{regulation}/attachments', [RegulationAttachmentController::class, 'store'])->name('attachments.store');

                // Файл, оставшийся жить на Google Диске, — как и у урока.
                Route::post('{regulation}/attachments/drive', [RegulationAttachmentController::class, 'storeFromDrive'])
                    ->name('attachments.drive');
                Route::put('{regulation}/attachments/{attachment}', [RegulationAttachmentController::class, 'update'])->name('attachments.update');
                Route::delete('{regulation}/attachments/{attachment}', [RegulationAttachmentController::class, 'destroy'])->name('attachments.destroy');
            });
        });
    };

    // Адрес раздела — то же слово, что и на экране: раздел ходит по
    // приложению одной строкой, и путь API строится из неё же
    // (см. useMaterialsApi). Прежнее «regulations» осталось только в именах
    // таблиц и классов — там оно ничего не обещает читателю.
    $materials('documents', MaterialKind::Document);
    $materials('handbooks', MaterialKind::Handbook);

    // Learning. Per-course visibility is decided by the policy, which also has
    // to hide unpublished courses — a route-level check cannot express that.
    Route::get('my-courses', [LearningController::class, 'myEnrollments'])->middleware($view)->name('my-courses');

    Route::post('courses/{course}/enroll', [LearningController::class, 'enroll'])->middleware($view)->name('enroll');
    Route::get('lessons/{lesson}', [LearningController::class, 'showLesson'])->middleware($view)->name('lessons.show');

    // Статья приложенного к уроку материала — читателю, по раскрытию.
    //
    // Хвост «article» здесь не для красоты: без него путь стал бы
    // `materials/{regulation}`, а под тем же префиксом ниже стоит
    // `materials/candidates` — и подстановка, объявленная раньше, забрала бы
    // слово «candidates» себе.
    Route::get('lessons/{lesson}/materials/{regulation}/article', [LessonMaterialController::class, 'article'])
        ->middleware($view)
        ->name('lessons.material');
    Route::post('lessons/{lesson}/complete', [LearningController::class, 'completeLesson'])->middleware($view)->name('lessons.complete');
    Route::post('lessons/{lesson}/quiz/submit', [LearningController::class, 'submitQuiz'])->middleware($view)->name('quiz.submit');

    // Опрос при уроке — о том же уроке, но о другом: что человек думает, а не
    // что он понял. Проходят один раз, второй попытки не бывает.
    Route::post('lessons/{lesson}/survey/submit', [SurveyController::class, 'submit'])
        ->middleware($view)
        ->name('survey.submit');

    /*
     * Версии урока — тот же урок, рассказанный своим людям (2026-09-25).
     *
     * Устроены теми же адресами, что версии документа, и по тем же правилам:
     * общей версии здесь нет ни одним маршрутом (она — сам урок), ведёт их тот,
     * кто правит курс, читает — тот, кому версия открыта.
     */
    Route::prefix('lessons/{lesson}/versions')->as('lessons.versions.')->group(function () use ($view, $update): void {
        // Раньше подстановки `{version}`, иначе «order» уедет в неё и ответит
        // «не найдено».
        Route::put('order', [LessonVersionController::class, 'reorder'])
            ->middleware($update)
            ->name('order');

        Route::get('/', [LessonVersionController::class, 'index'])
            ->middleware($update)
            ->name('index');
        Route::post('/', [LessonVersionController::class, 'store'])
            ->middleware($update)
            ->name('store');

        // Одну версию читает всякий, кому она открыта: переключатель на
        // странице урока ходит сюда же.
        Route::get('{version}', [LessonVersionController::class, 'show'])
            ->middleware($view)
            ->name('show');

        Route::put('{version}', [LessonVersionController::class, 'update'])
            ->middleware($update)
            ->name('update');
        Route::delete('{version}', [LessonVersionController::class, 'destroy'])
            ->middleware($update)
            ->name('destroy');

        // Проверка при версии: своя у каждой, а сдача по-прежнему закрывает
        // урок — см. CreditMaterial.
        Route::post('{version}/quiz/submit', [LearningController::class, 'submitVersionQuiz'])
            ->middleware($view)
            ->name('quiz.submit');

        Route::post('{version}/survey/submit', [SurveyController::class, 'submit'])
            ->middleware($view)
            ->name('survey.submit');

        Route::middleware($update)->group(function (): void {
            Route::put('{version}/quiz', [QuizController::class, 'saveForVersion'])->name('quiz.save');
            Route::delete('{version}/quiz', [QuizController::class, 'destroyForVersion'])->name('quiz.destroy');

            Route::put('{version}/survey', [SurveyController::class, 'save'])->name('survey.save');
            Route::delete('{version}/survey', [SurveyController::class, 'destroy'])->name('survey.destroy');
            Route::get('{version}/survey/summary', [SurveyController::class, 'summary'])->name('survey.summary');

            // Файлы версии — своё приложение у каждой.
            Route::post('{version}/attachments', [LessonAttachmentController::class, 'storeForVersion'])
                ->name('attachments.store');
            Route::post('{version}/attachments/drive', [LessonAttachmentController::class, 'storeFromDriveForVersion'])
                ->name('attachments.drive');

            // Запись версии — то, чего у документа не бывает: у розницы своя, у
            // офиса своя. Ссылка на YouTube приходит полем версии, загруженный
            // файл — сюда, как и у самого урока.
            Route::post('{version}/video', [LessonAttachmentController::class, 'storeVersionVideo'])
                ->name('video.store');
            Route::delete('{version}/video', [LessonAttachmentController::class, 'destroyVersionVideo'])
                ->name('video.destroy');
        });

        // Разбор проверки при версии — администратору, как и у самого урока.
        Route::middleware(EnsureAdministrator::class)->group(function (): void {
            Route::get('{version}/quiz/statistics', [QuizController::class, 'statisticsForVersion'])
                ->name('quiz.statistics');
            Route::get('{version}/quiz/attempts/{attempt}', [QuizController::class, 'attemptForVersion'])
                ->name('quiz.attempt');
        });
    });

    // Разбор своей попытки. Чужая недоступна — проверяется в контроллере, по
    // спрашивавшему, а не по тому, что попросил клиент.
    Route::get('quiz-attempts/{attempt}', [LearningController::class, 'showAttempt'])
        ->middleware($view)
        ->name('attempts.show');

    /*
     * Работы, сданные на аттестацию.
     *
     * Права на маршруте нет намеренно: доступ даёт не роль, а назначение —
     * автор теста выбрал, кому сдают работы. Чужую очередь так не открыть,
     * отбор идёт по вошедшему (см. AttestationController).
     */
    Route::prefix('attestations')->as('attestations.')->group(function () use ($update): void {
        Route::get('/', [AttestationController::class, 'index'])->name('index');
        Route::get('pending-count', [AttestationController::class, 'pendingCount'])->name('pending-count');

        // Кого назначить проверяющим — спрашивает тот, кто собирает тест,
        // поэтому право здесь то же, что на правку материала.
        Route::get('candidates', [AttestationController::class, 'candidates'])
            ->middleware($update)
            ->name('candidates');
        Route::get('{attempt}', [AttestationController::class, 'show'])->name('show');
        Route::post('{attempt}/verdict', [AttestationController::class, 'store'])->name('verdict');
    });

    /*
     * Материалы, ждущие согласования.
     *
     * Права на маршруте нет намеренно и по той же причине, что у аттестаций:
     * доступ даёт не роль, а назначение — автор выбрал, кого попросить. Чужую
     * очередь так не открыть, отбор идёт по вошедшему (см. ApprovalController).
     */
    Route::prefix('approvals')->as('approvals.')->group(function () use ($update): void {
        Route::get('/', [ApprovalController::class, 'index'])->name('index');
        Route::get('pending-count', [ApprovalController::class, 'pendingCount'])->name('pending-count');

        // Что с моими отправками: кого ещё ждём и что просили исправить.
        Route::get('mine', [ApprovalController::class, 'mine'])->name('mine');

        // Кого позвать согласовать — спрашивает тот, кто ведёт материал, поэтому
        // право здесь то же, что на правку.
        Route::get('candidates', [ApprovalController::class, 'candidates'])
            ->middleware($update)
            ->name('candidates');

        Route::post('{review}/approve', [ApprovalController::class, 'approve'])->name('approve');
        Route::post('{review}/return', [ApprovalController::class, 'returnForRevision'])->name('return');
    });

    /*
     * «Ответа не хватило» и «здесь написано неверно».
     *
     * Право то же, что на чтение: замечание пишет тот, кто читал. Материал
     * стоит параметром маршрута намеренно — так его закрытость и очередь плана
     * проверяют middleware группы, а не контроллер заново.
     *
     * Справочники со своим адресом появляются ниже, вместе с остальными
     * маршрутами раздела: они ходят через EnsureMaterialKind.
     */
    Route::middleware($view)->group(function (): void {
        Route::get('courses/{course}/appeal/recipients', [AppealController::class, 'courseRecipients'])
            ->name('courses.appeal.recipients');
        Route::post('courses/{course}/appeal', [AppealController::class, 'fromCourse'])->name('courses.appeal');

        Route::get('lessons/{lesson}/appeal/recipients', [AppealController::class, 'lessonRecipients'])
            ->name('lessons.appeal.recipients');
        Route::post('lessons/{lesson}/appeal', [AppealController::class, 'fromLesson'])->name('lessons.appeal');
    });

    // Catalogue.
    Route::get('courses', [CourseController::class, 'index'])->middleware($view)->name('courses.index');
    Route::get('courses/{course}', [CourseController::class, 'show'])->middleware($view)->name('courses.show');

    // Кого пускать в приватный курс. Права на курсы здесь ни при чём: список
    // ведёт автор, а он не обязан уметь ничего сверх того, чем уже завёл курс,
    // — см. CoursePolicy::manageAccess, которой эти маршруты и закрыты.
    Route::get('courses/{course}/access', [CourseAccessController::class, 'show'])->name('courses.access.show');
    Route::put('courses/{course}/access', [CourseAccessController::class, 'update'])->name('courses.access.update');
    Route::get('courses/{course}/access/options', [CourseAccessController::class, 'pickerOptions'])->name('courses.access.options');
    Route::get('courses/{course}/access/candidates', [CourseAccessController::class, 'candidates'])
        ->name('courses.access.candidates');

    // Кто отвечает за курс. В отличие от доступа — право редакторское, а не
    // авторское: назначить ответственного значит сказать, к кому идти с
    // вопросом, а не открыть кому-то закрытое.
    Route::middleware($update)->group(function (): void {
        Route::get('courses/{course}/experts', [CourseExpertController::class, 'show'])
            ->name('courses.experts.show');
        Route::put('courses/{course}/experts', [CourseExpertController::class, 'update'])
            ->name('courses.experts.update');
        Route::get('courses/{course}/experts/candidates', [CourseExpertController::class, 'candidates'])
            ->name('courses.experts.candidates');
    });

    // Authoring.
    Route::post('courses', [CourseController::class, 'store'])->middleware($create)->name('courses.store');
    Route::put('courses/{course}', [CourseController::class, 'update'])->middleware($update)->name('courses.update');
    Route::delete('courses/{course}', [CourseController::class, 'destroy'])->middleware($delete)->name('courses.destroy');

    /*
     * Согласование курса — те же два адреса, что у документа, и то же право:
     * отправляет тот, кто курс правит. Решают согласующие в api/lms/approvals.
     */
    Route::post('courses/{course}/approval', [CourseController::class, 'submitForApproval'])
        ->middleware($update)
        ->name('courses.approval.store');
    Route::delete('courses/{course}/approval', [CourseController::class, 'withdrawApproval'])
        ->middleware($update)
        ->name('courses.approval.destroy');

    Route::middleware($update)->group(function (): void {
        Route::post('courses/{course}/cover', [CourseController::class, 'storeCover'])->name('courses.cover.store');
        Route::delete('courses/{course}/cover', [CourseController::class, 'destroyCover'])->name('courses.cover.destroy');

        Route::post('courses/{course}/modules', [CourseStructureController::class, 'storeModule'])->name('modules.store');
        Route::put('modules/{module}', [CourseStructureController::class, 'updateModule'])->name('modules.update');
        Route::post('modules/{module}/lessons', [CourseStructureController::class, 'storeLesson'])->name('lessons.store');
        Route::put('lessons/{lesson}', [CourseStructureController::class, 'updateLesson'])->name('lessons.update');
        Route::put('lessons/{lesson}/position', [CourseStructureController::class, 'moveLesson'])->name('lessons.move');

        /*
         * Согласование урока (2026-09-30) — те же два адреса, что у документа и
         * курса, и то же право: отправляет тот, кто урок правит. Решают
         * согласующие в api/lms/approvals.
         */
        Route::post('lessons/{lesson}/approval', [CourseStructureController::class, 'submitForApproval'])
            ->name('lessons.approval.store');
        Route::delete('lessons/{lesson}/approval', [CourseStructureController::class, 'withdrawApproval'])
            ->name('lessons.approval.destroy');

        Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::put('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');

        Route::post('lessons/{lesson}/attachments', [LessonAttachmentController::class, 'store'])->name('attachments.store');

        // Файл, оставшийся жить на Google Диске: приходит только его номер,
        // адрес мы собираем сами — см. App\Support\Lms\GoogleDrive.
        Route::post('lessons/{lesson}/attachments/drive', [LessonAttachmentController::class, 'storeFromDrive'])
            ->name('attachments.drive');
        Route::post('lessons/{lesson}/video', [LessonAttachmentController::class, 'storeVideo'])->name('video.store');
        Route::delete('lessons/{lesson}/video', [LessonAttachmentController::class, 'destroyVideo'])->name('video.destroy');
        Route::put('attachments/{attachment}', [LessonAttachmentController::class, 'update'])->name('attachments.update');
        Route::delete('attachments/{attachment}', [LessonAttachmentController::class, 'destroy'])->name('attachments.destroy');

        Route::put('lessons/{lesson}/quiz', [QuizController::class, 'save'])->name('quiz.save');
        Route::delete('lessons/{lesson}/quiz', [QuizController::class, 'destroy'])->name('quiz.destroy');

        Route::put('lessons/{lesson}/survey', [SurveyController::class, 'save'])->name('survey.save');
        Route::delete('lessons/{lesson}/survey', [SurveyController::class, 'destroy'])->name('survey.destroy');

        // Сводка ответов — автору урока, а не только администратору: разбор
        // теста говорит, чего люди не поняли, а опрос — о самом уроке, и это
        // работа того, кто его ведёт.
        Route::get('lessons/{lesson}/survey/summary', [SurveyController::class, 'summary'])
            ->name('survey.summary');

        // Таблица «вопрос — ответ — источник». Право то же, что на правку
        // урока: это часть материала, а не отдельная сущность.
        Route::put('lessons/{lesson}/answers', [LessonAnswerController::class, 'save'])->name('answers.save');
        Route::post('lessons/{lesson}/answers/suggest', [LessonAnswerController::class, 'suggest'])->name('answers.suggest');

        // Документы и справочники, приложенные к уроку: список ведёт тот, кто
        // правит курс. Читателю своего адреса не нужно — они едут вместе с
        // уроком и показываются под статьёй.
        Route::get('lessons/{lesson}/materials', [LessonMaterialController::class, 'index'])
            ->name('materials.index');
        Route::put('lessons/{lesson}/materials', [LessonMaterialController::class, 'update'])
            ->name('materials.update');
        Route::get('lessons/{lesson}/materials/candidates', [LessonMaterialController::class, 'candidates'])
            ->name('materials.candidates');

        // Расшифровки. Тоже под правом на правку, и это единственный способ до
        // них добраться: читателю они не видны — он читает материал, а не его
        // изложение для машины.
        Route::get('lessons/{lesson}/transcripts', [LessonTranscriptController::class, 'index'])->name('transcripts.index');
        Route::post('lessons/{lesson}/transcripts', [LessonTranscriptController::class, 'store'])->name('transcripts.store');
        Route::delete('transcripts/{transcript}', [LessonTranscriptController::class, 'destroy'])->name('transcripts.destroy');
    });

    Route::middleware($delete)->group(function (): void {
        Route::delete('modules/{module}', [CourseStructureController::class, 'destroyModule'])->name('modules.destroy');
        Route::delete('lessons/{lesson}', [CourseStructureController::class, 'destroyLesson'])->name('lessons.destroy');
    });

    /*
     * Как материал проходят — поимённо.
     *
     * Смотрит администратор и суперадминистратор, и только они (решение
     * пользователя 2026-09-12). Правом это не выразить: `can:` спрашивает Gate,
     * а Gate::before пропускает администраторов и не умеет сказать «и никого
     * больше», — отсюда EnsureAdministrator вместо права на правку курса.
     *
     * Сюда же переехал разбор теста: прежде он отвечал праву на правку урока и
     * стоял в редакторе, но это такая же статистика прохождения, и место у неё
     * одно — страница материала, а не форма его правки.
     */
    Route::get('courses/{course}/readership', [ReadershipController::class, 'course'])->name('courses.readership');
    Route::get('lessons/{lesson}/readership', [ReadershipController::class, 'lesson'])->name('lessons.readership');

    Route::middleware(EnsureAdministrator::class)->group(function (): void {
        Route::get('courses/{course}/progress', [ProgressController::class, 'course'])
            ->name('courses.progress');

        // Один человек по урокам курса — то, что раскрывается у строки отчёта.
        Route::get('courses/{course}/progress/{learner}', [ProgressController::class, 'learner'])
            ->name('courses.progress.learner');

        Route::get('lessons/{lesson}/progress', [ProgressController::class, 'lesson'])
            ->name('lessons.progress');

        // Разбор теста: какой вопрос заваливают и какой неверный вариант
        // выбирают — единственное место, где урок сам сообщает о своей дыре.
        Route::get('lessons/{lesson}/quiz/statistics', [QuizController::class, 'statistics'])
            ->name('quiz.statistics');

        // Разбор чужой попытки: не только «какой вопрос заваливают», но и что
        // отправил конкретный человек. Адрес при уроке, а не при попытке:
        // попытка сама по себе не знает, чей материал она проверяет.
        Route::get('lessons/{lesson}/quiz/attempts/{attempt}', [QuizController::class, 'attempt'])
            ->name('quiz.attempt');
    });

    /*
     * Избранное — закладки самого сотрудника.
     *
     * Права с галочкой у него нет и не будет: откладывать для себя — не
     * полномочие, а способ пользоваться базой знаний. На входе поэтому
     * спрашивается любой из трёх разделов, как у корзины: иначе продавец,
     * которому открыты одни справочники, не увидел бы собственных закладок.
     *
     * А что человеку можно отложить, решает видимость самого материала, и
     * потому номера материала в адресе хватает: закладка не открывает того, что
     * было закрыто (см. App\Support\Lms\Favourites).
     */
    Route::prefix('favourites')->as('favourites.')->middleware(EnsureAnyPermission::of(
        Permission::ViewCourses,
        Permission::ViewDocuments,
        Permission::ViewHandbooks,
    ))->group(function (): void {
        Route::get('/', [FavouriteController::class, 'index'])->name('index');

        // Один адрес на все виды: вид стоит в пути словом, которым материал
        // зовут на экране, — «materials» у документа и справочника одно на
        // двоих. Третий вид добавляется строкой в карте контроллера, а не новой
        // парой маршрутов.
        Route::post('{kind}/{id}', [FavouriteController::class, 'store'])
            ->whereIn('kind', FavouriteController::kinds())
            ->whereNumber('id')
            ->name('store');
        Route::delete('{kind}/{id}', [FavouriteController::class, 'destroy'])
            ->whereIn('kind', FavouriteController::kinds())
            ->whereNumber('id')
            ->name('destroy');
    });

    /*
     * Корзина. Право то же, что на удаление: кто вправе выбросить, тот вправе и
     * достать обратно, — но разделов три, и право у каждого своё. На входе
     * поэтому спрашивается любое из трёх, а какую строку этот человек вправе
     * тронуть, решает контроллер: удалявший справочники не возвращает курсы.
     *
     * Стереть насовсем — только администратору: это единственное действие во
     * всей базе знаний, после которого возвращать нечего.
     */
    Route::prefix('trash')->as('trash.')->middleware(EnsureAnyPermission::of(
        Permission::DeleteCourses,
        Permission::DeleteDocuments,
        Permission::DeleteHandbooks,
    ))->group(function (): void {
        Route::get('/', [TrashController::class, 'index'])->name('index');

        Route::post('courses/{course}/restore', [TrashController::class, 'restoreCourse'])
            ->name('courses.restore');
        Route::post('documents/{document}/restore', [TrashController::class, 'restoreDocument'])
            ->name('documents.restore');

        Route::middleware(EnsureAdministrator::class)->group(function (): void {
            Route::delete('courses/{course}', [TrashController::class, 'purgeCourse'])
                ->name('courses.purge');
            Route::delete('documents/{document}', [TrashController::class, 'purgeDocument'])
                ->name('documents.purge');
        });
    });
});

/*
 * Экзамены: проверка знаний сама по себе, назначенная людям, — а не тест при
 * материале. Вопросы при экзамене — тот же Quiz, что у урока (см. миграцию
 * let_an_employee_sit_an_exam), поэтому аттестационный экзамен попадает в ту же
 * очередь проверяющего, что и работы при уроках (api/lms/attestations).
 *
 * Группа ведения стоит ПЕРЕД группой сдачи намеренно: `exams/manage` иначе
 * совпал бы с `exams/{exam}` как экзамен по имени «manage».
 */
Route::middleware(['auth:sanctum', EnsureEmployed::class, 'can:'.Permission::ManageExams->value])
    ->prefix('exams/manage')->as('exams.manage.')->group(function (): void {
        Route::get('/', [ManageExamController::class, 'index'])->name('index');
        Route::post('/', [ManageExamController::class, 'store'])->name('store');
        Route::get('{exam}', [ManageExamController::class, 'show'])->name('show');
        Route::put('{exam}', [ManageExamController::class, 'update'])->name('update');
        Route::delete('{exam}', [ManageExamController::class, 'destroy'])->name('destroy');

        // Публикация — отдельным адресом, а не полем правки: у неё свои
        // проверки, и случайно выпустить экзамен, сохраняя название, нельзя.
        Route::post('{exam}/status', [ManageExamController::class, 'status'])->name('status');

        // Кого можно назначить — прежде `{exam}`, иначе это экзамен «people».
        Route::get('people', [ManageExamController::class, 'people'])->name('people');

        // Вопросы — тем же редактором, что у теста урока: присланное заменяет
        // бывшее, вопросы со своим номером правятся на месте (см. SaveQuiz).
        Route::put('{exam}/quiz', [ManageExamController::class, 'saveQuiz'])->name('quiz.save');
        Route::delete('{exam}/quiz', [ManageExamController::class, 'destroyQuiz'])->name('quiz.destroy');

        Route::get('{exam}/assignments', [ManageExamController::class, 'assignments'])->name('assignments.index');
        Route::put('{exam}/assignments', [ManageExamController::class, 'assign'])->name('assignments.sync');

        Route::get('{exam}/results', [ManageExamController::class, 'results'])->name('results');
        Route::get('{exam}/attempts/{attempt}', [ManageExamController::class, 'attempt'])->name('attempts.show');
    });

/*
 * Сдача. Права на маршрутах нет намеренно: доступ даёт назначение — отбор
 * везде идёт по вошедшему, и чужой экзамен так не открыть (см. ExamController).
 */
Route::middleware(['auth:sanctum', EnsureEmployed::class])->prefix('exams')->as('exams.')->group(function (): void {
    Route::get('/', [ExamController::class, 'index'])->name('index');

    // Для значка на рельсе. Прежде `{exam}` — иначе это был бы экзамен с
    // именем «pending-count».
    Route::get('pending-count', [ExamController::class, 'pendingCount'])->name('pending-count');

    Route::get('{exam}', [ExamController::class, 'show'])->name('show');

    // Вопросы приезжают отсюда, а не с шапкой: до «Начать» их не выдают,
    // иначе таймер мерил бы скорость набора заранее прочитанного.
    Route::post('{exam}/start', [ExamController::class, 'start'])->name('start');
    Route::post('{exam}/submit', [ExamController::class, 'submit'])->name('submit');
    Route::get('{exam}/attempts/{attempt}', [ExamController::class, 'attempt'])->name('attempts.show');
});

/*
 * Адаптация стажёров: карта этапов по дням вместо плана обучения.
 *
 * Ведение — под одним правом `onboarding.manage`, по образцу экзаменов, и той
 * же причиной группа ведения стоит ПЕРЕД группой стажёра: `onboarding/manage`
 * не должен совпасть с чем-то стажёрским.
 */
Route::middleware(['auth:sanctum', EnsureEmployed::class, 'can:'.Permission::ManageOnboarding->value])
    ->prefix('onboarding/manage')->as('onboarding.manage.')->group(function (): void {
        // Шаблоны маршрутов и их этапы.
        Route::get('templates', [OnboardingManageTemplateController::class, 'index'])->name('templates.index');
        Route::post('templates', [OnboardingManageTemplateController::class, 'store'])->name('templates.store');
        Route::get('job-titles', [OnboardingManageTemplateController::class, 'jobTitles'])->name('job-titles');

        // Каталог материалов для этапа — прежде `{template}`: иначе это шаблон
        // по имени «materials».
        Route::get('materials', [OnboardingManageTemplateController::class, 'materials'])->name('materials');

        Route::get('templates/{template}', [OnboardingManageTemplateController::class, 'show'])->name('templates.show');
        Route::put('templates/{template}', [OnboardingManageTemplateController::class, 'update'])->name('templates.update');
        Route::delete('templates/{template}', [OnboardingManageTemplateController::class, 'destroy'])->name('templates.destroy');

        // «Версия» маршрута — копия кнопкой; публикация — отдельным адресом.
        Route::post('templates/{template}/duplicate', [OnboardingManageTemplateController::class, 'duplicate'])->name('templates.duplicate');
        Route::post('templates/{template}/status', [OnboardingManageTemplateController::class, 'status'])->name('templates.status');

        Route::post('templates/{template}/stages', [OnboardingManageTemplateController::class, 'saveStage'])->name('stages.save');
        Route::post('templates/{template}/stages/reorder', [OnboardingManageTemplateController::class, 'reorderStages'])->name('stages.reorder');
        Route::delete('templates/{template}/stages/{stage}', [OnboardingManageTemplateController::class, 'deleteStage'])->name('stages.destroy');

        // Тест этапа — тем же редактором, что у урока и экзамена (SaveQuiz).
        Route::put('templates/{template}/stages/{stage}/quiz', [OnboardingManageTemplateController::class, 'saveQuiz'])->name('stages.quiz.save');
        Route::delete('templates/{template}/stages/{stage}/quiz', [OnboardingManageTemplateController::class, 'destroyQuiz'])->name('stages.quiz.destroy');

        /*
         * Маршруты сотрудников. Назначений нет: маршрут у человека свой и
         * один, поэтому адреса идут от сотрудника, а не от «журнала», — и
         * пустую карту заводит само открытие.
         */
        Route::get('people', [OnboardingManageJourneyController::class, 'people'])->name('people');
        Route::get('journeys', [OnboardingManageJourneyController::class, 'index'])->name('journeys.index');

        Route::prefix('employees/{employee}')->as('employees.')->group(function (): void {
            Route::get('/', [OnboardingManageJourneyController::class, 'show'])->name('show');
            Route::put('settings', [OnboardingManageJourneyController::class, 'settings'])->name('settings');

            // Наложить шаблон — и узнать до того, что из него человеку закрыто.
            Route::get('templates/{template}/visibility', [OnboardingManageJourneyController::class, 'templateVisibility'])->name('templates.visibility');
            Route::post('templates/{template}', [OnboardingManageJourneyController::class, 'applyTemplate'])->name('templates.apply');

            // Этапы личного маршрута: завести, поправить, убрать, переставить.
            Route::post('stages', [OnboardingManageJourneyController::class, 'saveStage'])->name('stages.save');
            Route::post('stages/reorder', [OnboardingManageJourneyController::class, 'reorderStages'])->name('stages.reorder');
            Route::delete('stages/{stage}', [OnboardingManageJourneyController::class, 'deleteStage'])->name('stages.destroy');
            Route::put('stages/{stage}/quiz', [OnboardingManageJourneyController::class, 'saveStageQuiz'])->name('stages.quiz.save');
            Route::delete('stages/{stage}/quiz', [OnboardingManageJourneyController::class, 'deleteStageQuiz'])->name('stages.quiz.destroy');

            // Ход маршрута.
            Route::post('pause', [OnboardingManageJourneyController::class, 'pause'])->name('pause');
            Route::post('resume', [OnboardingManageJourneyController::class, 'resume'])->name('resume');
            Route::put('stages/{stage}/opening', [OnboardingManageJourneyController::class, 'moveStage'])->name('stages.move');
            Route::put('meetings/{meeting}', [OnboardingManageJourneyController::class, 'scheduleMeeting'])->name('meetings.schedule');
            Route::post('meetings/{meeting}/confirm', [OnboardingManageJourneyController::class, 'confirmMeeting'])->name('meetings.confirm');
            Route::post('tasks/{task}/confirm', [OnboardingManageJourneyController::class, 'confirmTask'])->name('tasks.confirm');
            Route::post('stages/{stage}/grant-attempt', [OnboardingManageJourneyController::class, 'grantAttempt'])->name('grant-attempt');
            Route::get('attempts/{attempt}', [OnboardingManageJourneyController::class, 'attempt'])->name('attempts.show');
        });

        Route::get('report', [OnboardingReportController::class, 'show'])->name('report');
    });

/*
 * Стажёр и ответственные. Права на маршрутах нет намеренно: стажёра пускает
 * назначенный журнал, ответственного за встречу — назначение на неё; отбор
 * всюду идёт по вошедшему (см. JourneyController, ConfirmMeeting).
 */
Route::middleware(['auth:sanctum', EnsureEmployed::class])->prefix('onboarding')->as('onboarding.')->group(function (): void {
    Route::get('my', [OnboardingJourneyController::class, 'my'])->name('my');

    // Для значка на рельсе: есть ли маршрут и ждут ли поручения.
    Route::get('badge', [OnboardingJourneyController::class, 'badge'])->name('badge');
    Route::post('tasks/{task}/submit', [OnboardingJourneyController::class, 'submitTask'])->name('tasks.submit');
    // Вопросы — только открытого этапа: тест запертого дня не прочитать.
    Route::get('stages/{stage}/quiz', [OnboardingJourneyController::class, 'quiz'])->name('quiz.show');
    Route::post('stages/{stage}/quiz/submit', [OnboardingJourneyController::class, 'submitQuiz'])->name('quiz.submit');
    Route::get('attempts/{attempt}', [OnboardingJourneyController::class, 'attempt'])->name('attempts.show');

    // Встречи-поручения ответственного: список и подтверждение.
    Route::get('assigned/stages', [OnboardingMeetingController::class, 'stages'])->name('assigned.stages');
    Route::get('assigned/attempts/{attempt}', [OnboardingMeetingController::class, 'attempt'])->name('assigned.attempts');
    Route::get('tasks/mine', [OnboardingTaskController::class, 'mine'])->name('tasks.mine');
    Route::get('meetings/mine', [OnboardingMeetingController::class, 'mine'])->name('meetings.mine');
    Route::post('meetings/{meeting}/confirm', [OnboardingMeetingController::class, 'confirm'])->name('meetings.confirm');

    // Подтверждение задания наставником — тот же принцип назначения.
    Route::post('tasks/{task}/confirm', [OnboardingTaskController::class, 'confirm'])->name('tasks.confirm');
});

/*
 * Новости. Читает всякий, кто вошёл: они живут на главной, и отдельного права
 * на просмотр нет — кому какая новость видна, решает NewsPolicy по адресатам.
 * Всё остальное — под `news.manage`.
 */
Route::middleware(['auth:sanctum', EnsureEmployed::class])->prefix('news')->as('news.')->group(function (): void {
    // Раньше `{news}`, иначе эти слова уедут в подстановку адреса новости.
    Route::get('pending-count', [NewsController::class, 'pendingCount'])->name('pending-count');
    Route::get('manage', [NewsController::class, 'manage'])->name('manage');
    Route::get('people', [NewsController::class, 'people'])->name('people');
    // Что можно привязать к новости: курс, модуль, урок или регламент.
    Route::get('material', [NewsController::class, 'material'])->name('material');

    Route::get('/', [NewsController::class, 'index'])->name('index');
    Route::post('/', [NewsController::class, 'store'])->name('store');

    Route::get('{news}', [NewsController::class, 'show'])->name('show');
    Route::put('{news}', [NewsController::class, 'update'])->name('update');
    Route::delete('{news}', [NewsController::class, 'destroy'])->name('destroy');

    // Отметиться самому и посмотреть, кто ещё не отметился. Права у этих двух
    // разные — своя отметка и чужой список, — и разводит их политика.
    Route::post('{news}/acknowledge', [NewsAcknowledgementController::class, 'store'])->name('acknowledge');
    Route::get('{news}/acknowledgements', [NewsAcknowledgementController::class, 'index'])->name('acknowledgements');

    Route::post('{news}/attachments', [NewsAttachmentController::class, 'store'])->name('attachments.store');
    Route::put('{news}/attachments/{attachment}', [NewsAttachmentController::class, 'update'])->name('attachments.update');
    Route::delete('{news}/attachments/{attachment}', [NewsAttachmentController::class, 'destroy'])->name('attachments.destroy');

    // Опрос при новости. Проходит его всякий, кому новость адресована; заводит
    // и читает сводку — тот, кто ведёт новости (это проверяет политика).
    Route::post('{news}/survey/submit', [SurveyController::class, 'submit'])->name('survey.submit');
    Route::put('{news}/survey', [SurveyController::class, 'save'])->name('survey.save');
    Route::delete('{news}/survey', [SurveyController::class, 'destroy'])->name('survey.destroy');
    Route::get('{news}/survey/summary', [SurveyController::class, 'summary'])->name('survey.summary');

    Route::put('{news}/quiz', [NewsQuizController::class, 'save'])->name('quiz.save');
    Route::delete('{news}/quiz', [NewsQuizController::class, 'destroy'])->name('quiz.destroy');
    Route::post('{news}/quiz/submit', [NewsQuizController::class, 'submit'])->name('quiz.submit');
});

/*
 * Связка с чужими службами.
 *
 * Настройки Google читают все, кто вошёл: окно выбора файла на Диске
 * открывается в браузере сотрудника, и номер приложения с ключом всё равно
 * должны до него доехать — прячет их не тайна, а список разрешённых источников
 * в Google Cloud. Заводит их администратор: настройка интеграции — решение о
 * компании, а не право, отмеченное галочкой.
 */
Route::middleware(['auth:sanctum', EnsureEmployed::class])->prefix('integrations')->as('integrations.')->group(function (): void {
    Route::get('google', [GoogleController::class, 'show'])->name('google.show');

    Route::put('google', [GoogleController::class, 'update'])
        ->middleware(EnsureAdministrator::class)
        ->name('google.update');
});

Route::middleware(['auth:sanctum', EnsureEmployed::class])->prefix('profile')->as('profile.')->group(function (): void {
    // Your own account: guarded by being signed in, nothing more.
    Route::put('/', [ProfileController::class, 'update'])->name('update');
    // Knowing the current password is what stands in for a permission here.
    Route::put('password', [ProfileController::class, 'updatePassword'])->name('password.update');
    // Свои значки: профиль просит их сам, чтобы не возить в карточке
    // вошедшего, которую спрашивают на каждой странице.
    Route::get('achievements', [ProfileController::class, 'achievements'])->name('achievements');

    Route::post('avatar', [ProfileController::class, 'storeAvatar'])->name('avatar.store');
    Route::delete('avatar', [ProfileController::class, 'destroyAvatar'])->name('avatar.destroy');
});

Route::middleware(['auth:sanctum', EnsureEmployed::class])->prefix('ai')->as('ai.')->group(function (): void {
    // Кто может их менять, решает не маршрут: администраторы проходят
    // Gate::before, поэтому уровень проверяется в контроллере и действии.
    // Журнал — авторам материала: пробел в базе закрывают они.
    Route::middleware('can:'.Permission::UpdateCourses->value)->group(function (): void {
        Route::get('questions', [QuestionLogController::class, 'index'])->name('questions.index');

        // Ответ на заданный вопрос: строкой в урок и обратно в тот разговор,
        // где вопрос был задан.
        Route::post('questions/{question}/answer', [QuestionLogController::class, 'resolve'])
            ->name('questions.resolve');

        // Вопросы, которым в перечне пробелов не место: случайные нажатия и
        // проверки «а что ты умеешь».
        Route::delete('questions/{question}', [QuestionLogController::class, 'destroy'])
            ->name('questions.destroy');
    });

    Route::get('settings', [SettingsController::class, 'show'])->name('settings.show');
    Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::post('settings/test', [SettingsController::class, 'test'])->name('settings.test');
});

// Торговая аналитика. Читает ClickHouse, ничего не пишет, и потому вся группа
// закрыта одним правом на просмотр: разделять «кто видит выручку» и «кто видит
// её по менеджерам» нечем — это одна и та же цифра в двух разрезах.
Route::middleware(['auth:sanctum', EnsureEmployed::class, 'can:'.Permission::ViewAnalytics->value])
    ->prefix('analytics')
    ->as('analytics.')
    ->group(function (): void {
        // Списки для фильтров и дата, по которую доехала витрина.
        Route::get('directory', [AnalyticsDirectoryController::class, 'index'])->name('directory');

        Route::get('sales', [AnalyticsSalesController::class, 'index'])->name('sales');
        // Разрез ограничен на маршруте: имя колонки попадает в SQL склейкой,
        // и неизвестное значение должно упереться в 404, а не дойти до отчёта.
        Route::get('sales/breakdown/{dimension}', [AnalyticsSalesController::class, 'breakdown'])
            ->whereIn('dimension', SalesReport::dimensions())
            ->name('sales.breakdown');

        Route::get('customers', [AnalyticsCustomerController::class, 'index'])->name('customers');

        // Та же выручка, но знаменателем человек. Отдельным адресом, а не
        // разрезом продаж: разрез отвечает «сколько принёс каждый», а вкладка —
        // «что происходит с теми, кто торгует».
        Route::get('employees', [AnalyticsEmployeeController::class, 'index'])->name('employees');

        // План и факт по отделам. Свой период — календарный месяц: планы
        // ставят на него, и сравнивать их с произвольным отрезком нечем.
        Route::get('departments', AnalyticsDepartmentSalesController::class)->name('departments');

        // Табло для зала: та же гонка, повёрнутая к людям, а не к таблице.
        Route::get('race', AnalyticsRaceController::class)->name('race');

        Route::get('products', [AnalyticsProductController::class, 'index'])->name('products');
        Route::get('products/breakdown/{dimension}', [AnalyticsProductController::class, 'breakdown'])
            ->whereIn('dimension', ProductReport::dimensions())
            ->name('products.breakdown');
    });

/*
 * Отделы продаж: кто из витрины где числится и сколько с него ждут.
 *
 * Своё право, а не просмотр аналитики: читать выручку и решать, чья она и
 * какой она должна быть, — разные полномочия. Коммерческому директору нужно
 * второе, администратором ради этого он быть не обязан.
 */
Route::middleware([
    'auth:sanctum',
    EnsureEmployed::class,
    'can:'.Permission::ManageSalesPlans->value,
])->prefix('sales')->as('sales.')->group(function (): void {
    Route::get('sellers', [SalesSellerController::class, 'index'])->name('sellers.index');
    Route::put('sellers', [SalesSellerController::class, 'update'])->name('sellers.update');
    Route::post('sellers/accept', [SalesSellerController::class, 'accept'])->name('sellers.accept');

    Route::get('plans', [SalesPlanController::class, 'index'])->name('plans.index');
    Route::put('plans', [SalesPlanController::class, 'update'])->name('plans.update');
    Route::post('plans/suggest', [SalesPlanController::class, 'suggest'])->name('plans.suggest');
    Route::delete('plans/{plan}', [SalesPlanController::class, 'destroy'])->name('plans.destroy');
});

/*
 * Поиск из шапки — по всей платформе разом.
 *
 * Своей группой и без права: разделы отбираются внутри, по правам
 * спрашивающего, и человек, которому закрыты курсы, всё равно вправе найти
 * коллегу и новость. См. App\Support\Search\Everywhere.
 */
Route::middleware(['auth:sanctum', EnsureEmployed::class])->group(function (): void {
    Route::get('search', [SearchController::class, 'index'])->name('search');
});

Route::middleware(['auth:sanctum', EnsureEmployed::class])->group(function (): void {
    // The catalogue the access editor ticks through, so it answers to the same
    // right as editing a person's access does.
    Route::get('permissions', [PermissionController::class, 'index'])
        ->middleware('can:'.Permission::ManageUsers->value)
        ->name('permissions.index');

    Route::middleware('can:'.Permission::ViewUsers->value)->group(function (): void {
        Route::get('users', [UserController::class, 'index'])->name('users.index');

        // Справочник тегов читает всякий, кто видит людей: без названий теги в
        // карточке были бы набором номеров. Правит его — кадровик, ниже.
        Route::get('staff-tags', [StaffTagController::class, 'index'])->name('staff-tags.index');

        /*
         * Должности для фильтра списка — до `users/{user}`, и это не вкусовщина:
         * маршруты разбираются в порядке объявления, и ниже «job-titles»
         * прочиталось бы как номер человека, а привязка модели ответила бы
         * «не найдено».
         */
        Route::get('users/job-titles', [UserController::class, 'jobTitles'])->name('users.job-titles');

        // Профиль сотрудника отвечает тому же праву, что и список: открыть
        // карточку — то же чтение, только об одном человеке.
        Route::get('users/{user}', [UserController::class, 'show'])->name('users.show');
    });

    Route::middleware('can:'.Permission::ManageUsers->value)->group(function (): void {
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');

        // Separate from the record itself: who may grant what is its own
        // question, answered in SyncUserAccess.
        Route::put('users/{user}/access', [UserController::class, 'updateAccess'])->name('users.access.update');

        /*
         * Увольнение, правка его даты и возвращение в строй — не правка
         * карточки, а решение о человеке: своим адресом и со своими правилами,
         * см. ChangeEmployment.
         *
         * Адрес один, методы разные: POST увольняет, PUT поправляет день ухода
         * (кнопка ставит сегодняшний, а оформляют обычно позже), DELETE
         * возвращает в строй.
         */
        Route::post('users/{user}/dismissal', [UserController::class, 'dismiss'])->name('users.dismiss');
        Route::put('users/{user}/rehire-recommendation', [UserController::class, 'updateRehireRecommendation'])->name('users.rehire.update');
        Route::put('users/{user}/dismissal', [UserController::class, 'updateDismissal'])->name('users.dismissal.update');
        Route::delete('users/{user}/dismissal', [UserController::class, 'reinstate'])->name('users.reinstate');

        /*
         * Удаление и возвращение удалённого. Право на маршруте то же, но
         * пускает не оно: и то и другое делает один суперадминистратор, а
         * удаляет он только уволенного — DeleteUser и RestoreUser.
         *
         * Удаление мягкое: запись остаётся в базе, приложение её не показывает,
         * а отчёт о движении персонала считает по-прежнему — иначе стёртая
         * запись переписывала бы прошлое, убирая человека из численности того
         * дня, когда он работал.
         */
        Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        Route::post('users/{user}/restore', [UserController::class, 'restore'])->name('users.restore');
    });

    /*
     * Ручные теги.
     *
     * Своё право, а не право на людей: заводить ярлыки и раздавать доступ —
     * разные работы, и делают их разные люди. Кадровик правит справочник и
     * вешает теги, не получая при этом власти над учётными записями.
     */
    Route::middleware('can:'.Permission::ManageStaffTags->value)->group(function (): void {
        Route::post('staff-tags', [StaffTagController::class, 'store'])->name('staff-tags.store');
        Route::put('staff-tags/{tag}', [StaffTagController::class, 'update'])->name('staff-tags.update');
        Route::delete('staff-tags/{tag}', [StaffTagController::class, 'destroy'])->name('staff-tags.destroy');

        // Теги на одном человеке — отдельным адресом: их вешают по ходу
        // разговора, а не отправкой всей карточки.
        Route::put('users/{user}/tags', [UserStaffTagController::class, 'update'])->name('users.tags.update');
    });
});

/*
 * Достижения — значки, которые шаги адаптации раздают сами.
 *
 * Каталог читает всякий, кто вошёл: значок стоит в профиле коллеги и в этапе
 * маршрута, и без названий оба стали бы набором номеров. Правит его своё
 * право — заводить значки и строить по ним маршруты делают разные люди.
 *
 * Выдачи и отзыва здесь нет: достижение зарабатывают закрытым шагом, а
 * выдаёт его пересчёт маршрута (AwardStageAchievements).
 */
Route::middleware(['auth:sanctum', EnsureEmployed::class])->prefix('achievements')->as('achievements.')->group(function (): void {
    Route::get('/', [AchievementController::class, 'index'])->name('index');

    Route::middleware('can:'.Permission::ManageAchievements->value)->group(function (): void {
        Route::post('/', [AchievementController::class, 'store'])->name('store');

        // Возвращение спрятанного — прежде `{achievement}`: привязка модели
        // мягко удалённого не находит, и адрес должен идти своим путём.
        Route::post('{achievement}/restore', [AchievementController::class, 'restore'])->name('restore');

        Route::put('{achievement}', [AchievementController::class, 'update'])->name('update');
        Route::delete('{achievement}', [AchievementController::class, 'destroy'])->name('destroy');

        // Картинка — отдельным адресом, как аватарка: файл едет формой, а
        // название с описанием обычным JSON.
        Route::post('{achievement}/image', [AchievementController::class, 'storeImage'])->name('image.store');
        Route::delete('{achievement}/image', [AchievementController::class, 'destroyImage'])->name('image.destroy');
    });
});

/*
 * Аналитика обучения — своя, отдельно от продажной.
 *
 * Право другое, и намеренно: продажи смотрит тот, кому доверены деньги, а
 * прохождение курсов — тот, кому доверено обучение. И читает она свою базу, а
 * не ClickHouse: витрина продаж об уроках ничего не знает.
 */
Route::middleware([
    'auth:sanctum',
    EnsureEmployed::class,
    'can:'.Permission::ManageEnrollments->value,
])->group(function (): void {
    Route::get('analytics/learning', [AnalyticsLearningController::class, '__invoke'])
        ->name('analytics.learning');

    // Люди за цифрой — отдельным адресом: это персональные данные, и присылать
    // их всякому, кто открыл сводку, незачем.
    Route::get('analytics/learning/people', [AnalyticsLearningController::class, 'people'])
        ->name('analytics.learning.people');

    // Кто и как прошёл один тест — раскрывается у одной строки отчёта.
    Route::get('analytics/learning/quizzes/{quiz}', [AnalyticsLearningController::class, 'results'])
        ->name('analytics.learning.quiz');

    // Результаты одного опроса: сводка ответов и список прошедших. Тем же
    // правом и по той же причине, что и состав проверки.
    Route::get('analytics/learning/surveys', [AnalyticsLearningController::class, 'surveys'])
        ->name('analytics.learning.surveys');
    Route::get('analytics/learning/surveys/{survey}', [AnalyticsLearningController::class, 'surveyResults'])
        ->name('analytics.learning.survey');
});

/*
 * Аналитика штата: движение персонала.
 *
 * Права на маршруте нет намеренно, хотя обычно оно тут стоит: прав два — на всю
 * компанию и на своё направление, — и проверка «хоть одно из двух» в строке
 * маршрута читалась бы хуже, чем в контроллере, где рядом же считается и
 * область видимости. Пускает и отмеряет одно место — StaffScope.
 */
Route::middleware(['auth:sanctum', EnsureEmployed::class])->group(function (): void {
    Route::get('analytics/staff', StaffController::class)->name('analytics.staff');
    Route::get('analytics/staff/dismissals', [\App\Http\Controllers\Api\Analytics\StaffDismissalController::class, 'show'])->name('analytics.staff.dismissals');
    Route::get('analytics/staff/dismissals/rehire', [\App\Http\Controllers\Api\Analytics\StaffDismissalController::class, 'recommended'])->name('analytics.staff.dismissals.rehire');
    Route::put('analytics/staff/dismissals', [\App\Http\Controllers\Api\Analytics\StaffDismissalController::class, 'update'])->name('analytics.staff.dismissals.update');

    // Люди за цифрой — отдельным адресом: это персональные данные, и присылать
    // их всякому, кто открыл сводку, незачем.
    Route::get('analytics/staff/people', [StaffController::class, 'people'])
        ->name('analytics.staff.people');

    // Выгрузка файлом. Тот же срез и та же область видимости, что на экране, —
    // и запись в журнале на каждую.
    Route::get('analytics/staff/export', StaffExportController::class)
        ->name('analytics.staff.export');

    // Сам журнал — тому, кто отвечает за компанию целиком.
    Route::get('analytics/staff/exports', [StaffExportController::class, 'journal'])
        ->name('analytics.staff.exports');

    // Ссылки наружу: выдать, посмотреть выданные, отозвать.
    Route::get('analytics/staff/links', [StaffLinkController::class, 'index'])
        ->name('analytics.staff.links.index');
    Route::post('analytics/staff/links', [StaffLinkController::class, 'store'])
        ->name('analytics.staff.links.store');
    Route::delete('analytics/staff/links/{link}', [StaffLinkController::class, 'destroy'])
        ->name('analytics.staff.links.destroy');
});

/*
 * Отчёт по токену — без входа.
 *
 * Единственный открытый адрес приложения, и оттого с ограничением по частоте:
 * токен угадывают перебором, и перебор должен упираться в отказ раньше, чем во
 * что-либо ещё. Фамилий здесь нет ни в каком виде — см.
 * SharedStaffReportController.
 */
Route::get('shared/staff-report/{token}', SharedStaffReportController::class)
    ->middleware('throttle:30,1')
    ->whereAlphaNumeric('token')
    ->name('shared.staff-report');

/*
 * Уведомления на устройство.
 *
 * Прав здесь нет: человек распоряжается своим телефоном. Чужую подписку не
 * тронуть — и запись, и удаление идут по вошедшему.
 */
Route::middleware(['auth:sanctum', EnsureEmployed::class])->prefix('push')->as('push.')->group(function (): void {
    Route::get('subscription', [PushSubscriptionController::class, 'show'])->name('show');
    Route::post('subscription', [PushSubscriptionController::class, 'store'])->name('store');
    Route::delete('subscription', [PushSubscriptionController::class, 'destroy'])->name('destroy');

    /*
     * Рассылки. Отправляет администратор: телефон звонит у всей компании, и
     * права, отмеченного галочкой, для такого мало.
     */
    Route::middleware(EnsureAdministrator::class)->group(function (): void {
        Route::get('broadcasts', [BroadcastController::class, 'index'])->name('broadcasts.index');
        Route::post('broadcasts', [BroadcastController::class, 'store'])->name('broadcasts.store');
    });
});

/*
 * Структура компании.
 *
 * Дерево отделов читает всякий, кто вошёл: узнать, кто чем занимается и к кому
 * идти с вопросом, — не привилегия, и права здесь ни при чём (решение
 * пользователя 2026-08-30). Рисуют структуру двое — администратор и
 * суперадминистратор, и это про должность, а не про отмеченное право, потому
 * EnsureAdministrator, а не `can:`.
 */
Route::middleware(['auth:sanctum', EnsureEmployed::class])->prefix('structure')->as('structure.')->group(function (): void {
    Route::get('/', [DepartmentController::class, 'index'])->name('index');
    Route::get('departments/{department}/people', [DepartmentMemberController::class, 'index'])->name('people.index');

    Route::middleware(EnsureAdministrator::class)->group(function (): void {
        // Раньше `departments/{department}`, иначе «people» уедет в подстановку.
        Route::get('people', [DepartmentMemberController::class, 'candidates'])->name('people.candidates');

        Route::post('departments', [DepartmentController::class, 'store'])->name('departments.store');
        Route::put('departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');

        // Перетаскивание карточки — своё решение и свой адрес: переименование
        // и перенос приходят с разных концов интерфейса.
        Route::put('departments/{department}/position', [DepartmentController::class, 'move'])->name('departments.move');
        Route::delete('departments/{department}', [DepartmentController::class, 'destroy'])->name('departments.destroy');

        Route::post('departments/{department}/people', [DepartmentMemberController::class, 'store'])->name('people.store');
        Route::put('departments/{department}/people/{user}', [DepartmentMemberController::class, 'update'])->name('people.update');
        Route::delete('departments/{department}/people/{user}', [DepartmentMemberController::class, 'destroy'])->name('people.destroy');
    });
});

/*
 * Группы сотрудников — списки людей, собранные вручную.
 *
 * Читает их всякий, кто вошёл, как и структуру: название группы не тайна, а без
 * него не выбрать адресата новости тому, кто её ведёт. Заводит и правит
 * администратор — группой адресуют рассылку на телефоны, и права, отмеченного
 * галочкой, для такого мало. Кандидатов в состав ищут там же, где кандидатов в
 * отдел: `structure.people.candidates`.
 */
Route::middleware(['auth:sanctum', EnsureEmployed::class])->prefix('groups')->as('groups.')->group(function (): void {
    Route::get('/', [GroupController::class, 'index'])->name('index');
    Route::get('{group}', [GroupController::class, 'show'])->name('show');

    Route::middleware(EnsureAdministrator::class)->group(function (): void {
        Route::post('/', [GroupController::class, 'store'])->name('store');
        Route::put('{group}', [GroupController::class, 'update'])->name('update');
        Route::delete('{group}', [GroupController::class, 'destroy'])->name('destroy');

        // Состав — своё решение и свой адрес: название правят в одном месте
        // интерфейса, людей набирают в другом.
        Route::post('{group}/people', [GroupMemberController::class, 'store'])->name('people.store');
        Route::delete('{group}/people/{user}', [GroupMemberController::class, 'destroy'])->name('people.destroy');
    });
});

/*
 * Мессенджер сотрудников.
 *
 * Открыт всякому, кто вошёл: написать коллеге — не то же, что читать базу
 * знаний, и права здесь ни при чём. Закрыта только чужая переписка, и закрыта
 * наглухо — политикой, а не маршрутом.
 */
Route::middleware(['auth:sanctum', EnsureEmployed::class])->prefix('chat')->as('chat.')->group(function (): void {
    Route::get('conversations', [ConversationController::class, 'index'])->name('conversations.index');
    Route::post('conversations', [ConversationController::class, 'store'])->name('conversations.store');
    Route::get('conversations/{conversation}', [ConversationController::class, 'show'])->name('conversations.show');
    Route::put('conversations/{conversation}', [ConversationController::class, 'update'])->name('conversations.update');

    // Удаление: «у себя» убирает переписку из своего списка, «у всех» стирает
    // разговор целиком. Что именно — говорит `scope` в теле запроса.
    Route::delete('conversations/{conversation}', [ConversationController::class, 'destroy'])
        ->name('conversations.destroy');

    Route::post('conversations/{conversation}/read', [ConversationController::class, 'read'])
        ->name('conversations.read');
    Route::post('conversations/{conversation}/leave', [ConversationController::class, 'leave'])
        ->name('conversations.leave');

    // Личные отметки на разговоре: приглушить звук, поднять наверх списка.
    // Обе ставятся и снимаются одной точкой — что именно, говорит тело запроса.
    Route::post('conversations/{conversation}/mute', [ConversationMarkController::class, 'mute'])
        ->name('conversations.mute');
    Route::post('conversations/{conversation}/pin', [ConversationMarkController::class, 'pin'])
        ->name('conversations.pin');

    Route::get('conversations/{conversation}/messages', [MessageController::class, 'index'])
        ->name('messages.index');
    Route::post('conversations/{conversation}/messages', [MessageController::class, 'store'])
        ->name('messages.store');

    // Удаление выделенного. Стоит выше поштучного: иначе «messages» из адреса
    // попадает в {message} и разбирается как номер.
    Route::delete('conversations/{conversation}/messages', [MessageController::class, 'destroyMany'])
        ->name('messages.destroy-many');

    Route::patch('conversations/{conversation}/messages/{message}', [MessageController::class, 'update'])
        ->name('messages.update');
    Route::delete('conversations/{conversation}/messages/{message}', [MessageController::class, 'destroy'])
        ->name('messages.destroy');

    // Отклик: поставить, сменить и снять — одним обращением, потому что для
    // человека это одно нажатие по знаку.
    Route::post('conversations/{conversation}/messages/{message}/reactions', [ReactionController::class, 'store'])
        ->name('messages.react');

    Route::post('conversations/{conversation}/messages/{message}/pin', [PinnedMessageController::class, 'store'])
        ->name('messages.pin');
    Route::delete('conversations/{conversation}/messages/{message}/pin', [PinnedMessageController::class, 'destroy'])
        ->name('messages.unpin');

    // Пересылка: берут отсюда, кладут в переписку из тела запроса.
    Route::post('conversations/{conversation}/forward', [ForwardController::class, 'store'])
        ->name('messages.forward');

    // Поиск по сказанному: в этой переписке и во всех своих сразу.
    Route::get('conversations/{conversation}/search', [MessageSearchController::class, 'inConversation'])
        ->name('messages.search');
    Route::get('search', [MessageSearchController::class, 'everywhere'])->name('search');

    Route::post('conversations/{conversation}/participants', [ParticipantController::class, 'store'])
        ->name('participants.store');
    Route::delete('conversations/{conversation}/participants/{user}', [ParticipantController::class, 'destroy'])
        ->name('participants.destroy');

    // Счётчик для навигации: спрашивается один раз при входе, дальше его
    // поддерживает сокет.
    Route::get('unread', [ConversationController::class, 'unreadTotal'])->name('unread');

    Route::get('contacts', [ContactController::class, 'index'])->name('contacts');

    // Карточка материала, с которого собираются написать: экран показывает её
    // над полем ввода, а к отправленной реплике ту же карточку ставит сервер.
    Route::get('about', [MaterialCardController::class, 'show'])->name('about');

    // Карточка ссылки, сказанной в переписке. Спрашивается по мере показа
    // реплик и кэшируется на сутки — в самом сообщении её нет.
    Route::get('link-preview', [LinkPreviewController::class, 'show'])->name('link-preview');
});

// The screen account can read only the sanitized TV projection, not normal reports.
Route::get('analytics/race/tv', TvBoardController::class)
    ->middleware(['auth:sanctum', EnsureEmployed::class])
    ->name('analytics.race.tv');

// Единственное содержимое, доступное после нового увольнения.
Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('exit-survey', [ExitSurveyController::class, 'show'])->name('exit-survey.show');
    Route::post('exit-survey', [ExitSurveyController::class, 'store'])->middleware('throttle:10,1')->name('exit-survey.store');
});
Route::middleware(['auth:sanctum', EnsureEmployed::class, 'can:'.Permission::ManageUsers->value])
    ->prefix('analytics/exit-surveys')->as('analytics.exit-surveys.')->group(function (): void {
        Route::get('', [App\Http\Controllers\Api\Analytics\ExitSurveyController::class, 'index'])->name('index');
        Route::get('{survey}', [App\Http\Controllers\Api\Analytics\ExitSurveyController::class, 'show'])->name('show');
    });

// Программа рекомендаций: личная история открыта сотруднику, HR-доступ проверяет контроллер.
Route::middleware(['auth:sanctum', EnsureEmployed::class])->prefix('referrals')->as('referrals.')->group(function (): void {
    $controller = \App\Http\Controllers\Api\ReferralController::class;
    Route::get('mine', [$controller, 'mine'])->name('mine');
    Route::get('options', [$controller, 'options'])->name('options');
    Route::get('settings', [$controller, 'settings'])->name('settings');
    Route::put('settings', [$controller, 'saveSettings'])->name('settings.update');
    Route::get('employees/{user}', [$controller, 'forEmployee'])->name('employee');
    Route::post('employees/{user}', [$controller, 'register'])->name('register');
    Route::get('/', [$controller, 'index'])->name('index');
    Route::put('{referral}/payment', [$controller, 'pay'])->name('pay');
    Route::post('{referral}/cancellation', [$controller, 'cancel'])->name('cancel');
});

Route::middleware(['auth:sanctum', EnsureEmployed::class])->prefix('suggestions')->as('suggestions.')->group(function (): void {
    $controller = \App\Http\Controllers\Api\SuggestionController::class;
    Route::get('summary', [$controller, 'summary'])->name('summary');
    Route::get('inbox', [$controller, 'inbox'])->name('inbox');
    Route::get('/', [$controller, 'index'])->name('index');
    Route::post('/', [$controller, 'store'])->name('store');
    Route::get('{suggestion}', [$controller, 'show'])->name('show');
    Route::post('{suggestion}/review', [$controller, 'review'])->name('review');
});
