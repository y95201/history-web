<?php

namespace App\Admin\Controllers;

use App\Services\Admin\CivilizationService;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * 文明
 *
 * @property CivilizationService $service
 */
class CivilizationController extends AdminController
{
	protected string $serviceName = CivilizationService::class;

	public function list()
	{
		$crud = $this->baseCRUD()
			->filterTogglable(false)
			->columns([
				amis()->TableColumn('id', 'ID')->sortable(),
				amis()->TableColumn('description', 'Description'),
				amis()->TableColumn('end_year', '结束年份')->sortable(),
				amis()->TableColumn('name', '文明名称'),
				amis()->TableColumn('name_en', 'NameEn'),
				amis()->TableColumn('parent_id', 'ParentId'),
				amis()->TableColumn('sort_order', 'SortOrder'),
				amis()->TableColumn('start_year', '出现年份')->sortable(),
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
			amis()->TextControl('end_year', '结束年份'),
			amis()->TextControl('name', '文明名称'),
			amis()->TextControl('name_en', 'NameEn'),
			amis()->TextControl('parent_id', 'ParentId'),
			amis()->TextControl('sort_order', 'SortOrder'),
			amis()->TextControl('start_year', '出现年份'),
			amis()->TextControl('status', 'Status'),
		]);
	}

	public function detail()
	{
		return $this->baseDetail()->body([
			amis()->TextControl('id', 'ID')->static(),
			amis()->TextControl('description', 'Description')->static(),
			amis()->TextControl('end_year', '结束年份')->static(),
			amis()->TextControl('name', '文明名称')->static(),
			amis()->TextControl('name_en', 'NameEn')->static(),
			amis()->TextControl('parent_id', 'ParentId')->static(),
			amis()->TextControl('sort_order', 'SortOrder')->static(),
			amis()->TextControl('start_year', '出现年份')->static(),
			amis()->TextControl('status', 'Status')->static(),
			amis()->TextControl('created_at', admin_trans('admin.created_at'))->static(),
			amis()->TextControl('updated_at', admin_trans('admin.updated_at'))->static(),
		]);
	}
}