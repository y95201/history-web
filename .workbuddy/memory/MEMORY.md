# MEMORY.md — 项目长期笔记（myapp / history-web）

## 项目定位
Laravel 13 + Vue3 的历史知识库（atlas 数据集）。数据以 JSON 为版本化真源（`database/data/atlas/`、`modern/`、`enrich/`），经 Artisan 命令导入 MySQL，前端经 API 读取。

## 关键目录
- `database/data/atlas/` — 主数据集。结构：`_manifest.json` + `common.json`（periods/regions/sources/entities/places/people/works）+ 按世纪分片 `1800_1899.json` 等（events + relations）。稳定去重键 = `key` 字段（= external_id，无则 `auto:<类型>:<md5>`）。
- `database/data/modern/` — 精编小批量数据（batch-1..4 + common）。
- `database/data/enrich/focus-00*.json` — 重点事件补全（每条 detail 400–600 字 + sources 溯源）。**注意**：这些事件用自定义 key（`russian_revolution_1917`），库里已有短简介，必须 `--overwrite` 才更新。
- `database/data/labels/` — 译名映射源。优先级：`curated/`（人工精修，最高）> `machine_zh_map.json` > `wikidata_zh_labels.json` > `zh_labels.json`（raw_records 提取）。`works_zh_map.json` 走 `--works-map` 单独通道。
- `scripts/` — `export-atlas-json.php`（DB→JSON，**会清空目录所有 json**）、`export-batch.py`、`gen-bit-zh.py`、`check-curated.py`、`simplify-titles.py`、`translate-titles.py`（MyMemory，额度已耗尽）、`fetch-wikidata-zh-labels.py`（QLever 镜像）。
- `app/Console/Commands/` — `ZhLabelsCommand`（`history:zh-labels`）、`ImportModernHistory`（`history:import --dataset=atlas|all`）、`EnrichFocusData`（`history:enrich`）。

## 译名映射的键约定（易错）
| 组 | 匹配键 | 备注 |
|---|---|---|
| events / people / entities / places | **QID**（`external_id` 去掉 `wikidata:` 前缀） | 换库稳定 |
| works | **行主键 id** 或 **英文标题** | `historical_works` 无 external_id，id 自增会漂移 → **两种键都要写**，命令 lookup 为 `id ?? title` |

