<?php

namespace App\Admin\Controllers;

use App\Admin\Services\DataSourceService;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * @property DataSourceService $service
 */
class DataSourceController extends AdminController
{
    protected string $serviceName = DataSourceService::class;

    public function list()
    {
        $crud = $this->baseCRUD()
            ->headerToolbar([$this->createButton(), ...$this->baseHeaderToolBar()])
            ->filter($this->baseFilter()->body([
                amis()->TextControl('name', '名称')->clearable(),
                amis()->SelectControl('status', '状态')->clearable()->options($this->statusOptions()),
            ]))
            ->columns([
                amis()->TableColumn('id', 'ID')->sortable(),
                amis()->TableColumn('key', '标识'),
                amis()->TableColumn('name', '名称'),
                amis()->TableColumn('institution', '机构'),
                amis()->TableColumn('license', '授权'),
                amis()->TableColumn('commercial_use_allowed', '商业使用')->type('mapping')
                    ->map(['1' => '允许', '0' => '禁止', 'null' => '待核']),
                amis()->TableColumn('status', '状态')->type('mapping')->map($this->statusMap()),
                amis()->TableColumn('last_synced_at', '最近同步'),
                $this->rowActions([$this->rowEditButton(), $this->rowShowButton()]),
            ]);

        return $this->baseList($crud);
    }

    public function form()
    {
        return $this->baseForm()->body([
            amis()->Group()->body([
                amis()->TextControl('key', '稳定标识')->required(),
                amis()->TextControl('name', '名称')->required(),
            ]),
            amis()->Group()->body([
                amis()->TextControl('institution', '机构'),
                amis()->SelectControl('status', '接入状态')->options($this->statusOptions()),
            ]),
            amis()->Group()->body([
                amis()->TextControl('homepage_url', '官方地址'),
                amis()->TextControl('api_url', 'API / 下载地址'),
            ]),
            amis()->TextareaControl('data_description', '数据内容')->rows(2),
            amis()->Group()->body([
                amis()->TextControl('time_coverage', '时间覆盖'),
                amis()->TextControl('geo_coverage', '地理覆盖'),
            ]),
            amis()->Group()->body([
                amis()->TextControl('update_frequency', '更新频率'),
                amis()->TextControl('data_format', '数据格式'),
                amis()->TextControl('access_method', '获取方式'),
            ]),
            amis()->Group()->body([
                amis()->TextControl('license', '授权协议'),
                amis()->TextControl('license_url', '授权链接'),
            ]),
            amis()->Group()->body([
                amis()->SelectControl('commercial_use_allowed', '允许商业使用')
                    ->options([['label' => '允许', 'value' => 1], ['label' => '禁止', 'value' => 0]])->clearable(),
                amis()->SwitchControl('attribution_required', '需要署名'),
            ]),
            amis()->TextareaControl('notes', '备注 / 接入说明')->rows(3),
        ]);
    }

    public function detail()
    {
        return $this->baseDetail()->body([]);
    }

    private function statusOptions(): array
    {
        return [
            ['label' => '已接入', 'value' => 'connected'],
            ['label' => '不可访问', 'value' => 'blocked'],
            ['label' => '授权待核', 'value' => 'license_review'],
            ['label' => '计划中', 'value' => 'planned'],
            ['label' => '暂停', 'value' => 'paused'],
        ];
    }

    private function statusMap(): array
    {
        return [
            'connected' => '已接入', 'blocked' => '不可访问',
            'license_review' => '授权待核', 'planned' => '计划中', 'paused' => '暂停',
        ];
    }
}
