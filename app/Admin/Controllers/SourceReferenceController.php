<?php

namespace App\Admin\Controllers;

use App\Services\Admin\SourceReferenceService;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * 来源引用
 *
 * @property SourceReferenceService $service
 */
class SourceReferenceController extends AdminController
{
	protected string $serviceName = SourceReferenceService::class;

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
				amis()->TableColumn('access_notes', '访问备注/存档信息'),
				amis()->TableColumn('author', 'Author'),
				amis()->TableColumn('external_id', '稳定导入键'),
				amis()->TableColumn('publish_year', 'PublishYear')->sortable(),
				amis()->TableColumn('publisher', 'Publisher'),
				amis()->TableColumn('referenceable_id', 'ReferenceableId'),
				amis()->TableColumn('referenceable_type', 'ReferenceableType'),
				amis()->TableColumn('source_type', '类型：书籍/论文/网站/纪录片等'),
				amis()->TableColumn('status', 'Status'),
				amis()->TableColumn('title', '文献标题'),
				amis()->TableColumn('url', 'Url'),
				amis()->TableColumn('created_at', admin_trans('admin.created_at'))->type('datetime')->sortable(),
				amis()->TableColumn('updated_at', admin_trans('admin.updated_at'))->type('datetime')->sortable(),
				$this->rowActions('dialog')
			]);

		return $this->baseList($crud);
	}

	public function form($isEdit = false)
	{
		return $this->baseForm()->body([
			amis()->TextControl('access_notes', '访问备注/存档信息'),
			amis()->TextControl('author', 'Author'),
			amis()->TextControl('external_id', '稳定导入键'),
			amis()->TextControl('publish_year', 'PublishYear'),
			amis()->TextControl('publisher', 'Publisher'),
			amis()->TextControl('referenceable_id', 'ReferenceableId'),
			amis()->TextControl('referenceable_type', 'ReferenceableType'),
			amis()->TextControl('source_type', '类型：书籍/论文/网站/纪录片等'),
			amis()->TextControl('status', 'Status'),
			amis()->TextControl('title', '文献标题'),
			amis()->TextControl('url', 'Url'),
		]);
	}

	public function detail()
	{
		return $this->baseDetail()->body([
			amis()->TextControl('id', 'ID')->static(),
			amis()->TextControl('access_notes', '访问备注/存档信息')->static(),
			amis()->TextControl('author', 'Author')->static(),
			amis()->TextControl('external_id', '稳定导入键')->static(),
			amis()->TextControl('publish_year', 'PublishYear')->static(),
			amis()->TextControl('publisher', 'Publisher')->static(),
			amis()->TextControl('referenceable_id', 'ReferenceableId')->static(),
			amis()->TextControl('referenceable_type', 'ReferenceableType')->static(),
			amis()->TextControl('source_type', '类型：书籍/论文/网站/纪录片等')->static(),
			amis()->TextControl('status', 'Status')->static(),
			amis()->TextControl('title', '文献标题')->static(),
			amis()->TextControl('url', 'Url')->static(),
			amis()->TextControl('created_at', admin_trans('admin.created_at'))->static(),
			amis()->TextControl('updated_at', admin_trans('admin.updated_at'))->static(),
		]);
	}
}