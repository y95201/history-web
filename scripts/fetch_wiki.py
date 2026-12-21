#!/usr/bin/env python3
"""从 Wikipedia multistream dump 定点抓取条目正文。

支持官方站与镜像站（镜像快约 100 倍，官方按 IP 限速 10-30 KB/s）。

关键点：
  1. 精确 Range: 取 [off, next_off)，不浪费流量
  2. bz2 多流：一个 bzip2 成员可能解不出完整块，需累计到 >=900KB 才有输出
  3. 连接复用：线程本地 http.client，避开 TLS 握手开销
  4. 同 offset 的多个目标合并为一次请求（一个流含 ~93-100 个 page）
  5. 自动跟随 #REDIRECT

用法:
  python3 fetch_wiki.py --index en_index.txt --titles titles.txt --out out.jsonl \
      --host ftp.acc.umu.se --base /mirror/wikimedia.org/dumps/enwiki/20261201 \
      --file enwiki-20261201-pages-articles-multistream.xml.bz2
"""
import argparse
import bz2
import concurrent.futures
import http.client
import json
import os
import re
import ssl
import threading
import time
from collections import defaultdict
from urllib.parse import urlparse

RE_PAGE = re.compile(r'<page>.*?</page>', re.S)
RE_TITLE = re.compile(r'<title>(.*?)</title>', re.S)
RE_TEXT = re.compile(r'<text[^>]*>(.*?)</text>', re.S)
RE_REDIRECT = re.compile(r'#redirect\s*\[\[([^\]|]+)(?:\|[^\]]*)?\]\]', re.I)

_local = threading.local()
_cfg = {'host': 'dumps.wikimedia.org', 'path': '/enwiki/latest/enwiki-latest-pages-articles-multistream.xml.bz2'}


def get_conn():
    c = getattr(_local, 'conn', None)
    if c is None:
        c = http.client.HTTPSConnection(_cfg['host'], timeout=300,
                                        context=ssl.create_default_context())
        _local.conn = c
    return c


def range_get(start, end):
    """带连接复用的 Range 请求；失败时重建连接重试"""
    last = None
    for attempt in range(8):
        try:
            conn = get_conn()
            conn.request('GET', _cfg['path'], headers={
                'Range': f'bytes={start}-{end}',
                'User-Agent': 'myapp-history/1.0 (batch wiki enrichment)',
                'Accept-Encoding': 'identity',
                'Connection': 'keep-alive',
            })
            resp = conn.getresponse()
            if resp.status in (429, 503):
                time.sleep(3 * (attempt + 1))
                continue
            if resp.status not in (200, 206):
                time.sleep(2 * (attempt + 1))
                continue
            data = resp.read()
            if resp.status == 200 and len(data) > (end - start + 1) * 4:
                raise RuntimeError('server ignored Range')
            return data
        except Exception as e:
            last = e
            try:
                get_conn().close()
            except Exception:
                pass
            _local.conn = None
            time.sleep(2 * (attempt + 1))
    raise RuntimeError(f'range_get failed: {last}')


