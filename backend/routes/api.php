<?php

use App\Http\Controllers\AuditExportController;
use App\Http\Controllers\ClientPortalController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\GitHubAccountController;
use App\Http\Controllers\GatewayPaymentController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\MilestoneReviewController;
use App\Http\Controllers\PendingCompensationController;
use App\Http\Controllers\ProjectBudgetComparisonController;
use App\Http\Controllers\ProjectBudgetVersionController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectCompensationController;
use App\Http\Controllers\ProjectDashboardController;
use App\Http\Controllers\ProjectDetailsController;
use App\Http\Controllers\ProjectEconomicsController;
use App\Http\Controllers\ProjectMessageController;
use App\Http\Controllers\ProjectMilestoneController;
use App\Http\Controllers\ProjectMovementController;
use App\Http\Controllers\ProjectRepositoryController;
use App\Http\Controllers\ProjectRequestController;
use App\Http\Controllers\ProjectSourceController;
use App\Http\Controllers\ProjectTeamController;
use App\Http\Controllers\QuoteEstimateController;
use App\Http\Controllers\ReferenceController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\RepositoryPickerController;
use App\Http\Controllers\RepositoryProposalController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\RequireRole;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json(['status' => 'ok', 'service' => 'TrazaCost API']));

Route::post('/webhooks/stripe', StripeWebhookController::class)->middleware('throttle:180,1');

