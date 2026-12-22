#!/usr/bin/env bash
# 历史库详情页补全 —— 端到端流水线
#
# 用法:
#   ENRICH_WORK=~/.cache/myapp-enrich/work bash scripts/run_enrich_pipeline.sh
#
# 阶段（每步都可单独重跑，都有断点续跑）：
#   1. dump 下载     镜像站拉 enwiki/zhwiki 的 page_props 与 multistream 索引
#   2. 离线映射     page_props + 索引 -> QID -> 标题 -> 字节偏移
#   3. 元数据       QLever（优先）/ wikidata API（兜底）取标签、描述、结构化声明
#   4. 正文抓取     按精确 bz2 流边界 Range 抓取条目正文
#   5. 清洗+翻译    wikitext -> 纯文本 -> 本地 MPS 机器翻译
#   6. 装配+回填    四级降级取源 -> fill_payload.json -> history:zhwiki-fill
set -euo pipefail

WORK="${ENRICH_WORK:-$HOME/.cache/myapp-enrich/work}"
DUMP="$WORK/dump"
OUT="${ENRICH_OUT:-$WORK/out}"
BASE="https://ftp.acc.umu.se/mirror/wikimedia.org/dumps"
DAY="${WIKI_DAY:-20261201}"
MODEL="${ENRICH_MODEL:-$HOME/.cache/argos-models/translate-en_zh-1_9}"
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

export ENRICH_WORK="$WORK"
mkdir -p "$DUMP" "$OUT"

say() { printf '\n\033[1;36m==> %s\033[0m\n' "$*"; }

# ---------------------------------------------------------------- 1. dump 下载
say "1/6 下载 dump（镜像站，可断点续传）"
fetch() {
  local url="$1" dest="$2"
  [ -s "$dest" ] && return 0
  echo "  下载 $dest"
  curl -sS -C - --retry 8 --retry-delay 3 --retry-all-errors --max-time 3000 -o "$dest" "$url"
}
fetch "$BASE/enwiki/$DAY/enwiki-$DAY-pages-articles-multistream-index.txt.bz2" "$DUMP/enwiki-index.txt.bz2"
fetch "$BASE/enwiki/$DAY/enwiki-$DAY-page_props.sql.gz"                    "$DUMP/enwiki-page_props.sql.gz"
fetch "$BASE/zhwiki/$DAY/zhwiki-$DAY-pages-articles-multistream-index.txt.bz2" "$DUMP/zhwiki-index.txt.bz2"
fetch "$BASE/zhwiki/$DAY/zhwiki-$DAY-page_props.sql.gz"                    "$DUMP/zhwiki-page_props.sql.gz"

# ------------------------------------------------------------ 2. 缺口清单导出
say "2/6 导出库内缺口清单"
cd "$ROOT"
php artisan tinker --execute='
$W=getenv("ENRICH_WORK");
$fh=fopen($W."/gaps.tsv","w");
foreach(\DB::table("historical_events")->where(function($q){$q->whereNull("detail")->orWhere("detail","");})->get(["id","external_id","title","title_en"]) as $r)
  fwrite($fh,implode("\t",[$r->id,$r->external_id,$r->title,$r->title_en])."\n");
fclose($fh);
$fh=fopen($W."/gaps_people.tsv","w");
foreach(\DB::table("historical_people")->where(function($q){$q->whereNull("biography")->orWhere("biography","");})->get(["id","external_id","name","name_en"]) as $r)
  fwrite($fh,implode("\t",[$r->id,$r->external_id,$r->name,$r->name_en])."\n");
fclose($fh);
$fh=fopen($W."/gaps_entities.tsv","w");
foreach(\DB::table("political_entities")->where(function($q){$q->whereNull("description")->orWhere("description","");})->get(["id","external_id","name","name_en"]) as $r)
  fwrite($fh,implode("\t",[$r->id,$r->external_id,$r->name,$r->name_en])."\n");
