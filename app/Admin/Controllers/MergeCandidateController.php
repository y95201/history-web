<?php

namespace App\Admin\Controllers;

use App\Services\Admin\MergeCandidateService;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * 待合并实体
 *
 * @property MergeCandidateService $service
 */
class MergeCandidateController extends AdminController
{
	protected string $serviceName = MergeCandidateService::class;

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
				amis()->TableColumn('candidate_entity_id', 'CandidateEntityId'),
				amis()->TableColumn('entity_type', 'EntityType'),
				amis()->TableColumn('primary_entity_id', 'PrimaryEntityId'),
				amis()->TableColumn('reason', 'Reason'),
				amis()->TableColumn('reviewed_at', 'ReviewedAt'),
				amis()->TableColumn('score', 'Score'),
				amis()->TableColumn('status', 'pending/merged/rejected'),
				amis()->TableColumn('created_at', admin_trans('admin.created_at'))->type('datetime')->sortable(),
				amis()->TableColumn('updated_at', admin_trans('admin.updated_at'))->type('datetime')->sortable(),
				$this->rowActions('dialog')
			]);

		return $this->baseList($crud);
	}

	public function form($isEdit = false)
	{
		return $this->baseForm()->body([
			amis()->TextControl('candidate_entity_id', 'CandidateEntityId'),
			amis()->TextControl('entity_type', 'EntityType'),
			amis()->TextControl('primary_entity_id', 'PrimaryEntityId'),
			amis()->TextControl('reason', 'Reason'),
			amis()->TextControl('reviewed_at', 'ReviewedAt'),
			amis()->TextControl('score', 'Score'),
			amis()->TextControl('status', 'pending/merged/rejected'),
		]);
	}

	public function detail()
	{
		return $this->baseDetail()->body([
			amis()->TextControl('id', 'ID')->static(),
			amis()->TextControl('candidate_entity_id', 'CandidateEntityId')->static(),
			amis()->TextControl('entity_type', 'EntityType')->static(),
			amis()->TextControl('primary_entity_id', 'PrimaryEntityId')->static(),
			amis()->TextControl('reason', 'Reason')->static(),
			amis()->TextControl('reviewed_at', 'ReviewedAt')->static(),
			amis()->TextControl('score', 'Score')->static(),
			amis()->TextControl('status', 'pending/merged/rejected')->static(),
			amis()->TextControl('created_at', admin_trans('admin.created_at'))->static(),
			amis()->TextControl('updated_at', admin_trans('admin.updated_at'))->static(),
		]);
	}
}