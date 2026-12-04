<?php

namespace Database\Seeders;

use App\Models\History\Civilization;
use App\Models\History\HistoricalEvent;
use App\Models\History\HistoricalPerson;
use App\Models\History\HistoricalPlace;
use App\Models\History\HistoricalRoute;
use App\Models\History\HistoricalRouteStop;
use App\Models\History\KnowledgeRelation;
use App\Models\History\SourceReference;
use Illuminate\Database\Seeder;

/**
 * RoutesSeeder — 3 条有史料依据的历史路线
 *
 * 1. 丝绸之路（陆上贸易路线，张骞凿空后）— 节点依据《史记·大宛列传》及通行丝路研究
 * 2. 玄奘西行（人物旅行路线，629—645）— 节点依据《大唐西域记》
 * 3. 郑和下西洋（海上航线，1405—1433）— 节点依据《明史·郑和传》《瀛涯胜览》
 *
 * 仅有起点终点证据的航段标记 segment_unknown，不虚构中间地点。
 */
class RoutesSeeder extends Seeder
{
    public function run(): void
    {
        // ---------- 来源 ----------
        $srcData = [
            ['title' => '《史记·大宛列传》', 'author' => '司马迁', 'source_type' => 'book'],
            ['title' => '《大唐西域记》', 'author' => '玄奘、辩机', 'source_type' => 'book', 'publish_year' => 646],
            ['title' => '《明史·郑和传》', 'author' => '张廷玉等', 'source_type' => 'book', 'publish_year' => 1739],
            ['title' => '《瀛涯胜览》', 'author' => '马欢', 'source_type' => 'book', 'publish_year' => 1451],
            ['title' => '《丝绸之路：一部全新的世界史》', 'author' => '彼得·弗兰科潘', 'source_type' => 'book'],
        ];
        $src = [];
        foreach ($srcData as $s) {
            $src[$s['title']] = SourceReference::query()->firstOrCreate(['title' => $s['title']], $s + ['status' => 1]);
        }

        // ---------- 地点（路线节点） ----------
        $placeDefs = [
            ['name' => '敦煌', 'place_type' => 'trade_center', 'latitude' => 40.1421, 'longitude' => 94.6618, 'modern_location' => '今甘肃省敦煌市', 'description' => '河西走廊西端重镇，丝绸之路咽喉，莫高窟所在。', 'civilization_id' => 1],
            ['name' => '疏勒', 'place_type' => 'trade_center', 'latitude' => 39.4704, 'longitude' => 75.9898, 'modern_location' => '今新疆喀什', 'description' => '塔里木盆地西缘绿洲城邦，丝路南北道交汇处。', 'civilization_id' => 1],
            ['name' => '撒马尔罕', 'place_type' => 'trade_center', 'latitude' => 39.6542, 'longitude' => 66.9597, 'modern_location' => '今乌兹别克斯坦撒马尔罕', 'description' => '中亚河中地区核心城市，粟特商业网络中心。', 'civilization_id' => null],
            ['name' => '木鹿', 'place_type' => 'trade_center', 'latitude' => 37.6628, 'longitude' => 62.1925, 'modern_location' => '今土库曼斯坦梅尔夫', 'description' => '呼罗珊地区古代绿洲城市，丝路西段重要节点。', 'civilization_id' => null],
            ['name' => '大马士革', 'place_type' => 'ancient_city', 'latitude' => 33.5138, 'longitude' => 36.2765, 'modern_location' => '今叙利亚大马士革', 'description' => '黎凡特地区最古老的城市之一，地中海东岸贸易枢纽。', 'civilization_id' => null],
            ['name' => '凉州', 'place_type' => 'ancient_city', 'latitude' => 37.9283, 'longitude' => 102.6410, 'modern_location' => '今甘肃省武威市', 'description' => '河西走廊东端重镇，唐代称凉州。', 'civilization_id' => 1],
            ['name' => '瓜州', 'place_type' => 'ancient_city', 'latitude' => 40.5208, 'longitude' => 95.7823, 'modern_location' => '今甘肃省酒泉市瓜州县', 'description' => '玄奘西行出玉门关前的最后据点。', 'civilization_id' => 1],
            ['name' => '高昌', 'place_type' => 'ancient_city', 'latitude' => 42.9513, 'longitude' => 89.1895, 'modern_location' => '今新疆吐鲁番市', 'description' => '麴氏高昌国都城，玄奘曾在此讲经并获资助。', 'civilization_id' => 1],
            ['name' => '龟兹', 'place_type' => 'ancient_city', 'latitude' => 41.7175, 'longitude' => 82.9624, 'modern_location' => '今新疆库车市', 'description' => '塔里木盆地北道大国，佛教文化中心。', 'civilization_id' => 1],
            ['name' => '碎叶', 'place_type' => 'ancient_city', 'latitude' => 42.7833, 'longitude' => 75.2833, 'modern_location' => '今吉尔吉斯斯坦托克马克附近', 'description' => '唐代安西四镇之一，玄奘西行途经。', 'civilization_id' => 1],
            ['name' => '巴米扬', 'place_type' => 'religious_site', 'latitude' => 34.8219, 'longitude' => 67.8269, 'modern_location' => '今阿富汗巴米扬省', 'description' => '古代佛教中心，以巨型立佛闻名。', 'civilization_id' => 4],
            ['name' => '那烂陀', 'place_type' => 'religious_site', 'latitude' => 25.1359, 'longitude' => 85.4442, 'modern_location' => '今印度比哈尔邦', 'description' => '古印度最高佛教学府，玄奘在此求学多年。', 'civilization_id' => 4],
            ['name' => '太仓刘家港', 'place_type' => 'trade_center', 'latitude' => 31.4500, 'longitude' => 121.1000, 'modern_location' => '今江苏省太仓市浏河镇', 'description' => '郑和船队启航港。', 'civilization_id' => 1],
            ['name' => '占城', 'place_type' => 'ancient_city', 'latitude' => 13.7700, 'longitude' => 109.1900, 'modern_location' => '今越南中南部', 'description' => '南海西岸古国，郑和船队首次远航停靠地之一。', 'civilization_id' => null],
            ['name' => '满剌加', 'place_type' => 'trade_center', 'latitude' => 2.1900, 'longitude' => 102.2500, 'modern_location' => '今马来西亚马六甲', 'description' => '马六甲海峡要冲，郑和船队的重要中转基地。', 'civilization_id' => null],
            ['name' => '锡兰', 'place_type' => 'religious_site', 'latitude' => 6.9300, 'longitude' => 79.8500, 'modern_location' => '今斯里兰卡', 'description' => '印度洋岛国，佛教圣地，郑和船队曾至此。', 'civilization_id' => 4],
            ['name' => '古里', 'place_type' => 'trade_center', 'latitude' => 11.2500, 'longitude' => 75.7800, 'modern_location' => '今印度喀拉拉邦科泽科德', 'description' => '印度西海岸重要港口，郑和船队西行终点站之一。', 'civilization_id' => 4],
            ['name' => '忽鲁谟斯', 'place_type' => 'trade_center', 'latitude' => 27.1000, 'longitude' => 56.2700, 'modern_location' => '今伊朗霍尔木兹海峡附近', 'description' => '波斯湾入口贸易重镇。', 'civilization_id' => null],
            ['name' => '麻林地', 'place_type' => 'trade_center', 'latitude' => -3.2200, 'longitude' => 40.1200, 'modern_location' => '今肯尼亚马林迪', 'description' => '东非海岸城邦，郑和船队最远到达地之一。', 'civilization_id' => null],
        ];
        $places = [];
        foreach ($placeDefs as $def) {
            $places[$def['name']] = HistoricalPlace::query()->firstOrCreate(
                ['name' => $def['name']],
                $def + ['status' => 1],
            );
        }
        $changan = HistoricalPlace::query()->where('name', '长安')->first();

        // ---------- 人物 ----------
        $zhangqian = HistoricalPerson::query()->firstOrCreate(['name' => '张骞'], [
            'name_en' => 'Zhang Qian', 'gender' => 'male', 'civilization_id' => 1,
            'birth_year' => -164, 'death_year' => -114,
            'birth_year_precision' => 'approximate', 'death_year_precision' => 'approximate',
            'occupation' => '外交家、探险家', 'category' => '外交家', 'importance' => 5,
            'summary' => '西汉外交家，两次出使西域，开辟中原与中亚的直接联系，史称「凿空」。',
            'biography' => '张骞（约前164—前114），汉中成固人。建元二年（前139）奉汉武帝之命出使大月氏，被匈奴扣留十余年，辗转到达大宛、康居、大月氏、大夏，元朔三年（前126）归汉。元狩四年（前119）再度出使乌孙。其行程被司马迁记入《史记·大宛列传》。',
            'status' => 1,
        ]);
        $xuanzang = HistoricalPerson::query()->firstOrCreate(['name' => '玄奘'], [
            'name_en' => 'Xuanzang', 'gender' => 'male', 'civilization_id' => 1,
            'birth_year' => 602, 'death_year' => 664,
            'birth_year_precision' => 'approximate', 'death_year_precision' => 'exact',
            'occupation' => '高僧、翻译家、旅行家', 'category' => '宗教人物', 'importance' => 5,
            'summary' => '唐代高僧，西行求法十七年，著《大唐西域记》，中国佛教四大译经家之一。',
            'biography' => '玄奘（602—664），俗姓陈，洛州缑氏人。贞观元年（629）自长安西行，经凉州、瓜州、高昌、龟兹、碎叶、撒马尔罕、巴米扬，抵达印度那烂陀寺求学，贞观十九年（645）返回长安，携回佛经六百余部。口述《大唐西域记》记录沿途一百三十八国风土。',
            'status' => 1,
        ]);

        // ---------- 路线 ----------
        HistoricalRouteStop::query()->delete();
        HistoricalRoute::query()->forceDelete();

        $makeRoute = function (array $data, array $stops) {
            $route = HistoricalRoute::query()->create($data);
            foreach ($stops as $i => $s) {
                $place = $s['place'] ?? null;
                HistoricalRouteStop::query()->create([
                    'route_id' => $route->id,
                    'place_id' => $place?->id,
                    'sequence' => $i + 1,
                    'arrival_year' => $s['arrival_year'] ?? null,
                    'departure_year' => $s['departure_year'] ?? null,
                    'time_precision' => $s['time_precision'] ?? 'approximate',
                    'latitude' => $s['lat'] ?? $place?->latitude,
                    'longitude' => $s['lng'] ?? $place?->longitude,
                    'label' => $s['label'] ?? $place?->name,
                    'description' => $s['description'] ?? null,
                    'evidence_level' => $s['evidence_level'] ?? 'documented',
                    'segment_unknown' => $s['segment_unknown'] ?? false,
                    'is_pivot' => $s['is_pivot'] ?? false,
                    'status' => 1,
                ]);
            }
            return $route;
        };

        $silk = $makeRoute([
            'name' => '丝绸之路（陆上主干道）',
            'original_name' => 'Silk Road',
            'route_type' => 'trade',
            'description' => '连接中国与地中海世界的陆上贸易网络主干道，汉代张骞凿空后逐渐形成，唐代达到繁盛。',
            'historical_background' => '丝绸之路并非单一固定道路，而是由多条支线构成的贸易网络。本路线仅呈现主干道上的关键绿洲城市，不代表唯一路径。',
            'start_year' => -130,
            'end_year' => 1450,
            'time_precision' => 'approximate',
            'start_place_id' => $changan?->id,
            'end_place_id' => $places['大马士革']->id,
            'civilization_id' => Civilization::query()->where('name', '中华文明')->value('id'),
            'evidence_level' => 'reconstructed',
            'confidence_level' => 'medium',
            'source_reference_id' => $src['《史记·大宛列传》']->id,
            'uncertainty_note' => '路线节点为史载主要绿洲城市，具体商队行进路径随时代与季节变化，图中连线为示意性主干，不代表唯一路线。',
            'display_color' => '#e08a3c',
            'display_width' => 1.8,
            'line_style' => 'solid',
        ], [
            ['place' => $changan, 'label' => '长安（起点）', 'is_pivot' => true],
            ['place' => $places['敦煌']],
            ['place' => $places['疏勒']],
            ['place' => $places['撒马尔罕']],
            ['place' => $places['木鹿']],
            ['place' => $places['大马士革'], 'label' => '大马士革（西端）', 'is_pivot' => true],
        ]);

        $xizang = $makeRoute([
            'name' => '玄奘西行求法路线',
            'original_name' => 'Xuanzang\'s Journey to the West',
            'route_type' => 'travel',
            'description' => '唐代高僧玄奘自长安出发，经河西走廊、西域、中亚，抵达印度那烂陀寺求法，后携经归国的往返路线。',
            'historical_background' => '玄奘于贞观元年（629）出发，贞观十九年（645）返回长安。沿途见闻由其口述、辩机笔录为《大唐西域记》。',
            'start_year' => 629,
            'end_year' => 645,
            'time_precision' => 'exact',
            'start_place_id' => $changan?->id,
            'end_place_id' => $changan?->id,
            'civilization_id' => Civilization::query()->where('name', '中华文明')->value('id'),
            'evidence_level' => 'documented',
            'confidence_level' => 'high',
            'source_reference_id' => $src['《大唐西域记》']->id,
            'uncertainty_note' => '去程节点依据《大唐西域记》记载；返程路线史料较少，图中以归国节点示意，未逐一复原。',
            'display_color' => '#d4a853',
            'display_width' => 1.8,
            'line_style' => 'solid',
        ], [
            ['place' => $changan, 'arrival_year' => 629, 'label' => '长安（出发）', 'is_pivot' => true],
            ['place' => $places['凉州'], 'arrival_year' => 629],
            ['place' => $places['瓜州'], 'arrival_year' => 629],
            ['place' => $places['高昌'], 'arrival_year' => 630, 'is_pivot' => true],
            ['place' => $places['龟兹'], 'arrival_year' => 630],
            ['place' => $places['碎叶'], 'arrival_year' => 631],
            ['place' => $places['撒马尔罕'], 'arrival_year' => 631],
            ['place' => $places['巴米扬'], 'arrival_year' => 632],
            ['place' => $places['那烂陀'], 'arrival_year' => 633, 'is_pivot' => true, 'description' => '在那烂陀寺求学约五年。'],
            ['lat' => 34.3416, 'lng' => 108.9398, 'arrival_year' => 645, 'label' => '长安（归国）', 'is_pivot' => true, 'description' => '贞观十九年（645）携经返回长安。', 'segment_unknown' => true],
        ]);

        $zhenghe = $makeRoute([
            'name' => '郑和下西洋航线',
            'original_name' => 'Zheng He\'s Voyages',
            'route_type' => 'maritime',
            'description' => '明代郑和率船队七下西洋（1405—1433）的主要海上航线，最远抵达东非海岸。',
            'historical_background' => '郑和船队规模庞大，先后访问东南亚、南亚、阿拉伯半岛与东非三十余国。本路线仅列出史料明确记载的主要停靠港。',
            'start_year' => 1405,
            'end_year' => 1433,
            'time_precision' => 'exact',
            'start_place_id' => $places['太仓刘家港']->id,
            'end_place_id' => $places['麻林地']->id,
            'civilization_id' => Civilization::query()->where('name', '中华文明')->value('id'),
            'evidence_level' => 'documented',
            'confidence_level' => 'medium',
            'source_reference_id' => $src['《明史·郑和传》']->id,
            'uncertainty_note' => '主要停靠港据《明史·郑和传》《瀛涯胜览》记载；各段具体航线受季风影响，图中连线为示意航向。麻林地（东非）为后几次远航到达地。',
            'display_color' => '#3a86c8',
            'display_width' => 1.8,
            'line_style' => 'solid',
        ], [
            ['place' => $places['太仓刘家港'], 'arrival_year' => 1405, 'label' => '刘家港（启航）', 'is_pivot' => true],
            ['place' => $places['占城'], 'arrival_year' => 1405],
            ['place' => $places['满剌加'], 'arrival_year' => 1405, 'is_pivot' => true, 'description' => '船队在此设中转仓储。'],
            ['place' => $places['锡兰'], 'arrival_year' => 1406],
            ['place' => $places['古里'], 'arrival_year' => 1406, 'is_pivot' => true],
            ['place' => $places['忽鲁谟斯'], 'arrival_year' => 1414],
            ['place' => $places['麻林地'], 'arrival_year' => 1418, 'label' => '麻林地（最远）', 'is_pivot' => true],
        ]);

        // ---------- 知识关系（复用第四阶段关系系统） ----------
        $rel = function ($sType, $sId, $type, $tType, $tId, $conf, $srcId, $note) {
            KnowledgeRelation::query()->firstOrCreate(
                [
                    'source_type' => $sType, 'source_id' => $sId,
                    'relation_type' => $type,
                    'target_type' => $tType, 'target_id' => $tId,
                ],
                [
                    'confidence_level' => $conf,
                    'source_reference_id' => $srcId,
                    'source_note' => $note,
                    'status' => 1,
                ],
            );
        };

        $rel('person', $zhangqian->id, 'related_route', 'route', $silk->id, 'verified', $src['《史记·大宛列传》']->id, '张骞两次出使西域，开辟中原与中亚通道。');
        $rel('person', $xuanzang->id, 'related_route', 'route', $xizang->id, 'verified', $src['《大唐西域记》']->id, '玄奘为路线当事人，行程见《大唐西域记》。');
        $rel('person', HistoricalPerson::query()->where('name', '郑和')->value('id'), 'related_route', 'route', $zhenghe->id, 'verified', $src['《明史·郑和传》']->id, '郑和为正使，统领七下西洋船队。');

        $rel('route', $silk->id, 'route_civilization', 'civilization', Civilization::query()->where('name', '中华文明')->value('id'), 'verified', $src['《丝绸之路：一部全新的世界史》']->id, '东方起点为汉唐中国。');
        $rel('route', $xizang->id, 'route_civilization', 'civilization', Civilization::query()->where('name', '中华文明')->value('id'), 'verified', $src['《大唐西域记》']->id, null);
        $rel('route', $zhenghe->id, 'route_civilization', 'civilization', Civilization::query()->where('name', '中华文明')->value('id'), 'verified', $src['《明史·郑和传》']->id, null);

        $zhengheEvent = HistoricalEvent::query()->where('title', '郑和下西洋')->value('id');
        if ($zhengheEvent) {
            $rel('event', $zhengheEvent, 'related_route', 'route', $zhenghe->id, 'verified', $src['《明史·郑和传》']->id, '事件与航线直接对应。');
        }

        $this->command?->info('✅ RoutesSeeder: 路线 ' . HistoricalRoute::count() . ' 条，节点 ' . HistoricalRouteStop::count() . ' 个');
    }
}