## 已验证的坑
- **不要用 myapp 重导出 atlas**：myapp 比 atlas 多约 1600 条事件来自 `data/enrich/focus-*.json`，重导会造成数据重复并改变快照范围。
- **opencc t2s 会把「鮟鱇」转成扩展 B 区生僻字「𩽾𩾌」**，`scripts/simplify-titles.py` 已加守卫：转换结果含非 BMP 字符则保留原文。
- MyMemory 免费翻译 API 匿名配额约 5000 字符，已耗尽；百度/必应/搜狗/有道/腾讯各家免费接口均已失效，Wikidata/zh.wikipedia 直连被墙。
- **网络可达性（本机）**：`dumps.wikimedia.org` ✅（但限速）、`qlever.dev` ✅、`raw.githubusercontent.com` ✅、`pypi.org` ✅、`ftp.acc.umu.se` ✅（**Wikimedia 官方镜像，快 100 倍**）；`zh.wikipedia.org` / `www.wikidata.org` / `huggingface.co` ❌（连接超时）。**dumps 官方站按 IP 限速到 10–30 KB/s，加并发无效**（实测 4/8/16/32 workers 吞吐都是 27–30 KB/s，且多数连接被拒）。
- ⭐ **Wikimedia 镜像站（关键突破）**：`https://ftp.acc.umu.se/mirror/wikimedia.org/dumps/<wiki>/<YYYYMMDD>/` 实测 **1.42 MB/s**（比官方快 140 倍）。镜像按**日期目录**组织，文件名带日期前缀（如 `enwiki-20261201-pages-articles-multistream.xml.bz2`、`zhwiki-20261201-langlinks.sql.gz`）。**必须用同日期的 index + dump 配套**，否则 offset 不同步会导致 Range 抓取解不出内容（官方站的 index 分片与 dump 快照曾不同步，表现为 bz2 解压失败或 0 输出）。
- **bz2 Range 抓取的正确区间**：bzip2 首块是 900KB，**Range 至少 300–400KB 才有输出**（实测 200KB→0 字节，400KB→900KB 输出/31 页，1MB→2.5MB 输出/100 页）。enwiki 每流约 93 个条目、zhwiki 约 100 个；流大小中位数仅 13KB。
- **`iwlinks` 不是 sitelink**：zhwiki `iwlinks` 存的是**正文里的跨 wiki 外链**，导航模板/消歧义链接会严重污染（实测 `Battle of Als` → 「约翰·戈特弗里德·皮耶夫克」）。真正的 sitelink 表是 **`langlinks`**，字段为 `(ll_from`=pageid, `ll_lang`, `ll_title)`，**无 ll_type**（旧笔记里的 `l_from`/`l_type` 是错的）。`ll_lang` 有索引，en 行是最大的一组。
- **QLever 有 IP 级共享配额**（`600s query time / 3600s` + `30s / 60s` 双窗口），共享 IP 下会长期 429，**反复探测只会延长等待**；改 client-id 无效。替代镜像 `https://wikidata.demo.openlinksw.com/sparql`（Virtuoso）不限流，但**其 zh 数据覆盖极稀疏**：冷门条目 zh sitelink 命中 0/300、zh 标签命中 0.7%。该镜像的谓词方向是 `?a schema:about ?qid`（反的），且**不支持 BIND/REPLACE 表达式**，须在 Python 端解析 URI。`dbpedia.org/sparql` 端点可达但**无实际数据**（只返回元数据）；`zh.dbpedia.org` 不通。
- **zhwiki `page_props` 的 `wikibase_item` 覆盖率只有 44%**，冷门条目几乎不在映射里（缺口 6807 个 QID 只命中 14 个 = 0.2%）。
- **库里的中文名是机器译名，与维基规范名系统性不同**：精确匹配命中 40/5973，去括号/年份归一化后 53 条，字符签名 107 条（且有明显误配），**都不能作为匹配依据**。可靠映射只有 sitelink（QID→zhwiki 标题 / en_title→zh_title）这一条路。
- **离线翻译**：`argos-translate` 的包会拖入 torch/stanza，**改用 `ctranslate2` + `sentencepiece` 直接跑 `.argosmodel`**（`pip install --user --no-deps ctranslate2 sentencepiece`）。模型包 `https://argos-net.com/v1/translate-en_zh-1_9.argosmodel`（70MB），索引 `raw.githubusercontent.com/argosopentech/argospm-index/main/index.json`。模型已迁到 `~/.cache/argos-models/translate-en_zh-1_9`（放 /tmp 有被清理风险）。

## 详情页数据补全（2026-12-21 进行中）
- **缺口量化（本地库）**：events 5973 无 detail（disaster_health 2412 / international 1970 / war 1515 / politics 76）；people 579 无 summary+biography；entities 255 无 description；works 298 无 description。
- **已完成**：zhwiki 正文回填首批 **1791 事件 + 138 人物 + 243 政权**，落盘 `database/data/zhwiki/fill-zhwiki.json`，命令 `php artisan history:zhwiki-fill --file=...`（幂等，`--overwrite` 覆盖，`--dry-run` 预览）。截图中的「鼠疫第三次大流行」(id 5678) 已填充 4037 字。
- **管线脚本**：`scripts/fetch_zhwiki.py`（zhwiki multistream Range 定点抓取，~168 条/分）、`scripts/wikitext_to_text.py`（wikitext→summary/detail，注意**先 html.unescape 再清标记**，方括号配平扫描处理嵌套 File 链接）、`scripts/build_zhwiki_fill_batch2.py`、`scripts/parallel_download.py`、`scripts/parse_langlinks.py`、`scripts/fetch_sitelinks_openlink.py`、`scripts/build_fetch_plan.py`。
- **zhwiki multistream 抓取要点**：一个 bzip2 流含 100 个 `<page>`，必须遍历流内全部 page；Range 取 `[off, next_off)`；`http.client` 连接复用提速约 10 倍。
- **剩余缺口的根因**：这批是 19 世纪冷门战役，**zhwiki 根本没收录中文条目**（`杜恩科普`/`巴托奇纳`/`什托库` 全查无）。→ 必须走 **enwiki 正文 → 翻译** 路线。
- **enwiki 索引坑**：`enwiki-latest-pages-articles-multistream-index.txt.bz2` 只有 25 万行（不含历史/重定向），完整 ns0 需用 `enwiki-latest-multistream-index.txt.bz2`。

