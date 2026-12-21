#!/usr/bin/env python3
"""从 zhwiki langlinks dump 建立 英文标题 -> 中文标题 映射。

langlinks 表结构（zhwiki）:
  CREATE TABLE `langlinks` (
    `l_from` int(10) unsigned NOT NULL DEFAULT '0',   -- 本地 page_id
    `l_type` tinyint(4) NOT NULL DEFAULT '0',          -- 0=语言链接 1=跨 wiki 链接
    `l_lang` varbinary(32) NOT NULL DEFAULT '',
    `l_title` varbinary(255) NOT NULL DEFAULT '',
    ...
  )

l_type=0 且 l_lang='en' 的行 = 该中文条目的英文对应标题（真正的 sitelink，
不含正文外链，因此不会被导航模板/维基链接污染）。

用法: python3 parse_langlinks.py --langlinks langlinks.sql.gz --pagemap zhid_title.tsv --out en2zh.tsv
"""
import argparse
import gzip
import re
import sys
import time

# 匹配 (int, int, 'lang', 'title', ...) 形式；title 内可能含转义单引号 \' 和双引号 ""
RE_ROW = re.compile(r"\((\d+),(\d+),'([^']*)','((?:[^'\\]|\\.)*)'(?:,'[^']*')?\s*(?:,|\))")


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--langlinks', required=True)
    ap.add_argument('--pagemap', required=True, help='pageid -> zh_title 的 tsv')
    ap.add_argument('--out', required=True)
    ap.add_argument('--lang', default='en')
    ap.add_argument('--min-len', type=int, default=1)
    args = ap.parse_args()

    # 载入 pageid -> zh_title
    pagemap = {}
    with open(args.pagemap, encoding='utf-8', errors='replace') as f:
        for line in f:
            p = line.rstrip('\n').split('\t', 1)
            if len(p) == 2:
                pagemap[p[0]] = p[1]
    print(f'pagemap: {len(pagemap)} entries', flush=True)

    en2zh = {}
    n = 0
    t0 = time.time()
    with gzip.open(args.langlinks, 'rt', encoding='utf-8', errors='replace') as f:
        for line in f:
            if "'" + args.lang + "'" not in line:
                continue
            m = RE_ROW.match(line.rstrip('\n').rstrip(',').rstrip(';'))
            if not m:
                continue
            pid, ltype, lang, title = m.group(1), m.group(2), m.group(3), m.group(4)
            if ltype != '0' or lang != args.lang:
                continue
            if len(title) < args.min_len:
                continue
            zh = pagemap.get(pid)
            if not zh:
                continue
            n += 1
            # 同一 en 标题可能对应多个 zh 页面（重定向等），保留全部
            key = title.replace('_', ' ')
            if key in en2zh:
                prev = en2zh[key]
                if isinstance(prev, str):
                    en2zh[key] = [prev, zh]
                elif zh not in prev:
                    prev.append(zh)
            else:
                en2zh[key] = zh

    print(f'langlinks rows matched: {n}, en->zh keys: {len(en2zh)}, {time.time()-t0:.0f}s', flush=True)

    with open(args.out, 'w', encoding='utf-8') as o:
        for en, zh in en2zh.items():
            if isinstance(zh, list):
                for z in zh:
                    o.write(f'{en}\t{z}\n')
            else:
                o.write(f'{en}\t{zh}\n')
    print(f'wrote {args.out}', flush=True)


if __name__ == '__main__':
    main()
