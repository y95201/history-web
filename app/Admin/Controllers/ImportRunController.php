<?php

namespace App\Admin\Controllers;

use App\Services\Admin\ImportRunService;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * 导入运行日志
 *
 * @property ImportRunService $service
 */
class ImportRunController extends AdminController
{
	protected string $serviceName = ImportRunService::class;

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
				amis()->TableColumn('command', 'Command'),
				amis()->TableColumn('data_source_id', 'DataSourceId'),
				amis()->TableColumn('error_message', 'ErrorMessage'),
				amis()->TableColumn('finished_at', 'FinishedAt'),
				amis()->TableColumn('started_at', 'StartedAt'),
				amis()->TableColumn('stats', 'Stats'),
				amis()->TableColumn('status', 'running/success/failed/partial'),
				amis()->TableColumn('triggered_by', 'TriggeredBy'),
				amis()->TableColumn('created_at', admin_trans('admin.created_at'))->type('datetime')->sortable(),
				amis()->TableColumn('updated_at', admin_trans('admin.updated_at'))->type('datetime')->sortable(),
				$this->rowActions('dialog')
			]);

		return $this->baseList($crud);
	}

	public function form($isEdit = false)
	{
		return $this->baseForm()->body([
			amis()->TextControl('command', 'Command'),
			amis()->TextControl('data_source_id', 'DataSourceId'),
			amis()->TextControl('error_message', 'ErrorMessage'),
			amis()->TextControl('finished_at', 'FinishedAt'),
			amis()->TextControl('started_at', 'StartedAt'),
			amis()->TextControl('stats', 'Stats'),
			amis()->TextControl('status', 'running/success/failed/partial'),
			amis()->TextControl('triggered_by', 'TriggeredBy'),
		]);
	}

	public function detail()
	{
		return $this->baseDetail()->body([
			amis()->TextControl('id', 'ID')->static(),
			amis()->TextControl('command', 'Command')->static(),
			amis()->TextControl('data_source_id', 'DataSourceId')->static(),
			amis()->TextControl('error_message', 'ErrorMessage')->static(),
			amis()->TextControl('finished_at', 'FinishedAt')->static(),
			amis()->TextControl('started_at', 'StartedAt')->static(),
			amis()->TextControl('stats', 'Stats')->static(),
			amis()->TextControl('status', 'running/success/failed/partial')->static(),
			amis()->TextControl('triggered_by', 'TriggeredBy')->static(),
			amis()->TextControl('created_at', admin_trans('admin.created_at'))->static(),
			amis()->TextControl('updated_at', admin_trans('admin.updated_at'))->static(),
		]);
	}
}