### 2026-12-21 补充（第二轮，镜像 + dump 全量路线已打通）
- ⭐ **API 站可达性反转**：`en.wikipedia.org` / `zh.wikipedia.org` / `api.wikimedia.org` **全部 SSL 握手失败不可达**；但 **`www.wikidata.org/w/api.php` 可达**（间歇性，超时后重试能成功）。所以「英文维基正文」只能走 dump，**而 QID→条目标题映射可以走 Wikidata API**（`wbgetentities&props=sitelinks|labels|descriptions|claims`，一次 50 个 QID）。
- ⭐ **精确 bz2 流边界抓取（推翻旧结论）**：索引里的 offset **就是 bz2 流起点**，取 `[off, next_off)` 恰好是一个**完整 bz2 成员**，可直接解压——**不需要 400KB 的 min-span**。旧笔记「Range 至少 400KB 才有输出」是因为起点落在了块中间。enwiki 索引 2604 万条目 / 26 万个流，流间距中位 91KB、均值 104KB。
- ⭐ **小 Range 请求是延迟瓶颈而非带宽瓶颈**：单次 150KB 请求固定耗时 2.5–4 秒；吞吐随并发线性增长（1 并发 60KB/s → 12 并发 370KB/s → 24 并发 566KB/s），keep-alive 连接复用再快 1.6 倍。大文件整段下载才是带宽瓶颈（1.4MB/s）。
- ⭐ **`page_props` 才是 QID↔页 的权威映射**（不是 `iwlinks`/`langlinks`）：zhwiki 220 万条、enwiki 1038 万条 `wikibase_item`。用途：`page_props(QID→pageid)` + `multistream index(pageid→标题/偏移)` = **QID → 条目标题 → 字节偏移** 的完整链路，且与语言无关。
- **库内 `title_en` 常是 enwiki 重定向**：839 个标题在 enwiki 上是 `#REDIRECT`（如 Treaty of Maastricht→Maastricht Treaty）。跟随重定向可再拿到 743 篇正文。`scripts/fetch_wiki.py` 会把重定向写入 `<out>.redirect`。
- ⭐ **翻译性能（MPS 反直觉）**：同一模型同一批文本，`MPS + beam=1` = **2300–4100 字符/秒**，而 `MPS + beam=2/4` 暴跌到 **401/481 字符/秒**（MPS 的 beam≥2 走了极差路径），`CPU beam=4` = 449 字符/秒，`CPU beam=1` = 1243 字符/秒。**质量上 beam=1 与 beam=4 几乎无差**，故选 MPS+beam=1。
- **多进程并行翻译反而更慢**：5–6 个 ctranslate2 进程各自默认吃满 12 核 → CPU 超订，实测比单进程还慢。必须 `--intra-threads 1`；但即便如此，单进程 MPS 仍是最优解（GPU 串行更划算）。
- **英文 wikitext 清洗**（`scripts/en_wikitext_to_text.py`）：必须用**括号配平扫描器**剥模板（正则剥不掉嵌套 `{{a|{{b}}}}`），丢弃全部模板只留散文；**保留空格**（中文版 `summarize()` 会删掉所有空白）；删掉名称注释括注 `(Afrikaans: ...)` / `( ; Greek: ...)`，否则译文里出现「（英语：Battle of Spion Kop）」这类噪声。
- **四级降级取源**（`scripts/assemble_fill_payload.py`）：①中文维基条目(80 条) → ②英文维基正文+离线翻译(~4300) → ③仅 Wikidata 元数据（中文标签+英文描述翻译+结构化声明 P585/P17/P131…）→ ④库内结构化字段兜底。④ 的文案要**显式标注「尚未经过史学人工核验」**，不伪装成史料。

