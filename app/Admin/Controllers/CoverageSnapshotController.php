<?php

namespace App\Admin\Controllers;

use App\Services\Admin\CoverageSnapshotService;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * 覆盖率快照
 *
 * @property CoverageSnapshotService $service
 */
class CoverageSnapshotController extends AdminController
{
	protected string $serviceName = CoverageSnapshotService::class;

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
				amis()->TableColumn('computed_at', 'ComputedAt'),
				amis()->TableColumn('metrics', 'Metrics'),
				amis()->TableColumn('scope', 'year/region/theme/global'),
				amis()->TableColumn('scope_key', 'ScopeKey'),
				amis()->TableColumn('created_at', admin_trans('admin.created_at'))->type('datetime')->sortable(),
				amis()->TableColumn('updated_at', admin_trans('admin.updated_at'))->type('datetime')->sortable(),
				$this->rowActions('dialog')
			]);

		return $this->baseList($crud);
	}

	public function form($isEdit = false)
	{
		return $this->baseForm()->body([
			amis()->TextControl('computed_at', 'ComputedAt'),
			amis()->TextControl('metrics', 'Metrics'),
			amis()->TextControl('scope', 'year/region/theme/global'),
			amis()->TextControl('scope_key', 'ScopeKey'),
		]);
	}

	public function detail()
	{
		return $this->baseDetail()->body([
			amis()->TextControl('id', 'ID')->static(),
			amis()->TextControl('computed_at', 'ComputedAt')->static(),
			amis()->TextControl('metrics', 'Metrics')->static(),
			amis()->TextControl('scope', 'year/region/theme/global')->static(),
			amis()->TextControl('scope_key', 'ScopeKey')->static(),
			amis()->TextControl('created_at', admin_trans('admin.created_at'))->static(),
			amis()->TextControl('updated_at', admin_trans('admin.updated_at'))->static(),
		]);
	}
}