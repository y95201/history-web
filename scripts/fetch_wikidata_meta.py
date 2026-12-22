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
# 工作目录：默认持久缓存目录（/tmp 会被系统清理）
WORK = os.environ.get('ENRICH_WORK', '/Users/y9520/.cache/myapp-enrich/work')
OUT = os.path.join(WORK, 'wikidata_meta.json')

GAP_FILES = [
    (os.path.join(WORK, 'gaps.tsv'), 1),
    (os.path.join(WORK, 'gaps_people.tsv'), 1),
    (os.path.join(WORK, 'gaps_entities.tsv'), 1),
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

    # sitelink：条目在各语言维基的标题（决定正文抓取目标）
    sitelinks = {}
    for site, sl in (e.get('sitelinks') or {}).items():
        t = sl.get('title')
        if t and site in ('enwiki', 'zhwiki'):
            sitelinks[site] = t

    return {'zh': zh, 'en': en, 'desc_en': d_en, 'desc_zh': d_zh,
            'claims': claims, 'sitelinks': sitelinks}


def main():
    import argparse
    ap = argparse.ArgumentParser()
    ap.add_argument('--shard', type=int, default=0)
    ap.add_argument('--of-shards', type=int, default=1)
    ap.add_argument('--out', default=OUT)
    a = ap.parse_args()
    out_path = a.out if a.out != OUT else (
        OUT if a.of_shards <= 1 else OUT.replace('.json', f'.s{a.shard}.json'))

    qids = load_gap_qids()
    print(f'缺口 QID: {len(qids)}', flush=True)
    batches = [qids[i:i + BATCH] for i in range(0, len(qids), BATCH)]
    if a.of_shards > 1:
        batches = [b for j, b in enumerate(batches) if j % a.of_shards == a.shard]
    print(f'批次: {len(batches)}', flush=True)

    out = {}
    if os.path.exists(out_path):
        try:
            out = json.load(open(out_path, encoding='utf-8'))
        except Exception:
            out = {}
    print(f'已有: {len(out)}', flush=True)

    todo = [b for b in batches if not set(b) <= set(out)]
    for i, b in enumerate(todo):
        d = api_get({'action': 'wbgetentities', 'ids': '|'.join(b),
                     'props': 'labels|descriptions|claims|sitelinks',
                     'languages': LABEL_LANGS,
                     'sitefilter': 'enwiki|zhwiki',
                     'format': 'json'})
        if d and 'entities' in d:
            for q, e in d['entities'].items():
                out[q] = parse_entity(e)
            with open(out_path, 'w', encoding='utf-8') as fo:
                json.dump(out, fo, ensure_ascii=False)
        if (i + 1) % 10 == 0 or i + 1 == len(todo):
            print(f'  {i+1}/{len(todo)} 批次, 已存 {len(out)}', flush=True)
        time.sleep(0.6)

    n_zh = sum(1 for v in out.values() if v['zh'])
    n_d = sum(1 for v in out.values() if v['desc_en'] or v['desc_zh'])
    n_c = sum(1 for v in out.values() if v['claims'])
    n_en = sum(1 for v in out.values() if v.get('sitelinks', {}).get('enwiki'))
    n_zhsl = sum(1 for v in out.values() if v.get('sitelinks', {}).get('zhwiki'))
    print(f'DONE {len(out)} 条 | 中文标签 {n_zh} | 描述 {n_d} | 声明 {n_c} | '
          f'enwiki条目 {n_en} | zhwiki条目 {n_zhsl}')


if __name__ == '__main__':
    main()