### 2026-12-22 补充（第三轮：/tmp 被清空后的重建 + 离线链路定型）
- ⚠️ **/tmp 会被系统清理，所有中间产物必须放持久目录**：本轮开机后 `/tmp` 被清空，dump、译文、元数据全丢。新的工作目录固定为 **`~/.cache/myapp-enrich/{dump,work,out}`**，脚本统一读环境变量 `ENRICH_WORK`（默认仍兼容 /tmp）。模型在 `~/.cache/argos-models/translate-en_zh-1_9`（安全）。
- ⚠️ **本地 MySQL 是 FlyEnv 托管的**，不在 brew 的 datadir 里：真实数据目录 **`~/Library/FlyEnv/server/mysql/data-9.7`**，配置 `~/Library/FlyEnv/server/mysql/my-9.7.cnf`。brew services 起不来（launchctl bootstrap I/O error），要手动起：
  `/opt/homebrew/bin/mysqld --defaults-file=<cnf> --datadir=<data-9.7> --socket=/tmp/mysql.sock --port=3306`
  另有 `history_dump_1207` / `history_dump_full_1207` 两个快照库。
- ⭐ **QLever 是取 Wikidata 标签/描述的最优路径**：`https://qlever.dev/api/wikidata`，**300 个 QID / 1.7 秒**，且不限流（wikidata.org API 是 3–14 QID/s 且频繁 429）。一次查询同时拿 zh/en 标签 + zh/en 描述；再加一条 `?qid ?prop ?value` + `rdfs:label` 就能批量取 P585/P17/P131 等声明。**优先用它，不要用 wikidata.org API。**
- ⭐ **dump 离线映射链路（完全离线，无 API 限流）**：`page_props.sql.gz`（QID→pageid）+ `pages-articles-multistream-index.txt.bz2`（`offset:pageid:title`）→ **QID → 标题 + 字节偏移**。脚本 `scripts/build_qid_offset_map.py`。enwiki page_props 488MB / 1038 万条 `wikibase_item`，解析 37 秒。
- ⚠️ **multistream 索引里的标题用空格，不是下划线**：`Battle of Spion Kop`（不是 `Battle_of_Spion_Kop`）。查表要两种写法都试，否则命中率会从 43% 掉到 0.45%（这个坑让我白扫了一次 2600 万行索引）。
- **覆盖实测（9730 个缺口 QID）**：zhwiki 原生中文条目只有 **80 条（0.8%）**；enwiki 有 **4329 条（44%）**。库内 `title_en` 直接匹配 enwiki 索引再得 4282 条，两条路径**合并去重后 5607 个英文标题**（QID 路径额外贡献 1325 条）。剩余约 44% 走 Wikidata 描述 + 结构化字段拼装。
- **后台任务纪律**：`run_in_background: true` 的命令里**不能再套 `nohup ... &`**（外层命令立刻返回，进程被回收）；前台命令里的 `&` 同样会被清理。长任务一律直接托管，输出重定向到文件。


### 2026-12-22 补充（第四轮：跨库回填 + 线上部署载荷）
- ⭐ **跨库匹配必须用 `external_id`（QID），不能用自增 id**：线上库与本地库 id 分配完全不同（线上 id=1 是马拉松战役，本地 id=1 是孔子）。`history:zhwiki-fill` 的定位顺序改为 `external_id(QID) → 名称/标题(+创作年份) → 英文原名 → 自增 id`。自增 id 兜底**只在载荷行完全没有强键时才允许**，否则跨库会把内容写到无关记录上（命令里有 `id_fallback` 计数，实测应为 0）。
- ⭐ **线上库存在「同一条历史的重复快照」**：例如同一次波茨坦会议既有 `potsdam_1945`（slug）也有 `wikidata:Q151187`（新 QID），水晶之夜、巴黎条约同理。所以 `locate()` 每级匹配都要**优先挑目标字段仍为空的候选**；命令改为 `locateAll()` 返回多条——QID 命中时所有同 QID 的空白记录一起填，著作按「标题+创作年份」命中时也一起填，但事件/人物/政权按标题只填一条（线上有 **12 条都叫 "Treaty of Paris"**，标题有歧义，乱填会串味）。
- ⭐ **消歧义页（disambiguation）必须识别并降级**：enwiki 的消歧义页正文是条目清单（「××可以指：××（1234年）…」），当正文用会让详情页显示成一串名字。判定在**源文本层**做（`scripts/wiki_disambig.py`）：英文用 `may refer to` 导言 + `{{disambiguation}}` 等模板，中文用 `{{消歧义}}`。**不要在译文层判**——译文里的「可以指」既可能是消歧义页也可能是正常句子（「三宝可以指代他」）。
- ⚠️ **模板剥除会留残渣**，必须清洗：①`{{`/`}}` 孤立花括号 ②空括号 `（）` `（，）` `（；）`（译文里会出现嵌套的 `（（））`，单次正则替换只吃内层，**要循环到稳定**）③模板抽取失败的垃圾片段（`{一级='wikitable'！国家！澳大利亚}`）。脚本 `scripts/clean_residue.py`。
- ⚠️ **MySQL `LENGTH()` 是字节数不是字符数**：中文 utf8mb4 一个字 3 字节，统计正文长度必须用 `CHAR_LENGTH()`，否则会误判「内容被截断」。

