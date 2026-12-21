#!/usr/bin/env python3
"""并行下载 enwiki multistream 索引分片（每片覆盖一段 pageid 区间）。

用法: python3 download_en_index_shards.py --out /tmp/en_idx --shards 3-16
"""
import argparse
import concurrent.futures
import http.client
import os
import ssl
import sys
import time
from urllib.parse import urlparse

HOST = 'dumps.wikimedia.org'
BASE = '/enwiki/latest/'
FULL = 'enwiki-latest-pages-articles-multistream-index.txt.bz2'


def list_shards():
    """从 dump 目录页解析出所有索引分片的 (序号, 起始pageid, 结束pageid, 文件名)"""
    import urllib.request
    url = 'https://' + HOST + BASE
    req = urllib.request.Request(url, headers={'User-Agent': 'myapp/1.0'})
    html = urllib.request.urlopen(req, timeout=60).read().decode('utf-8', 'replace')
    import re
    out = []
    seen = set()
    for m in re.finditer(r'enwiki-latest-pages-articles-multistream-index(\d+)\.txt-p(\d+)p(\d+)\.bz2', html):
        idx, p1, p2 = int(m.group(1)), int(m.group(2)), int(m.group(3))
        key = (idx, p1, p2)
        if key in seen:
            continue
        seen.add(key)
        out.append((idx, p1, p2, m.group(0)))
    out.sort()
    return out


def fetch(url, dest, retries=10):
    p = urlparse(url)
    last = None
    for attempt in range(retries):
        try:
            conn = http.client.HTTPSConnection(p.hostname, timeout=300, context=ssl.create_default_context())
            conn.request('GET', p.path, headers={
                'User-Agent': 'myapp-history/1.0 (batch wiki enrichment)',
                'Accept-Encoding': 'identity',
            })
            resp = conn.getresponse()
            data = resp.read()
            conn.close()
            if resp.status != 200:
                raise RuntimeError(f'status {resp.status}')
            with open(dest, 'wb') as f:
                f.write(data)
            return len(data)
        except Exception as e:
            last = e
            time.sleep(3 * (attempt + 1))
    raise RuntimeError(f'failed {url}: {last}')


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--out', default='/tmp/en_idx')
    ap.add_argument('--shards', default='3-16', help='分片序号区间，如 3-16')
    ap.add_argument('--workers', type=int, default=8)
    ap.add_argument('--also-full', action='store_true', help='同时下载完整索引')
    args = ap.parse_args()

    os.makedirs(args.out, exist_ok=True)
    shards = list_shards()
    print(f'found {len(shards)} shard entries', flush=True)

    lo, hi = 3, 16
    if '-' in args.shards:
        a, b = args.shards.split('-')
        lo, hi = int(a), int(b)

    # 每个 pageid 区间只取最小起始分片（同一区间可能有多片，覆盖不同段）
    todo = []
    for idx, p1, p2, name in shards:
        if lo <= idx <= hi:
            dest = os.path.join(args.out, name)
            if os.path.exists(dest) and os.path.getsize(dest) > 1000:
                print(f'  skip {name} (exists)', flush=True)
                continue
            todo.append((urlparse('https://' + HOST + BASE + name).path, dest, name))
    print(f'{len(todo)} shards to download, {args.workers} workers', flush=True)

    t0 = time.time()
    done = 0
    with concurrent.futures.ThreadPoolExecutor(max_workers=args.workers) as ex:
        futs = {ex.submit(fetch, 'https://' + HOST + path, dest): name
                for path, dest, name in todo}
        for fut in concurrent.futures.as_completed(futs):
            name = futs[fut]
            try:
                n = fut.result()
                done += 1
                print(f'  [{done}/{len(todo)}] {name} {n/1048576:.1f}MB '
                      f'{time.time()-t0:.0f}s', flush=True)
            except Exception as e:
                print(f'  FAIL {name}: {e}', flush=True)

    if args.also_full:
        dest = os.path.join(args.out, FULL)
        print('downloading full index...', flush=True)
        try:
            n = fetch('https://' + HOST + BASE + FULL, dest)
            print(f'  full index {n/1048576:.1f}MB', flush=True)
        except Exception as e:
            print(f'  FAIL full: {e}', flush=True)

    print(f'done in {time.time()-t0:.0f}s', flush=True)


if __name__ == '__main__':
    main()
