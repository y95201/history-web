#!/usr/bin/env python3
"""分批从 QLever 拉取 QID 的多语种描述。

大批量 VALUES 查询会触发 QLever 的查询时间预算限流，因此按小批次循环，
每批独立提交；遇 429 自动等待重试。

用法: python3 fetch_descriptions.py <qids_file> <out_tsv> [langs] [batch]
"""
import os
import re
import sys
import time
import urllib.parse
import urllib.request
import urllib.error

QL = 'https://qlever.dev/api/wikidata'


def sparql(query, timeout=300):
    data = urllib.parse.urlencode({'query': query, 'action': 'tsv_export'}).encode()
    req = urllib.request.Request(QL, data=data, headers={'User-Agent': 'myapp-history/1.0'})
    return urllib.request.urlopen(req, timeout=timeout).read().decode()


def parse(resp):
    rows = []
    for line in resp.split('\n'):
        if not line or line.startswith('?qid'):
            continue
        parts = line.split('\t')
        if len(parts) != 2:
            continue
        qid = parts[0].rsplit('/', 1)[-1]
        desc = parts[1].strip()
        desc = re.sub(r'"@([a-z-]+)$', '', desc).strip('"')
        rows.append((qid, desc))
    return rows


def main():
    src, dst = sys.argv[1], sys.argv[2]
    langs = sys.argv[3] if len(sys.argv) > 3 else 'en,zh'
    batch = int(sys.argv[4]) if len(sys.argv) > 4 else 200

    qids = [l.strip() for l in open(src) if l.strip()]
    done = set()
    if os.path.exists(dst):
        for line in open(dst, encoding='utf-8'):
            if '\t' in line:
                done.add(line.split('\t', 1)[0])
    todo = [q for q in qids if q not in done]
    print(f'total={len(qids)} done={len(done)} todo={len(todo)} batch={batch}', flush=True)

    filters = ' || '.join(f'LANG(?d)="{lg}"' for lg in langs.split(','))
    out = open(dst, 'a', encoding='utf-8')
    i = 0
    while i < len(todo):
        chunk = todo[i:i + batch]
        vals = ' '.join(f'<http://www.wikidata.org/entity/{q}>' for q in chunk)
        query = f'''PREFIX schema: <http://schema.org/>
SELECT ?qid ?d WHERE {{
  VALUES ?qid {{ {vals} }}
  ?qid schema:description ?d .
  FILTER({filters})
}}'''
        ok = False
        for attempt in range(6):
            try:
                rows = parse(sparql(query))
                for qid, desc in rows:
                    out.write(f'{qid}\t{desc}\n')
                out.flush()
                done.update(qid for qid, _ in rows)
                print(f'[{i+len(chunk)}/{len(todo)}] +{len(rows)} (cum {len(done)})', flush=True)
                ok = True
                break
            except urllib.error.HTTPError as e:
                body = e.read().decode()[:200]
                m = re.search(r'retry in (\d+)s', body)
                wait = int(m.group(1)) + 20 if m else 90
                print(f'  429/budget -> sleep {wait}s', flush=True)
                time.sleep(wait)
                if batch > 50:
                    batch = max(50, batch // 2)
            except Exception as e:
                print(f'  ERR {e}', flush=True)
                time.sleep(15)
        if not ok:
            print(f'  batch at {i} failed, skip', flush=True)
        i += batch
        time.sleep(1.5)
    out.close()
    print('finished', flush=True)


if __name__ == '__main__':
    main()
