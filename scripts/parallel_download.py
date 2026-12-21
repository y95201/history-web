#!/usr/bin/env python3
"""并行 Range 分片下载大文件（dumps.wikimedia.org 限速严重，单线程极慢）。

用法: python3 parallel_download.py <url> <out> [workers] [chunk_mb]
"""
import concurrent.futures
import http.client
import os
import ssl
import sys
import time
from urllib.parse import urlparse


def head_size(url):
    p = urlparse(url)
    conn = http.client.HTTPSConnection(p.hostname, timeout=60, context=ssl.create_default_context())
    conn.request('HEAD', p.path, headers={'User-Agent': 'myapp-history/1.0'})
    r = conn.getresponse()
    size = int(r.getheader('Content-Length'))
    conn.close()
    return size


def fetch_chunk(url, start, end, path, idx, total):
    p = urlparse(url)
    last = None
    for attempt in range(10):
        try:
            conn = http.client.HTTPSConnection(p.hostname, timeout=300, context=ssl.create_default_context())
            conn.request('GET', p.path, headers={
                'Range': f'bytes={start}-{end}',
                'User-Agent': 'myapp-history/1.0 (batch wiki enrichment)',
                'Accept-Encoding': 'identity',
            })
            resp = conn.getresponse()
            data = resp.read()
            conn.close()
            if resp.status == 429:
                raise RuntimeError('429 rate limited')
            if resp.status not in (200, 206):
                raise RuntimeError(f'status {resp.status}')
            if len(data) != end - start + 1:
                raise RuntimeError(f'short read {len(data)} != {end-start+1}')
            with open(path, 'r+b') as f:
                f.seek(start)
                f.write(data)
            return idx, len(data)
        except Exception as e:
            last = e
            # 429 需要更长退避
            time.sleep((20 if '429' in str(e) else 3) * (attempt + 1))
    raise RuntimeError(f'chunk {idx} failed: {last}')


def main():
    url, out = sys.argv[1], sys.argv[2]
    workers = int(sys.argv[3]) if len(sys.argv) > 3 else 16
    chunk_mb = int(sys.argv[4]) if len(sys.argv) > 4 else 4

    size = head_size(url)
    print(f'size={size} bytes ({size/1048576:.1f}MB)', flush=True)

    chunk = chunk_mb * 1024 * 1024
    ranges = []
    for s in range(0, size, chunk):
        e = min(s + chunk - 1, size - 1)
        ranges.append((s, e))

    # 续传：已有文件且尺寸一致时，用 .parts 标记已完成的分片
    marker = out + '.parts'
    done_chunks = set()
    if os.path.exists(out) and os.path.getsize(out) == size:
        if os.path.exists(marker):
            done_chunks = {int(x) for x in open(marker, encoding='utf-8').read().split() if x.strip()}
        print(f'existing file, resuming; {len(done_chunks)} chunks already done', flush=True)
    else:
        with open(out, 'wb') as f:
            f.truncate(size)
        done_chunks = set()

    todo_ranges = [(i, s, e) for i, (s, e) in enumerate(ranges) if i not in done_chunks]
    print(f'{len(ranges)} chunks total, {len(todo_ranges)} to fetch, {workers} workers', flush=True)
    if not todo_ranges:
        print('all chunks present (verify gzip before trusting)', flush=True)
        return

    t0 = time.time()
    got = 0
    with concurrent.futures.ThreadPoolExecutor(max_workers=workers) as ex:
        futs = [ex.submit(fetch_chunk, url, s, e, out, idx, len(ranges))
                for idx, s, e in todo_ranges]
        done = 0
        for fut in concurrent.futures.as_completed(futs):
            idx, n = fut.result()
            done += 1
            got += n
            with open(marker, 'a', encoding='utf-8') as mf:
                mf.write(f'{idx}\n')
            if done % 10 == 0 or done == len(todo_ranges):
                el = time.time() - t0
                rate = got / 1048576 / max(el, 1)
                eta = (size - got) / 1048576 / max(rate, 0.01)
                print(f'  {done}/{len(todo_ranges)} chunks  {got/1048576:.0f}MB  '
                      f'{rate:.1f}MB/s  eta {eta:.0f}s', flush=True)
    actual = os.path.getsize(out)
    print(f'DONE bytes={actual} expected={size} match={actual==size}', flush=True)


if __name__ == '__main__':
    main()
