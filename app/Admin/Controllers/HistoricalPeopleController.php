<?php

namespace App\Admin\Controllers;

use App\Services\Admin\HistoricalPeopleService;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * 历史人物
 *
 * @property HistoricalPeopleService $service
 */
class HistoricalPeopleController extends AdminController
{
	protected string $serviceName = HistoricalPeopleService::class;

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
				amis()->TableColumn('activity_locations', '主要活动地点 JSON'),
				amis()->TableColumn('alternative_names', '多语言译名/别称'),
				amis()->TableColumn('biography', '详细生平'),
				amis()->TableColumn('birth_latitude', 'BirthLatitude'),
				amis()->TableColumn('birth_longitude', 'BirthLongitude'),
				amis()->TableColumn('birth_place', 'BirthPlace'),
				amis()->TableColumn('birth_place_id', 'BirthPlaceId'),
				amis()->TableColumn('birth_year', 'BirthYear')->sortable(),
				amis()->TableColumn('birth_year_precision', 'BirthYearPrecision'),
				amis()->TableColumn('category', '分类：政治家/军事家/思想家/艺术家等'),
				amis()->TableColumn('civilization_id', 'CivilizationId'),
				amis()->TableColumn('confidence_level', 'ConfidenceLevel'),
				amis()->TableColumn('death_place_id', 'DeathPlaceId'),
				amis()->TableColumn('death_year', 'DeathYear')->sortable(),
				amis()->TableColumn('death_year_precision', 'DeathYearPrecision'),
				amis()->TableColumn('external_id', '稳定导入键'),
				amis()->TableColumn('gender', 'Gender'),
				amis()->TableColumn('importance', 'Importance'),
				amis()->TableColumn('name', '姓名'),
				amis()->TableColumn('name_en', 'NameEn'),
				amis()->TableColumn('occupation', '身份/职业'),
				amis()->TableColumn('original_name', '原始文字名称（如拉丁文、梵文）'),
				amis()->TableColumn('other_names', '别名/字号/谥号，逗号分隔'),
				amis()->TableColumn('political_entity_id', 'PoliticalEntityId'),
				amis()->TableColumn('portrait_asset_id', 'PortraitAssetId'),
				amis()->TableColumn('sort_order', 'SortOrder'),
				amis()->TableColumn('status', 'Status'),
				amis()->TableColumn('summary', 'Summary'),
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
			amis()->TextControl('activity_locations', '主要活动地点 JSON'),
			amis()->TextControl('alternative_names', '多语言译名/别称'),
			amis()->TextControl('biography', '详细生平'),
			amis()->TextControl('birth_latitude', 'BirthLatitude'),
			amis()->TextControl('birth_longitude', 'BirthLongitude'),
			amis()->TextControl('birth_place', 'BirthPlace'),
			amis()->TextControl('birth_place_id', 'BirthPlaceId'),
			amis()->TextControl('birth_year', 'BirthYear'),
			amis()->TextControl('birth_year_precision', 'BirthYearPrecision'),
			amis()->TextControl('category', '分类：政治家/军事家/思想家/艺术家等'),
			amis()->TextControl('civilization_id', 'CivilizationId'),
			amis()->TextControl('confidence_level', 'ConfidenceLevel'),
			amis()->TextControl('death_place_id', 'DeathPlaceId'),
			amis()->TextControl('death_year', 'DeathYear'),
			amis()->TextControl('death_year_precision', 'DeathYearPrecision'),
			amis()->TextControl('external_id', '稳定导入键'),
			amis()->TextControl('gender', 'Gender'),
			amis()->TextControl('importance', 'Importance'),
			amis()->TextControl('name', '姓名'),
			amis()->TextControl('name_en', 'NameEn'),
			amis()->TextControl('occupation', '身份/职业'),
			amis()->TextControl('original_name', '原始文字名称（如拉丁文、梵文）'),
			amis()->TextControl('other_names', '别名/字号/谥号，逗号分隔'),
			amis()->TextControl('political_entity_id', 'PoliticalEntityId'),
			amis()->TextControl('portrait_asset_id', 'PortraitAssetId'),
			amis()->TextControl('sort_order', 'SortOrder'),
			amis()->TextControl('status', 'Status'),
			amis()->TextControl('summary', 'Summary'),
			amis()->TextControl('view_count', 'ViewCount'),
		]);
	}

	public function detail()
	{
		return $this->baseDetail()->body([
			amis()->TextControl('id', 'ID')->static(),
			amis()->TextControl('activity_locations', '主要活动地点 JSON')->static(),
			amis()->TextControl('alternative_names', '多语言译名/别称')->static(),
			amis()->TextControl('biography', '详细生平')->static(),
			amis()->TextControl('birth_latitude', 'BirthLatitude')->static(),
			amis()->TextControl('birth_longitude', 'BirthLongitude')->static(),
			amis()->TextControl('birth_place', 'BirthPlace')->static(),
			amis()->TextControl('birth_place_id', 'BirthPlaceId')->static(),
			amis()->TextControl('birth_year', 'BirthYear')->static(),
			amis()->TextControl('birth_year_precision', 'BirthYearPrecision')->static(),
			amis()->TextControl('category', '分类：政治家/军事家/思想家/艺术家等')->static(),
			amis()->TextControl('civilization_id', 'CivilizationId')->static(),
			amis()->TextControl('confidence_level', 'ConfidenceLevel')->static(),
			amis()->TextControl('death_place_id', 'DeathPlaceId')->static(),
			amis()->TextControl('death_year', 'DeathYear')->static(),
			amis()->TextControl('death_year_precision', 'DeathYearPrecision')->static(),
			amis()->TextControl('external_id', '稳定导入键')->static(),
			amis()->TextControl('gender', 'Gender')->static(),
			amis()->TextControl('importance', 'Importance')->static(),
			amis()->TextControl('name', '姓名')->static(),
			amis()->TextControl('name_en', 'NameEn')->static(),
			amis()->TextControl('occupation', '身份/职业')->static(),
			amis()->TextControl('original_name', '原始文字名称（如拉丁文、梵文）')->static(),
			amis()->TextControl('other_names', '别名/字号/谥号，逗号分隔')->static(),
			amis()->TextControl('political_entity_id', 'PoliticalEntityId')->static(),
			amis()->TextControl('portrait_asset_id', 'PortraitAssetId')->static(),
			amis()->TextControl('sort_order', 'SortOrder')->static(),
			amis()->TextControl('status', 'Status')->static(),
			amis()->TextControl('summary', 'Summary')->static(),
			amis()->TextControl('view_count', 'ViewCount')->static(),
			amis()->TextControl('created_at', admin_trans('admin.created_at'))->static(),
			amis()->TextControl('updated_at', admin_trans('admin.updated_at'))->static(),
		]);
	}
}