fclose($fh);
$fh=fopen($W."/gaps_works.tsv","w");
foreach(\DB::table("historical_works")->where(function($q){$q->whereNull("description")->orWhere("description","");})->get(["id","title","title_en"]) as $r)
  fwrite($fh,implode("\t",[$r->id,$r->title,$r->title_en])."\n");
fclose($fh);
echo "缺口清单已导出\n";'

# ------------------------------------------------------------ 3. 离线 QID 映射
say "3/6 建立 QID -> 条目标题/偏移 映射"
python3 scripts/build_qid_offset_map.py --page-props "$DUMP/enwiki-page_props.sql.gz" \
    --index "$DUMP/enwiki-index.txt.bz2" --out "$WORK/en_qid_offset.tsv"
python3 scripts/build_qid_offset_map.py --page-props "$DUMP/zhwiki-page_props.sql.gz" \
    --index "$DUMP/zhwiki-index.txt.bz2" --out "$WORK/zh_qid_offset.tsv"

# ------------------------------------------------------------ 4. 元数据
say "4/6 拉取 Wikidata 元数据（QLever 优先，API 兜底）"
python3 scripts/fetch_qlever_meta.py || true
python3 scripts/fetch_wikidata_sitelinks.py --shard 0 --of-shards 1 || true

# ------------------------------------------------------------ 5. 正文抓取
say "5/6 抓取维基正文"
python3 - <<'PY'
import os
W = os.environ['ENRICH_WORK']
titles = set()
for p in (W + '/en_qid_offset.tsv',):
    if not os.path.exists(p):
        continue
    for line in open(p, encoding='utf-8'):
        f = line.rstrip('\n').split('\t')
        if len(f) > 1 and f[1]:
            titles.add(f[1])
for p in (W + '/gaps.tsv', W + '/gaps_people.tsv', W + '/gaps_entities.tsv', W + '/gaps_works.tsv'):
    if not os.path.exists(p):
        continue
    for line in open(p, encoding='utf-8'):
        f = line.rstrip('\n').split('\t')
        for i in (2, 3):
            if len(f) > i and f[i] and f[i][0].isascii() and f[i][0].isupper():
                titles.add(f[i])
with open(W + '/en_wanted_titles.txt', 'w', encoding='utf-8') as fo:
    for t in sorted(titles):
        fo.write(t + '\n')
print('候选英文标题:', len(titles))
PY
python3 scripts/index_lookup.py --index "$DUMP/enwiki-index.txt.bz2" \
    --titles "$WORK/en_wanted_titles.txt" --out "$WORK/en_title_offset.tsv" \
    --stream-out "$WORK/en_stream_offsets.txt"
cut -f1 "$WORK/en_title_offset.tsv" > "$WORK/en_fetch_titles.txt"
python3 scripts/fetch_wiki.py --index "$DUMP/enwiki-index.txt.bz2" \
    --title-offset-file "$WORK/en_title_offset.tsv" --stream-offsets-file "$WORK/en_stream_offsets.txt" \
    --titles "$WORK/en_fetch_titles.txt" --out "$WORK/en_articles.jsonl" \
    --host ftp.acc.umu.se --base "/mirror/wikimedia.org/dumps/enwiki/$DAY" \
    --file "enwiki-$DAY-pages-articles-multistream.xml.bz2" --workers 24

# ------------------------------------------------------------ 6. 清洗翻译装配回填
say "6/6 清洗 / 翻译 / 装配 / 回填"
python3 -W ignore scripts/clean_and_translate_en.py --clean
python3 scripts/translate_ct2.py --model "$MODEL" --in "$WORK/en_trans_in.jsonl" \
    --out "$WORK/en_trans_out.jsonl" --device mps --beam 1 --batch 16 --max-decoding-length 640 --resume
python3 scripts/build_fallback_text.py
python3 scripts/assemble_fill_payload.py
cp "$WORK/fill_payload.json" "$OUT/fill_payload.json"
php artisan history:zhwiki-fill --file="$OUT/fill_payload.json"

say "完成 -> $OUT/fill_payload.json"
