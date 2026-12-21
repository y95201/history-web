#!/usr/bin/env python3
"""增量下载 + 解压 zhwiki langlinks dump，提取 en 语言行。

原理：gzip 是单流，但 zlib 的增量解码器可以从头顺序解压出「已下载部分」的
明文。因此可以边下载边提取，不必等整个 291MB 文件下载完。

输出: pageid \t en_title（ll_lang='en' 的行）
      以及 en_title \t zh_title（结合 pageid->zh 标题映射）

用法:
  python3 fetch_langlinks_stream.py --out /tmp/langlinks_en.tsv \
      --pagemap /tmp/zhid_title.tsv --max-bytes 120000000
"""
import argparse
import http.client
import os
import re
import ssl
import sys
import time
import zlib

HOST = 'dumps.wikimedia.org'
PATH = '/zhwiki/latest/zhwiki-latest-langlinks.sql.gz'

# (pageid,'lang','title')
RE_ROW = re.compile(r"^\((\d+),'([^']*)','((?:[^'\\]|\\.)*)'\)[,;]?$", re.M)


def stream_lines(url_path, start, chunk_bytes, timeout=300, on_data=None):
    """从 start 开始流式下载并增量解压，逐行产出（仅在 on_data 返回 True 时继续）。"""
    conn = http.client.HTTPSConnection(HOST, timeout=timeout, context=ssl.create_default_context())
    conn.request('GET', url_path, headers={
        'Range': f'bytes={start}-{start + chunk_bytes - 1}',
        'User-Agent': 'myapp-history/1.0 (batch wiki enrichment)',
        'Accept-Encoding': 'identity',
    })
    resp = conn.getresponse()
    if resp.status not in (200, 206):
        conn.close()
        raise RuntimeError(f'http {resp.status}')
    dec = zlib.decompressobj(16 + zlib.MAX_WBITS)
    buf = b''
    downloaded = 0
    try:
        while True:
            raw = resp.read(65536)
            if not raw:
                break
            downloaded += len(raw)
            try:
                buf += dec.decompress(raw)
            except zlib.error:
                break
            # 处理完整行
            lines = buf.split(b'\n')
            buf = lines.pop()
            if on_data:
                for ln in lines:
                    if not on_data(ln.decode('utf-8', 'replace')):
                        return downloaded
            else:
                for ln in lines:
                    sys.stdout.write(ln.decode('utf-8', 'replace') + '\n')
            if dec.eof:
                break
    finally:
        conn.close()
    return downloaded


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--out', required=True)
    ap.add_argument('--pagemap', default='', help='pageid -> zh_title 的 tsv')
    ap.add_argument('--max-bytes', type=int, default=120_000_000)
    ap.add_argument('--chunk', type=int, default=4_000_000)
    ap.add_argument('--langs', default='*', help='逗号分隔的语言，* 表示全部')
    args = ap.parse_args()

    pagemap = {}
    if args.pagemap:
        with open(args.pagemap, encoding='utf-8', errors='replace') as f:
            for line in f:
                p = line.rstrip('\n').split('\t', 1)
                if len(p) == 2:
                    pagemap[p[0]] = p[1]

    langs = set(args.langs.split(','))
    if '*' in langs:
        langs = None      # None = 收集全部语言
    out = open(args.out, 'a', encoding='utf-8')
    stats = {'rows': 0, 'en': 0, 'mapped': 0}

    def handle(line):
        if not line.startswith('('):
            return True
        m = RE_ROW.match(line)
        if not m:
            return True
        pid, lang, title = m.group(1), m.group(2), m.group(3)
        if langs is not None and lang not in langs:
            return True
        stats['rows'] += 1
        if lang == 'en':
            stats['en'] += 1
        zh = pagemap.get(pid)
        if zh:
            stats['mapped'] += 1
        out.write(f'{pid}\t{lang}\t{title}\t{zh or ""}\n')
        return True

    t0 = time.time()
    got = stream_lines(PATH, 0, args.max_bytes, on_data=handle)
    out.close()
    el = time.time() - t0
    print(f'downloaded {got/1048576:.1f}MB in {el:.0f}s '
          f'({got/1048576/max(el,1):.2f}MB/s)', flush=True)
    print(f'rows={stats["rows"]} en_rows={stats["en"]} mapped_to_zh={stats["mapped"]}', flush=True)


if __name__ == '__main__':
    main()
