<?php

namespace App\Admin\Controllers;

use App\Services\Admin\HistoricalPlaceService;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * 历史地点
 *
 * @property HistoricalPlaceService $service
 */
class HistoricalPlaceController extends AdminController
{
	protected string $serviceName = HistoricalPlaceService::class;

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
				amis()->TableColumn('alternative_names', 'AlternativeNames'),
				amis()->TableColumn('civilization_id', 'CivilizationId'),
				amis()->TableColumn('confidence_level', 'ConfidenceLevel'),
				amis()->TableColumn('description', 'Description'),
				amis()->TableColumn('destroyed_year', 'DestroyedYear')->sortable(),
				amis()->TableColumn('elevation', '海拔（米）')->sortable(),
				amis()->TableColumn('end_year', 'EndYear')->sortable(),
				amis()->TableColumn('external_id', '稳定导入键'),
				amis()->TableColumn('founded_year', 'FoundedYear')->sortable(),
				amis()->TableColumn('historical_region', '历史区域/古地名说明'),
				amis()->TableColumn('historical_significance', 'HistoricalSignificance'),
				amis()->TableColumn('latitude', 'Latitude'),
				amis()->TableColumn('longitude', 'Longitude'),
				amis()->TableColumn('modern_location', '现代地理对应位置'),
				amis()->TableColumn('name', 'Name'),
				amis()->TableColumn('name_en', 'NameEn'),
				amis()->TableColumn('original_name', 'OriginalName'),
				amis()->TableColumn('place_type', '类型：城市/建筑/遗址/山脉/河流等'),
				amis()->TableColumn('political_entity_id', 'PoliticalEntityId'),
				amis()->TableColumn('region_id', 'RegionId'),
				amis()->TableColumn('source_reference_id', 'SourceReferenceId'),
				amis()->TableColumn('start_year', '作为该历史地名的起始年')->sortable(),
				amis()->TableColumn('status', 'Status'),
				amis()->TableColumn('time_precision', 'TimePrecision'),
				amis()->TableColumn('view_count', 'ViewCount')->sortable(),
				amis()->TableColumn('created_at', admin_trans('admin.created_at'))->type('datetime')->sortable(),
				amis()->TableColumn('updated_at', admin_trans('admin.updated_at'))->type('datetime')->sortable(),
				$this->rowActions('dialog')
			]);

		return $this->baseList($crud);
	}

	public function form($isEdit = false)
	{
		return $this->baseForm()->body([
			amis()->TextControl('alternative_names', 'AlternativeNames'),
			amis()->TextControl('civilization_id', 'CivilizationId'),
			amis()->TextControl('confidence_level', 'ConfidenceLevel'),
			amis()->TextControl('description', 'Description'),
			amis()->TextControl('destroyed_year', 'DestroyedYear'),
			amis()->TextControl('elevation', '海拔（米）'),
			amis()->TextControl('end_year', 'EndYear'),
			amis()->TextControl('external_id', '稳定导入键'),
			amis()->TextControl('founded_year', 'FoundedYear'),
			amis()->TextControl('historical_region', '历史区域/古地名说明'),
			amis()->TextControl('historical_significance', 'HistoricalSignificance'),
			amis()->TextControl('latitude', 'Latitude'),
			amis()->TextControl('longitude', 'Longitude'),
			amis()->TextControl('modern_location', '现代地理对应位置'),
			amis()->TextControl('name', 'Name'),
			amis()->TextControl('name_en', 'NameEn'),
			amis()->TextControl('original_name', 'OriginalName'),
			amis()->TextControl('place_type', '类型：城市/建筑/遗址/山脉/河流等'),
			amis()->TextControl('political_entity_id', 'PoliticalEntityId'),
			amis()->TextControl('region_id', 'RegionId'),
			amis()->TextControl('source_reference_id', 'SourceReferenceId'),
			amis()->TextControl('start_year', '作为该历史地名的起始年'),
			amis()->TextControl('status', 'Status'),
			amis()->TextControl('time_precision', 'TimePrecision'),
			amis()->TextControl('view_count', 'ViewCount'),
		]);
	}

	public function detail()
	{
		return $this->baseDetail()->body([
			amis()->TextControl('id', 'ID')->static(),
			amis()->TextControl('alternative_names', 'AlternativeNames')->static(),
			amis()->TextControl('civilization_id', 'CivilizationId')->static(),
			amis()->TextControl('confidence_level', 'ConfidenceLevel')->static(),
			amis()->TextControl('description', 'Description')->static(),
			amis()->TextControl('destroyed_year', 'DestroyedYear')->static(),
			amis()->TextControl('elevation', '海拔（米）')->static(),
			amis()->TextControl('end_year', 'EndYear')->static(),
			amis()->TextControl('external_id', '稳定导入键')->static(),
			amis()->TextControl('founded_year', 'FoundedYear')->static(),
			amis()->TextControl('historical_region', '历史区域/古地名说明')->static(),
			amis()->TextControl('historical_significance', 'HistoricalSignificance')->static(),
			amis()->TextControl('latitude', 'Latitude')->static(),
			amis()->TextControl('longitude', 'Longitude')->static(),
			amis()->TextControl('modern_location', '现代地理对应位置')->static(),
			amis()->TextControl('name', 'Name')->static(),
			amis()->TextControl('name_en', 'NameEn')->static(),
			amis()->TextControl('original_name', 'OriginalName')->static(),
			amis()->TextControl('place_type', '类型：城市/建筑/遗址/山脉/河流等')->static(),
			amis()->TextControl('political_entity_id', 'PoliticalEntityId')->static(),
			amis()->TextControl('region_id', 'RegionId')->static(),
			amis()->TextControl('source_reference_id', 'SourceReferenceId')->static(),
			amis()->TextControl('start_year', '作为该历史地名的起始年')->static(),
			amis()->TextControl('status', 'Status')->static(),
			amis()->TextControl('time_precision', 'TimePrecision')->static(),
			amis()->TextControl('view_count', 'ViewCount')->static(),
			amis()->TextControl('created_at', admin_trans('admin.created_at'))->static(),
			amis()->TextControl('updated_at', admin_trans('admin.updated_at'))->static(),
		]);
	}
}