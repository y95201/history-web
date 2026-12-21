#!/usr/bin/env python3
"""跟随 #REDIRECT 二次抓取（zhwiki 重定向目标可能也是我们需要的条目）。

输入 fetch_zhwiki.py 产出的 .redirect 文件（src<TAB>dst），
把 dst 加入待抓清单重跑，并可迭代多跳。
"""
import argparse
import os
import re
import sys


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--redirect', required=True, help='fetch 输出的 .redirect 文件')
    ap.add_argument('--index', required=True)
    ap.add_argument('--out-titles', required=True)
    ap.add_argument('--max-hops', type=int, default=3)
    args = ap.parse_args()

    title_off = {}
    with open(args.index, encoding='utf-8', errors='replace') as f:
        for line in f:
            p = line.rstrip('\n').split(':', 2)
            if len(p) == 3:
                try:
                    title_off.setdefault(p[2], int(p[0]))
                except ValueError:
                    pass

    have = set()
    for f in os.listdir(os.path.dirname(args.out_titles) or '.'):
        if f.startswith('zhwiki_all.jsonl'):
            for line in open(os.path.join(os.path.dirname(args.out_titles) or '.', f),
                             encoding='utf-8'):
                try:
                    import json
                    have.add(json.loads(line)['title'])
                except Exception:
                    pass

    todo = []
    seen = set()
    for line in open(args.redirect, encoding='utf-8'):
        if '\t' not in line:
            continue
        src, dst = line.rstrip('\n').split('\t', 1)
        dst = dst.split('#')[0].strip()
        if dst and dst in title_off and dst not in have and dst not in seen:
            seen.add(dst)
            todo.append(dst)

    print(f'redirect targets to fetch: {len(todo)}', flush=True)
    with open(args.out_titles, 'a', encoding='utf-8') as f:
        for t in todo:
            f.write(t + '\n')


if __name__ == '__main__':
    main()
