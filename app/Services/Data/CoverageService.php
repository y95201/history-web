<?php

namespace App\Services\Data;

use App\Models\Data\CoverageSnapshot;
use App\Models\Data\ImportRun;
use App\Models\Data\RawRecord;
use Illuminate\Support\Facades\DB;

/**
 * 数据覆盖率统计。
 *
 * 只统计真实库内数据，不对缺失年份做任何估算或补分。
 */
class CoverageService
{
    public const START_YEAR = 1800;
    public const END_YEAR = 2026;

    /** 地区名称 → 大洲 */
    public const CONTINENTS = [
        '东亚' => '亚洲', '东南亚' => '亚洲', '印度次大陆' => '亚洲', '南亚' => '亚洲',
        '中亚' => '亚洲', '西亚' => '亚洲',
        '欧洲' => '欧洲', '东欧' => '欧洲', '南欧' => '欧洲', '北欧' => '欧洲',
        '巴尔干' => '欧洲', '地中海地区' => '欧洲',
        '北非' => '非洲', '西非' => '非洲', '东非' => '非洲', '中部非洲' => '非洲', '南部非洲' => '非洲',
        '北美' => '北美洲', '中美洲' => '北美洲',
        '南美洲' => '南美洲',
        '大洋洲' => '大洋洲', '太平洋岛屿' => '大洋洲',
        '全球性' => '全球/跨洲',
    ];

    /** 单年多维覆盖 */
    public function yearMetrics(int $year): array
    {
        $events = DB::table('historical_events')
            ->whereNull('deleted_at')->where('status', 1)
            ->where(function ($q) use ($year) {
                $q->where('start_year', $year)
                  ->orWhere(function ($s) use ($year) {
                      $s->where('start_year', '<', $year)
                        ->whereNotNull('end_year')->where('end_year', '>=', $year);
                  });
            });

        $eventIds = (clone $events)->pluck('id');
        $total = $eventIds->count();

        $byType = DB::table('historical_events')
            ->whereIn('id', $eventIds)
            ->selectRaw('COALESCE(event_type, "unknown") as type, COUNT(*) c')
            ->groupBy('type')->orderByDesc('c')->get()
            ->mapWithKeys(fn ($r) => [$r->type => (int) $r->c])->all();

        $regions = DB::table('event_regions as er')
            ->join('regions as r', 'r.id', '=', 'er.region_id')
            ->whereIn('er.event_id', $eventIds)
            ->selectRaw('r.name, COUNT(*) c')->groupBy('r.name')->orderByDesc('c')->get()
            ->map(fn ($r) => ['name' => $r->name, 'events' => (int) $r->c])->values()->all();

        $sourceCount = DB::table('entity_sources')
            ->where('entity_type', 'event')->whereIn('entity_id', $eventIds)
            ->distinct()->count('source_reference_id');

        $people = DB::table('historical_people')
            ->whereNull('deleted_at')->where('status', 1)
            ->where('birth_year', '<=', $year)
            ->where(function ($q) use ($year) {
                $q->whereNull('death_year')->orWhere('death_year', '>=', $year);
            })->count();

        $entities = DB::table('political_entities')
            ->whereNull('deleted_at')->where('status', 1)
            ->where('start_year', '<=', $year)
            ->where(function ($q) use ($year) {
                $q->whereNull('end_year')->orWhere('end_year', '>=', $year);
            })->count();

        $works = DB::table('historical_works')
            ->whereNull('deleted_at')->where('status', 1)
            ->where(function ($q) use ($year) {
                $q->where('created_year', $year)
                  ->orWhere(function ($s) use ($year) {
                      $s->where('creation_start_year', '<=', $year)
                        ->whereNotNull('creation_end_year')->where('creation_end_year', '>=', $year);
                  });
            })->count();

        return [
            'year' => $year,
            'events' => $total,
            'events_with_coords' => DB::table('historical_events')->whereIn('id', $eventIds)
                ->whereNotNull('latitude')->whereNotNull('longitude')->count(),
            'event_types' => $byType,
            'regions' => $regions,
            'sources' => $sourceCount,
            'people_alive' => $people,
            'entities_active' => $entities,
            'works' => $works,
            'has_data' => $total > 0,
        ];
    }

