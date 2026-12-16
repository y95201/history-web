<?php

namespace App\Admin\Controllers;

use App\Services\Admin\ExternalEntityMapService;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * 外部实体映射
 *
 * @property ExternalEntityMapService $service
 */
class ExternalEntityMapController extends AdminController
{
	protected string $serviceName = ExternalEntityMapService::class;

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
				amis()->TableColumn('entity_id', 'EntityId'),
				amis()->TableColumn('entity_type', 'EntityType'),
				amis()->TableColumn('external_id', 'ExternalId'),
				amis()->TableColumn('external_url', 'ExternalUrl'),
				amis()->TableColumn('is_primary', 'IsPrimary'),
				amis()->TableColumn('match_confidence', 'MatchConfidence'),
				amis()->TableColumn('match_method', 'external_id/name/manual/fixture'),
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
			amis()->TextControl('entity_id', 'EntityId'),
			amis()->TextControl('entity_type', 'EntityType'),
			amis()->TextControl('external_id', 'ExternalId'),
			amis()->TextControl('external_url', 'ExternalUrl'),
			amis()->TextControl('is_primary', 'IsPrimary'),
			amis()->TextControl('match_confidence', 'MatchConfidence'),
			amis()->TextControl('match_method', 'external_id/name/manual/fixture'),
		]);
	}

	public function detail()
	{
		return $this->baseDetail()->body([
			amis()->TextControl('id', 'ID')->static(),
			amis()->TextControl('data_source_id', 'DataSourceId')->static(),
			amis()->TextControl('entity_id', 'EntityId')->static(),
			amis()->TextControl('entity_type', 'EntityType')->static(),
			amis()->TextControl('external_id', 'ExternalId')->static(),
			amis()->TextControl('external_url', 'ExternalUrl')->static(),
			amis()->TextControl('is_primary', 'IsPrimary')->static(),
			amis()->TextControl('match_confidence', 'MatchConfidence')->static(),
			amis()->TextControl('match_method', 'external_id/name/manual/fixture')->static(),
			amis()->TextControl('created_at', admin_trans('admin.created_at'))->static(),
			amis()->TextControl('updated_at', admin_trans('admin.updated_at'))->static(),
		]);
	}
}