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
- MyMemory 免费翻译 API 匿名配额约 5000 字符，已耗尽；百度/必应/搜狗/有道/腾讯各家免费接口均已失效，Wikidata/zh.wikipedia 直连被墙，**QLever 镜像 `https://qlever.dev/api/wikidata` 可用**。

## 当前状态（2026-12-07）
- 英文主标题中文化完成：8612 条人工精修译名（22 个分片），本地库 `history:zh-labels` 回填 8377 条，五张历史表中文覆盖 100%、英文残留 0、繁体残留 0。已推送 origin/main（`a68301b`）。
- 线上部署顺序：`git pull` → `history:enrich` → `history:enrich --file=focus-005.json --overwrite` → `history:zh-labels`。
- **已核实事项**：`history-web/public/` 下 6 个文件（favicon.svg / icons.svg / textures/earth_*.jpg|png，共 1.3M）是 **genuine static assets**，被 `Globe3D.vue` 第 95–100 行真实引用，应继续 tracked。真正的构建产物 `history-web/dist/`（4.0M）已被 `.gitignore` 的 `dist` 规则正确排除，未被 git 追踪。上一阶段「移出 git」的建议前提不成立，无需处理。
- 增补 `data/enrich` / `data/modern` 事件时保持 detail 400–600 字 + sources 溯源。
