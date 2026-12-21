#!/usr/bin/env python3
"""解析 zhwiki iwlinks，建立 英文标题 -> 中文标题 的映射。

iwlinks 表结构: (iwl_from, iwl_to, iwl_prefix_from, iwl_prefix_to)
其中 iwl_prefix_from='zh' 且 iwl_prefix_to='en' 的行即为 zhwiki -> enwiki 链接。

用法: python3 build_en_zh_map.py --iwlinks iwlinks.sql.gz --out en2zh.tsv
输出: en_title \t zh_title
"""
import argparse
import gzip
import re

RE_ROW = re.compile(r"\(\d+,'([^']*)','([^']*)','([^']*)','([^']*)'\)")


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--iwlinks', required=True)
    ap.add_argument('--out', required=True)
    args = ap.parse_args()

    n = 0
    with gzip.open(args.iwlinks, 'rt', encoding='utf-8', errors='replace') as f, \
         open(args.out, 'w', encoding='utf-8') as out:
        for line in f:
            if "'en'" not in line or "'zh'" not in line:
                continue
            for m in RE_ROW.finditer(line):
                _from, to, pfrom, pto = m.groups()
                if pfrom == 'zh' and pto == 'en':
                    out.write(f'{to}\t{_from}\n')
                    n += 1
    print(f'wrote {n} en->zh pairs -> {args.out}')


if __name__ == '__main__':
    main()