    /** 全局覆盖率报告 */
    public function globalReport(): array
    {
        $modern = DB::table('historical_events')->whereNull('deleted_at')->where('status', 1)
            ->whereBetween('start_year', [self::START_YEAR, self::END_YEAR]);

        $totalEvents = (clone $modern)->count();

        // 年份覆盖：1800—2026
        $yearCounts = (clone $modern)->selectRaw('start_year y, COUNT(*) c')
            ->groupBy('y')->pluck('c', 'y')->all();
        $coveredYears = 0;
        $zeroYears = [];
        $yearRows = [];
        for ($y = self::START_YEAR; $y <= self::END_YEAR; $y++) {
            $c = (int) ($yearCounts[$y] ?? 0);
            if ($c > 0) {
                $coveredYears++;
            } else {
                $zeroYears[] = $y;
            }
            $yearRows[] = ['year' => $y, 'events' => $c];
        }

        // 主题
        $themes = (clone $modern)->selectRaw('COALESCE(event_type, "unknown") t, COUNT(*) c')
            ->groupBy('t')->orderByDesc('c')->get()
            ->map(fn ($r) => ['type' => $r->t, 'events' => (int) $r->c])->all();

        // 大洲（按事件去重）
        $regionRows = DB::table('event_regions as er')
            ->join('historical_events as e', 'e.id', '=', 'er.event_id')
            ->join('regions as r', 'r.id', '=', 'er.region_id')
            ->whereNull('e.deleted_at')->where('e.status', 1)
            ->whereBetween('e.start_year', [self::START_YEAR, self::END_YEAR])
            ->selectRaw('r.name, e.id')->get();
        $continentSets = [];
        foreach ($regionRows as $row) {
            $continent = self::CONTINENTS[$row->name] ?? $row->name;
            $continentSets[$continent][$row->id] = true;
        }
        $continents = [];
        foreach ($continentSets as $name => $set) {
            $continents[] = ['name' => $name, 'events' => count($set)];
        }
        usort($continents, fn ($a, $b) => $b['events'] <=> $a['events']);

        $eventsWithCoords = (clone $modern)->whereNotNull('latitude')->whereNotNull('longitude')->count();
        $eventsWithSources = DB::table('historical_events as e')
            ->whereNull('e.deleted_at')->where('e.status', 1)
            ->whereBetween('e.start_year', [self::START_YEAR, self::END_YEAR])
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('entity_sources as s')
                ->where('s.entity_type', 'event')->whereColumn('s.entity_id', 'e.id'))
            ->count();

        return [
            'range' => [self::START_YEAR, self::END_YEAR],
            'totals' => [
                'events' => $totalEvents,
                'people' => DB::table('historical_people')->whereNull('deleted_at')->where('status', 1)->count(),
                'political_entities' => DB::table('political_entities')->whereNull('deleted_at')->where('status', 1)->count(),
                'places' => DB::table('historical_places')->whereNull('deleted_at')->where('status', 1)->count(),
                'regions' => DB::table('regions')->whereNull('deleted_at')->where('status', 1)->count(),
                'works' => DB::table('historical_works')->whereNull('deleted_at')->where('status', 1)->count(),
                'routes' => DB::table('historical_routes')->whereNull('deleted_at')->where('status', 1)->count(),
                'sources' => DB::table('source_references')->count(),
                'knowledge_relations' => DB::table('knowledge_relations')->count(),
                'raw_records' => RawRecord::count(),
                'import_runs' => ImportRun::count(),
            ],
            'year_coverage' => [
                'years_in_range' => self::END_YEAR - self::START_YEAR + 1,
                'years_with_events' => $coveredYears,
                'ratio' => round($coveredYears / (self::END_YEAR - self::START_YEAR + 1), 4),
                'zero_years' => $zeroYears,
                'years' => $yearRows,
            ],
            'themes' => $themes,
            'continents' => $continents,
            'completeness' => [
                'events_with_coords' => $eventsWithCoords,
                'events_coords_ratio' => $totalEvents ? round($eventsWithCoords / $totalEvents, 4) : 0,
                'events_with_sources' => $eventsWithSources,
                'events_sources_ratio' => $totalEvents ? round($eventsWithSources / $totalEvents, 4) : 0,
                'people_with_birth_year' => DB::table('historical_people')->whereNull('deleted_at')->where('status', 1)->whereNotNull('birth_year')->count(),
                'people_with_birth_coords' => DB::table('historical_people')->whereNull('deleted_at')->where('status', 1)->whereNotNull('birth_latitude')->count(),
                'entities_with_start_year' => DB::table('political_entities')->whereNull('deleted_at')->where('status', 1)->whereNotNull('start_year')->count(),
                'entities_with_sources' => DB::table('political_entities as p')->whereNull('p.deleted_at')->where('p.status', 1)
                    ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('entity_sources as s')
                        ->where('s.entity_type', 'political_entity')->whereColumn('s.entity_id', 'p.id'))->count(),
                'places_with_coords' => DB::table('historical_places')->whereNull('deleted_at')->where('status', 1)->whereNotNull('latitude')->whereNotNull('longitude')->count(),
                'regions_with_events' => count(array_unique($regionRows->pluck('name')->all())),
                'themes_covered' => count($themes),
                'people_missing_birth_year' => DB::table('historical_people')->whereNull('deleted_at')->where('status', 1)->whereNull('birth_year')->count(),
                'places_missing_coords' => DB::table('historical_places')->whereNull('deleted_at')->where('status', 1)->where(fn ($q) => $q->whereNull('latitude')->orWhereNull('longitude'))->count(),
            ],
            'computed_at' => now()->toDateTimeString(),
        ];
    }

    /** 保存快照，便于前后对比 */
    public function snapshot(): array
    {
        $global = $this->globalReport();
        CoverageSnapshot::updateOrCreate(
            ['scope' => 'global', 'scope_key' => '1800-2026'],
            ['metrics' => $global, 'computed_at' => now()]
        );

        foreach ([1900, 1945, 1960, 1989, 2000, 2020] as $year) {
            CoverageSnapshot::updateOrCreate(
                ['scope' => 'year', 'scope_key' => (string) $year],
                ['metrics' => $this->yearMetrics($year), 'computed_at' => now()]
            );
        }

        return $global;
    }
}
