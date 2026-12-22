#!/usr/bin/env python3
"""合并分片抓取的 Wikidata 元数据。"""
import glob
import json
import os
WORK = os.environ.get('ENRICH_WORK', '/tmp')

OUT = WORK + '/wikidata_meta.json'
merged = {}
for p in [WORK + '/wikidata_meta.json'] + sorted(glob.glob(WORK + '/wikidata_meta.s*.json')):
    if not os.path.exists(p):
        continue
    try:
        d = json.load(open(p, encoding='utf-8'))
    except Exception:
        continue
    merged.update(d)
    print(f'  {os.path.basename(p)}: {len(d)}')
json.dump(merged, open(OUT, 'w', encoding='utf-8'), ensure_ascii=False)
n_zh = sum(1 for v in merged.values() if v.get('zh'))
n_d = sum(1 for v in merged.values() if v.get('desc_en') or v.get('desc_zh'))
n_c = sum(1 for v in merged.values() if v.get('claims'))
print(f'合并后 {len(merged)} 条 | 有中文标签 {n_zh} | 有描述 {n_d} | 有结构化声明 {n_c}')
