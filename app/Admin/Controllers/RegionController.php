<?php

namespace App\Admin\Controllers;

use App\Services\Admin\RegionService;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * 地理大区
 *
 * @property RegionService $service
 */
class RegionController extends AdminController
{
	protected string $serviceName = RegionService::class;

	public function list()
	{
		$crud = $this->baseCRUD()
			->filterTogglable(false)
			->columns([
				amis()->TableColumn('id', 'ID')->sortable(),
				amis()->TableColumn('description', 'Description'),
				amis()->TableColumn('external_id', '稳定导入键'),
				amis()->TableColumn('latitude', '中心点纬度'),
				amis()->TableColumn('longitude', '中心点经度'),
				amis()->TableColumn('name', '地区名称'),
				amis()->TableColumn('name_en', 'NameEn'),
				amis()->TableColumn('parent_id', 'ParentId'),
				amis()->TableColumn('sort_order', 'SortOrder'),
				amis()->TableColumn('status', 'Status'),
				amis()->TableColumn('created_at', admin_trans('admin.created_at'))->type('datetime')->sortable(),
				amis()->TableColumn('updated_at', admin_trans('admin.updated_at'))->type('datetime')->sortable(),
				$this->rowActions('page')
			]);

		return $this->baseList($crud);
	}

	public function form($isEdit = false)
	{
		return $this->baseForm(true)->body([
			amis()->TextControl('description', 'Description'),
			amis()->TextControl('external_id', '稳定导入键'),
			amis()->TextControl('latitude', '中心点纬度'),
			amis()->TextControl('longitude', '中心点经度'),
			amis()->TextControl('name', '地区名称'),
			amis()->TextControl('name_en', 'NameEn'),
			amis()->TextControl('parent_id', 'ParentId'),
			amis()->TextControl('sort_order', 'SortOrder'),
			amis()->TextControl('status', 'Status'),
		]);
	}

	public function detail()
	{
		return $this->baseDetail()->body([
			amis()->TextControl('id', 'ID')->static(),
			amis()->TextControl('description', 'Description')->static(),
			amis()->TextControl('external_id', '稳定导入键')->static(),
			amis()->TextControl('latitude', '中心点纬度')->static(),
			amis()->TextControl('longitude', '中心点经度')->static(),
			amis()->TextControl('name', '地区名称')->static(),
			amis()->TextControl('name_en', 'NameEn')->static(),
			amis()->TextControl('parent_id', 'ParentId')->static(),
			amis()->TextControl('sort_order', 'SortOrder')->static(),
			amis()->TextControl('status', 'Status')->static(),
			amis()->TextControl('created_at', admin_trans('admin.created_at'))->static(),
			amis()->TextControl('updated_at', admin_trans('admin.updated_at'))->static(),
		]);
	}
}