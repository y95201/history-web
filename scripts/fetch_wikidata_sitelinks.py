#!/usr/bin/env python3
"""从 Wikidata API 批量拉取缺口条目的 sitelink / 标签 / 描述（精简 payload）。

为什么要精简：wikidata.org 对匿名请求有速率限制（HTTP 429），带 `claims` 的
响应体积大 4 倍，会显著拖慢整体吞吐。这里只取 sitelinks|labels|descriptions，
`claims` 留到兜底层按需再补。

用法:
  python3 scripts/fetch_wikidata_sitelinks.py --shard 0 --of-shards 2
输出: $ENRICH_WORK/wikidata_sl.s{shard}.json  {QID: {zh,en,desc_en,desc_zh,sitelinks:{}}}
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
WORK = os.environ.get('ENRICH_WORK', '/tmp')
BATCH = 50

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


def api_get(params, tries=10):
    """带 429 自适应退避的请求。"""
    url = API + '?' + urllib.parse.urlencode(params)
    req = urllib.request.Request(url, headers={'User-Agent': UA,
                                               'Accept': 'application/json'})
    wait = 2.0
    for attempt in range(tries):
        try:
            with urllib.request.urlopen(req, timeout=60) as r:
                return json.load(r)
        except urllib.error.HTTPError as e:
            if e.code in (429, 503):
                time.sleep(wait)
                wait = min(wait * 1.8, 45)
                continue
            time.sleep(1.5)
        except Exception:
            time.sleep(min(wait, 20))
            wait = min(wait * 1.5, 30)
    return None


def parse_entity(e):
    labels = e.get('labels', {})
    descs = e.get('descriptions', {})
    zh = ''
    for k in ('zh-hans', 'zh', 'zh-hant'):
        if labels.get(k, {}).get('value'):
            zh = labels[k]['value']
            break
    d_zh = ''
    for k in ('zh-hans', 'zh', 'zh-hant'):
        if descs.get(k, {}).get('value'):
            d_zh = descs[k]['value']
            break
    sitelinks = {}
    for site, sl in (e.get('sitelinks') or {}).items():
        t = sl.get('title')
        if t and site in ('enwiki', 'zhwiki'):
            sitelinks[site] = t
    return {'zh': zh, 'en': labels.get('en', {}).get('value', ''),
            'desc_en': descs.get('en', {}).get('value', ''),
            'desc_zh': d_zh, 'sitelinks': sitelinks}


def main():
    import argparse
    ap = argparse.ArgumentParser()
    ap.add_argument('--shard', type=int, default=0)
    ap.add_argument('--of-shards', type=int, default=1)
    ap.add_argument('--out', default='')
    a = ap.parse_args()
    out_path = a.out or os.path.join(WORK, f'wikidata_sl.s{a.shard}.json')

    qids = load_gap_qids()
    batches = [qids[i:i + BATCH] for i in range(0, len(qids), BATCH)]
    if a.of_shards > 1:
        batches = [b for j, b in enumerate(batches) if j % a.of_shards == a.shard]

    out = {}
    if os.path.exists(out_path):
        try:
            out = json.load(open(out_path, encoding='utf-8'))
        except Exception:
            out = {}

    todo = [b for b in batches if not set(b) <= set(out)]
    print(f'QID {len(qids)} | 本分片 {len(batches)} 批 | 待办 {len(todo)} | 已存 {len(out)}', flush=True)

    t0 = time.time()
    for i, b in enumerate(todo):
        d = api_get({'action': 'wbgetentities', 'ids': '|'.join(b),
                     'props': 'sitelinks|labels|descriptions',
                     'languages': 'zh|zh-hans|zh-hant|en',
                     'sitefilter': 'enwiki|zhwiki',
                     'format': 'json'})
        if d and 'entities' in d:
            for q, e in d['entities'].items():
                out[q] = parse_entity(e)
            with open(out_path, 'w', encoding='utf-8') as fo:
                json.dump(out, fo, ensure_ascii=False)
        if (i + 1) % 5 == 0 or i + 1 == len(todo):
            el = time.time() - t0
            print(f'  {i+1}/{len(todo)} 已存 {len(out)} | {el:.0f}s | '
                  f'{(i+1)*BATCH/max(el,1):.1f} QID/s', flush=True)

    n_en = sum(1 for v in out.values() if v.get('sitelinks', {}).get('enwiki'))
    n_zh = sum(1 for v in out.values() if v.get('sitelinks', {}).get('zhwiki'))
    n_d = sum(1 for v in out.values() if v['desc_en'] or v['desc_zh'])
    print(f'DONE {len(out)} | enwiki {n_en} | zhwiki {n_zh} | 有描述 {n_d}')


if __name__ == '__main__':
    main()
