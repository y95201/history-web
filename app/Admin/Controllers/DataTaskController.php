<?php

namespace App\Admin\Controllers;

use Illuminate\Support\Facades\Artisan;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * 轻量数据任务入口。
 *
 * 只允许执行快速、可重复、无破坏性的维护任务。
 * GDELT / Wikidata 等大流量采集仍通过 CLI 执行，避免 HTTP 超时与重复请求。
 */
class DataTaskController extends AdminController
{
    public function index()
    {
        $page = $this->basePage()->body([
            amis()->Alert()->level('warning')->showIcon(false)->body(
                '大数据采集（GDELT、Wikidata）请使用 CLI：php artisan history:gdelt:import / history:wikidata:import。'
                . ' 本页只提供快速、幂等的维护任务。'
            ),
            amis()->Panel()->title('可执行任务')->body([
                amis()->Action()->label('同步数据源目录')
                    ->level('primary')->actionType('ajax')
                    ->api('post:admin-api/data/tasks/source-sync')
                    ->reload('window'),
                amis()->Action()->label('生成覆盖率快照')
                    ->level('info')->actionType('ajax')
                    ->api('post:admin-api/data/tasks/coverage-snapshot'),
                amis()->Action()->label('扫描重复实体')
                    ->level('warning')->actionType('ajax')
                    ->api('post:admin-api/data/tasks/dedupe-scan'),
            ]),
            amis()->Panel()->title('任务说明')->body(
                '这些任务均为幂等操作：重复执行不会删除历史数据，也不会生成重复记录。'
            ),
        ]);

        return $this->response()->success($page);
    }

    public function run(string $task)
    {
        $map = [
            'source-sync' => 'history:source:sync',
            'coverage-snapshot' => 'history:coverage:report --snapshot',
            'dedupe-scan' => 'history:dedupe:scan',
        ];

        if (!isset($map[$task])) {
            return $this->response()->fail('未知任务');
        }

        try {
            Artisan::call($map[$task]);
            $output = trim(Artisan::output());

            return $this->response()->success(['task' => $task, 'output' => $output]);
        } catch (\Throwable $e) {
            return $this->response()->fail('任务失败：' . $e->getMessage());
        }
    }
}
