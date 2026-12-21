#!/usr/bin/env python3
"""拉取被引用实体（国家/地点/职业等）的标签，供结构化声明拼装中文句子。

用法: python3 scripts/fetch_wikidata_refs.py
输出: /tmp/wikidata_refs.json  {QID: {zh, en}}
"""
import json
import os
import time
import urllib.error
import urllib.parse
import urllib.request

API = "https://www.wikidata.org/w/api.php"
UA = "myapp-history/1.0 (historical dataset enrichment; local research)"
BATCH = 50
OUT = "/tmp/wikidata_refs.json"


def api_get(params, tries=6):
    url = API + '?' + urllib.parse.urlencode(params)
    req = urllib.request.Request(url, headers={'User-Agent': UA, 'Accept': 'application/json'})
    for attempt in range(tries):
        try:
            with urllib.request.urlopen(req, timeout=60) as r:
                return json.load(r)
        except urllib.error.HTTPError as e:
            if e.code in (429, 503):
                time.sleep(5 * (attempt + 1))
            else:
                time.sleep(2)
        except Exception:
            time.sleep(3 * (attempt + 1))
    return None


def main():
    meta_path = '/tmp/wikidata_meta.json'
    if not os.path.exists(meta_path):
        print('缺少', meta_path)
        return
    meta = json.load(open(meta_path, encoding='utf-8'))
    need = set()
    for v in meta.values():
        for vals in (v.get('claims') or {}).values():
            for x in vals:
                if isinstance(x, str) and x.startswith('Q'):
                    need.add(x)
    need -= set(meta.keys())
    need = sorted(need)
    print(f'待取引用的实体标签: {len(need)}', flush=True)

    refs = {}
    if os.path.exists(OUT):
        try:
            refs = json.load(open(OUT, encoding='utf-8'))
        except Exception:
            refs = {}
    todo = [need[i:i + BATCH] for i in range(0, len(need), BATCH)]
    for i, b in enumerate(todo):
        d = api_get({'action': 'wbgetentities', 'ids': '|'.join(b),
                     'props': 'labels', 'languages': 'zh|zh-hans|zh-hant|en',
                     'format': 'json'})
        if d and 'entities' in d:
            for q, e in d['entities'].items():
                L = e.get('labels', {})
                zh = ''
                for k in ('zh-hans', 'zh', 'zh-hant'):
                    if L.get(k, {}).get('value'):
                        zh = L[k]['value']
                        break
                refs[q] = {'zh': zh, 'en': L.get('en', {}).get('value', '')}
            json.dump(refs, open(OUT, 'w', encoding='utf-8'), ensure_ascii=False)
        if (i + 1) % 10 == 0 or i + 1 == len(todo):
            print(f'  {i+1}/{len(todo)} 批次, 已存 {len(refs)}', flush=True)
        time.sleep(0.8)
    print(f'DONE {len(refs)} -> {OUT}')


if __name__ == '__main__':
    main()
