<?php

namespace App\Admin\Controllers;

use App\Services\Admin\HistoricalEventService;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * 历史事件
 *
 * @property HistoricalEventService $service
 */
class HistoricalEventController extends AdminController
{
	protected string $serviceName = HistoricalEventService::class;

	public function list()
	{
		$crud = $this->baseCRUD()
			->filterTogglable(false)
			->headerToolbar([
				$this->createButton('dialog'),
				...$this->baseHeaderToolBar()
			])
			->columns([
				amis()->TableColumn('id', 'ID')->sortable(),
				amis()->TableColumn('background', '历史背景'),
				amis()->TableColumn('confidence_level', 'verified/probable/disputed/uncertain'),
				amis()->TableColumn('consequence', '历史影响'),
				amis()->TableColumn('controversy_note', '历史争议说明'),
				amis()->TableColumn('date_controversy', '时间争议说明'),
				amis()->TableColumn('detail', '详细内容'),
				amis()->TableColumn('end_day', 'EndDay')->sortable(),
				amis()->TableColumn('end_month', 'EndMonth')->sortable(),
				amis()->TableColumn('end_year', 'EndYear')->sortable(),
				amis()->TableColumn('event_type', 'politics/war/colonial_independence/international/economy/science/society_culture/disaster_health'),
				amis()->TableColumn('external_id', '稳定导入键'),
				amis()->TableColumn('importance', '重要性 1-5'),
				amis()->TableColumn('is_representative_location', '坐标是否为代表性位置'),
				amis()->TableColumn('latitude', 'Latitude'),
				amis()->TableColumn('location_name', '发生地点名称'),
				amis()->TableColumn('longitude', 'Longitude'),
				amis()->TableColumn('period_id', 'PeriodId'),
				amis()->TableColumn('place_id', '关联历史地点（无外键约束以避免循环依赖）'),
				amis()->TableColumn('political_entity_id', 'PoliticalEntityId'),
				amis()->TableColumn('sort_order', 'SortOrder'),
				amis()->TableColumn('start_day', '开始日 1-31')->sortable(),
				amis()->TableColumn('start_month', '开始月份 1-12')->sortable(),
				amis()->TableColumn('start_year', '开始年份（负数=公元前）')->sortable(),
				amis()->TableColumn('status', 'Status'),
				amis()->TableColumn('summary', '事件简介'),
				amis()->TableColumn('title', '事件标题'),
				amis()->TableColumn('title_en', 'TitleEn'),
				amis()->TableColumn('view_count', 'ViewCount')->sortable(),
				amis()->TableColumn('year_precision', '时间精度：exact/decade/century/approximate/unknown'),
				amis()->TableColumn('created_at', admin_trans('admin.created_at'))->type('datetime')->sortable(),
				amis()->TableColumn('updated_at', admin_trans('admin.updated_at'))->type('datetime')->sortable(),
				$this->rowActions('dialog')
			]);

		return $this->baseList($crud);
	}

	public function form($isEdit = false)
	{
		return $this->baseForm()->body([
			amis()->TextControl('background', '历史背景'),
			amis()->TextControl('confidence_level', 'verified/probable/disputed/uncertain'),
			amis()->TextControl('consequence', '历史影响'),
			amis()->TextControl('controversy_note', '历史争议说明'),
			amis()->TextControl('date_controversy', '时间争议说明'),
			amis()->TextControl('detail', '详细内容'),
			amis()->TextControl('end_day', 'EndDay'),
			amis()->TextControl('end_month', 'EndMonth'),
			amis()->TextControl('end_year', 'EndYear'),
			amis()->TextControl('event_type', 'politics/war/colonial_independence/international/economy/science/society_culture/disaster_health'),
			amis()->TextControl('external_id', '稳定导入键'),
			amis()->TextControl('importance', '重要性 1-5'),
			amis()->TextControl('is_representative_location', '坐标是否为代表性位置'),
			amis()->TextControl('latitude', 'Latitude'),
			amis()->TextControl('location_name', '发生地点名称'),
			amis()->TextControl('longitude', 'Longitude'),
			amis()->TextControl('period_id', 'PeriodId'),
			amis()->TextControl('place_id', '关联历史地点（无外键约束以避免循环依赖）'),
			amis()->TextControl('political_entity_id', 'PoliticalEntityId'),
			amis()->TextControl('sort_order', 'SortOrder'),
			amis()->TextControl('start_day', '开始日 1-31'),
			amis()->TextControl('start_month', '开始月份 1-12'),
			amis()->TextControl('start_year', '开始年份（负数=公元前）'),
			amis()->TextControl('status', 'Status'),
			amis()->TextControl('summary', '事件简介'),
			amis()->TextControl('title', '事件标题'),
			amis()->TextControl('title_en', 'TitleEn'),
			amis()->TextControl('view_count', 'ViewCount'),
			amis()->TextControl('year_precision', '时间精度：exact/decade/century/approximate/unknown'),
		]);
	}

	public function detail()
	{
		return $this->baseDetail()->body([
			amis()->TextControl('id', 'ID')->static(),
			amis()->TextControl('background', '历史背景')->static(),
			amis()->TextControl('confidence_level', 'verified/probable/disputed/uncertain')->static(),
			amis()->TextControl('consequence', '历史影响')->static(),
			amis()->TextControl('controversy_note', '历史争议说明')->static(),
			amis()->TextControl('date_controversy', '时间争议说明')->static(),
			amis()->TextControl('detail', '详细内容')->static(),
			amis()->TextControl('end_day', 'EndDay')->static(),
			amis()->TextControl('end_month', 'EndMonth')->static(),
			amis()->TextControl('end_year', 'EndYear')->static(),
			amis()->TextControl('event_type', 'politics/war/colonial_independence/international/economy/science/society_culture/disaster_health')->static(),
			amis()->TextControl('external_id', '稳定导入键')->static(),
			amis()->TextControl('importance', '重要性 1-5')->static(),
			amis()->TextControl('is_representative_location', '坐标是否为代表性位置')->static(),
			amis()->TextControl('latitude', 'Latitude')->static(),
			amis()->TextControl('location_name', '发生地点名称')->static(),
			amis()->TextControl('longitude', 'Longitude')->static(),
			amis()->TextControl('period_id', 'PeriodId')->static(),
			amis()->TextControl('place_id', '关联历史地点（无外键约束以避免循环依赖）')->static(),
			amis()->TextControl('political_entity_id', 'PoliticalEntityId')->static(),
			amis()->TextControl('sort_order', 'SortOrder')->static(),
			amis()->TextControl('start_day', '开始日 1-31')->static(),
			amis()->TextControl('start_month', '开始月份 1-12')->static(),
			amis()->TextControl('start_year', '开始年份（负数=公元前）')->static(),
			amis()->TextControl('status', 'Status')->static(),
			amis()->TextControl('summary', '事件简介')->static(),
			amis()->TextControl('title', '事件标题')->static(),
			amis()->TextControl('title_en', 'TitleEn')->static(),
			amis()->TextControl('view_count', 'ViewCount')->static(),
			amis()->TextControl('year_precision', '时间精度：exact/decade/century/approximate/unknown')->static(),
			amis()->TextControl('created_at', admin_trans('admin.created_at'))->static(),
			amis()->TextControl('updated_at', admin_trans('admin.updated_at'))->static(),
		]);
	}
}