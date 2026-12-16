<?php

namespace App\Admin\Controllers;

use App\Services\Admin\HistoricalRouteService;
use Slowlyo\OwlAdmin\Controllers\AdminController;

/**
 * 历史路线
 *
 * @property HistoricalRouteService $service
 */
class HistoricalRouteController extends AdminController
{
	protected string $serviceName = HistoricalRouteService::class;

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
				amis()->TableColumn('alternative_names', 'AlternativeNames'),
				amis()->TableColumn('civilization_id', 'CivilizationId'),
				amis()->TableColumn('confidence_level', 'high/medium/low/unknown'),
				amis()->TableColumn('description', 'Description'),
				amis()->TableColumn('display_color', 'DisplayColor'),
				amis()->TableColumn('display_width', 'DisplayWidth'),
				amis()->TableColumn('end_place_id', 'EndPlaceId'),
				amis()->TableColumn('end_year', 'EndYear')->sortable(),
				amis()->TableColumn('evidence_level', 'documented/reconstructed/approximate/illustrative'),
				amis()->TableColumn('historical_background', 'HistoricalBackground'),
				amis()->TableColumn('line_style', 'solid/dashed'),
				amis()->TableColumn('name', 'Name'),
				amis()->TableColumn('original_name', 'OriginalName'),
				amis()->TableColumn('political_entity_id', 'PoliticalEntityId'),
				amis()->TableColumn('route_geometry', 'GeoJSON LineString'),
				amis()->TableColumn('route_type', 'travel/migration/military/trade/maritime/cultural/diplomatic/exploration/other'),
				amis()->TableColumn('sort_order', 'SortOrder'),
				amis()->TableColumn('source_reference_id', 'SourceReferenceId'),
				amis()->TableColumn('start_place_id', 'StartPlaceId'),
				amis()->TableColumn('start_year', 'StartYear')->sortable(),
				amis()->TableColumn('status', 'Status'),
				amis()->TableColumn('time_precision', 'TimePrecision'),
				amis()->TableColumn('uncertainty_note', '不确定性/争议说明'),
				amis()->TableColumn('created_at', admin_trans('admin.created_at'))->type('datetime')->sortable(),
				amis()->TableColumn('updated_at', admin_trans('admin.updated_at'))->type('datetime')->sortable(),
				$this->rowActions('dialog')
			]);

		return $this->baseList($crud);
	}

	public function form($isEdit = false)
	{
		return $this->baseForm()->body([
			amis()->TextControl('alternative_names', 'AlternativeNames'),
			amis()->TextControl('civilization_id', 'CivilizationId'),
			amis()->TextControl('confidence_level', 'high/medium/low/unknown'),
			amis()->TextControl('description', 'Description'),
			amis()->TextControl('display_color', 'DisplayColor'),
			amis()->TextControl('display_width', 'DisplayWidth'),
			amis()->TextControl('end_place_id', 'EndPlaceId'),
			amis()->TextControl('end_year', 'EndYear'),
			amis()->TextControl('evidence_level', 'documented/reconstructed/approximate/illustrative'),
			amis()->TextControl('historical_background', 'HistoricalBackground'),
			amis()->TextControl('line_style', 'solid/dashed'),
			amis()->TextControl('name', 'Name'),
			amis()->TextControl('original_name', 'OriginalName'),
			amis()->TextControl('political_entity_id', 'PoliticalEntityId'),
			amis()->TextControl('route_geometry', 'GeoJSON LineString'),
			amis()->TextControl('route_type', 'travel/migration/military/trade/maritime/cultural/diplomatic/exploration/other'),
			amis()->TextControl('sort_order', 'SortOrder'),
			amis()->TextControl('source_reference_id', 'SourceReferenceId'),
			amis()->TextControl('start_place_id', 'StartPlaceId'),
			amis()->TextControl('start_year', 'StartYear'),
			amis()->TextControl('status', 'Status'),
			amis()->TextControl('time_precision', 'TimePrecision'),
			amis()->TextControl('uncertainty_note', '不确定性/争议说明'),
		]);
	}

	public function detail()
	{
		return $this->baseDetail()->body([
			amis()->TextControl('id', 'ID')->static(),
			amis()->TextControl('alternative_names', 'AlternativeNames')->static(),
			amis()->TextControl('civilization_id', 'CivilizationId')->static(),
			amis()->TextControl('confidence_level', 'high/medium/low/unknown')->static(),
			amis()->TextControl('description', 'Description')->static(),
			amis()->TextControl('display_color', 'DisplayColor')->static(),
			amis()->TextControl('display_width', 'DisplayWidth')->static(),
			amis()->TextControl('end_place_id', 'EndPlaceId')->static(),
			amis()->TextControl('end_year', 'EndYear')->static(),
			amis()->TextControl('evidence_level', 'documented/reconstructed/approximate/illustrative')->static(),
			amis()->TextControl('historical_background', 'HistoricalBackground')->static(),
			amis()->TextControl('line_style', 'solid/dashed')->static(),
			amis()->TextControl('name', 'Name')->static(),
			amis()->TextControl('original_name', 'OriginalName')->static(),
			amis()->TextControl('political_entity_id', 'PoliticalEntityId')->static(),
			amis()->TextControl('route_geometry', 'GeoJSON LineString')->static(),
			amis()->TextControl('route_type', 'travel/migration/military/trade/maritime/cultural/diplomatic/exploration/other')->static(),
			amis()->TextControl('sort_order', 'SortOrder')->static(),
			amis()->TextControl('source_reference_id', 'SourceReferenceId')->static(),
			amis()->TextControl('start_place_id', 'StartPlaceId')->static(),
			amis()->TextControl('start_year', 'StartYear')->static(),
			amis()->TextControl('status', 'Status')->static(),
			amis()->TextControl('time_precision', 'TimePrecision')->static(),
			amis()->TextControl('uncertainty_note', '不确定性/争议说明')->static(),
			amis()->TextControl('created_at', admin_trans('admin.created_at'))->static(),
			amis()->TextControl('updated_at', admin_trans('admin.updated_at'))->static(),
		]);
	}
}