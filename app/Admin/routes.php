<?php

use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;

Route::get('/admin', fn() => \Slowlyo\OwlAdmin\Admin::view());

Route::group([
    'domain'     => config('admin.route.domain'),
    'prefix'     => config('admin.route.prefix'),
    'middleware' => config('admin.route.middleware'),
], function (Router $router) {
    // 仪表盘（OwlAdmin 原生）
    $router->resource('dashboard', \App\Admin\Controllers\HomeController::class);

    // 系统设置（OwlAdmin 原生）
    $router->resource('system/settings', \App\Admin\Controllers\SettingController::class);

    // ============================================================
    // 以下历史数据与数据治理路由已从 routes.php 移除，
    // 请在 OwlAdmin 菜单管理中手动添加，或按需自行注册。
    // 详细清单见项目根目录 AGENTS.md 或下方 README 注释。
    // ============================================================
});
