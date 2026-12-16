<?php

namespace App\Admin\Controllers;

use App\Services\Admin\KnowledgeRelationService;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * 知识关系
 *
 * @property KnowledgeRelationService $service
 */
class KnowledgeRelationController extends AdminController
{
	protected string $serviceName = KnowledgeRelationService::class;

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
				amis()->TableColumn('confidence_level', 'verified/probable/disputed/uncertain'),
				amis()->TableColumn('description', '关系描述'),
				amis()->TableColumn('end_year', 'EndYear')->sortable(),
				amis()->TableColumn('relation_type', '见 KnowledgeTypes::RELATION_TYPES'),
				amis()->TableColumn('sort_order', 'SortOrder'),
				amis()->TableColumn('source_id', 'SourceId'),
				amis()->TableColumn('source_note', '关系来源说明/争议说明'),
				amis()->TableColumn('source_reference_id', 'SourceReferenceId'),
				amis()->TableColumn('source_type', 'person/place/work/event/civilization/political_entity/region'),
				amis()->TableColumn('start_year', 'StartYear')->sortable(),
				amis()->TableColumn('status', 'Status'),
				amis()->TableColumn('target_id', 'TargetId'),
				amis()->TableColumn('target_type', 'TargetType'),
				amis()->TableColumn('time_precision', 'TimePrecision'),
				amis()->TableColumn('created_at', admin_trans('admin.created_at'))->type('datetime')->sortable(),
				amis()->TableColumn('updated_at', admin_trans('admin.updated_at'))->type('datetime')->sortable(),
				$this->rowActions('dialog')
			]);

		return $this->baseList($crud);
	}

	public function form($isEdit = false)
	{
		return $this->baseForm()->body([
			amis()->TextControl('confidence_level', 'verified/probable/disputed/uncertain'),
			amis()->TextControl('description', '关系描述'),
			amis()->TextControl('end_year', 'EndYear'),
			amis()->TextControl('relation_type', '见 KnowledgeTypes::RELATION_TYPES'),
			amis()->TextControl('sort_order', 'SortOrder'),
			amis()->TextControl('source_id', 'SourceId'),
			amis()->TextControl('source_note', '关系来源说明/争议说明'),
			amis()->TextControl('source_reference_id', 'SourceReferenceId'),
			amis()->TextControl('source_type', 'person/place/work/event/civilization/political_entity/region'),
			amis()->TextControl('start_year', 'StartYear'),
			amis()->TextControl('status', 'Status'),
			amis()->TextControl('target_id', 'TargetId'),
			amis()->TextControl('target_type', 'TargetType'),
			amis()->TextControl('time_precision', 'TimePrecision'),
		]);
	}

	public function detail()
	{
		return $this->baseDetail()->body([
			amis()->TextControl('id', 'ID')->static(),
			amis()->TextControl('confidence_level', 'verified/probable/disputed/uncertain')->static(),
			amis()->TextControl('description', '关系描述')->static(),
			amis()->TextControl('end_year', 'EndYear')->static(),
			amis()->TextControl('relation_type', '见 KnowledgeTypes::RELATION_TYPES')->static(),
			amis()->TextControl('sort_order', 'SortOrder')->static(),
			amis()->TextControl('source_id', 'SourceId')->static(),
			amis()->TextControl('source_note', '关系来源说明/争议说明')->static(),
			amis()->TextControl('source_reference_id', 'SourceReferenceId')->static(),
			amis()->TextControl('source_type', 'person/place/work/event/civilization/political_entity/region')->static(),
			amis()->TextControl('start_year', 'StartYear')->static(),
			amis()->TextControl('status', 'Status')->static(),
			amis()->TextControl('target_id', 'TargetId')->static(),
			amis()->TextControl('target_type', 'TargetType')->static(),
			amis()->TextControl('time_precision', 'TimePrecision')->static(),
			amis()->TextControl('created_at', admin_trans('admin.created_at'))->static(),
			amis()->TextControl('updated_at', admin_trans('admin.updated_at'))->static(),
		]);
	}
}