<?php

namespace App\Admin\Controllers;

use App\Services\Data\CoverageService;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * 数据覆盖率与质量管理页面。
 *
 * 只展示真实库内统计，不提供任何“估算分”或虚构平均值。
 */
class CoverageController extends AdminController
{
    public function index()
    {
        $report = app(CoverageService::class)->globalReport();

        $page = $this->basePage()->body([
            amis()->Alert()->level('info')->showIcon(false)->body(
                '覆盖率完全基于当前数据库真实记录：年份覆盖、地区分布、主题分布与字段完整率均不包含未导入或未核验的数据。'
            ),
            amis()->Grid()->columns([
                amis()->Panel()->title('事件总数')->body((string) $report['totals']['events']),
                amis()->Panel()->title('有事件年份')->body(
                    $report['year_coverage']['years_with_events'] . ' / ' . $report['year_coverage']['years_in_range']
                ),
                amis()->Panel()->title('原始记录')->body((string) $report['totals']['raw_records']),
                amis()->Panel()->title('导入运行')->body((string) $report['totals']['import_runs']),
            ]),
            amis()->Panel()->title('完整覆盖率报告（JSON）')->body([
                amis()->Json()->value($report)->height(640),
            ]),
        ]);

        return $this->response()->success($page);
    }
}
