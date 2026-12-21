#!/usr/bin/env python3
"""探测 enwiki multistream dump 中真实的 bzip2 流边界。

用途：验证索引分片里的 offset 是否与当前 dump 同步（dumps 每日更新，
索引分片可能是旧快照，导致 offset 失效）。

原理：bz2 多流格式下，每个流是独立压缩的。从流起点解压成功，
从流中间解压会报 "Invalid data stream"。因此可在给定 offset 附近
做小范围滑动探测，找到可解压的起点。

用法: python3 probe_bz2_streams.py --offsets 36698197,41730 --span 4096
"""
import argparse
import bz2
import concurrent.futures
import http.client
import ssl
import sys
import time

HOST = 'dumps.wikimedia.org'
PATH = '/enwiki/latest/enwiki-latest-pages-articles-multistream.xml.bz2'


def fetch(start, end):
    c = http.client.HTTPSConnection(HOST, timeout=120, context=ssl.create_default_context())
    c.request('GET', PATH, headers={
        'Range': f'bytes={start}-{end}',
        'User-Agent': 'myapp-history/1.0 (batch wiki enrichment)',
        'Accept-Encoding': 'identity',
    })
    r = c.getresponse()
    d = r.read()
    c.close()
    return r.status, d


def try_decompress(data):
    dec = bz2.BZ2Decompressor()
    try:
        out = dec.decompress(data)
        while not dec.eof:
            more = dec.decompress(b'')
            if not more:
                break
            out += more
        return True, out
    except Exception:
        return False, b''


def probe_offset(off, span=8192, step=256):
    """在 [off, off+span) 内滑动，找可解压起点"""
    status, data = fetch(off, off + span + 65536)
    if status != 206:
        return None, f'http {status}'
    for delta in range(0, span, step):
        try:
            ok, out = try_decompress(data[delta:])
            if ok and len(out) > 200:
                return off + delta, len(out)
        except Exception:
            pass
    return None, 'no valid stream start in span'


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--offsets', required=True, help='逗号分隔的 offset 列表')
    ap.add_argument('--span', type=int, default=8192)
    ap.add_argument('--workers', type=int, default=4)
    args = ap.parse_args()

    offs = [int(x) for x in args.offsets.split(',') if x.strip()]
    t0 = time.time()
    with concurrent.futures.ThreadPoolExecutor(max_workers=args.workers) as ex:
        futs = {ex.submit(probe_offset, o, args.span): o for o in offs}
        for fut in concurrent.futures.as_completed(futs):
            o = futs[fut]
            try:
                found, info = fut.result()
                if found is None:
                    print(f'  offset {o}: NOT FOUND ({info})', flush=True)
                else:
                    print(f'  offset {o}: FOUND at {found} (delta {found-o}), decompressed {info}', flush=True)
            except Exception as e:
                print(f'  offset {o}: ERR {e}', flush=True)
    print(f'elapsed {time.time()-t0:.0f}s', flush=True)


if __name__ == '__main__':
    main()
