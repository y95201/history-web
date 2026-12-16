<?php

namespace App\Admin\Controllers;

use App\Services\Admin\HistoricalSceneService;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * 历史场景
 *
 * @property HistoricalSceneService $service
 */
class HistoricalSceneController extends AdminController
{
	protected string $serviceName = HistoricalSceneService::class;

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
				amis()->TableColumn('camera_settings', '镜头设置 JSON'),
				amis()->TableColumn('code_path', '代码生成场景的组件路径'),
				amis()->TableColumn('description', 'Description'),
				amis()->TableColumn('is_code_generated', '是否代码生成场景'),
				amis()->TableColumn('lighting_settings', '光照设置 JSON'),
				amis()->TableColumn('model_file', 'GLB/GLTF 模型文件路径'),
				amis()->TableColumn('name', 'Name'),
				amis()->TableColumn('name_en', 'NameEn'),
				amis()->TableColumn('period_id', 'PeriodId'),
				amis()->TableColumn('place_id', 'PlaceId'),
				amis()->TableColumn('quality', '质量 1-5'),
				amis()->TableColumn('scene_type', '类型：城市/建筑/战场/生活场景等'),
				amis()->TableColumn('script', '场景脚本/叙事内容'),
				amis()->TableColumn('status', 'Status'),
				amis()->TableColumn('texture_url', 'TextureUrl'),
				amis()->TableColumn('view_count', 'ViewCount')->sortable(),
				amis()->TableColumn('year', '场景代表年份')->sortable(),
				amis()->TableColumn('created_at', admin_trans('admin.created_at'))->type('datetime')->sortable(),
				amis()->TableColumn('updated_at', admin_trans('admin.updated_at'))->type('datetime')->sortable(),
				$this->rowActions('dialog')
			]);

		return $this->baseList($crud);
	}

	public function form($isEdit = false)
	{
		return $this->baseForm()->body([
			amis()->TextControl('camera_settings', '镜头设置 JSON'),
			amis()->TextControl('code_path', '代码生成场景的组件路径'),
			amis()->TextControl('description', 'Description'),
			amis()->TextControl('is_code_generated', '是否代码生成场景'),
			amis()->TextControl('lighting_settings', '光照设置 JSON'),
			amis()->TextControl('model_file', 'GLB/GLTF 模型文件路径'),
			amis()->TextControl('name', 'Name'),
			amis()->TextControl('name_en', 'NameEn'),
			amis()->TextControl('period_id', 'PeriodId'),
			amis()->TextControl('place_id', 'PlaceId'),
			amis()->TextControl('quality', '质量 1-5'),
			amis()->TextControl('scene_type', '类型：城市/建筑/战场/生活场景等'),
			amis()->TextControl('script', '场景脚本/叙事内容'),
			amis()->TextControl('status', 'Status'),
			amis()->TextControl('texture_url', 'TextureUrl'),
			amis()->TextControl('view_count', 'ViewCount'),
			amis()->TextControl('year', '场景代表年份'),
		]);
	}

	public function detail()
	{
		return $this->baseDetail()->body([
			amis()->TextControl('id', 'ID')->static(),
			amis()->TextControl('camera_settings', '镜头设置 JSON')->static(),
			amis()->TextControl('code_path', '代码生成场景的组件路径')->static(),
			amis()->TextControl('description', 'Description')->static(),
			amis()->TextControl('is_code_generated', '是否代码生成场景')->static(),
			amis()->TextControl('lighting_settings', '光照设置 JSON')->static(),
			amis()->TextControl('model_file', 'GLB/GLTF 模型文件路径')->static(),
			amis()->TextControl('name', 'Name')->static(),
			amis()->TextControl('name_en', 'NameEn')->static(),
			amis()->TextControl('period_id', 'PeriodId')->static(),
			amis()->TextControl('place_id', 'PlaceId')->static(),
			amis()->TextControl('quality', '质量 1-5')->static(),
			amis()->TextControl('scene_type', '类型：城市/建筑/战场/生活场景等')->static(),
			amis()->TextControl('script', '场景脚本/叙事内容')->static(),
			amis()->TextControl('status', 'Status')->static(),
			amis()->TextControl('texture_url', 'TextureUrl')->static(),
			amis()->TextControl('view_count', 'ViewCount')->static(),
			amis()->TextControl('year', '场景代表年份')->static(),
			amis()->TextControl('created_at', admin_trans('admin.created_at'))->static(),
			amis()->TextControl('updated_at', admin_trans('admin.updated_at'))->static(),
		]);
	}
}