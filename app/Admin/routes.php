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
});
