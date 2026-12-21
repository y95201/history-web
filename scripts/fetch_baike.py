#!/usr/bin/env python3
"""用百度百科 OpenAPI 补充中文简介（命中即用，作为维基之外的补充源）。

百度百科的条目名常与库内译名不同，因此按「标题 -> 摘要」直接查，
未命中时再试去除括号年份后缀的标题。

用法: python3 fetch_baike.py --events gaps_events.json --out baike.jsonl
"""
import argparse
import json
import re
import time
import urllib.parse
import urllib.request
import urllib.error

API = ('https://baike.baidu.com/api/openapi/BaikeLemmaCardApi'
       '?scope=103&format=json&appid=379020&bk_length=6000&bk_key=')
UA = ('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 '
      '(KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36')


def lookup(key):
    url = API + urllib.parse.quote(key)
    req = urllib.request.Request(url, headers={'User-Agent': UA})
    try:
        d = json.loads(urllib.request.urlopen(req, timeout=25).read().decode())
    except Exception:
        return None
    abstract = (d.get('abstract') or '').strip()
    if not abstract or 'MYMEMORY' in abstract:
        return None
    return {'title': d.get('title') or key, 'abstract': abstract, 'desc': d.get('desc') or ''}


def variants(title):
    yield title
    s = re.sub(r'\s*[（(]\s*\d{3,4}\s*年?\s*[)）]\s*$', '', title).strip()
    if s and s != title:
        yield s
    # 去掉 v.s. / VS 之类
    s2 = re.sub(r'\s+v\.?s\.?\s*', '与', title, flags=re.I).strip()
    if s2 and s2 not in (title,):
        yield s2


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--events', required=True)
    ap.add_argument('--out', required=True)
    ap.add_argument('--delay', type=float, default=0.35)
    args = ap.parse_args()

    events = json.load(open(args.events, encoding='utf-8'))
    hit = 0
    miss = 0
    with open(args.out, 'a', encoding='utf-8') as f:
        for i, e in enumerate(events):
            res = None
            used_key = None
            for v in variants(e.get('title') or ''):
                if not v:
                    continue
                res = lookup(v)
                if res:
                    used_key = v
                    break
                time.sleep(args.delay)
            if res:
                hit += 1
                f.write(json.dumps({
                    'id': e['id'],
                    'title': e.get('title', ''),
                    'query_key': used_key,
                    'baike_title': res['title'],
                    'summary': res['abstract'],
                    'detail': res['abstract'],
                }, ensure_ascii=False) + '\n')
                f.flush()
            else:
                miss += 1
            if (hit + miss) % 50 == 0:
                print(f'  [{hit+miss}/{len(events)}] hit={hit} miss={miss}', flush=True)
    print(f'done hit={hit} miss={miss}', flush=True)


if __name__ == '__main__':
    main()