Route::middleware('web')->group(function (): void {
    Route::middleware(['auth', RequireRole::class.':cliente,gestor,administrador,colaborador,usuario'])->group(function (): void {
        Route::prefix('{scope}/{id}/references')->where(['scope' => 'requests|projects', 'id' => '[1-9][0-9]*'])->group(function (): void {
            Route::get('/', [ReferenceController::class, 'index']);
            Route::post('/', [ReferenceController::class, 'store'])->middleware([RequireRole::class.':cliente', 'throttle:15,1']);
            Route::get('/{file}', [ReferenceController::class, 'file'])->whereNumber('file');
        });
        Route::get('/requests', [ProjectRequestController::class, 'index']);
        Route::middleware(RequireRole::class.':cliente,administrador,gestor')->group(function (): void {
            Route::get('/requests/{id}/payments', [GatewayPaymentController::class, 'quote'])->whereNumber('id');
            Route::post('/requests/{id}/payments', [GatewayPaymentController::class, 'checkout'])->whereNumber('id')
                ->middleware([RequireRole::class.':cliente', 'throttle:8,1']);
        });
        Route::middleware([RequireRole::class.':cliente', 'throttle:15,1'])->group(function (): void {
            Route::post('/requests/automatic/preview', [\App\Http\Controllers\InstantRequestController::class, 'formalPreview']);
            Route::post('/requests/automatic/confirm', [\App\Http\Controllers\InstantRequestController::class, 'confirm']);
            Route::post('/requests/instant/preview', [\App\Http\Controllers\InstantRequestController::class, 'preview']);
            Route::post('/requests/instant/accept', [\App\Http\Controllers\InstantRequestController::class, 'accept']);
            Route::post('/requests/{id}/simulate-payment', [\App\Http\Controllers\InstantRequestController::class, 'simulate'])->whereNumber('id');
        });
        Route::post('/requests', [ProjectRequestController::class, 'store'])->middleware(RequireRole::class.':cliente');
        Route::post('/requests/{id}/trial-team/{step}', \App\Http\Controllers\TrialTeamController::class)
            ->middleware(RequireRole::class.':administrador,gestor')->whereNumber('id')->whereIn('step', ['manager', 'team', 'start']);
        Route::post('/requests/{id}/{step}', [ProjectRequestController::class, 'transition'])
            ->whereNumber('id')->whereIn('step', ['review', 'quote', 'publish', 'respond', 'deliver-manager', 'assign', 'start', 'renew']);
    });

    Route::get('/session', [SessionController::class, 'show']);
    Route::post('/session', [SessionController::class, 'store'])->middleware('throttle:8,1');
    Route::post('/register', RegistrationController::class)->middleware('throttle:5,1');
    Route::delete('/session', [SessionController::class, 'destroy']);
    Route::get('/github/callback', [GitHubAccountController::class, 'callback'])->middleware('throttle:15,1');
    Route::middleware(['auth', RequireRole::class.':administrador,gestor,colaborador,usuario'])->group(function (): void {
        Route::post('/github/connect', [GitHubAccountController::class, 'start'])->middleware('throttle:8,1');
        Route::get('/github/repositories', [RepositoryPickerController::class, 'index'])->middleware('throttle:30,1');
        Route::delete('/github/connection', [GitHubAccountController::class, 'disconnect']);
    });

    Route::middleware(['auth', RequireRole::class.':cliente,colaborador,usuario'])->group(function (): void {
        Route::get('/portal/projects', ClientPortalController::class);
        Route::get('/portal/projects/{project}', [ProjectDetailsController::class, 'client'])->whereNumber('project');
        Route::get('/portal/projects/{project}/repository', [ProjectRepositoryController::class, 'show']);
        Route::get('/portal/projects/{project}/repository/commits', [ProjectRepositoryController::class, 'commits'])->middleware('throttle:30,1');
        Route::get('/portal/projects/{project}/repository/source', ProjectSourceController::class)->middleware('throttle:60,1');
    });
    Route::middleware(['auth', RequireRole::class.':cliente,colaborador,usuario'])->group(function (): void {
        Route::get('/portal/projects/{project}/messages', [ProjectMessageController::class, 'index'])->whereNumber('project');
        Route::post('/portal/projects/{project}/messages', [ProjectMessageController::class, 'store'])->whereNumber('project')->middleware('throttle:30,1');
    });
    Route::middleware(['auth', RequireRole::class.':colaborador,usuario'])->group(function (): void {
        Route::get('/portal/pending-compensations', PendingCompensationController::class);
        Route::get('/portal/projects/{project}/my-pay', [ProjectCompensationController::class, 'mine'])->whereNumber('project');
        Route::post('/portal/projects/{project}/repository/pick', [RepositoryPickerController::class, 'select'])->middleware('throttle:10,1');
        Route::post('/portal/projects/{project}/milestones', [ProjectMilestoneController::class, 'save']);
        Route::patch('/portal/projects/{project}/milestones/{milestone}', [ProjectMilestoneController::class, 'save'])->whereNumber('milestone');
    });

    Route::get('/portal/projects/{project}/gateway-payments', [GatewayPaymentController::class, 'project'])
        ->middleware(['auth', RequireRole::class.':cliente'])->whereNumber('project');

    Route::middleware(['auth', RequireRole::class.':administrador,gestor,auditor'])->group(function (): void {
        Route::get('/projects/{project}/gateway-payments', [GatewayPaymentController::class, 'project'])->whereNumber('project');
        Route::get('/audit/projects', [ProjectDetailsController::class, 'projects']);
        Route::get('/audit/projects/{project}', [ProjectDetailsController::class, 'audit'])->whereNumber('project');
        Route::get('/audit/projects/{project}/export/{format}', AuditExportController::class)
            ->whereNumber('project')->whereIn('format', ['csv', 'pdf'])->middleware('throttle:15,1');
    });

    Route::middleware(['auth', RequireRole::class.':administrador,gestor'])->group(function (): void {
        Route::apiResource('customers', CustomerController::class)->except(['destroy']);
        Route::apiResource('projects', ProjectController::class)->except(['destroy']);
        Route::get('/project-overview', ProjectDashboardController::class);
        Route::get('/calendar', [ProjectDashboardController::class, 'calendar']);
        Route::put('/projects/{project}/plan', [ProjectEconomicsController::class, 'plan']);
        Route::put('/projects/{project}/rates/{member}', [ProjectEconomicsController::class, 'rate'])->whereNumber('member');
        Route::get('/projects/{project}/details', [ProjectDetailsController::class, 'show']);
        Route::get('/projects/{project}/budget-versions', [ProjectBudgetVersionController::class, 'index']);
        Route::get('/projects/{project}/budget-versions/{budgetVersion}', [ProjectBudgetVersionController::class, 'show'])
            ->whereNumber('budgetVersion');
        Route::post('/projects/{project}/budget-versions', [ProjectBudgetVersionController::class, 'store'])
            ->middleware('throttle:20,1');
        Route::get('/projects/{project}/budget-versions/{budgetVersion}/comparison.csv', ProjectBudgetComparisonController::class)
            ->whereNumber('budgetVersion')->middleware('throttle:20,1');
        Route::get('/projects/{project}/repository', [ProjectRepositoryController::class, 'show']);
        Route::post('/projects/{project}/repository/pick', [RepositoryPickerController::class, 'select'])->middleware('throttle:10,1');
        Route::get('/projects/{project}/repository/proposals', [RepositoryProposalController::class, 'index']);
        Route::post('/projects/{project}/repository/proposals/{proposal}', [RepositoryProposalController::class, 'accept'])->whereNumber('proposal');
        Route::get('/projects/{project}/repository/commits', [ProjectRepositoryController::class, 'commits'])->middleware('throttle:30,1');
        Route::put('/projects/{project}/repository', [ProjectRepositoryController::class, 'update'])->middleware('throttle:8,1');
        Route::get('/projects/{project}/repository/source', ProjectSourceController::class)->middleware('throttle:60,1');
        Route::get('/projects/{project}/messages', [ProjectMessageController::class, 'index'])->whereNumber('project');
        Route::post('/projects/{project}/messages', [ProjectMessageController::class, 'store'])->whereNumber('project')->middleware('throttle:30,1');
        Route::post('/projects/{project}/gateway-payments/{payment}/reconcile', [GatewayPaymentController::class, 'reconcile'])
            ->whereNumber(['project', 'payment'])->middleware('throttle:15,1');
        Route::post('/projects/{project}/movements', [ProjectMovementController::class, 'store']);
        Route::post('/projects/{project}/movements/{movement}/void', [ProjectMovementController::class, 'cancel'])->whereNumber('movement');
        Route::post('/projects/{project}/milestones/{milestone}/review', MilestoneReviewController::class)
            ->whereNumber('milestone');
        Route::post('/projects/{project}/milestones', [ProjectMilestoneController::class, 'save']);
        Route::patch('/projects/{project}/milestones/{milestone}', [ProjectMilestoneController::class, 'save'])->whereNumber('milestone');
    });

    Route::middleware(['auth', RequireRole::class.':administrador'])->group(function (): void {
        Route::post('/quote-estimate', QuoteEstimateController::class)->middleware('throttle:60,1');
        Route::apiResource('users', UserController::class)->only(['index', 'store']);
        Route::get('/projects/{project}/team-pay', [ProjectCompensationController::class, 'index'])->whereNumber('project');
        Route::put('/projects/{project}/team-pay/{member}', [ProjectCompensationController::class, 'save'])->whereNumber(['project', 'member']);
        Route::get('/projects/{project}/team', [ProjectTeamController::class, 'index']);
        Route::post('/projects/{project}/team', [ProjectTeamController::class, 'store']);
        Route::delete('/projects/{project}/team/{member}', [ProjectTeamController::class, 'destroy'])->whereNumber('member');
    });
});