def decode_stream(raw):
    """解压 bzip2 数据，返回 {title: text}。

    注意：dump 是 bz2 多流格式，且一个 bzip2 成员的首块是 900KB，
    数据不足时 decompress 返回空串但不报错。这里循环取出所有
    可解压的成员内容并合并。
    """
    out = {}
    data = raw
    pos = 0
    while pos < len(data):
        dec = bz2.BZ2Decompressor()
        chunk = b''
        try:
            chunk = dec.decompress(data[pos:])
            # 尝试取出后续成员
            while not dec.eof:
                more = dec.decompress(b'')
                if not more:
                    break
                chunk += more
        except Exception:
            if not chunk:
                break
        if not chunk:
            break
        txt = chunk.decode('utf-8', 'replace')
        for m in RE_PAGE.finditer(txt):
            page = m.group(0)
            tm = RE_TITLE.search(page)
            xm = RE_TEXT.search(page)
            if tm and xm:
                out[tm.group(1)] = xm.group(1)
        # 估算已消耗字节（压缩后大小未知，用 consumed 近似）
        try:
            consumed = len(data) - pos - len(dec.unused_data)
        except Exception:
            consumed = len(data)
        if consumed <= 0:
            break
        pos += consumed
    return out


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--index', required=True)
    ap.add_argument('--title-offset-file', default='',
                    help='预计算的 title\\toffset 表（TSV），给出后不再解析完整索引，'
                         '避免把数千万标题读进内存')
    ap.add_argument('--stream-offsets-file', default='',
                    help='预计算的流起始偏移表（每行一个偏移，升序），配合 '
                         '--title-offset-file 用于定位下一流边界')
    ap.add_argument('--titles', required=True)
    ap.add_argument('--out', required=True)
    ap.add_argument('--workers', type=int, default=12)
    ap.add_argument('--limit', type=int, default=0)
    ap.add_argument('--host', default='dumps.wikimedia.org')
    ap.add_argument('--base', default='', help='镜像目录，如 /mirror/wikimedia.org/dumps/enwiki/20261201')
    ap.add_argument('--file', default='', help='镜像里的文件名')
    ap.add_argument('--min-span', type=int, default=0,
                    help='单次 Range 最小字节数；0 表示严格按索引的流边界精确抓取'
                         '（[off, next_off) 恰好是一个完整 bz2 成员，可正常解压）')
    args = ap.parse_args()

    _cfg['host'] = args.host
    if args.base and args.file:
        _cfg['path'] = args.base + '/' + args.file
    else:
        _cfg['path'] = '/enwiki/latest/enwiki-latest-pages-articles-multistream.xml.bz2'
    print(f'source: {args.host}{_cfg["path"]}', flush=True)

    title_off = {}
    if args.title_offset_file:
        with open(args.title_offset_file, encoding='utf-8') as f:
            for line in f:
                p = line.rstrip('\n').split('\t')
                if len(p) < 2:
                    continue
                try:
                    title_off[p[0]] = int(p[1])
                except ValueError:
                    continue
    else:
        with open(args.index, encoding='utf-8', errors='replace') as f:
            for line in f:
                p = line.rstrip('\n').split(':', 2)
                if len(p) != 3:
                    continue
                try:
                    title_off.setdefault(p[2], int(p[0]))
                except ValueError:
                    pass

    if args.stream_offsets_file:
        sorted_offs = []
        with open(args.stream_offsets_file, encoding='utf-8') as f:
            for line in f:
                try:
                    sorted_offs.append(int(line.strip()))
                except ValueError:
                    continue
    else:
        sorted_offs = sorted(set(title_off.values()))
    print(f'index: {len(title_off)} titles, {len(sorted_offs)} streams', flush=True)

    wanted = [l.strip() for l in open(args.titles, encoding='utf-8') if l.strip()]
    if args.limit:
        wanted = wanted[:args.limit]

    done = set()
    if os.path.exists(args.out):
        for line in open(args.out, encoding='utf-8'):
            try:
                done.add(json.loads(line)['title'])
            except Exception:
                pass
    wanted = [t for t in wanted if t not in done]
    print(f'todo {len(wanted)} (already have {len(done)})', flush=True)

    groups = defaultdict(list)
    for t in wanted:
        if t in title_off:
            groups[title_off[t]].append(t)
    print(f'unique streams to fetch: {len(groups)}', flush=True)

    import bisect

    def next_off(o):
        i = bisect.bisect_right(sorted_offs, o)
        return sorted_offs[i] if i < len(sorted_offs) else o + 2_000_000

    out = open(args.out, 'a', encoding='utf-8')
    lock = threading.Lock()
    stats = {'ok': 0, 'fail': 0, 'redirect': 0, 'bytes': 0}

    def work(item):
        off, titles = item
        end = next_off(off) - 1
        span = max(end - off + 1, args.min_span)
        end = off + span - 1
        try:
            raw = range_get(off, end)
        except Exception as e:
            return titles, {}, str(e), 0
        stream = decode_stream(raw)
        got = {t: stream[t] for t in titles if t in stream}
        return titles, got, None, len(raw)

    t0 = time.time()
    with concurrent.futures.ThreadPoolExecutor(max_workers=args.workers) as ex:
        for titles, got, err, nbytes in ex.map(work, groups.items()):
            with lock:
                stats['bytes'] += nbytes
                for t in titles:
                    txt = got.get(t)
                    if txt is None:
                        stats['fail'] += 1
                        continue
                    if len(txt) < 400 and RE_REDIRECT.search(txt):
                        stats['redirect'] += 1
                        with open(args.out + '.redirect', 'a', encoding='utf-8') as rf:
                            rf.write(f'{t}\t{RE_REDIRECT.search(txt).group(1).strip()}\n')
                        continue
                    out.write(json.dumps({'title': t, 'text': txt}, ensure_ascii=False) + '\n')
                    stats['ok'] += 1
                out.flush()
            el = time.time() - t0
            if stats['ok'] + stats['fail'] >= 100 and (stats['ok'] + stats['fail']) % 100 < len(titles):
                print(f"  ok={stats['ok']} fail={stats['fail']} redir={stats['redirect']} "
                      f"{(stats['ok']+stats['fail'])/max(el,1):.2f}/s "
                      f"dl={stats['bytes']/1048576:.0f}MB", flush=True)
    out.close()
    print(f"done ok={stats['ok']} fail={stats['fail']} redirect={stats['redirect']} "
          f"in {time.time()-t0:.0f}s, downloaded {stats['bytes']/1048576:.0f}MB", flush=True)


if __name__ == '__main__':
    main()
