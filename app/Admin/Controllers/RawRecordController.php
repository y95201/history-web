<?php

namespace App\Admin\Controllers;

use App\Services\Admin\RawRecordService;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * 原始记录
 *
 * @property RawRecordService $service
 */
class RawRecordController extends AdminController
{
	protected string $serviceName = RawRecordService::class;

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
				amis()->TableColumn('data_source_id', 'DataSourceId'),
				amis()->TableColumn('error_message', 'ErrorMessage'),
				amis()->TableColumn('external_id', 'ExternalId'),
				amis()->TableColumn('fetched_at', 'FetchedAt'),
				amis()->TableColumn('import_status', 'pending/parsed/normalized/skipped/failed'),
				amis()->TableColumn('normalized_entity_id', 'NormalizedEntityId'),
				amis()->TableColumn('normalized_entity_type', 'NormalizedEntityType'),
				amis()->TableColumn('payload', '原始 JSON/CSV 行'),
				amis()->TableColumn('payload_hash', 'PayloadHash'),
				amis()->TableColumn('record_type', 'RecordType'),
				amis()->TableColumn('source_url', 'SourceUrl'),
				amis()->TableColumn('created_at', admin_trans('admin.created_at'))->type('datetime')->sortable(),
				amis()->TableColumn('updated_at', admin_trans('admin.updated_at'))->type('datetime')->sortable(),
				$this->rowActions('dialog')
			]);

		return $this->baseList($crud);
	}

	public function form($isEdit = false)
	{
		return $this->baseForm()->body([
			amis()->TextControl('data_source_id', 'DataSourceId'),
			amis()->TextControl('error_message', 'ErrorMessage'),
			amis()->TextControl('external_id', 'ExternalId'),
			amis()->TextControl('fetched_at', 'FetchedAt'),
			amis()->TextControl('import_status', 'pending/parsed/normalized/skipped/failed'),
			amis()->TextControl('normalized_entity_id', 'NormalizedEntityId'),
			amis()->TextControl('normalized_entity_type', 'NormalizedEntityType'),
			amis()->TextControl('payload', '原始 JSON/CSV 行'),
			amis()->TextControl('payload_hash', 'PayloadHash'),
			amis()->TextControl('record_type', 'RecordType'),
			amis()->TextControl('source_url', 'SourceUrl'),
		]);
	}

	public function detail()
	{
		return $this->baseDetail()->body([
			amis()->TextControl('id', 'ID')->static(),
			amis()->TextControl('data_source_id', 'DataSourceId')->static(),
			amis()->TextControl('error_message', 'ErrorMessage')->static(),
			amis()->TextControl('external_id', 'ExternalId')->static(),
			amis()->TextControl('fetched_at', 'FetchedAt')->static(),
			amis()->TextControl('import_status', 'pending/parsed/normalized/skipped/failed')->static(),
			amis()->TextControl('normalized_entity_id', 'NormalizedEntityId')->static(),
			amis()->TextControl('normalized_entity_type', 'NormalizedEntityType')->static(),
			amis()->TextControl('payload', '原始 JSON/CSV 行')->static(),
			amis()->TextControl('payload_hash', 'PayloadHash')->static(),
			amis()->TextControl('record_type', 'RecordType')->static(),
			amis()->TextControl('source_url', 'SourceUrl')->static(),
			amis()->TextControl('created_at', admin_trans('admin.created_at'))->static(),
			amis()->TextControl('updated_at', admin_trans('admin.updated_at'))->static(),
		]);
	}
}