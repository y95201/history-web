<?php

use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;

Route::get('/admin', fn() => \Slowlyo\OwlAdmin\Admin::view());

Route::group([
    'domain'     => config('admin.route.domain'),
    'prefix'     => config('admin.route.prefix'),
    'middleware' => config('admin.route.middleware'),
], function (Router $router) {
    // 仪表盘
    $router->resource('dashboard', \App\Admin\Controllers\HomeController::class);
    $router->resource('system/settings', \App\Admin\Controllers\SettingController::class);

    // ============ 历史数据管理 ============

    // 历史时期
    $router->resource('history/periods', \App\Admin\Controllers\HistoricalPeriodController::class);

    // 历史事件（核心）
    $router->resource('history/events', \App\Admin\Controllers\HistoricalEventController::class);

    // 历史人物
    $router->resource('history/people', \App\Admin\Controllers\HistoricalPersonController::class);

    // 历史地点
    $router->resource('history/places', \App\Admin\Controllers\HistoricalPlaceController::class);

    // 历史作品
    $router->resource('history/works', \App\Admin\Controllers\HistoricalWorkController::class);

    // 知识关系（人物/地点/作品/事件之间的关联）
    $router->resource('history/knowledge-relations', \App\Admin\Controllers\KnowledgeRelationController::class);

    // 历史路线
    $router->resource('history/routes', \App\Admin\Controllers\HistoricalRouteController::class);

    // 历史路线节点
    $router->resource('history/route-stops', \App\Admin\Controllers\HistoricalRouteStopController::class);

    // ============ 数据源与数据治理 ============

    // 数据源目录（授权、覆盖范围、接入状态）
    $router->resource('data/sources', \App\Admin\Controllers\DataSourceController::class);

    // 采集/导入运行日志
    $router->resource('data/import-runs', \App\Admin\Controllers\ImportRunController::class);

    // 原始记录层（只读）
    $router->resource('data/raw-records', \App\Admin\Controllers\RawRecordController::class);

    // 待合并实体审核队列
    $router->resource('data/merge-candidates', \App\Admin\Controllers\MergeCandidateController::class);

    // 数据覆盖率与质量管理
    $router->get('data/coverage', [\App\Admin\Controllers\CoverageController::class, 'index']);

    // 轻量数据任务入口（同步目录、快照、去重扫描）
    $router->get('data/tasks', [\App\Admin\Controllers\DataTaskController::class, 'index']);
    $router->post('data/tasks/{task}', [\App\Admin\Controllers\DataTaskController::class, 'run']);
});
