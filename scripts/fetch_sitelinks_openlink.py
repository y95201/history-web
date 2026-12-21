#!/usr/bin/env python3
"""用 openlink Virtuoso 镜像批量拉取 QID -> zhwiki/enwiki sitelink 标题。

为什么不用 QLever: QLever 有 IP 级配额（600s/3600s），共享 IP 下长期被限流。
openlink 镜像 (wikidata.demo.openlinksw.com) 是独立限流域，且谓词方向为
  ?article schema:about ?item ; schema:isPartOf <https://zh.wikipedia.org/>

输出: qid \t zh_title \t en_title
"""
import argparse
import json
import os
import re
import time
import urllib.error
import urllib.parse
import urllib.request
from urllib.parse import unquote

ENDPOINT = 'https://wikidata.demo.openlinksw.com/sparql'
TPL = """PREFIX wd: <http://www.wikidata.org/entity/>
PREFIX schema: <http://schema.org/>
SELECT ?qid ?a WHERE {{
  VALUES ?qid {{ {values} }}
  ?a schema:about ?qid ; schema:isPartOf <https://{lang}.wikipedia.org/> .
}}"""


def run(qids, lang='zh', timeout=180):
    vals = ' '.join('wd:' + q for q in qids)
    data = urllib.parse.urlencode({'query': TPL.format(values=vals, lang=lang)}).encode()
    req = urllib.request.Request(ENDPOINT, data=data, headers={
        'Accept': 'application/sparql-results+json',
        'Content-Type': 'application/x-www-form-urlencoded',
        'User-Agent': 'myapp-history/1.0 (enrichment)',
    })
    with urllib.request.urlopen(req, timeout=timeout) as r:
        return json.loads(r.read().decode('utf-8', 'replace'))


def parse_site(uri, lang):
    prefix = f'https://{lang}.wikipedia.org/wiki/'
    if not uri.startswith(prefix):
        return None
    return unquote(uri[len(prefix):])


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--qids', required=True)
    ap.add_argument('--out', required=True)
    ap.add_argument('--batch', type=int, default=25)
    ap.add_argument('--sleep', type=float, default=0.5)
    args = ap.parse_args()

    qids = [l.strip() for l in open(args.qids, encoding='utf-8') if l.strip()]
    got = set()
    if os.path.exists(args.out):
        for line in open(args.out, encoding='utf-8'):
            p = line.rstrip('\n').split('\t')
            if p and p[0]:
                got.add(p[0])
    todo = [q for q in qids if q not in got]
    print(f'qids={len(qids)} todo={len(todo)} done={len(got)}', flush=True)

    out = open(args.out, 'a', encoding='utf-8')
    t0 = time.time()
    i = 0
    errs = 0
    zh_map = {}
    en_map = {}
    while i < len(todo):
        chunk = todo[i:i + args.batch]
        ok = True
        for lang, store in (('zh', zh_map), ('en', en_map)):
            try:
                res = run(chunk, lang)
            except urllib.error.HTTPError as e:
                body = e.read().decode('utf-8', 'replace')
                print(f'  HTTP {e.code}: {body[:160]}', flush=True)
                time.sleep(8)
                errs += 1
                ok = False
                break
            except Exception as e:
                print(f'  ERR {type(e).__name__}: {str(e)[:160]}', flush=True)
                time.sleep(6)
                errs += 1
                ok = False
                break
            for r in res.get('results', {}).get('bindings', []):
                qid = r.get('qid', {}).get('value', '').rsplit('/', 1)[-1]
                title = parse_site(r.get('a', {}).get('value', ''), lang)
                if qid and title:
                    store.setdefault(qid, title)
        if not ok:
            if errs > 8:
                i += args.batch
                errs = 0
            continue

        n = 0
        for qid in chunk:
            if qid in zh_map:
                out.write(f'{qid}\t{zh_map[qid]}\t{en_map.get(qid, "")}\n')
                n += 1
        out.flush()
        i += args.batch
        if (i // args.batch) % 10 == 0:
            el = time.time() - t0
            print(f'  {i}/{len(todo)} hits={n} total_zh={len(zh_map)} {el:.0f}s '
                  f'({i/max(el,1):.1f} q/s)', flush=True)
        time.sleep(args.sleep)
    out.close()
    print(f'done processed={i} zh_found={len(zh_map)} elapsed={time.time()-t0:.0f}s', flush=True)


if __name__ == '__main__':
    main()
