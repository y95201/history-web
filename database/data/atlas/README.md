# Atlas 历史数据集（JSON）

本目录存放**项目内的 JSON 历史数据**，日常只需运行 Laravel 命令即可导入，**不再需要手工导入 SQL 文件**。

## 目录结构

```
database/data/atlas/
├── _manifest.json      # 数据清单：版本、来源、文件列表、年份范围
├── common.json         # 跨世纪共享字典：periods / regions / sources / entities / places / people / works
├── 1800_1899.json      # 该世纪的事件 events + 关系 relations
├── 1900_1999.json
└── 2000_2099.json
```

设计要点：

- **字典与事件分离**：所有实体（人物、政权、地点、著作）集中在 `common.json`，事件按世纪分片。这样事件引用任何实体都能解析，不受文件顺序影响。
- **稳定去重键**：每条记录都有 `key` 字段（= `external_id`）。无 `external_id` 的旧记录用 `auto:<类型>:<md5>` 合成键，保证幂等。
- **可扩展到任意年代**：负数年份（公元前）导出为 `BCE_<起>_<止>.json`。新增世纪只需增加对应 JSON 文件并更新 `_manifest.json`。

## 导入命令

```bash
# 只导入 atlas 数据集（本目录）
php artisan history:import --dataset=atlas

# 只导入某个世纪文件
php artisan history:import --dataset=atlas --file=1900_1999.json

# modern 精编数据 + atlas 全量数据一起导入（推荐用于全新数据库）
php artisan history:import --dataset=all

# 预览不写库 / 只做质量检查
php artisan history:import --dataset=atlas --dry-run
php artisan history:import --validate-only
```

命令采用**三遍导入**：实体 → 事件 → 关系，彻底避免跨文件引用顺序问题。重复执行不会产生重复记录（`updateOrCreate` + `external_id` 去重键）。

## 数据字段

JSON 字段与 `app/Console/Commands/ImportModernHistory.php` 的导入映射一一对应：

| 实体 | 字段（节选） |
|---|---|
| events | key, title, title_en, type, period, entity, place, start_year, start_month, start_day, end_year, precision, confidence_level, controversy, location_name, lat, lng, summary, detail, background, consequence, importance, status, regions[], people[], sources[] |
| people | key, name, name_en, gender, entity, birth_year, death_year, birth_place_key, occupation, category, summary, biography, importance, confidence_level, status, sources[] |
| entities | key, name, type, capital, region, start_year, end_year, description, predecessor, successor, status |
| places | key, name, place_type, region, entity, lat, lng, modern_location, description, status |
| works | key, title, title_en, work_type, period, created_year, creator_display, description, status, sources[] |
| sources | key, title, author, publisher, publish_year, source_type, url, access_notes |

`status` 字段被完整保留：`0` = 草稿（未发布）、`1` = 已发布。旧命令硬编码 `status=1` 的问题已修复。

## 重新生成 JSON

如果数据库有更新，可用导出脚本重新生成本目录（脚本会清空目录内所有 `*.json`）：

```bash
php scripts/export-atlas-json.php \
  --database=myapp \
  --from=-3000 --to=2026 --span=100
```

参数：

- `--database=` 源数据库名
- `--from=` / `--to=` 年份范围（支持负数=公元前）
- `--span=` 每个文件的年跨度（默认 100）
- `--pretty=0` 关闭格式化以减小体积

## 数据来源

当前 JSON 从线上数据库导出快照生成，覆盖 1800—2026 年：6452 个事件、3604 个人物、361 部著作、10193 个来源、311 条知识关系。

扩展到 5000 年时：补充相应年份的 JSON 数据（按上述格式），更新 `_manifest.json`，再运行 `php artisan history:import --dataset=atlas` 即可。
