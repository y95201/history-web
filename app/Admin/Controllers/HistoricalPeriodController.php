<?php

namespace App\Admin\Controllers;

use App\Services\Admin\HistoricalPeriodService;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * 历史时期
 *
 * @property HistoricalPeriodService $service
 */
class HistoricalPeriodController extends AdminController
{
	protected string $serviceName = HistoricalPeriodService::class;

	public function list()
	{
		$crud = $this->baseCRUD()
			->filterTogglable(false)
			->columns([
				amis()->TableColumn('id', 'ID')->sortable(),
				amis()->TableColumn('description', '时期简介'),
				amis()->TableColumn('end_year', '结束年份')->sortable(),
				amis()->TableColumn('external_id', '稳定导入键'),
				amis()->TableColumn('name', '时期名称：如古典时代、中世纪、文艺复兴'),
				amis()->TableColumn('name_en', '英文名称'),
				amis()->TableColumn('sort_order', 'SortOrder'),
				amis()->TableColumn('start_year', '开始年份（负数=公元前）')->sortable(),
				amis()->TableColumn('status', '0=下线 1=发布'),
				amis()->TableColumn('created_at', admin_trans('admin.created_at'))->type('datetime')->sortable(),
				amis()->TableColumn('updated_at', admin_trans('admin.updated_at'))->type('datetime')->sortable(),
				$this->rowActions('page')
			]);

		return $this->baseList($crud);
	}

	public function form($isEdit = false)
	{
		return $this->baseForm(true)->body([
			amis()->TextControl('description', '时期简介'),
			amis()->TextControl('end_year', '结束年份'),
			amis()->TextControl('external_id', '稳定导入键'),
			amis()->TextControl('name', '时期名称：如古典时代、中世纪、文艺复兴'),
			amis()->TextControl('name_en', '英文名称'),
			amis()->TextControl('sort_order', 'SortOrder'),
			amis()->TextControl('start_year', '开始年份（负数=公元前）'),
			amis()->TextControl('status', '0=下线 1=发布'),
		]);
	}

	public function detail()
	{
		return $this->baseDetail()->body([
			amis()->TextControl('id', 'ID')->static(),
			amis()->TextControl('description', '时期简介')->static(),
			amis()->TextControl('end_year', '结束年份')->static(),
			amis()->TextControl('external_id', '稳定导入键')->static(),
			amis()->TextControl('name', '时期名称：如古典时代、中世纪、文艺复兴')->static(),
			amis()->TextControl('name_en', '英文名称')->static(),
			amis()->TextControl('sort_order', 'SortOrder')->static(),
			amis()->TextControl('start_year', '开始年份（负数=公元前）')->static(),
			amis()->TextControl('status', '0=下线 1=发布')->static(),
			amis()->TextControl('created_at', admin_trans('admin.created_at'))->static(),
			amis()->TextControl('updated_at', admin_trans('admin.updated_at'))->static(),
		]);
	}
}