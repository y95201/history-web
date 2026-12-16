<?php

namespace App\Admin\Controllers;

use App\Services\Admin\PoliticalEntitieService;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * 政权/国家
 *
 * @property PoliticalEntitieService $service
 */
class PoliticalEntitieController extends AdminController
{
	protected string $serviceName = PoliticalEntitieService::class;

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
				amis()->TableColumn('capital', '首都/政治中心'),
				amis()->TableColumn('civilization_id', 'CivilizationId'),
				amis()->TableColumn('confidence_level', 'verified/probable/disputed/uncertain'),
				amis()->TableColumn('description', 'Description'),
				amis()->TableColumn('end_year', 'EndYear')->sortable(),
				amis()->TableColumn('external_id', '稳定导入键'),
				amis()->TableColumn('name', '政权名称'),
				amis()->TableColumn('name_en', 'NameEn'),
				amis()->TableColumn('predecessor_id', '前身政权 ID'),
				amis()->TableColumn('region_id', 'RegionId'),
				amis()->TableColumn('sort_order', 'SortOrder'),
				amis()->TableColumn('start_year', 'StartYear')->sortable(),
				amis()->TableColumn('status', 'Status'),
				amis()->TableColumn('successor_id', '后继政权 ID'),
				amis()->TableColumn('type', '类型：帝国/王国/共和国/城邦/部落等'),
				amis()->TableColumn('created_at', admin_trans('admin.created_at'))->type('datetime')->sortable(),
				amis()->TableColumn('updated_at', admin_trans('admin.updated_at'))->type('datetime')->sortable(),
				$this->rowActions('dialog')
			]);

		return $this->baseList($crud);
	}

	public function form($isEdit = false)
	{
		return $this->baseForm()->body([
			amis()->TextControl('capital', '首都/政治中心'),
			amis()->TextControl('civilization_id', 'CivilizationId'),
			amis()->TextControl('confidence_level', 'verified/probable/disputed/uncertain'),
			amis()->TextControl('description', 'Description'),
			amis()->TextControl('end_year', 'EndYear'),
			amis()->TextControl('external_id', '稳定导入键'),
			amis()->TextControl('name', '政权名称'),
			amis()->TextControl('name_en', 'NameEn'),
			amis()->TextControl('predecessor_id', '前身政权 ID'),
			amis()->TextControl('region_id', 'RegionId'),
			amis()->TextControl('sort_order', 'SortOrder'),
			amis()->TextControl('start_year', 'StartYear'),
			amis()->TextControl('status', 'Status'),
			amis()->TextControl('successor_id', '后继政权 ID'),
			amis()->TextControl('type', '类型：帝国/王国/共和国/城邦/部落等'),
		]);
	}

	public function detail()
	{
		return $this->baseDetail()->body([
			amis()->TextControl('id', 'ID')->static(),
			amis()->TextControl('capital', '首都/政治中心')->static(),
			amis()->TextControl('civilization_id', 'CivilizationId')->static(),
			amis()->TextControl('confidence_level', 'verified/probable/disputed/uncertain')->static(),
			amis()->TextControl('description', 'Description')->static(),
			amis()->TextControl('end_year', 'EndYear')->static(),
			amis()->TextControl('external_id', '稳定导入键')->static(),
			amis()->TextControl('name', '政权名称')->static(),
			amis()->TextControl('name_en', 'NameEn')->static(),
			amis()->TextControl('predecessor_id', '前身政权 ID')->static(),
			amis()->TextControl('region_id', 'RegionId')->static(),
			amis()->TextControl('sort_order', 'SortOrder')->static(),
			amis()->TextControl('start_year', 'StartYear')->static(),
			amis()->TextControl('status', 'Status')->static(),
			amis()->TextControl('successor_id', '后继政权 ID')->static(),
			amis()->TextControl('type', '类型：帝国/王国/共和国/城邦/部落等')->static(),
			amis()->TextControl('created_at', admin_trans('admin.created_at'))->static(),
			amis()->TextControl('updated_at', admin_trans('admin.updated_at'))->static(),
		]);
	}
}