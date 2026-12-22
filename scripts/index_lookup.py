#!/usr/bin/env python3
"""在 Wikipedia multistream 索引中批量定位标题对应的字节偏移。

索引格式（每行一条）:
    <offset>:<pageid>:<title>
其中 offset 就是该条目所在 bzip2 流的起始字节，取 [off, next_off) 恰好是一个
完整可解压的 bz2 成员。标题里的空格在索引中写作下划线。

用法:
  python3 scripts/index_lookup.py --index <index.txt.bz2> \
      --titles <titles.txt> --out <title_offset.tsv> \
      --stream-out <stream_offsets.txt>
输出:
  <title_offset.tsv>   title \t offset \t pageid
  <stream_offsets.txt> 每行一个唯一流偏移（升序）
"""
import argparse
import bz2
import os
import sys

WORK = os.environ.get('ENRICH_WORK', '/tmp')


def norm(t: str) -> str:
    """标题规范化：索引里空格原样保留（少数 dump 用下划线），两种写法都登记。"""
    return t.strip()


def variants(t: str):
    """给出标题在索引中的可能写法：原样 + 下划线形式。"""
    t = t.strip()
    out = [t]
    if ' ' in t:
        out.append(t.replace(' ', '_'))
    else:
        out.append(t.replace('_', ' '))
    return out


def iter_index(path):
    """流式读取索引（支持 .bz2 / .gz / 纯文本）。"""
    if path.endswith('.bz2'):
        with bz2.open(path, 'rt', encoding='utf-8', errors='replace') as f:
            for line in f:
                yield line
    elif path.endswith('.gz'):
        import gzip
        with gzip.open(path, 'rt', encoding='utf-8', errors='replace') as f:
            for line in f:
                yield line
    else:
        with open(path, encoding='utf-8', errors='replace') as f:
            for line in f:
                yield line


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--index', required=True)
    ap.add_argument('--titles', required=True)
    ap.add_argument('--out', required=True)
    ap.add_argument('--stream-out', default='')
    ap.add_argument('--progress', type=int, default=2000000)
    a = ap.parse_args()

    wanted = {}
    for line in open(a.titles, encoding='utf-8'):
        t = line.rstrip('\n')
        if t.strip():
            for v in variants(t):
                wanted[v] = t.strip()

    hits = {}
    stream_offs = set()
    n = 0
    for line in iter_index(a.index):
        n += 1
        i = line.find(':')
        if i < 0:
            continue
        j = line.find(':', i + 1)
        if j < 0:
            continue
        try:
            off = int(line[:i])
        except ValueError:
            continue
        pid = line[i + 1:j]
        title = line[j + 1:].rstrip('\n')
        stream_offs.add(off)
        if title in wanted:
            hits[title] = (off, pid)
        if a.progress and n % a.progress == 0:
            print(f'  扫描 {n} 行, 命中 {len(hits)}/{len(wanted)}', flush=True)

    # 同一原始标题可能命中多个写法，只保留第一个
    seen = set()
    rows = []
    for norm_t, orig in wanted.items():
        if norm_t in hits and orig not in seen:
            seen.add(orig)
            rows.append((orig, hits[norm_t][0], hits[norm_t][1]))
    with open(a.out, 'w', encoding='utf-8') as out:
        for t, off, pid in rows:
            out.write(f'{t}\t{off}\t{pid}\n')

    if a.stream_out:
        with open(a.stream_out, 'w', encoding='utf-8') as out:
            for o in sorted(stream_offs):
                out.write(f'{o}\n')

    print(f'索引 {n} 行 | 命中 {len(rows)}/{len(set(wanted.values()))} -> {a.out}')
    print(f'唯一流偏移 {len(stream_offs)}' + (f' -> {a.stream_out}' if a.stream_out else ''))


if __name__ == '__main__':
    main()
