#!/usr/bin/env python3
"""从 zhwiki multistream dump 定点抓取条目正文（高性能版）。

关键优化:
  1. 精确 Range: [off, next_off) 只取该 bzip2 流本身，不多拉
  2. 连接复用: 线程本地 http.client，避开 TLS 握手开销
  3. 同 offset 的多个目标合并为一次请求（一个流含 100 个 page）
  4. 自动跟随 #REDIRECT

用法: python3 fetch_zhwiki.py --index index.txt --titles titles.txt --out out.jsonl
"""
import argparse, bz2, concurrent.futures, http.client, json, os, re, ssl, sys, threading, time
from collections import defaultdict
from urllib.parse import urlparse

HOST = 'dumps.wikimedia.org'
PATH = '/zhwiki/latest/zhwiki-latest-pages-articles-multistream.xml.bz2'


def set_language(lang):
    """切换目标 wiki（zhwiki / enwiki 等）"""
    global PATH
    if lang and lang != 'zh':
        PATH = f'/{lang}wiki/latest/{lang}wiki-latest-pages-articles-multistream.xml.bz2'

RE_PAGE = re.compile(r'<page>.*?</page>', re.S)
RE_TITLE = re.compile(r'<title>(.*?)</title>', re.S)
RE_TEXT = re.compile(r'<text[^>]*>(.*?)</text>', re.S)
RE_REDIRECT = re.compile(r'#redirect\s*\[\[([^\]|]+)(?:\|[^\]]*)?\]\]', re.I)

_local = threading.local()
_counter = threading.Lock()
_counter_val = [0]


def get_conn():
    c = getattr(_local, 'conn', None)
    if c is None:
        c = http.client.HTTPSConnection(HOST, timeout=300, context=ssl.create_default_context())
        _local.conn = c
    return c


def range_get(start, end):
    """带连接复用的 Range 请求；失败时重建连接重试"""
    last = None
    for attempt in range(8):
        try:
            conn = get_conn()
            conn.request('GET', PATH, headers={
                'Range': f'bytes={start}-{end}',
                'User-Agent': 'myapp-history/1.0 (batch wiki enrichment)',
                'Accept-Encoding': 'identity',
                'Connection': 'keep-alive',
            })
            resp = conn.getresponse()
            if resp.status in (429, 503):
                time.sleep(3 * (attempt + 1))
                continue
            if resp.status != 206 and resp.status != 200:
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
    """解压第一个 bzip2 流，返回 {title: text}"""
    d = bz2.BZ2Decompressor()
    try:
        data = d.decompress(raw)
    except Exception:
        return {}
    txt = data.decode('utf-8', 'replace')
    out = {}
    for m in RE_PAGE.finditer(txt):
        page = m.group(0)
        tm = RE_TITLE.search(page)
        xm = RE_TEXT.search(page)
        if tm and xm:
            out[tm.group(1)] = xm.group(1)
    return out


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--index', required=True)
    ap.add_argument('--titles', required=True)
    ap.add_argument('--out', required=True)
    ap.add_argument('--workers', type=int, default=12)
    ap.add_argument('--limit', type=int, default=0)
    ap.add_argument('--lang', default='zh', help='目标 wiki：zh / en 等')
    args = ap.parse_args()

    set_language(args.lang)

    # 载入索引：title -> offset，并建立 offset -> next_offset
    title_off = {}
    with open(args.index, encoding='utf-8', errors='replace') as f:
        for line in f:
            p = line.rstrip('\n').split(':', 2)
            if len(p) != 3:
                continue
            try:
                title_off.setdefault(p[2], int(p[0]))
            except ValueError:
                pass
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

    # 按 offset 分组
    groups = defaultdict(list)
    for t in wanted:
        if t in title_off:
            groups[title_off[t]].append(t)
    print(f'unique streams to fetch: {len(groups)}', flush=True)

    # offset -> next offset（精确范围）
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
            if (stats['ok'] + stats['fail']) % 100 < len(titles):
                print(f"  ok={stats['ok']} fail={stats['fail']} redir={stats['redirect']} "
                      f"{(stats['ok']+stats['fail'])/max(el,1):.2f}/s "
                      f"dl={stats['bytes']/1048576:.0f}MB", flush=True)
    out.close()
    print(f"done ok={stats['ok']} fail={stats['fail']} redirect={stats['redirect']} "
          f"in {time.time()-t0:.0f}s, downloaded {stats['bytes']/1048576:.0f}MB", flush=True)


if __name__ == '__main__':
    main()
