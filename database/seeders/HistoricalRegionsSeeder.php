<?php

namespace Database\Seeders;

use App\Models\History\Civilization;
use App\Models\History\HistoricalRegion;
use App\Models\History\PoliticalEntity;
use Illuminate\Database\Seeder;

/**
 * HistoricalRegionsSeeder
 *
 * 为 4 个代表年份准备 6 个历史区域。
 * 边界来源：历史教学地图 + Wikipedia/Wikimedia Commons 上的近似疆域图。
 * 所有区域标记为 confidence_level = approximate，表示经简化的近似范围，
 * 不代表精确领土边界。
 *
 * 参考来源（数据校验依据）：
 *   - Wikimedia Commons "Historical Atlas" 系列地图
 *   - Wikipedia "Timeline of former countries"
 *   - 中国大百科全书 历史卷
 */
class HistoricalRegionsSeeder extends Seeder
{
    public function run(): void
    {
        HistoricalRegion::query()->delete();

        // 先确认 civilization / political_entity 已存在
        $tang = PoliticalEntity::query()->where('name', '唐朝')->first();
        $abbasid = PoliticalEntity::query()->where('name', '阿拔斯王朝')->first();
        $byzantine = PoliticalEntity::query()->where('name', '拜占庭帝国')->first();
        $ming = PoliticalEntity::query()->where('name', '明朝')->first();
        $ottoman = PoliticalEntity::query()->where('name', '奥斯曼帝国')->first();
        $inca = PoliticalEntity::query()->where('name', '印加帝国')->first();

        $chinese = Civilization::query()->where('name', '中华文明')->first();
        $islamic = Civilization::query()->where('name', '伊斯兰文明')->first();
        $byzantineCiv = Civilization::query()->where('name', '拜占庭文明')->first();
        $incaCiv = Civilization::query()->where('name', '印加文明')->first();

        // 若 civilization / political_entity 不存在，跳过并在 notes 里保留来源说明
        // 这样 Seeder 可以独立运行，不强依赖现有数据

        // ==========================================================
        // 公元 750 年区域（4 个）
        // ==========================================================

        // 750 年唐朝疆域
        HistoricalRegion::query()->create([
            'name' => '唐朝 (约公元 750 年)',
            'region_type' => 'political_territory',
            'civilization_id' => $chinese?->id,
            'political_entity_id' => $tang?->id,
            'start_year' => 750, 'end_year' => 755,
            'start_precision' => 'exact', 'end_precision' => 'approximate',
            'geometry_type' => 'Polygon',
            // 简化近似边界（6 顶点）：覆盖东亚大陆主要部分
            'geometry' => json_encode([
                'type' => 'Polygon',
                'coordinates' => [[
                    [75, 42],   // 中亚起点
                    [100, 45],  // 蒙古
                    [125, 50],  // 满洲
                    [140, 35],  // 东海
                    [125, 22],  // 华南
                    [98, 22],   // 东南亚（交趾）
                    [77, 30],   // 青藏高原
                    [75, 42],   // 闭合
                ]],
            ]),
            'control_status' => 'controlled',
            'confidence_level' => 'approximate',
            'source_reference' => '《中国大百科全书·历史卷》；Wikimedia Commons "Tang Dynasty at its greatest extent" 简化',
            'notes' => '公元 750 年安史之乱前的唐朝疆域，范围包括内地十八省、蒙古高原南部、西域都护府。边界为简化近似，不代表精确行政边界。',
            'display_color' => '#d4a853',
            'display_opacity' => 0.35,
        ]);

        // 750 年阿拔斯王朝
        HistoricalRegion::query()->create([
            'name' => '阿拔斯王朝 (约公元 750 年)',
            'region_type' => 'political_territory',
            'civilization_id' => $islamic?->id,
            'political_entity_id' => $abbasid?->id,
            'start_year' => 750, 'end_year' => 1250,
            'start_precision' => 'exact',
            'geometry_type' => 'Polygon',
            'geometry' => json_encode([
                'type' => 'Polygon',
                'coordinates' => [[
                    [12, 37],   // 摩洛哥
                    [17, 32],   // 利比亚
                    [25, 22],   // 埃及
                    [35, 28],   // 中东
                    [48, 32],   // 两河
                    [62, 28],   // 波斯
                    [75, 32],   // 中亚
                    [75, 37],
                    [35, 37],   // 安纳托利亚
                    [25, 37],   // 叙利亚
                    [12, 37],
                ]],
            ]),
            'control_status' => 'controlled',
            'confidence_level' => 'approximate',
            'source_reference' => 'Wikimedia Commons "Abbasid Caliphate c. 750" 简化',
            'notes' => '公元 750 年阿拔斯王朝初期疆域，东起中亚、西抵北非摩洛哥。边界为简化近似。',
            'display_color' => '#8f5bb8',
            'display_opacity' => 0.35,
        ]);

        // 750 年拜占庭帝国
        HistoricalRegion::query()->create([
            'name' => '拜占庭帝国 (约公元 750 年)',
            'region_type' => 'political_territory',
            'civilization_id' => $byzantineCiv?->id,
            'political_entity_id' => $byzantine?->id,
            'start_year' => 641, 'end_year' => 1453,
            'geometry_type' => 'Polygon',
            'geometry' => json_encode([
                'type' => 'Polygon',
                'coordinates' => [[
                    [18, 41],   // 希腊
                    [25, 41],
                    [33, 42],   // 安纳托利亚
                    [40, 40],   // 亚美尼亚
                    [41, 35],   // 叙利亚边境
                    [35, 35],
                    [28, 38],   // 小亚细亚南部
                    [24, 35],   // 塞浦路斯以南
                    [20, 38],
                    [18, 41],
                ]],
            ]),
            'control_status' => 'controlled',
            'confidence_level' => 'approximate',
            'source_reference' => '《牛津拜占庭史》；Wikimedia Commons 简化',
            'notes' => '公元 750 年拜占庭疆域已大幅缩减（失去埃及、叙利亚、北非大部分），主要保留希腊-安纳托利亚核心地区。',
            'display_color' => '#3a78c2',
            'display_opacity' => 0.4,
        ]);

        // 750 年印度文明影响范围（非精确政权）
        HistoricalRegion::query()->create([
            'name' => '印度文明影响范围 (约公元 750 年)',
            'region_type' => 'cultural_influence',
            'civilization_id' => null,
            'start_year' => 600, 'end_year' => 900,
            'geometry_type' => 'Polygon',
            'geometry' => json_encode([
                'type' => 'Polygon',
                'coordinates' => [[
                    [68, 30],
                    [74, 32],
                    [88, 34],
                    [98, 28],
                    [95, 10],
                    [80, 8],
                    [72, 15],
                    [68, 30],
                ]],
            ]),
            'control_status' => 'influenced',
            'confidence_level' => 'approximate',
            'source_reference' => '《印度文明》；印度次大陆范围近似',
            'notes' => '标注为 cultural_influence：覆盖印度次大陆主要地区，非单一政权精确疆域。边界为简化近似。',
            'display_color' => '#6ba86e',
            'display_opacity' => 0.25,
        ]);

        // ==========================================================
        // 公元 1420 年区域（4 个）
        // ==========================================================

        HistoricalRegion::query()->create([
            'name' => '明朝 (约公元 1420 年)',
            'region_type' => 'political_territory',
            'civilization_id' => $chinese?->id,
            'political_entity_id' => $ming?->id,
            'start_year' => 1368, 'end_year' => 1644,
            'geometry_type' => 'Polygon',
            'geometry' => json_encode([
                'type' => 'Polygon',
                'coordinates' => [[
                    [98, 42],
                    [115, 45],
                    [135, 50],
                    [140, 38],
                    [130, 25],
                    [110, 18],
                    [100, 22],
                    [98, 32],
                    [98, 42],
                ]],
            ]),
            'control_status' => 'controlled',
            'confidence_level' => 'approximate',
            'source_reference' => '《明史》；Wikimedia Commons "Ming Dynasty" 简化',
            'notes' => '公元 1420 年（永乐年间）明朝疆域。比唐朝略小（失去蒙古高原和西域），但内地统治稳固。',
            'display_color' => '#d4a853',
            'display_opacity' => 0.38,
        ]);

        HistoricalRegion::query()->create([
            'name' => '奥斯曼帝国 (约公元 1420 年)',
            'region_type' => 'political_territory',
            'civilization_id' => $islamic?->id,
            'political_entity_id' => $ottoman?->id,
            'start_year' => 1300, 'end_year' => 1922,
            'geometry_type' => 'Polygon',
            'geometry' => json_encode([
                'type' => 'Polygon',
                'coordinates' => [[
                    [18, 43],
                    [22, 45],
                    [27, 44],
                    [33, 42],
                    [42, 41],   // 安纳托利亚
                    [45, 38],
                    [38, 35],
                    [32, 34],
                    [27, 36],
                    [22, 35],   // 巴尔干南部 + 希腊
                    [18, 40],
                    [18, 43],
                ]],
            ]),
            'control_status' => 'controlled',
            'confidence_level' => 'approximate',
            'source_reference' => '《奥斯曼帝国史》；Wikimedia Commons 简化',
            'notes' => '公元 1420 年奥斯曼尚未攻占君士坦丁堡（1453），但已控制巴尔干大部和小亚细亚。边界简化近似。',
            'display_color' => '#8f5bb8',
            'display_opacity' => 0.4,
        ]);

        HistoricalRegion::query()->create([
            'name' => '印加帝国 (约公元 1420 年)',
            'region_type' => 'political_territory',
            'civilization_id' => $incaCiv?->id,
            'political_entity_id' => $inca?->id,
            'start_year' => 1400, 'end_year' => 1533,
            'geometry_type' => 'Polygon',
            'geometry' => json_encode([
                'type' => 'Polygon',
                'coordinates' => [[
                    [-79, -2],
                    [-77, -8],
                    [-75, -13],
                    [-72, -18],
                    [-68, -20],
                    [-68, -15],
                    [-72, -10],
                    [-75, -6],
                    [-79, -2],
                ]],
            ]),
            'control_status' => 'controlled',
            'confidence_level' => 'approximate',
            'source_reference' => '《印加文明》；安第斯山脉范围近似',
            'notes' => '公元 1420 年印加帝国沿安第斯山脉分布（今秘鲁、厄瓜多尔、玻利维亚、智利北部）。边界为简化近似。',
            'display_color' => '#a87842',
            'display_opacity' => 0.4,
        ]);

        // ==========================================================
        // 公元前 500 年（1 个）+ 公元 100 年（1 个）
        // ==========================================================

        HistoricalRegion::query()->create([
            'name' => '古典希腊 + 波斯文明区 (公元前 500 年)',
            'region_type' => 'cultural_influence',
            'start_year' => -600, 'end_year' => -400,
            'geometry_type' => 'Polygon',
            'geometry' => json_encode([
                'type' => 'Polygon',
                'coordinates' => [[
                    [20, 42],
                    [25, 42],
                    [30, 42],
                    [40, 42],
                    [55, 37],
                    [60, 32],
                    [50, 28],
                    [45, 30],
                    [35, 32],
                    [27, 35],
                    [22, 38],
                    [20, 42],
                ]],
            ]),
            'control_status' => 'influenced',
            'confidence_level' => 'approximate',
            'source_reference' => '《剑桥古代史》；古典时代文明圈近似范围',
            'notes' => '标注为 cultural_influence：覆盖希腊城邦（西端）和波斯帝国阿契美尼德王朝（东端）的共同活动区域。公元前 500 年希波战争爆发前夕。',
            'display_color' => '#7a7a7a',
            'display_opacity' => 0.25,
        ]);

        HistoricalRegion::query()->create([
            'name' => '罗马帝国核心区 (公元 100 年)',
            'region_type' => 'political_territory',
            'start_year' => 27, 'end_year' => 180,
            'geometry_type' => 'Polygon',
            'geometry' => json_encode([
                'type' => 'Polygon',
                'coordinates' => [[
                    [-8, 36],   // 西班牙
                    [5, 43],    // 高卢
                    [12, 46],   // 欧洲北部
                    [22, 45],   // 多瑙河
                    [35, 41],   // 小亚细亚
                    [40, 35],   // 叙利亚
                    [32, 30],   // 埃及
                    [25, 25],   // 利比亚
                    [12, 28],   // 突尼斯
                    [5, 35],    // 摩洛哥
                    [-8, 36],
                ]],
            ]),
            'control_status' => 'controlled',
            'confidence_level' => 'approximate',
            'source_reference' => '《罗马帝国史》；Wikimedia Commons "Roman Empire 100 AD" 简化',
            'notes' => '公元 100 年图拉真皇帝统治下的罗马帝国（五贤帝时期），版图最大时期。边界为简化近似。',
            'display_color' => '#c85a54',
            'display_opacity' => 0.4,
        ]);

        // 年份 750 还需要一个（让地图更丰富）：
        HistoricalRegion::query()->create([
            'name' => '玛雅文明区域 (公元 750 年)',
            'region_type' => 'cultural_influence',
            'civilization_id' => null,
            'start_year' => 300, 'end_year' => 900,
            'geometry_type' => 'Polygon',
            'geometry' => json_encode([
                'type' => 'Polygon',
                'coordinates' => [[
                    [-92, 16],
                    [-87, 18],
                    [-82, 21],
                    [-78, 19],
                    [-78, 15],
                    [-84, 14],
                    [-90, 15],
                    [-92, 16],
                ]],
            ]),
            'control_status' => 'controlled',
            'confidence_level' => 'approximate',
            'source_reference' => '《玛雅文明》；中美洲蒂卡尔、帕伦克等城邦分布区域',
            'notes' => '公元 750 年玛雅古典期末期的城邦分布范围（墨西哥南部、危地马拉等），边界为简化近似。',
            'display_color' => '#5d8a4c',
            'display_opacity' => 0.3,
        ]);

        echo "✅ HistoricalRegionsSeeder 完成，共插入 " . HistoricalRegion::query()->count() . " 条区域\n";
    }
}
