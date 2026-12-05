<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\HistoryApiController;
use App\Http\Controllers\Api\KnowledgeApiController;

/*
|--------------------------------------------------------------------------
| Public History API Routes
|--------------------------------------------------------------------------
|
| 公开的历史数据 API，供前端 Vue 应用消费
| 统一返回格式：{ code, message, data }
|
*/

Route::controller(HistoryApiController::class)->prefix('history')->group(function () {
    // ============ 历史时期 ============
    Route::get('/periods', 'periods')->name('api.periods');
    Route::get('/periods/year/{year}', 'periodByYear')->name('api.periods.by-year');

    // ============ 可用年份 ============
    Route::get('/years', 'availableYears')->name('api.years');

    // ============ 数据源与覆盖率 ============
    Route::get('/sources', 'dataSources')->name('api.sources');
    Route::get('/coverage', 'coverage')->name('api.coverage');
    Route::get('/explore', 'explore')->name('api.explore');

    // ============ 历史事件 ============
    Route::get('/events', 'events')->name('api.events.index');
    Route::get('/events/{id}', 'eventDetail')->name('api.events.show');
    Route::get('/events/{id}/relations', 'eventRelations')->name('api.events.relations');

    // ============ 地区 ============
    Route::get('/regions', 'regions')->name('api.regions.index');
    Route::get('/regions/{id}', 'regionDetail')->name('api.regions.show');

    // ============ 历史人物 ============
    Route::get('/people', 'people')->name('api.people.index');
    Route::get('/people/{id}', 'personDetail')->name('api.people.show');
    Route::get('/people/{id}/relations', 'personRelations')->name('api.people.relations');

    // ============ 历史地点 ============
    Route::get('/places/{id}', 'placeDetail')->name('api.places.show');

    // ============ 历史作品 ============
    Route::get('/works/{id}', 'workDetail')->name('api.works.show');

    // ============ 搜索 ============
    Route::get('/search', 'search')->name('api.search');

    // ============ 历史区域（带时间版本 + GeoJSON）============
    Route::get('/historical-regions', 'historicalRegions')->name('api.historical-regions.index');
    Route::get('/historical-regions/{id}', 'historicalRegionDetail')->name('api.historical-regions.show');

    // ============ 文明 ============
    Route::get('/civilizations', 'civilizations')->name('api.civilizations.index');
    Route::get('/civilizations/{id}', 'civilizationDetail')->name('api.civilizations.show');

    // ============ 政权 ============
    Route::get('/political-entities', 'politicalEntities')->name('api.political-entities.index');
    Route::get('/political-entities/{id}', 'politicalEntityDetail')->name('api.political-entities.show');

    // ============ 历史路线 ============
    Route::get('/routes', [\App\Http\Controllers\Api\RouteApiController::class, 'index'])->name('api.routes.index');
    Route::get('/routes/{id}', [\App\Http\Controllers\Api\RouteApiController::class, 'show'])->name('api.routes.show');
    Route::get('/routes/{id}/stops', [\App\Http\Controllers\Api\RouteApiController::class, 'stops'])->name('api.routes.stops');
    Route::get('/routes/{id}/people', [\App\Http\Controllers\Api\RouteApiController::class, 'people'])->name('api.routes.people');
    Route::get('/people/{id}/routes', [\App\Http\Controllers\Api\RouteApiController::class, 'personRoutes'])->name('api.people.routes');
});

/*
|--------------------------------------------------------------------------
| 知识关系 / 知识图谱 API
|--------------------------------------------------------------------------
*/
Route::controller(KnowledgeApiController::class)->prefix('knowledge')->group(function () {
    Route::get('/meta', 'meta')->name('api.knowledge.meta');

    // 实体详情 + 直接关系（分组）
    Route::get('/entity/{type}/{id}', 'entity')->name('api.knowledge.entity');

    // 知识图谱（中心节点 + 邻居，支持 depth / limit / types / year）
    Route::get('/graph/{type}/{id}', 'graph')->name('api.knowledge.graph');

    // 原始关系列表
    Route::get('/relations', 'relations')->name('api.knowledge.relations');

    // 实体列表
    Route::get('/people', 'people')->name('api.knowledge.people');
    Route::get('/places', 'places')->name('api.knowledge.places');
    Route::get('/works', 'works')->name('api.knowledge.works');
});
