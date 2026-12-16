<?php

namespace App\Admin\Controllers;

use App\Services\Admin\HistoricalWorkService;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * 历史作品
 *
 * @property HistoricalWorkService $service
 */
class HistoricalWorkController extends AdminController
{
	protected string $serviceName = HistoricalWorkService::class;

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
				amis()->TableColumn('alternative_titles', 'AlternativeTitles'),
				amis()->TableColumn('civilization_id', 'CivilizationId'),
				amis()->TableColumn('content', '作品内容/歌词/剧情等'),
				amis()->TableColumn('copyright_status', 'public_domain/copyrighted/unknown'),
				amis()->TableColumn('created_year', 'CreatedYear')->sortable(),
				amis()->TableColumn('creation_end_year', 'CreationEndYear')->sortable(),
				amis()->TableColumn('creation_start_year', 'CreationStartYear')->sortable(),
				amis()->TableColumn('creator_display', '创作者显示名（冗余字段）'),
				amis()->TableColumn('description', 'Description'),
				amis()->TableColumn('license', '授权类型：公有领域/CC BY 等'),
				amis()->TableColumn('media_asset_id', 'MediaAssetId'),
				amis()->TableColumn('origin_location', 'OriginLocation'),
				amis()->TableColumn('original_title', 'OriginalTitle'),
				amis()->TableColumn('period_id', 'PeriodId'),
				amis()->TableColumn('source_reference_id', 'SourceReferenceId'),
				amis()->TableColumn('source_url', 'SourceUrl'),
				amis()->TableColumn('status', 'Status'),
				amis()->TableColumn('time_precision', 'TimePrecision'),
				amis()->TableColumn('title', 'Title'),
				amis()->TableColumn('title_en', 'TitleEn'),
				amis()->TableColumn('view_count', 'ViewCount')->sortable(),
				amis()->TableColumn('work_type', '类型：书籍/绘画/雕塑/建筑/音乐/电影等'),
				amis()->TableColumn('year_precision', 'YearPrecision'),
				amis()->TableColumn('created_at', admin_trans('admin.created_at'))->type('datetime')->sortable(),
				amis()->TableColumn('updated_at', admin_trans('admin.updated_at'))->type('datetime')->sortable(),
				$this->rowActions('dialog')
			]);

		return $this->baseList($crud);
	}

	public function form($isEdit = false)
	{
		return $this->baseForm()->body([
			amis()->TextControl('alternative_titles', 'AlternativeTitles'),
			amis()->TextControl('civilization_id', 'CivilizationId'),
			amis()->TextControl('content', '作品内容/歌词/剧情等'),
			amis()->TextControl('copyright_status', 'public_domain/copyrighted/unknown'),
			amis()->TextControl('created_year', 'CreatedYear'),
			amis()->TextControl('creation_end_year', 'CreationEndYear'),
			amis()->TextControl('creation_start_year', 'CreationStartYear'),
			amis()->TextControl('creator_display', '创作者显示名（冗余字段）'),
			amis()->TextControl('description', 'Description'),
			amis()->TextControl('license', '授权类型：公有领域/CC BY 等'),
			amis()->TextControl('media_asset_id', 'MediaAssetId'),
			amis()->TextControl('origin_location', 'OriginLocation'),
			amis()->TextControl('original_title', 'OriginalTitle'),
			amis()->TextControl('period_id', 'PeriodId'),
			amis()->TextControl('source_reference_id', 'SourceReferenceId'),
			amis()->TextControl('source_url', 'SourceUrl'),
			amis()->TextControl('status', 'Status'),
			amis()->TextControl('time_precision', 'TimePrecision'),
			amis()->TextControl('title', 'Title'),
			amis()->TextControl('title_en', 'TitleEn'),
			amis()->TextControl('view_count', 'ViewCount'),
			amis()->TextControl('work_type', '类型：书籍/绘画/雕塑/建筑/音乐/电影等'),
			amis()->TextControl('year_precision', 'YearPrecision'),
		]);
	}

	public function detail()
	{
		return $this->baseDetail()->body([
			amis()->TextControl('id', 'ID')->static(),
			amis()->TextControl('alternative_titles', 'AlternativeTitles')->static(),
			amis()->TextControl('civilization_id', 'CivilizationId')->static(),
			amis()->TextControl('content', '作品内容/歌词/剧情等')->static(),
			amis()->TextControl('copyright_status', 'public_domain/copyrighted/unknown')->static(),
			amis()->TextControl('created_year', 'CreatedYear')->static(),
			amis()->TextControl('creation_end_year', 'CreationEndYear')->static(),
			amis()->TextControl('creation_start_year', 'CreationStartYear')->static(),
			amis()->TextControl('creator_display', '创作者显示名（冗余字段）')->static(),
			amis()->TextControl('description', 'Description')->static(),
			amis()->TextControl('license', '授权类型：公有领域/CC BY 等')->static(),
			amis()->TextControl('media_asset_id', 'MediaAssetId')->static(),
			amis()->TextControl('origin_location', 'OriginLocation')->static(),
			amis()->TextControl('original_title', 'OriginalTitle')->static(),
			amis()->TextControl('period_id', 'PeriodId')->static(),
			amis()->TextControl('source_reference_id', 'SourceReferenceId')->static(),
			amis()->TextControl('source_url', 'SourceUrl')->static(),
			amis()->TextControl('status', 'Status')->static(),
			amis()->TextControl('time_precision', 'TimePrecision')->static(),
			amis()->TextControl('title', 'Title')->static(),
			amis()->TextControl('title_en', 'TitleEn')->static(),
			amis()->TextControl('view_count', 'ViewCount')->static(),
			amis()->TextControl('work_type', '类型：书籍/绘画/雕塑/建筑/音乐/电影等')->static(),
			amis()->TextControl('year_precision', 'YearPrecision')->static(),
			amis()->TextControl('created_at', admin_trans('admin.created_at'))->static(),
			amis()->TextControl('updated_at', admin_trans('admin.updated_at'))->static(),
		]);
	}
}