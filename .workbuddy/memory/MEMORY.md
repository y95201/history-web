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
- **网络可达性（本机）**：`dumps.wikimedia.org` ✅、`qlever.dev` ✅、`raw.githubusercontent.com` ✅、`pypi.org` ✅；`zh.wikipedia.org` / `www.wikidata.org` / `huggingface.co` ❌（连接超时）。**dumps 服务端按 IP 限速**，单流约 15–40 KB/s，加并发无效（8/16/32 workers 吞吐都是 0.03–0.04 MB/s，且大量连接被拒）。
- **`iwlinks` 不是 sitelink**：zhwiki `iwlinks` 存的是**正文里的跨 wiki 外链**，导航模板/消歧义链接会严重污染（实测 `Battle of Als` → 「约翰·戈特弗里德·皮耶夫克」）。真正的 sitelink 表是 **`langlinks`**（字段 `l_from`=pageid, `l_type`, `l_lang`, `l_title`，`l_type=0` 且 `l_lang='en'`）。`langlinks.sql.gz` 有 291 MB，按上述限速需 2 小时以上，不可行。
- **QLever 有 IP 级共享配额**（`600s query time / 3600s` + `30s / 60s` 双窗口），共享 IP 下会长期 429，**反复探测只会延长等待**。替代镜像 `https://wikidata.demo.openlinksw.com/sparql`（Virtuoso）不限流，但**其 zh 数据覆盖极稀疏**：冷门条目 zh sitelink 命中 0/300、zh 标签命中 0.7%。该镜像的谓词方向是 `?a schema:about ?qid`（反的），且**不支持 BIND/REPLACE 表达式**，须在 Python 端解析 URI。
- **zhwiki `page_props` 的 `wikibase_item` 覆盖率只有 44%**，冷门条目几乎不在映射里（缺口 6807 个 QID 只命中 14 个 = 0.2%）。
- **库里的中文名是机器译名，与维基规范名系统性不同**：精确匹配命中 40/5973，去括号/年份归一化后 53 条，字符签名 107 条（且有明显误配），**都不能作为匹配依据**。可靠映射只有 sitelink（QID→zhwiki 标题）这一条路。

## 详情页数据补全（2026-12-21 进行中）
- **缺口量化（本地库）**：events 5973 无 detail（disaster_health 2412 / international 1970 / war 1515 / politics 76）；people 579 无 summary+biography；entities 255 无 description；works 298 无 description。
- **已完成**：zhwiki 正文回填首批 **1791 事件 + 138 人物 + 243 政权**，落盘 `database/data/zhwiki/fill-zhwiki.json`，命令 `php artisan history:zhwiki-fill --file=...`（幂等，`--overwrite` 覆盖，`--dry-run` 预览）。截图中的「鼠疫第三次大流行」(id 5678) 已填充 4037 字。
- **管线脚本**：`scripts/fetch_zhwiki.py`（zhwiki multistream Range 定点抓取，~168 条/分）、`scripts/wikitext_to_text.py`（wikitext→summary/detail，注意**先 html.unescape 再清标记**，方括号配平扫描处理嵌套 File 链接）、`scripts/build_zhwiki_fill_batch2.py`、`scripts/parallel_download.py`、`scripts/parse_langlinks.py`、`scripts/fetch_sitelinks_openlink.py`、`scripts/build_fetch_plan.py`。
- **zhwiki multistream 抓取要点**：一个 bzip2 流含 100 个 `<page>`，必须遍历流内全部 page；Range 取 `[off, next_off)`；`http.client` 连接复用提速约 10 倍。
- **剩余缺口的根因**：这批是 19 世纪冷门战役，**zhwiki 根本没收录中文条目**（`杜恩科普`/`巴托奇纳`/`什托库` 全查无）。→ 必须走 **enwiki 正文 → 翻译** 路线。翻译方案：`argos-translate`（pip 可装，模型包 `https://argos-net.com/v1/translate-en_zh-1_9.argosmodel`，索引 `raw.githubusercontent.com/argosopentech/argospm-index/main/index.json`）或 LLM 批量翻译。
- **enwiki 索引坑**：`enwiki-latest-pages-articles-multistream-index.txt.bz2` 只有 25 万行（不含历史/重定向），完整 ns0 需用 `enwiki-latest-multistream-index.txt.bz2`。

## 当前状态（2026-12-07）
- 英文主标题中文化完成：8612 条人工精修译名（22 个分片），本地库 `history:zh-labels` 回填 8377 条，五张历史表中文覆盖 100%、英文残留 0、繁体残留 0。已推送 origin/main（`a68301b`）。
- 线上部署顺序：`git pull` → `history:enrich` → `history:enrich --file=focus-005.json --overwrite` → `history:zh-labels`。
- **已核实事项**：`history-web/public/` 下 6 个文件（favicon.svg / icons.svg / textures/earth_*.jpg|png，共 1.3M）是 **genuine static assets**，被 `Globe3D.vue` 第 95–100 行真实引用，应继续 tracked。真正的构建产物 `history-web/dist/`（4.0M）已被 `.gitignore` 的 `dist` 规则正确排除，未被 git 追踪。上一阶段「移出 git」的建议前提不成立，无需处理。
- 增补 `data/enrich` / `data/modern` 事件时保持 detail 400–600 字 + sources 溯源。
