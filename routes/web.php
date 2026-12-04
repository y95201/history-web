<?php

use Illuminate\Support\Facades\Route;

/*
| 前端 SPA（history-web，Vue + Vite）构建后复制到 public/。
| 所有非后端前缀的 GET 请求都返回 SPA 入口，由 vue-router 接管。
| 注意：包含 Closure 路由时不要执行 php artisan route:cache。
*/
Route::get('/{any?}', function () {
    $index = public_path('index.html');
    abort_unless(file_exists($index), 404, '前端未构建：请先构建 history-web 并复制 dist 到 public/');

    return response()->file($index, ['Content-Type' => 'text/html; charset=UTF-8']);
})->where('any', '^(?!api/|admin-api/|admin-assets/|admin$|admin/|storage/|build/|vendor/).*$');
