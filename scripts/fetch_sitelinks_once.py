#!/usr/bin/env python3
"""一次性从 QLever 拉取 QID -> zh.wikipedia 标题映射（单查询，省预算）。

用法: python3 fetch_sitelinks_once.py <qids_file> <out_file>
"""
import sys, urllib.parse, urllib.request, urllib.error, time

QLEVER = 'https://qlever.dev/api/wikidata'


def sparql(query, timeout=600):
    data = urllib.parse.urlencode({'query': query, 'action': 'tsv_export'}).encode()
    req = urllib.request.Request(QLEVER, data=data, headers={'User-Agent': 'myapp-history/1.0'})
    return urllib.request.urlopen(req, timeout=timeout).read().decode()


def main():
    src, dst = sys.argv[1], sys.argv[2]
    qids = [l.strip() for l in open(src) if l.strip()]
    print(f'qids: {len(qids)}', flush=True)

    vals = ' '.join(f'<http://www.wikidata.org/entity/{q}>' for q in qids)
    query = f'''PREFIX schema: <http://schema.org/>
SELECT ?qid ?art WHERE {{
  VALUES ?qid {{ {vals} }}
  ?art schema:about ?qid ; schema:isPartOf <https://zh.wikipedia.org/> .
}}'''
    for attempt in range(8):
        try:
            t0 = time.time()
            resp = sparql(query)
            print(f'query ok in {time.time()-t0:.0f}s', flush=True)
            from urllib.parse import unquote
            n = 0
            with open(dst, 'w') as f:
                for line in resp.split('\n'):
                    if not line or line.startswith('?qid'):
                        continue
                    parts = line.split('\t')
                    if len(parts) != 2:
                        continue
                    qid = parts[0].rsplit('/', 1)[-1]
                    title = unquote(parts[1].rsplit('/', 1)[-1])
                    f.write(f'{qid}\t{title}\n')
                    n += 1
            print(f'wrote {n} sitelinks -> {dst}', flush=True)
            return
        except urllib.error.HTTPError as e:
            body = e.read().decode()[:300]
            print(f'HTTP {e.code}: {body}', flush=True)
            if e.code == 429:
                m = __import__('re').search(r'retry in (\d+)s', body)
                wait = int(m.group(1)) + 10 if m else 120
                print(f'sleep {wait}s', flush=True)
                time.sleep(wait)
                continue
            time.sleep(15)
        except Exception as e:
            print(f'ERR {e}', flush=True)
            time.sleep(20)
    print('failed', flush=True)
    sys.exit(1)


if __name__ == '__main__':
    main()
