<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\History\HistoricalPeriod;
use App\Models\History\Region;
use App\Models\History\Civilization;
use App\Models\History\PoliticalEntity;
use App\Models\History\HistoricalEvent;
use App\Models\History\HistoricalPerson;

class HistoryDemoSeeder extends Seeder
{
    /**
     * 填充演示历史数据
     * 4 个代表性年份：公元前 500 年、公元 100 年、公元 750 年、公元 1420 年
     */
    public function run(): void
    {
        // 安全保护：本 Seeder 会清空历史表。若已导入近现代数据集（external_id 非空），
        // 直接终止，避免误执行导致 1800—2026 数据被删除。
        if (HistoricalEvent::query()->whereNotNull('external_id')->exists()) {
            $message = '检测到已导入的近现代历史数据（external_id 非空），HistoryDemoSeeder 会清空历史表，已终止执行。';
            $this->command?->warn($message);
            return;
        }

        DB::statement('SET FOREIGN_KEY_CHECKS = 0');

        // 清空历史数据
        HistoricalEvent::query()->delete();
        HistoricalPerson::query()->delete();
        PoliticalEntity::query()->delete();
        Civilization::query()->delete();
        Region::query()->delete();
        HistoricalPeriod::query()->delete();

        DB::statement('SET FOREIGN_KEY_CHECKS = 1');

        // ========== 1. 历史时期 ==========
        $periods = [
            ['name' => '古典时代', 'name_en' => 'Classical Antiquity', 'start_year' => -800, 'end_year' => 500, 'description' => '古希腊罗马文明繁荣时期，东西方文明开始交汇。'],
            ['name' => '中世纪早期', 'name_en' => 'Early Medieval Period', 'start_year' => 500, 'end_year' => 1000, 'description' => '伊斯兰兴起，欧亚大陆多个文明重新洗牌。'],
            ['name' => '中世纪盛期', 'name_en' => 'High Middle Ages', 'start_year' => 1000, 'end_year' => 1400, 'description' => '十字军东征、蒙古西征、东西方贸易繁荣。'],
            ['name' => '文艺复兴与大航海', 'name_en' => 'Renaissance & Age of Discovery', 'start_year' => 1400, 'end_year' => 1700, 'description' => '欧洲文艺复兴、地理大发现、全球体系初建。'],
        ];
        foreach ($periods as $p) {
            HistoricalPeriod::query()->create($p + ['sort_order' => 0, 'status' => 1]);
        }

        // ========== 2. 文明 ==========
        $civilizations = [
            ['name' => '中华文明', 'name_en' => 'Chinese Civilization', 'description' => '世界上最古老的连续文明之一。'],
            ['name' => '希腊罗马文明', 'name_en' => 'Greco-Roman Civilization', 'description' => '西方文明的重要源头。'],
            ['name' => '伊斯兰文明', 'name_en' => 'Islamic Civilization', 'description' => '公元7世纪兴起的世界性文明。'],
            ['name' => '印度文明', 'name_en' => 'Indian Civilization', 'description' => '南亚次大陆的古老文明。'],
            ['name' => '基督教文明', 'name_en' => 'Christian Civilization', 'description' => '以基督教为核心的欧洲文明。'],
            ['name' => '玛雅文明', 'name_en' => 'Maya Civilization', 'description' => '中美洲古老文明。'],
        ];
        foreach ($civilizations as $c) {
            Civilization::query()->create($c + ['sort_order' => 0, 'status' => 1]);
        }

        // ========== 3. 地区 ==========
        $regions = [
            ['name' => '地中海地区', 'name_en' => 'Mediterranean', 'latitude' => 35, 'longitude' => 18, 'description' => '围绕地中海的文明区域。'],
            ['name' => '东亚', 'name_en' => 'East Asia', 'latitude' => 35, 'longitude' => 105, 'description' => '中国、日本、朝鲜半岛等。'],
            ['name' => '西亚', 'name_en' => 'Middle East', 'latitude' => 30, 'longitude' => 45, 'description' => '两河流域、阿拉伯半岛、小亚细亚。'],
            ['name' => '欧洲', 'name_en' => 'Europe', 'latitude' => 50, 'longitude' => 15, 'description' => '欧洲大陆。'],
            ['name' => '印度次大陆', 'name_en' => 'Indian Subcontinent', 'latitude' => 22, 'longitude' => 78, 'description' => '南亚次大陆。'],
            ['name' => '中美洲', 'name_en' => 'Mesoamerica', 'latitude' => 16, 'longitude' => -89, 'description' => '玛雅、阿兹特克文明区域。'],
            ['name' => '南美洲', 'name_en' => 'South America', 'latitude' => -15, 'longitude' => -60, 'description' => '印加等文明区域。'],
            ['name' => '中亚', 'name_en' => 'Central Asia', 'latitude' => 42, 'longitude' => 70, 'description' => '丝绸之路中段。'],
        ];
        foreach ($regions as $r) {
            Region::query()->create($r + ['sort_order' => 0, 'status' => 1]);
        }

        // ========== 4. 政权 ==========
        $civilizations = Civilization::query()->get()->keyBy('name');
        $politicalEntities = [
            // 公元前 500 年
            ['name' => '波斯帝国', 'name_en' => 'Persian Empire', 'type' => '帝国', 'civilization_name' => '希腊罗马文明', 'start_year' => -550, 'end_year' => -330],
            ['name' => '希腊城邦', 'name_en' => 'Greek City-States', 'type' => '城邦联盟', 'civilization_name' => '希腊罗马文明', 'start_year' => -800, 'end_year' => -146],
            ['name' => '周朝', 'name_en' => 'Zhou Dynasty', 'type' => '王朝', 'civilization_name' => '中华文明', 'start_year' => -1046, 'end_year' => -256],
            ['name' => '释迦牟尼时代印度诸国', 'name_en' => 'Mahajanapadas', 'type' => '城邦联盟', 'civilization_name' => '印度文明', 'start_year' => -600, 'end_year' => -300],

            // 公元 100 年
            ['name' => '罗马帝国', 'name_en' => 'Roman Empire', 'type' => '帝国', 'civilization_name' => '希腊罗马文明', 'start_year' => -27, 'end_year' => 1453],
            ['name' => '东汉王朝', 'name_en' => 'Eastern Han Dynasty', 'type' => '王朝', 'civilization_name' => '中华文明', 'start_year' => 25, 'end_year' => 220],
            ['name' => '贵霜帝国', 'name_en' => 'Kushan Empire', 'type' => '帝国', 'civilization_name' => '印度文明', 'start_year' => 30, 'end_year' => 375],
            ['name' => '帕提亚帝国', 'name_en' => 'Parthian Empire', 'type' => '帝国', 'civilization_name' => '伊斯兰文明', 'start_year' => -247, 'end_year' => 224],

            // 公元 750 年
            ['name' => '阿拔斯王朝', 'name_en' => 'Abbasid Caliphate', 'type' => '王朝', 'civilization_name' => '伊斯兰文明', 'start_year' => 750, 'end_year' => 1258],
            ['name' => '唐朝', 'name_en' => 'Tang Dynasty', 'type' => '王朝', 'civilization_name' => '中华文明', 'start_year' => 618, 'end_year' => 907],
            ['name' => '日本奈良时代', 'name_en' => 'Nara Period', 'type' => '王朝', 'civilization_name' => '中华文明', 'start_year' => 710, 'end_year' => 794],
            ['name' => '玛雅古典期', 'name_en' => 'Maya Classic Period', 'type' => '城邦联盟', 'civilization_name' => '玛雅文明', 'start_year' => 250, 'end_year' => 900],

            // 公元 1420 年
            ['name' => '明朝', 'name_en' => 'Ming Dynasty', 'type' => '王朝', 'civilization_name' => '中华文明', 'start_year' => 1368, 'end_year' => 1644],
            ['name' => '奥斯曼帝国', 'name_en' => 'Ottoman Empire', 'type' => '帝国', 'civilization_name' => '伊斯兰文明', 'start_year' => 1299, 'end_year' => 1922],
            ['name' => '文艺复兴时期意大利城邦', 'name_en' => 'Italian City-States', 'type' => '城邦联盟', 'civilization_name' => '基督教文明', 'start_year' => 1300, 'end_year' => 1600],
            ['name' => '印加帝国', 'name_en' => 'Inca Empire', 'type' => '帝国', 'civilization_name' => '玛雅文明', 'start_year' => 1438, 'end_year' => 1533],
        ];

        foreach ($politicalEntities as $pe) {
            $civ = $civilizations->get($pe['civilization_name']);
            PoliticalEntity::query()->create([
                'name' => $pe['name'],
                'name_en' => $pe['name_en'],
                'type' => $pe['type'],
                'civilization_id' => $civ?->id,
                'start_year' => $pe['start_year'],
                'end_year' => $pe['end_year'],
                'description' => $pe['name'] . ' 政权时期。',
                'sort_order' => 0,
                'status' => 1,
            ]);
        }

        // ========== 5. 历史事件 ==========
        $periods = HistoricalPeriod::query()->get()->keyBy('start_year');
        $entities = PoliticalEntity::query()->get();
        $entityMap = $entities->pluck('id', 'name');

        $events = [
            // 公元前 500 年
            [
                'title' => '马拉松战役', 'title_en' => 'Battle of Marathon',
                'period' => '古典时代', 'entity' => '希腊城邦',
                'start_year' => -490, 'location_name' => '希腊马拉松',
                'latitude' => 38.15, 'longitude' => 23.97,
                'summary' => '雅典军队在马拉松平原击败波斯入侵军，捍卫了希腊的自由。战后菲迪皮德斯跑回雅典报捷，马拉松比赛由此得名。',
                'detail' => '公元前 490 年，波斯国王大流士一世派遣约 2.5 万大军入侵希腊。雅典人在米太亚得的率领下，联合普拉提亚援军共约 1.1 万人，在马拉松平原与波斯军队展开决战。希腊军队利用地形优势和密集方阵战术，击溃了波斯军队。战后，雅典士兵菲迪皮德斯从马拉松跑回雅典报捷，全程约 42 公里，现代马拉松比赛即源于此。',
                'background' => '波斯帝国在大流士一世统治下达到鼎盛，企图征服希腊。雅典和埃雷特里亚曾援助米利都起义，这成为波斯入侵的借口。',
                'importance' => 5,
            ],
            [
                'title' => '孔子讲学', 'title_en' => 'Confucius Teaching',
                'period' => '古典时代', 'entity' => '周朝',
                'start_year' => -500, 'location_name' => '中国山东曲阜',
                'latitude' => 35.6, 'longitude' => 117.0,
                'summary' => '孔子创立儒家学派，桃李满天下，弟子三千，贤者七十二。',
                'detail' => '约公元前 500 年，孔子（名丘，字仲尼）在鲁国创立儒家学派。他主张"仁"、"义"、"礼"、"智"、"信"，提出"有教无类"的教育理念，打破了贵族对教育的垄断。孔子周游列国 14 年，晚年回到鲁国整理古籍、弟子三千，贤者七十二人。',
                'importance' => 5,
            ],
            [
                'title' => '释迦牟尼传教', 'title_en' => 'Buddha Teaching',
                'period' => '古典时代', 'entity' => '释迦牟尼时代印度诸国',
                'start_year' => -500, 'location_name' => '印度',
                'latitude' => 25.3, 'longitude' => 82.9,
                'summary' => '佛教在印度创立，佛陀释迦牟尼开始传播四圣谛与八正道。',
                'detail' => '约公元前 500 年（一说公元前 563-483 年），悉达多·乔达摩（释迦牟尼）经过六年苦行后在菩提树下悟道，开始在印度北部传教。他提出四圣谛（苦集灭道）和八正道，创立了佛教。',
                'importance' => 5,
            ],

            // 公元 100 年
            [
                'title' => '罗马帝国鼎盛', 'title_en' => 'Height of Roman Empire',
                'period' => '古典时代', 'entity' => '罗马帝国',
                'start_year' => 100, 'location_name' => '罗马',
                'latitude' => 41.9, 'longitude' => 12.5,
                'summary' => '罗马帝国在图拉真统治下达到领土最大时期，横跨三大洲。',
                'detail' => '公元 100 年左右，罗马帝国处于"五贤帝"时代的黄金期。图拉真皇帝将帝国版图扩展到最大：从大西洋到美索不达米亚，从苏格兰到北非。罗马法律、拉丁语、基督教和罗马道路系统深刻影响了后来的西方文明。',
                'importance' => 5,
            ],
            [
                'title' => '东汉造纸术改进', 'title_en' => 'Paper Making Improved',
                'period' => '古典时代', 'entity' => '东汉王朝',
                'start_year' => 105, 'location_name' => '中国洛阳',
                'latitude' => 34.6, 'longitude' => 112.5,
                'summary' => '蔡伦改进造纸术，用树皮、麻头、破布、旧渔网为原料制造纸张。',
                'detail' => '公元 105 年，东汉宦官蔡伦向汉和帝进献了改进的造纸术。他使用树皮、麻头、破布、旧渔网等廉价材料制造出轻便实用的纸张，大大降低了文化传播的成本。造纸术后来经由阿拉伯人传入欧洲，深刻影响了世界文明进程。',
                'importance' => 5,
            ],
            [
                'title' => '贵霜帝国控制丝绸之路', 'title_en' => 'Kushan Control of Silk Road',
                'period' => '古典时代', 'entity' => '贵霜帝国',
                'start_year' => 100, 'location_name' => '中亚',
                'latitude' => 34.5, 'longitude' => 69.2,
                'summary' => '贵霜帝国控制丝绸之路中段，促进东西方贸易和文化交流。',
                'detail' => '公元 1 世纪至 3 世纪，贵霜帝国横跨中亚、阿富汗和印度北部，成为丝绸之路的关键枢纽。帝国首都迦毕试和塔克西拉成为东西方商品和思想交流的中心，佛教艺术与希腊艺术在此融合。',
                'importance' => 4,
            ],

            // 公元 750 年
            [
                'title' => '阿拔斯王朝建立', 'title_en' => 'Founding of Abbasid Caliphate',
                'period' => '中世纪早期', 'entity' => '阿拔斯王朝',
                'start_year' => 750, 'location_name' => '巴格达',
                'latitude' => 33.3, 'longitude' => 44.4,
                'summary' => '阿拔斯王朝取代倭马亚王朝，伊斯兰文明进入黄金时代。',
                'detail' => '公元 750 年，阿拔斯家族推翻了倭马亚王朝，建立阿拉伯帝国的第二个王朝。新王朝将首都迁至巴格达，在其统治下，伊斯兰文明达到鼎盛。"智慧宫"成为当时世界的学术中心，保存和翻译了大量希腊、波斯、印度的古籍，并发展了代数学、天文学、医学等学科。',
                'importance' => 5,
            ],
            [
                'title' => '唐玄宗天宝年间', 'title_en' => 'Tianbao Era of Tang',
                'period' => '中世纪早期', 'entity' => '唐朝',
                'start_year' => 750, 'location_name' => '长安',
                'latitude' => 34.3, 'longitude' => 108.9,
                'summary' => '盛唐繁华即将终结，安史之乱前的最后太平。',
                'detail' => '公元 750 年是唐玄宗天宝九年，距离安史之乱（755 年）还有五年。此时的唐朝是世界上最强大的帝国之一，长安是当时世界最大的城市，人口超过百万。诗歌、音乐、绘画等艺术形式空前繁荣。',
                'importance' => 4,
            ],
            [
                'title' => '日本奈良时代佛教传播', 'title_en' => 'Buddhism in Nara Japan',
                'period' => '中世纪早期', 'entity' => '日本奈良时代',
                'start_year' => 750, 'location_name' => '奈良',
                'latitude' => 34.7, 'longitude' => 135.8,
                'summary' => '奈良时代，日本全面学习唐朝制度文化，佛教兴盛。',
                'detail' => '公元 750 年前后，日本处于奈良时代（710-794 年）。圣武天皇大力推广佛教，下令在每国设立国分寺，并在奈良建造东大寺，供奉卢舍那大佛。佛教从中国传入日本后，逐渐与日本本土的神道教融合。',
                'importance' => 3,
            ],

            // 公元 1420 年
            [
                'title' => '郑和下西洋', 'title_en' => 'Zheng He\'s Voyages',
                'period' => '文艺复兴与大航海', 'entity' => '明朝',
                'start_year' => 1405, 'end_year' => 1433,
                'location_name' => '中国苏州',
                'latitude' => 32.0, 'longitude' => 119.0,
                'summary' => '明朝郑和七下西洋，远航至东非，是世界航海史上的壮举。',
                'detail' => '从 1405 年到 1433 年，明朝航海家郑和率领当时世界上最大的船队七下西洋。船队访问了东南亚、南亚、中东和东非的 30 多个国家和地区。郑和的航行展示了中国强大的海上实力，但之后明朝停止了远洋活动。郑和船队规模庞大，首次航行就有 240 多艘海船、2.7 万多人，旗舰长达 150 米。',
                'importance' => 5,
            ],
            [
                'title' => '布鲁内莱斯基建造佛罗伦萨大教堂穹顶', 'title_en' => 'Brunelleschi Builds Florence Dome',
                'period' => '文艺复兴与大航海', 'entity' => '文艺复兴时期意大利城邦',
                'start_year' => 1420, 'location_name' => '佛罗伦萨',
                'latitude' => 43.8, 'longitude' => 11.3,
                'summary' => '文艺复兴早期标志性建筑工程，开启了建筑技术新时代。',
                'detail' => '1420 年，佛罗伦萨羊毛行会出资，由布鲁内莱斯基设计建造圣母玛利亚大教堂的穹顶。这个直径 42 米的穹顶没有使用脚手架，也没有外部支撑，是工程史上的奇迹。布鲁内莱斯基发明了新的起重机和施工方法，穹顶于 1436 年建成。',
                'importance' => 5,
            ],
            [
                'title' => '奥斯曼帝国扩张', 'title_en' => 'Ottoman Expansion',
                'period' => '文艺复兴与大航海', 'entity' => '奥斯曼帝国',
                'start_year' => 1420, 'location_name' => '土耳其',
                'latitude' => 41.0, 'longitude' => 29.0,
                'summary' => '奥斯曼帝国继续扩张，准备攻占君士坦丁堡。',
                'detail' => '1420 年，奥斯曼苏丹穆拉德二世正在巴尔干和安纳托利亚扩张，为最终攻占君士坦丁堡（1453 年）做准备。奥斯曼帝国在巴尔干地区已经控制了包括萨洛尼卡在内的重要城市，对拜占庭帝国形成包围态势。',
                'importance' => 4,
            ],
            [
                'title' => '印加帝国鼎盛', 'title_en' => 'Height of Inca Empire',
                'period' => '文艺复兴与大航海', 'entity' => '印加帝国',
                'start_year' => 1420, 'location_name' => '秘鲁',
                'latitude' => -13.5, 'longitude' => -71.5,
                'summary' => '印加帝国在瓦伊纳·卡帕克统治下达到鼎盛，控制安第斯山脉。',
                'detail' => '1420 年，印加帝国正处于扩张顶峰。帕查库特克和图帕克·印加先后征服了秘鲁、厄瓜多尔、玻利维亚、智利北部和阿根廷西北部，建立了南北绵延 4000 公里的大帝国。印加人没有文字，但依靠复杂的道路系统和结绳记事管理庞大的帝国。',
                'importance' => 4,
            ],
        ];

        foreach ($events as $e) {
            $period = HistoricalPeriod::query()->where('name', $e['period'])->first();
            $entity = PoliticalEntity::query()->where('name', $e['entity'])->first();

            HistoricalEvent::query()->create([
                'title' => $e['title'],
                'title_en' => $e['title_en'],
                'period_id' => $period?->id,
                'political_entity_id' => $entity?->id,
                'start_year' => $e['start_year'],
                'end_year' => $e['end_year'] ?? null,
                'year_precision' => 'exact',
                'location_name' => $e['location_name'],
                'latitude' => $e['latitude'],
                'longitude' => $e['longitude'],
                'summary' => $e['summary'],
                'detail' => $e['detail'] ?? null,
                'background' => $e['background'] ?? null,
                'importance' => $e['importance'],
                'status' => 1,
                'sort_order' => 0,
            ]);
        }

        // ========== 6. 历史人物 ==========
        $people = [
            ['name' => '孔子', 'name_en' => 'Confucius', 'civilization' => '中华文明', 'birth_year' => -551, 'death_year' => -479, 'category' => '思想家', 'summary' => '儒家学派创始人，被尊为"至圣先师"。'],
            ['name' => '苏格拉底', 'name_en' => 'Socrates', 'civilization' => '希腊罗马文明', 'birth_year' => -470, 'death_year' => -399, 'category' => '思想家', 'summary' => '古希腊哲学家，柏拉图的老师。'],
            ['name' => '释迦牟尼', 'name_en' => 'Gautama Buddha', 'civilization' => '印度文明', 'birth_year' => -563, 'death_year' => -483, 'category' => '宗教家', 'summary' => '佛教创始人。'],
            ['name' => '柏拉图', 'name_en' => 'Plato', 'civilization' => '希腊罗马文明', 'birth_year' => -428, 'death_year' => -348, 'category' => '思想家', 'summary' => '古希腊哲学家，苏格拉底的学生，亚里士多德的老师。'],
            ['name' => '亚里士多德', 'name_en' => 'Aristotle', 'civilization' => '希腊罗马文明', 'birth_year' => -384, 'death_year' => -322, 'category' => '思想家/科学家', 'summary' => '古希腊哲学家，被誉为"百科全书式的学者"。'],
            ['name' => '亚历山大大帝', 'name_en' => 'Alexander the Great', 'civilization' => '希腊罗马文明', 'birth_year' => -356, 'death_year' => -323, 'category' => '军事家', 'summary' => '马其顿国王，建立了横跨三大洲的庞大帝国。'],
            ['name' => '秦始皇', 'name_en' => 'Qin Shi Huang', 'civilization' => '中华文明', 'birth_year' => -259, 'death_year' => -210, 'category' => '政治家', 'summary' => '中国历史上第一位皇帝，统一六国。'],
            ['name' => '汉武帝', 'name_en' => 'Emperor Wu of Han', 'civilization' => '中华文明', 'birth_year' => -156, 'death_year' => -87, 'category' => '政治家', 'summary' => '西汉皇帝，在位期间派遣张骞出使西域，开辟丝绸之路。'],
            ['name' => '耶稣基督', 'name_en' => 'Jesus Christ', 'civilization' => '基督教文明', 'birth_year' => 4, 'death_year' => 30, 'category' => '宗教家', 'summary' => '基督教创始人。'],
            ['name' => '蔡伦', 'name_en' => 'Cai Lun', 'civilization' => '中华文明', 'birth_year' => 63, 'death_year' => 121, 'category' => '发明家', 'summary' => '改进造纸术，对世界文化传播作出巨大贡献。'],
            ['name' => '图拉真', 'name_en' => 'Trajan', 'civilization' => '希腊罗马文明', 'birth_year' => 53, 'death_year' => 117, 'category' => '政治家/军事家', 'summary' => '罗马帝国五贤帝之一，在位时版图达到最大。'],
            ['name' => '先知穆罕默德', 'name_en' => 'Prophet Muhammad', 'civilization' => '伊斯兰文明', 'birth_year' => 570, 'death_year' => 632, 'category' => '宗教家', 'summary' => '伊斯兰教创始人。'],
            ['name' => '唐玄宗', 'name_en' => 'Emperor Xuanzong of Tang', 'civilization' => '中华文明', 'birth_year' => 685, 'death_year' => 762, 'category' => '政治家', 'summary' => '唐朝皇帝，开创"开元盛世"，后因安史之乱衰败。'],
            ['name' => '郑和', 'name_en' => 'Zheng He', 'civilization' => '中华文明', 'birth_year' => 1371, 'death_year' => 1433, 'category' => '航海家', 'summary' => '明朝航海家，七下西洋。'],
            ['name' => '布鲁内莱斯基', 'name_en' => 'Filippo Brunelleschi', 'civilization' => '基督教文明', 'birth_year' => 1377, 'death_year' => 1446, 'category' => '艺术家/建筑师', 'summary' => '文艺复兴早期建筑师，设计佛罗伦萨大教堂穹顶。'],
            ['name' => '哥伦布', 'name_en' => 'Christopher Columbus', 'civilization' => '基督教文明', 'birth_year' => 1451, 'death_year' => 1506, 'category' => '航海家', 'summary' => '热那亚航海家，1492 年抵达美洲。'],
            ['name' => '达·芬奇', 'name_en' => 'Leonardo da Vinci', 'civilization' => '基督教文明', 'birth_year' => 1452, 'death_year' => 1519, 'category' => '艺术家/科学家', 'summary' => '文艺复兴时期"全人"代表，《蒙娜丽莎》《最后的晚餐》作者。'],
            ['name' => '印加帕查库特克', 'name_en' => 'Pachacuti', 'civilization' => '玛雅文明', 'birth_year' => 1438, 'death_year' => 1471, 'category' => '政治家/军事家', 'summary' => '印加帝国最伟大的皇帝之一，大幅扩张帝国版图。'],
        ];

        foreach ($people as $p) {
            $civ = Civilization::query()->where('name', $p['civilization'])->first();
            HistoricalPerson::query()->create([
                'name' => $p['name'],
                'name_en' => $p['name_en'],
                'civilization_id' => $civ?->id,
                'birth_year' => $p['birth_year'],
                'death_year' => $p['death_year'],
                'category' => $p['category'],
                'summary' => $p['summary'],
                'importance' => 4,
                'status' => 1,
            ]);
        }

        echo "✅ 历史数据填充完成！\n";
        echo "   历史时期: " . HistoricalPeriod::query()->count() . " 条\n";
        echo "   文明: " . Civilization::query()->count() . " 条\n";
        echo "   地区: " . Region::query()->count() . " 条\n";
        echo "   政权: " . PoliticalEntity::query()->count() . " 条\n";
        echo "   历史事件: " . HistoricalEvent::query()->count() . " 条\n";
        echo "   历史人物: " . HistoricalPerson::query()->count() . " 条\n";
    }
}
