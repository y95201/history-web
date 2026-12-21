#!/usr/bin/env python3
"""构建 QID -> zhwiki 标题 映射。

数据来源:
  - zhwiki-latest-page_props.sql.gz : (pp_page, 'wikibase_item', 'Qxxxx')
  - zhwiki-latest-pages-articles-multistream-index.txt : offset:pageid:title

合并后得到 QID -> 标题。
用法: python3 build_qid_title_map.py --props page_props.sql.gz --index index.txt --out qid_title.tsv
"""
import argparse, gzip, re, sys

RE_PROPS_ROW = re.compile(r"\((\d+),'wikibase_item','(Q\d+)'")
RE_INDEX_ROW = re.compile(r"^(\d+):(\d+):(.*)$")


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--props', required=True)
    ap.add_argument('--index', required=True)
    ap.add_argument('--out', required=True)
    args = ap.parse_args()

    # page_id -> QID
    pid2qid = {}
    with gzip.open(args.props, 'rt', encoding='utf-8', errors='replace') as f:
        for line in f:
            if 'wikibase_item' not in line:
                continue
            for m in RE_PROPS_ROW.finditer(line):
                pid2qid[m.group(1)] = m.group(2)
    print(f'page_id -> QID: {len(pid2qid)}', flush=True)

    n = 0
    with open(args.index, encoding='utf-8', errors='replace') as fi, \
         open(args.out, 'w', encoding='utf-8') as fo:
        for line in fi:
            m = RE_INDEX_ROW.match(line.rstrip('\n'))
            if not m:
                continue
            _off, pid, title = m.groups()
            qid = pid2qid.get(pid)
            if not qid:
                continue
            fo.write(f'{qid}\t{title}\n')
            n += 1
    print(f'wrote {n} QID->title pairs -> {args.out}', flush=True)


if __name__ == '__main__':
    main()
