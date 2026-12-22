#!/usr/bin/env python3
"""用 QLever 的 Wikidata 端点批量拉取缺口条目的标签、描述与结构化声明。

QLever 相比 wikidata.org API 的优势：
  * 无 IP 配额限流（实测 300 个 QID / 1.7 秒）
  * 一次查询可同时取 zh/en 标签、zh/en 描述、以及 P585/P17/P131 等结构化声明

用法:
  python3 scripts/fetch_qlever_meta.py
输出: $ENRICH_WORK/wikidata_meta.json
  {QID: {zh, en, desc_zh, desc_en, claims: {P585: [...], ...}}}
"""
import json
import os
import re
import time
import urllib.error
import urllib.parse
import urllib.request

EP = "https://qlever.dev/api/wikidata"
UA = "myapp-history/1.0 (historical dataset enrichment; local research)"
WORK = os.environ.get('ENRICH_WORK', '/tmp')
BATCH = 250

PREFIX = """PREFIX wd: <http://www.wikidata.org/entity/>
PREFIX wdt: <http://www.wikidata.org/prop/direct/>
PREFIX schema: <http://schema.org/>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>
"""

# 结构化声明：属性 -> 中文含义
CLAIM_PROPS = ['P585', 'P580', 'P582', 'P17', 'P131', 'P276', 'P30', 'P19',
               'P20', 'P36', 'P106', 'P27', 'P463', 'P53', 'P1448']

GAP_FILES = [
    (os.path.join(WORK, 'gaps.tsv'), 1),
    (os.path.join(WORK, 'gaps_people.tsv'), 1),
    (os.path.join(WORK, 'gaps_entities.tsv'), 1),
]


def load_gap_qids():
    qids = set()
    for path, qcol in GAP_FILES:
        if not os.path.exists(path):
            continue
        for line in open(path, encoding='utf-8'):
            p = line.rstrip('\n').split('\t')
            if len(p) <= qcol:
                continue
            eid = p[qcol]
            if eid.startswith('wikidata:'):
                qids.add(eid.split(':', 1)[1])
    return sorted(qids)


def sparql(query, tries=6):
    data = urllib.parse.urlencode({'query': PREFIX + query}).encode()
    req = urllib.request.Request(EP, data=data, headers={
        'Accept': 'application/sparql-results+json', 'User-Agent': UA})
    wait = 3.0
    for attempt in range(tries):
        try:
            with urllib.request.urlopen(req, timeout=180) as r:
                return json.load(r)
        except urllib.error.HTTPError as e:
            if e.code in (429, 503):
                time.sleep(wait)
                wait = min(wait * 1.8, 45)
                continue
            time.sleep(2)
        except Exception:
            time.sleep(min(wait, 20))
            wait = min(wait * 1.5, 30)
    return None


def qid_of(uri):
    m = re.search(r'(Q\d+)$', uri or '')
    return m.group(1) if m else None


def fetch_labels(qids):
    """标签 + 描述（中英）。"""
    vals = ' '.join('wd:' + q for q in qids)
    q = f"""SELECT ?qid ?zh ?en ?dzh ?den WHERE {{
  VALUES ?qid {{ {vals} }}
  OPTIONAL {{ ?qid rdfs:label ?zh . FILTER(LANG(?zh) IN ("zh", "zh-hans")) }}
  OPTIONAL {{ ?qid rdfs:label ?en . FILTER(LANG(?en) = "en") }}
  OPTIONAL {{ ?qid schema:description ?dzh . FILTER(LANG(?dzh) IN ("zh", "zh-hans")) }}
  OPTIONAL {{ ?qid schema:description ?den . FILTER(LANG(?den) = "en") }}
}}"""
    d = sparql(q)
    if not d:
        return {}
    out = {}
    for b in d['results']['bindings']:
        q = qid_of(b.get('qid', {}).get('value', ''))
        if not q:
            continue
        r = out.setdefault(q, {})
        for key, field in (('zh', 'zh'), ('en', 'en'), ('dzh', 'desc_zh'), ('den', 'desc_en')):
            v = b.get(key, {}).get('value')
            if v and not r.get(field):
                r[field] = v
    return out


def fetch_claims(qids):
    """结构化声明：属性值 + 实体值的中文/英文标签。"""
    vals = ' '.join('wd:' + q for q in qids)
    props = ' '.join('wdt:' + p for p in CLAIM_PROPS)
    q = f"""SELECT ?qid ?prop ?value ?vzh ?ven WHERE {{
  VALUES ?qid {{ {vals} }}
  VALUES ?prop {{ {props} }}
  ?qid ?prop ?value .
  OPTIONAL {{ ?value rdfs:label ?vzh . FILTER(LANG(?vzh) IN ("zh", "zh-hans")) }}
  OPTIONAL {{ ?value rdfs:label ?ven . FILTER(LANG(?ven) = "en") }}
}}"""
    d = sparql(q)
    if not d:
        return {}
    out = {}
    for b in d['results']['bindings']:
        q = qid_of(b.get('qid', {}).get('value', ''))
        prop = (b.get('prop', {}).get('value', '') or '').rsplit('/', 1)[-1]
        if not q or not prop:
            continue
        raw = b.get('value', {}).get('value', '')
        zh = b.get('vzh', {}).get('value', '')
        en = b.get('ven', {}).get('value', '')
        # 时间值是字面量，没有标签；实体值用标签
        if zh or en:
            val = zh or en
            kind = 'entity'
        elif re.match(r'^[+-]?\d{4}-\d{2}-\d{2}T', raw):
            val = raw[:10]
            kind = 'time'
        else:
            val = raw
            kind = 'other'
        bucket = out.setdefault(q, {}).setdefault(prop, [])
        item = {'v': val, 'k': kind}
        if zh:
            item['zh'] = zh
        if en:
            item['en'] = en
        if len(bucket) < 3 and item not in bucket:
            bucket.append(item)
    return out


def main():
    qids = load_gap_qids()
    print(f'缺口 QID: {len(qids)}', flush=True)
    out_path = os.path.join(WORK, 'wikidata_meta.json')
    out = {}
    if os.path.exists(out_path):
        try:
            out = json.load(open(out_path, encoding='utf-8'))
        except Exception:
            out = {}

    batches = [qids[i:i + BATCH] for i in range(0, len(qids), BATCH)]
    t0 = time.time()
    for i, b in enumerate(batches):
        if all(q in out and out[q].get('_done') for q in b):
            continue
        lab = fetch_labels(b)
        cl = fetch_claims(b)
        for q in b:
            r = lab.get(q, {})
            c = cl.get(q, {})
            rec = out.get(q, {})
            rec.update({'zh': r.get('zh', ''), 'en': r.get('en', ''),
                        'desc_zh': r.get('desc_zh', ''), 'desc_en': r.get('desc_en', ''),
                        'claims': c, '_done': True})
            out[q] = rec
        with open(out_path, 'w', encoding='utf-8') as fo:
            json.dump(out, fo, ensure_ascii=False)
        if (i + 1) % 5 == 0 or i + 1 == len(batches):
            el = time.time() - t0
            print(f'  {i+1}/{len(batches)} 批, 已存 {len(out)} | {el:.0f}s', flush=True)

    n_zh = sum(1 for v in out.values() if v.get('zh'))
    n_d = sum(1 for v in out.values() if v.get('desc_zh') or v.get('desc_en'))
    n_c = sum(1 for v in out.values() if v.get('claims'))
    print(f'DONE {len(out)} | 中文标签 {n_zh} | 有描述 {n_d} | 有结构化声明 {n_c}')


if __name__ == '__main__':
    main()