## 详情页补全（2026-12-22 收尾）
- **部署载荷**：`database/data/zhwiki/fill-deploy.json`（15MB / 13235 条）= 线上独有 QID 事件(11) + 本轮新增 + 本地全量正文 + 线上独有著作(41)。生成脚本 `scripts/build_deploy_payload.py`，去重键用 `external_id` **而不是 id**（跨库 id 会撞）。
- **实跑验证**：把整份线上导出导入 `myapp_online_test` 库实跑 → `event_filled: 6169, person_filled: 3601, entity_filled: 34, work_filled: 338`，**四张表缺口全部归零**，二次运行 0 填充（幂等）。
- **消歧义脏数据修复**：本地库 82 条记录曾被填成消歧义清单，`scripts/build_disambig_fix_payload.py` + `--overwrite` 定向重写（其中 3 条是误报：河北事件/郑和/阿伯，内容本身正常）。
- **线上独有 QID 的 11 条事件**：本地用另一套 QID 或 slug 存同一条历史，标题匹配会串味。已按线上自己的 QID 单独取正文（`scripts/build_online_only_events.py`）：zhwiki 原生 3 条 + enwiki 翻译 5 条 + Wikidata 结构化 3 条。
- ~~**已知遗留**：线上 `political_entities` 只有 115 条（本地 969 条），其中 94 条描述 < 60 字（如「日本=東亞國家」），是历史种子数据自带的占位文案，尚未用维基条目替换——线上无此记录则不算缺页，本地库可另行做「薄内容富化」。~~ → **已于第五轮解决，见下。**

### 2026-12-22 补充（第五轮：薄内容富化）
- ⭐ **「缺口归零」不能只看空值口径**：上一轮按「字段为空」统计，结论是四张表缺口归零，但线上 115 条政权里有 94 条是**类型标签**（「南美洲国家」「东亚国家」）+ 34 条原为空**被填成 5-7 字标签**——非空但零信息量，用户点进详情页等于没内容。**验收必须同时看「<60 字的条数」和「≥200 字的条数」**。
- ⭐ **维基正文清洗的 6 个坑**（每个都会静默污染内容）：
  1. 模板剥除要用**括号配平扫描**（`en_wikitext_to_text.py` 里的 `strip_templates`），正则 `\{\{[^{}]*\}\}` 剥不掉嵌套模板 → 94/386 条残渣 `{{Infoboxcountry}}`
  2. **先剥模板再切分标题**：标题行里常嵌模板（`=== 宗教{{anchor|宗教}}===`），顺序反了标题会残留并混进正文
  3. **语言变体标记 `-{zh-hans:...}-` 要保留简体值**，不能整体删除（否则《物理学的进化》书名变空）；且它常被粗斜体 `'''` 包裹，正则要容忍
  4. **维基表格 `{|...|}` 要单独剥**（不是 `{{`），45 条正文残留 `{|class="wikitable"` 碎片
  5. **`{{lang|it|...}}` 剥除后会留下 `(, , )`**——这种异常输入会让 OPUS-MT 吐出**整串逗号**（White War 条目实测译文崩坏）。`en_wikitext_to_text.py` 要循环清空括号；`translate_ct2.py` 已加输出守卫（逗号崩坏/纯标点译文直接丢弃）
  6. **`is_garbled` 阈值不能是「花括号总数>=4」**——正常正文出现两对括号是常事，这个判据误杀 57/497 条好内容；改为只判「未配对花括号」
