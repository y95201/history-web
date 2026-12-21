#!/usr/bin/env python3
"""从 Wikidata API 批量拉取缺口条目的标签、描述与关键结构化声明。

对没有中/英文维基条目的冷门条目，Wikidata 的 label / description /
claims（P585 时间、P17 国家、P131/P276 地点、P276 等）仍能拼出可信的中文简介。

用法:
  python3 scripts/fetch_wikidata_meta.py            # 全量缺口
输出: /tmp/wikidata_meta.json  { QID: {zh,en,desc_en,desc_zh,claims:{...}} }
"""
import json
import os
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

API = "https://www.wikidata.org/w/api.php"
UA = "myapp-history/1.0 (historical dataset enrichment; local research)"
BATCH = 50
OUT = "/tmp/wikidata_meta.json"

GAP_FILES = [
    ('/tmp/gaps.tsv', 1),
    ('/tmp/gaps_people.tsv', 1),
    ('/tmp/gaps_entities.tsv', 1),
]

# 需要的属性
WANT_PROPS = ['P585', 'P580', 'P582', 'P17', 'P131', 'P276', 'P30', 'P625', 'P36',
               'P19', 'P20', 'P569', 'P570', 'P106', 'P27', 'P53', 'P463', 'P1448']
LABEL_LANGS = 'zh|zh-hans|zh-hant|en'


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


def api_get(params, tries=6):
    url = API + '?' + urllib.parse.urlencode(params)
    req = urllib.request.Request(url, headers={'User-Agent': UA,
                                               'Accept': 'application/json'})
    last = None
    for attempt in range(tries):
        try:
            with urllib.request.urlopen(req, timeout=60) as r:
                return json.load(r)
        except urllib.error.HTTPError as e:
            last = f'HTTP {e.code}'
            if e.code in (429, 503):
                wait = 5 * (attempt + 1)
            else:
                wait = 2
            time.sleep(wait)
        except Exception as e:
            last = f'{type(e).__name__}: {e}'
            time.sleep(3 * (attempt + 1))
    print(f'  ! 请求失败 {last}', flush=True)
    return None


def val(snak):
    try:
        v = snak['mainsnak']['datavalue']['value']
    except Exception:
        return None
    if isinstance(v, dict):
        if 'id' in v:
            return v['id']
        if 'time' in v:
            return v['time']
        if 'text' in v:
            return v['text']
        if 'amount' in v:
            return v['amount']
    return v


def parse_entity(e):
    labels = e.get('labels', {})
    descs = e.get('descriptions', {})
    zh = ''
    for k in ('zh-hans', 'zh', 'zh-hant'):
        if labels.get(k, {}).get('value'):
            zh = labels[k]['value']
            break
    en = labels.get('en', {}).get('value', '')
    d_en = descs.get('en', {}).get('value', '')
    d_zh = ''
    for k in ('zh-hans', 'zh', 'zh-hant'):
        if descs.get(k, {}).get('value'):
            d_zh = descs[k]['value']
            break

    claims = {}
    for prop, snaks in (e.get('claims') or {}).items():
        if prop not in WANT_PROPS:
            continue
        vals = []
        for s in snaks:
            v = val(s)
            if v:
                vals.append(v)
        if vals:
            claims[prop] = vals[:3]
    return {'zh': zh, 'en': en, 'desc_en': d_en, 'desc_zh': d_zh, 'claims': claims}


def main():
    qids = load_gap_qids()
    print(f'缺口 QID: {len(qids)}', flush=True)
    batches = [qids[i:i + BATCH] for i in range(0, len(qids), BATCH)]
    print(f'批次: {len(batches)}', flush=True)

    out = {}
    if os.path.exists(OUT):
        try:
            out = json.load(open(OUT, encoding='utf-8'))
        except Exception:
            out = {}
    print(f'已有: {len(out)}', flush=True)

    todo = [b for b in batches if not set(b) <= set(out)]
    for i, b in enumerate(todo):
        d = api_get({'action': 'wbgetentities', 'ids': '|'.join(b),
                     'props': 'labels|descriptions|claims',
                     'languages': LABEL_LANGS,
                     'format': 'json'})
        if d and 'entities' in d:
            for q, e in d['entities'].items():
                out[q] = parse_entity(e)
            with open(OUT, 'w', encoding='utf-8') as fo:
                json.dump(out, fo, ensure_ascii=False)
        if (i + 1) % 10 == 0 or i + 1 == len(todo):
            print(f'  {i+1}/{len(todo)} 批次, 已存 {len(out)}', flush=True)
        time.sleep(0.6)

    n_zh = sum(1 for v in out.values() if v['zh'])
    n_d = sum(1 for v in out.values() if v['desc_en'] or v['desc_zh'])
    n_c = sum(1 for v in out.values() if v['claims'])
    print(f'DONE {len(out)} 条 | 有中文标签 {n_zh} | 有描述 {n_d} | 有结构化声明 {n_c}')


if __name__ == '__main__':
    main()
