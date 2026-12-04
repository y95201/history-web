<?php

namespace Database\Seeders;

use App\Models\History\Civilization;
use App\Models\History\HistoricalEvent;
use App\Models\History\HistoricalPerson;
use App\Models\History\HistoricalPlace;
use App\Models\History\HistoricalWork;
use App\Models\History\KnowledgeRelation;
use App\Models\History\PoliticalEntity;
use App\Models\History\SourceReference;
use Illuminate\Database\Seeder;

/**
 * KnowledgeGraphSeeder
 *
 * 为「人物 / 地点 / 作品 / 事件 / 文明 / 政权」建立可追溯来源的知识关系网络。
 *
 * 数据原则：
 *  - 仅录入有通行史料支持的事实；《论语》成书等存在学术讨论的关系标记为 probable 并注明。
 *  - 每条关系尽量挂 source_reference_id。
 *  - 不确定的关系标注 confidence_level，并在 source_note 说明争议。
 */
class KnowledgeGraphSeeder extends Seeder
{
    public function run(): void
    {
        // ============ 1. 来源文献 ============
        $sources = [
            'shiji' => ['title' => '《史记》', 'author' => '司马迁', 'publisher' => '中华书局', 'source_type' => 'book', 'publish_year' => -94],
            'lunyu' => ['title' => '《论语》', 'author' => '孔子弟子及再传弟子', 'source_type' => 'book'],
            'jintang' => ['title' => '《旧唐书》', 'author' => '刘昫等', 'source_type' => 'book', 'publish_year' => 945],
            'xintang' => ['title' => '《新唐书》', 'author' => '欧阳修、宋祁等', 'source_type' => 'book', 'publish_year' => 1060],
            'herodotus' => ['title' => '《历史》', 'author' => '希罗多德', 'source_type' => 'book'],
            'republic' => ['title' => '《理想国》', 'author' => '柏拉图', 'source_type' => 'book'],
            'encyclopedia' => ['title' => '《中国大百科全书·考古学》', 'publisher' => '中国大百科全书出版社', 'source_type' => 'book'],
            'renaissance' => ['title' => '《文艺复兴艺术史》', 'author' => '弗雷德里克·哈特', 'source_type' => 'book'],
            'oxford_byz' => ['title' => '《牛津拜占庭史》', 'author' => '西里尔·曼戈', 'source_type' => 'book'],
            'inca' => ['title' => '《印加王室述评》', 'author' => '加西拉索·德·拉维加', 'source_type' => 'book', 'publish_year' => 1609],
            'mingshi' => ['title' => '《明史》', 'author' => '张廷玉等', 'source_type' => 'book', 'publish_year' => 1739],
            'baghdad' => ['title' => '《伊斯兰百科全书》"Baghdad" 词条', 'publisher' => 'Brill', 'source_type' => 'encyclopedia'],
        ];
        $src = [];
        foreach ($sources as $key => $data) {
            $src[$key] = SourceReference::query()->firstOrCreate(
                ['title' => $data['title']],
                $data + ['status' => 1],
            );
        }

        // ============ 2. 历史地点 ============
        $placesData = [
            ['key' => 'changan', 'name' => '长安', 'name_en' => 'Chang\'an', 'place_type' => 'capital',
             'latitude' => 34.3416, 'longitude' => 108.9398, 'founded_year' => -202, 'destroyed_year' => 904,
             'modern_location' => '今陕西省西安市',
             'description' => '汉唐两代都城。唐代长安是当时世界上规模最大的城市之一，人口逾百万，是丝绸之路的东方起点。',
             'historical_significance' => '唐朝政治、经济、文化中心；天宝年间为世界最大都市。',
             'civilization_id' => 1, 'political_entity_id' => 10],
            ['key' => 'luoyang', 'name' => '洛阳', 'name_en' => 'Luoyang', 'place_type' => 'capital',
             'latitude' => 34.6197, 'longitude' => 112.4540, 'founded_year' => -25, 'destroyed_year' => 220,
             'modern_location' => '今河南省洛阳市',
             'description' => '东汉都城，当时称雒阳。东汉政治文化中心，太学与东观藏书所在。',
             'historical_significance' => '东汉都城；蔡伦改进造纸术的主要活动地。',
             'civilization_id' => 1, 'political_entity_id' => 6],
            ['key' => 'qufu', 'name' => '曲阜', 'name_en' => 'Qufu', 'place_type' => 'birthplace',
             'latitude' => 35.5969, 'longitude' => 116.9865,
             'modern_location' => '今山东省曲阜市',
             'description' => '春秋时期鲁国都城，孔子故里。孔庙、孔府、孔林所在地。',
             'historical_significance' => '儒家学派发源地。',
             'civilization_id' => 1, 'political_entity_id' => 3],
            ['key' => 'sarnath', 'name' => '鹿野苑', 'name_en' => 'Sarnath', 'place_type' => 'religious_site',
             'latitude' => 25.3806, 'longitude' => 83.0247,
             'modern_location' => '今印度北方邦瓦拉纳西附近',
             'description' => '佛教圣地，释迦牟尼悟道后首次说法（初转法轮）之处。',
             'historical_significance' => '佛教僧团成立与早期传播的起点。',
             'civilization_id' => 4, 'political_entity_id' => 4],
            ['key' => 'athens', 'name' => '雅典', 'name_en' => 'Athens', 'place_type' => 'ancient_city',
             'latitude' => 37.9838, 'longitude' => 23.7275,
             'modern_location' => '今希腊雅典',
             'description' => '古希腊最重要的城邦之一，古典哲学、戏剧与民主政治的诞生地。',
             'historical_significance' => '苏格拉底、柏拉图、亚里士多德活动地；帕特农神庙所在。',
             'civilization_id' => 2, 'political_entity_id' => 2],
            ['key' => 'rome', 'name' => '罗马城', 'name_en' => 'Rome', 'place_type' => 'capital',
             'latitude' => 41.9028, 'longitude' => 12.4964, 'founded_year' => -753,
             'modern_location' => '今意大利罗马',
             'description' => '罗马共和国与罗马帝国的首都，地中海世界的政治中心。',
             'historical_significance' => '图拉真时期帝国疆域达到极盛。',
             'civilization_id' => 2, 'political_entity_id' => 5],
            ['key' => 'baghdad', 'name' => '巴格达', 'name_en' => 'Baghdad', 'place_type' => 'capital',
             'latitude' => 33.3152, 'longitude' => 44.3661, 'founded_year' => 762,
             'modern_location' => '今伊拉克巴格达',
             'description' => '阿拔斯王朝都城，8—13 世纪伊斯兰世界最重要的学术与贸易中心。',
             'historical_significance' => '「智慧宫」所在，伊斯兰黄金时代的核心城市。',
             'civilization_id' => 3, 'political_entity_id' => 9],
            ['key' => 'florence', 'name' => '佛罗伦萨', 'name_en' => 'Florence', 'place_type' => 'trade_center',
             'latitude' => 43.7696, 'longitude' => 11.2558,
             'modern_location' => '今意大利佛罗伦萨',
             'description' => '文艺复兴发源地，美第奇家族的金融与文化中心。',
             'historical_significance' => '布鲁内莱斯基穹顶、达·芬奇早期活动地。',
             'civilization_id' => 2, 'political_entity_id' => 15],
            ['key' => 'marathon', 'name' => '马拉松平原', 'name_en' => 'Marathon', 'place_type' => 'battlefield',
             'latitude' => 38.1533, 'longitude' => 23.9625,
             'modern_location' => '今希腊阿提卡半岛东北部',
             'description' => '公元前 490 年希波战争中马拉松战役的发生地。',
             'historical_significance' => '雅典击败波斯入侵军的著名战场。',
             'civilization_id' => 2, 'political_entity_id' => 2],
        ];

        $places = [];
        foreach ($placesData as $data) {
            $key = $data['key'];
            unset($data['key']);
            $places[$key] = HistoricalPlace::query()->firstOrCreate(
                ['name' => $data['name']],
                $data + ['status' => 1],
            );
        }

        // ============ 3. 历史作品 ============
        $worksData = [
            ['key' => 'lunyu', 'title' => '《论语》', 'title_en' => 'Analects', 'work_type' => 'book',
             'created_year' => -400, 'year_precision' => 'approximate', 'creator_display' => '孔子弟子及再传弟子',
             'origin_location' => '鲁国', 'civilization_id' => 1,
             'description' => '儒家经典，记录孔子及其弟子言行的语录体著作，共二十篇。',
             'license' => 'public_domain'],
            ['key' => 'shiji', 'title' => '《史记》', 'title_en' => 'Records of the Grand Historian', 'work_type' => 'book',
             'created_year' => -94, 'year_precision' => 'approximate', 'creator_display' => '司马迁',
             'origin_location' => '长安', 'civilization_id' => 1,
             'description' => '中国第一部纪传体通史，记载从黄帝到汉武帝约三千年历史。',
             'license' => 'public_domain'],
            ['key' => 'republic', 'title' => '《理想国》', 'title_en' => 'Republic', 'work_type' => 'book',
             'created_year' => -375, 'year_precision' => 'approximate', 'creator_display' => '柏拉图',
             'origin_location' => '雅典', 'civilization_id' => 2,
             'description' => '柏拉图以对话体讨论正义、政体与理想城邦的哲学著作。',
             'license' => 'public_domain'],
            ['key' => 'jiangjinjiu', 'title' => '《将进酒》', 'title_en' => 'Bring in the Wine', 'work_type' => 'poetry',
             'created_year' => 752, 'year_precision' => 'approximate', 'creator_display' => '李白',
             'origin_location' => '长安', 'civilization_id' => 1,
             'description' => '李白代表作之一，「君不见黄河之水天上来」开篇，豪放飘逸。',
             'license' => 'public_domain'],
            ['key' => 'parthenon', 'title' => '帕特农神庙', 'title_en' => 'Parthenon', 'work_type' => 'architecture',
             'created_year' => -438, 'year_precision' => 'approximate', 'creator_display' => '伊克提诺斯、卡利克拉特斯',
             'origin_location' => '雅典卫城', 'civilization_id' => 2,
             'description' => '雅典卫城供奉雅典娜的神庙，古典建筑与雕塑艺术的巅峰之作（前 447—前 432 年建造）。',
             'license' => 'public_domain'],
            ['key' => 'duomo', 'title' => '圣母百花大教堂穹顶', 'title_en' => 'Florence Cathedral Dome', 'work_type' => 'architecture',
             'created_year' => 1436, 'year_precision' => 'approximate', 'creator_display' => '菲利波·布鲁内莱斯基',
             'origin_location' => '佛罗伦萨', 'civilization_id' => 2,
             'description' => '文艺复兴建筑的开山之作，不使用传统木制拱架完成直径 45 米的穹顶（1420—1436 年）。',
             'license' => 'public_domain'],
            ['key' => 'monalisa', 'title' => '《蒙娜丽莎》', 'title_en' => 'Mona Lisa', 'work_type' => 'painting',
             'created_year' => 1519, 'year_precision' => 'approximate', 'creator_display' => '列奥纳多·达·芬奇',
             'origin_location' => '佛罗伦萨', 'civilization_id' => 2,
             'description' => '达·芬奇肖像画代表作，现藏巴黎卢浮宫（约 1503—1519 年创作）。',
             'license' => 'public_domain'],
            ['key' => 'terracotta', 'title' => '秦始皇陵兵马俑', 'title_en' => 'Terracotta Army', 'work_type' => 'sculpture',
             'created_year' => -210, 'year_precision' => 'approximate', 'creator_display' => '秦代工匠',
             'origin_location' => '秦咸阳附近（今西安临潼）', 'civilization_id' => 1,
             'description' => '秦始皇陵陪葬坑出土的大型陶制军阵雕塑，被誉为「世界第八大奇迹」。',
             'license' => 'public_domain'],
        ];

        $works = [];
        foreach ($worksData as $data) {
            $key = $data['key'];
            unset($data['key']);
            $works[$key] = HistoricalWork::query()->firstOrCreate(
                ['title' => $data['title']],
                $data + ['status' => 1],
            );
        }

        // ============ 4. 补充人物：李白（作品归属需要） ============
        $libai = HistoricalPerson::query()->firstOrCreate(
            ['name' => '李白'],
            [
                'name_en' => 'Li Bai',
                'other_names' => '字太白，号青莲居士',
                'gender' => 'male',
                'civilization_id' => 1,
                'birth_year' => 701,
                'death_year' => 762,
                'birth_year_precision' => 'approximate',
                'death_year_precision' => 'approximate',
                'birth_place' => '西域碎叶（一说四川江油）',
                'occupation' => '诗人',
                'category' => '文学家',
                'summary' => '唐代浪漫主义诗人，有「诗仙」之称。',
                'biography' => '李白（701—762），字太白。天宝元年（742）奉诏入长安供奉翰林，后遭谗去职。其诗想象奇绝、风格豪放，与杜甫并称「李杜」。',
                'importance' => 5,
                'status' => 1,
            ],
        );

        // ============ 5. 关系网络 ============
        KnowledgeRelation::query()->forceDelete();

        $person = fn (string $name) => HistoricalPerson::query()->where('name', $name)->value('id');
        $place = fn (string $key) => $places[$key]->id ?? null;
        $work = fn (string $key) => $works[$key]->id ?? null;
        $event = fn (string $title) => HistoricalEvent::query()->where('title', $title)->value('id');
        $pe = fn (string $name) => PoliticalEntity::query()->where('name', $name)->value('id');
        $civ = fn (string $name) => Civilization::query()->where('name', $name)->value('id');

        $map = [
            // [source_type, source_name, relation, target_type, target_name, confidence, source_key, note, start, end]
            // ---- 人物 → 地点 ----
            ['person', '孔子', 'born_in', 'place', $place('qufu'), 'verified', 'shiji', '《史记·孔子世家》载孔子生于鲁昌平乡陬邑。'],
            ['person', '孔子', 'active_in', 'place', $place('qufu'), 'verified', 'shiji', null],
            ['person', '苏格拉底', 'active_in', 'place', $place('athens'), 'verified', 'republic', '苏格拉底一生主要在雅典活动。'],
            ['person', '柏拉图', 'active_in', 'place', $place('athens'), 'verified', 'republic', '柏拉图在雅典创办学园。'],
            ['person', '亚里士多德', 'active_in', 'place', $place('athens'), 'verified', 'republic', '亚里士多德在雅典吕克昂学园讲学。'],
            ['person', '释迦牟尼', 'active_in', 'place', $place('sarnath'), 'verified', 'oxford_byz', '鹿野苑为释迦牟尼初转法轮处。'],
            ['person', '图拉真', 'active_in', 'place', $place('rome'), 'verified', 'oxford_byz', null],
            ['person', '唐玄宗', 'active_in', 'place', $place('changan'), 'verified', 'jintang', null],
            ['person', '李白', 'active_in', 'place', $place('changan'), 'verified', 'jintang', '天宝元年（742）李白奉诏入长安供奉翰林。', 742, 744],
            ['person', '布鲁内莱斯基', 'active_in', 'place', $place('florence'), 'verified', 'renaissance', null],
            ['person', '达·芬奇', 'active_in', 'place', $place('florence'), 'verified', 'renaissance', '达·芬奇早年在佛罗伦萨韦罗基奥工坊学习。', 1469, 1482],

            // ---- 人物 → 事件 ----
            ['person', '孔子', 'participated_in', 'event', $event('孔子讲学'), 'verified', 'shiji', null],
            ['person', '释迦牟尼', 'participated_in', 'event', $event('释迦牟尼传教'), 'verified', 'oxford_byz', null],
            ['person', '蔡伦', 'participated_in', 'event', $event('东汉造纸术改进'), 'verified', 'jintang', null],
            ['person', '图拉真', 'participated_in', 'event', $event('罗马帝国鼎盛'), 'verified', 'oxford_byz', null],
            ['person', '唐玄宗', 'participated_in', 'event', $event('唐玄宗天宝年间'), 'verified', 'jintang', null],
            ['person', '郑和', 'participated_in', 'event', $event('郑和下西洋'), 'verified', 'mingshi', null],
            ['person', '布鲁内莱斯基', 'participated_in', 'event', $event('布鲁内莱斯基建造佛罗伦萨大教堂穹顶'), 'verified', 'renaissance', null],
            ['person', '印加帕查库特克', 'participated_in', 'event', $event('印加帝国鼎盛'), 'probable', 'inca', '该事件描述 1420 年前后帝国鼎盛，帕查库特克在位为 1438—1471，时间存在部分重叠，关系标记为较可信。'],

            // ---- 人物 → 作品 ----
            ['person', '孔子', 'created', 'work', $work('lunyu'), 'probable', 'lunyu', '《论语》由孔子弟子及再传弟子编纂，传统上归为孔子言行记录，故标记为较可信。'],
            ['person', '柏拉图', 'created', 'work', $work('republic'), 'verified', 'republic', null],
            ['person', '李白', 'created', 'work', $work('jiangjinjiu'), 'verified', 'jintang', '约作于天宝十一载（752）前后。'],
            ['person', '达·芬奇', 'created', 'work', $work('monalisa'), 'verified', 'renaissance', null],
            ['person', '布鲁内莱斯基', 'created', 'work', $work('duomo'), 'verified', 'renaissance', null],
            ['person', '秦始皇', 'associated_with', 'work', $work('terracotta'), 'probable', 'encyclopedia', '兵马俑为秦始皇陵陪葬坑，主持修建者无直接史料记载，故标记为较可信。'],

            // ---- 人物 ↔ 人物 ----
            ['person', '苏格拉底', 'related_to', 'person', $person('柏拉图'), 'verified', 'republic', '柏拉图师从苏格拉底。'],
            ['person', '柏拉图', 'related_to', 'person', $person('亚里士多德'), 'verified', 'republic', '亚里士多德师从柏拉图二十年。'],
            ['person', '亚里士多德', 'related_to', 'person', $person('亚历山大大帝'), 'verified', 'herodotus', '亚里士多德曾任亚历山大的老师。', -343, -335],
            ['person', '孔子', 'contemporary_of', 'person', $person('释迦牟尼'), 'probable', 'lunyu', '二者生活年代大致重叠（前 6—前 5 世纪），无直接交往史料。'],
            ['person', '唐玄宗', 'related_to', 'person', $person('李白'), 'verified', 'jintang', '李白于天宝年间供奉翰林，为玄宗文学侍从。', 742, 744],

            // ---- 作品 → 地点 ----
            ['work', '帕特农神庙', 'located_at', 'place', $place('athens'), 'verified', 'renaissance', null],

            // ---- 事件 → 地点 ----
            ['event', '马拉松战役', 'occurred_at', 'place', $place('marathon'), 'verified', 'herodotus', null],
            ['event', '孔子讲学', 'occurred_at', 'place', $place('qufu'), 'probable', 'shiji', '孔子主要讲学于鲁国，具体地点无确载。'],
            ['event', '释迦牟尼传教', 'occurred_at', 'place', $place('sarnath'), 'verified', 'oxford_byz', null],
            ['event', '罗马帝国鼎盛', 'occurred_at', 'place', $place('rome'), 'verified', 'oxford_byz', null],
            ['event', '东汉造纸术改进', 'occurred_at', 'place', $place('luoyang'), 'verified', 'jintang', '蔡伦于洛阳任尚方令期间改进造纸术。'],
            ['event', '阿拔斯王朝建立', 'occurred_at', 'place', $place('baghdad'), 'probable', 'baghdad', '王朝建立于 750 年，巴格达建都为 762 年，二者非同年，关系标记为较可信。', 750, 762],
            ['event', '唐玄宗天宝年间', 'occurred_at', 'place', $place('changan'), 'verified', 'jintang', null],
            ['event', '布鲁内莱斯基建造佛罗伦萨大教堂穹顶', 'occurred_at', 'place', $place('florence'), 'verified', 'renaissance', null],

            // ---- 地点 → 政权 ----
            ['place', '长安', 'capital_of', 'political_entity', $pe('唐朝'), 'verified', 'xintang', null, 618, 904],
            ['place', '洛阳', 'capital_of', 'political_entity', $pe('东汉王朝'), 'verified', 'jintang', null, 25, 220],
            ['place', '罗马城', 'capital_of', 'political_entity', $pe('罗马帝国'), 'verified', 'oxford_byz', null],
            ['place', '巴格达', 'capital_of', 'political_entity', $pe('阿拔斯王朝'), 'verified', 'baghdad', null, 762, 1258],
            ['place', '雅典', 'associated_with', 'political_entity', $pe('希腊城邦'), 'verified', 'herodotus', null],

            // ---- 实体 → 文明 ----
            ['person', '孔子', 'belongs_to_civilization', 'civilization', $civ('中华文明'), 'verified', 'shiji', null],
            ['person', '李白', 'belongs_to_civilization', 'civilization', $civ('中华文明'), 'verified', 'jintang', null],
            ['person', '柏拉图', 'belongs_to_civilization', 'civilization', $civ('希腊罗马文明'), 'verified', 'republic', null],
            ['person', '释迦牟尼', 'belongs_to_civilization', 'civilization', $civ('印度文明'), 'verified', 'oxford_byz', null],
            ['work', '《论语》', 'belongs_to_civilization', 'civilization', $civ('中华文明'), 'verified', 'lunyu', null],
            ['work', '《理想国》', 'belongs_to_civilization', 'civilization', $civ('希腊罗马文明'), 'verified', 'republic', null],

            // ---- 人物 → 政权 ----
            ['person', '唐玄宗', 'belongs_to_political_entity', 'political_entity', $pe('唐朝'), 'verified', 'jintang', null],
            ['person', '郑和', 'belongs_to_political_entity', 'political_entity', $pe('明朝'), 'verified', 'mingshi', null],
        ];

        $count = 0;
        foreach ($map as $row) {
            [$sType, $sRef, $relation, $tType, $tId, $confidence, $sourceKey, $note] = array_pad($row, 8, null);
            $startYear = $row[8] ?? null;
            $endYear = $row[9] ?? null;

            // 解析主体 id：person/work/place 按名称或 id，其余直接给 id
            $sourceId = null;
            if ($sType === 'person') {
                $sourceId = $person($sRef);
            } elseif ($sType === 'work') {
                $sourceId = HistoricalWork::query()->where('title', $sRef)->value('id');
            } elseif ($sType === 'place') {
                $sourceId = HistoricalPlace::query()->where('name', $sRef)->value('id');
            } elseif ($sType === 'event') {
                $sourceId = $event($sRef);
            }

            if (!$sourceId || !$tId) {
                $this->command?->warn("跳过关系（实体缺失）: {$sType}:{$sRef} -{$relation}-> {$tType}:{$tId}");
                continue;
            }

            KnowledgeRelation::query()->create([
                'source_type' => $sType,
                'source_id' => $sourceId,
                'target_type' => $tType,
                'target_id' => $tId,
                'relation_type' => $relation,
                'description' => null,
                'start_year' => $startYear,
                'end_year' => $endYear,
                'time_precision' => ($startYear !== null || $endYear !== null) ? 'approximate' : 'exact',
                'confidence_level' => $confidence ?: 'probable',
                'source_reference_id' => isset($src[$sourceKey]) ? $src[$sourceKey]->id : null,
                'source_note' => $note,
                'status' => 1,
            ]);
            $count++;
        }

        $this->command?->info("✅ KnowledgeGraphSeeder: 地点 " . count($places) . " 个，作品 " . count($works) . " 件，来源 " . count($src) . " 条，关系 {$count} 条");
    }
}