- ⚠️ **近作（5 年内）不要去维基取源**：库里有 2025/2026 年的书，维基收录的同名条目必然是无关内容（韩国歌手 Rain、集合论论文 Birk）。必须加**年份合理性校验**。
- ⚠️ **合并脚本的 JSON indent 必须是 1**（与既有 `fill-deploy.json` 一致），用 4 会让 git diff 从 2 千行炸到 20 万行。
- **第五轮产出**：政权 518 条（497 本地 + 21 线上独有 QID）全部富化；著作 38 条（9 条中文维基 + 29 条结构化兜底）。线上测试库实测 entities **0 空 0 薄描述**、113/115 达 200 字以上；works 短条目 38→4。
- **部署命令加 `--overwrite`**：`git pull && php artisan history:zhwiki-fill --file=database/data/zhwiki/fill-deploy.json --overwrite`。不覆盖修不了「已被上一轮填成标签」的 34 条。

### 2026-12-22 补充（第六轮：部署前核验 + 转义残渣 bug）
- ⭐ **验收必须用「线上导出的原始 dump」建纯净库**：`myapp_online_test` 镜像是「第四轮已回填」状态，不是原始态，拿它当基线会得出错误结论。线上 12-21 原始库真实基线：events 空 6169 / people 空 3601 / entities 空 34 / works 空 338。导入 dump 时必须先 `sed` 掉 `SET @@GLOBAL.GTID_PURGED=...` 那行，否则报 3546。
- ⭐ **JSON 转义残渣会静默打断匹配**：载荷构建链上把引号写成 PHP 风格（`\"` / `\'`），**线上库同一条记录也带着同样残渣**，两边形态不一致 → 匹配失败（2 条作品）。修法三件套：①`scripts/fix_escape_residue.py` 清载荷（**保持 indent=1**，否则 diff 从 6 行炸到 20 万行）；②命令加 `normalizeText()` 写入归一化 + `matchValue()` 归一化后再比一次；③**回填前先 `cleanArtifacts()` 洗库**——顺序反了（库脏载荷干净）照样匹配不上。
- ⚠️ **`matchValue()` 的慢路径必须预筛 `LOCATE(CHAR(92), col) > 0`**，否则每次 not_found 都全表扫（13233 次查找 × 6465 行）。快路径精确匹配命中就别走慢路径。
- ⚠️ **MySQL LIKE 里 `\` 是转义符**：`LIKE '%\%'` 扫不出字面反斜杠，必须用 `LOCATE(CHAR(92), col) > 0`。
- ⚠️ **Python 正则里 `r'\"'` 匹配的是普通引号**（不是反斜杠+引号）——扫「转义残渣」时要用 `chr(92)`，否则统计出来的全是引号数，结论全错。
- ⚠️ **PHP 裸 SQL 里写引号转义极易出错**：用 `CHAR(34)` / `CHAR(39)` 表示双/单引号、`CHAR(92)` 表示反斜杠，全无歧义，别用 `'\'"'` 这类嵌套转义。
- ⚠️ **MySQL `CHAR_LENGTH()` 才是字符数**（`LENGTH()` 是字节数），中文正文统计必须用前者。
- **第六轮验收（线上原始库 + 本次回填）**：events 6465/空0/<60字184/≥200字3225；people 3604/空0/101/1026；entities 115/空0/**0**/**113**；works 373/空0/**4**/30。转义残渣 0、`id_fallback` 0、幂等。`work_filled 374 > 载荷 373` 是因为库里有两条同名同年快照（id 354/355），两条都填是对的。
- **`--overwrite` 实测必要性**：不加只能填空，entities 仍剩 81 条薄描述（<60字）、works 38 条；加上后 entities <60字 归 0、works 降到 4 条。


## 当前状态（2026-12-07）
- 英文主标题中文化完成：8612 条人工精修译名（22 个分片），本地库 `history:zh-labels` 回填 8377 条，五张历史表中文覆盖 100%、英文残留 0、繁体残留 0。已推送 origin/main（`a68301b`）。
- 线上部署顺序：`git pull` → `history:enrich` → `history:enrich --file=focus-005.json --overwrite` → `history:zh-labels`。
- **已核实事项**：`history-web/public/` 下 6 个文件（favicon.svg / icons.svg / textures/earth_*.jpg|png，共 1.3M）是 **genuine static assets**，被 `Globe3D.vue` 第 95–100 行真实引用，应继续 tracked。真正的构建产物 `history-web/dist/`（4.0M）已被 `.gitignore` 的 `dist` 规则正确排除，未被 git 追踪。上一阶段「移出 git」的建议前提不成立，无需处理。
- 增补 `data/enrich` / `data/modern` 事件时保持 detail 400–600 字 + sources 溯源。
