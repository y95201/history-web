#!/usr/bin/env python3
"""用 dump 的 page_props + multistream 索引，离线建立 QID -> 条目标题/偏移 的映射。

链路：
  page_props.sql.gz   (page_id, 'wikibase_item', 'Qxxxx')   -> QID -> pageid
  multistream index   offset:pageid:title                   -> pageid -> offset + 标题

完全离线，不受 wikidata.org API 限流影响。

用法:
  python3 scripts/build_qid_offset_map.py --wiki en \
      --page-props <dump>/enwiki-page_props.sql.gz \
      --index <dump>/enwiki-index.txt.bz2 \
      --out <work>/en_qid_offset.tsv
输出: QID \t title \t offset \t pageid
"""
import argparse
import bz2
import gzip
import os
import re
import sys

WORK = os.environ.get('ENRICH_WORK', '/tmp')
RE_PP = re.compile(r"^\((\d+),'wikibase_item','(Q\d+)'")

GAP_FILES = [
    (os.path.join(WORK, 'gaps.tsv'), 1),
    (os.path.join(WORK, 'gaps_people.tsv'), 1),
    (os.path.join(WORK, 'gaps_entities.tsv'), 1),
]


def load_gap_qids():
    qids = set()
    for path, qcol in GAP_FILES:
        if not os.path.exists(path):
            continue
        for line in open(path, encoding='utf-8'):
            p = line.rstrip('\n').split('\t')
            if len(p) <= qcol:
                continue
            eid = p[qcol]
            if eid.startswith('wikidata:'):
                qids.add(eid.split(':', 1)[1])
    return qids


def open_text(path):
    if path.endswith('.gz'):
        return gzip.open(path, 'rt', encoding='utf-8', errors='replace')
    if path.endswith('.bz2'):
        return bz2.open(path, 'rt', encoding='utf-8', errors='replace')
    return open(path, encoding='utf-8', errors='replace')


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--page-props', required=True)
    ap.add_argument('--index', required=True)
    ap.add_argument('--out', required=True)
    ap.add_argument('--progress', type=int, default=3000000)
    a = ap.parse_args()

    want = load_gap_qids()
    print(f'缺口 QID: {len(want)}', flush=True)

    # 1) QID -> pageid
    qid2pid = {}
    n = 0
    with open_text(a.page_props) as f:
        for line in f:
            if 'wikibase_item' not in line:
                continue
            m = RE_PP.match(line)
            if not m:
                continue
            pid, qid = m.group(1), m.group(2)
            if qid in want and qid not in qid2pid:
                qid2pid[qid] = pid
            n += 1
    print(f'page_props 扫描 {n} 条, 命中 {len(qid2pid)} 个 QID', flush=True)

    need_pid = set(qid2pid.values())
    pid2qid = {v: k for k, v in qid2pid.items()}

    # 2) pageid -> (offset, title)
    rows = []
    m = 0
    with open_text(a.index) as f:
        for line in f:
            i = line.find(':')
            if i < 0:
                continue
            j = line.find(':', i + 1)
            if j < 0:
                continue
            pid = line[i + 1:j]
            if pid not in need_pid:
                continue
            try:
                off = int(line[:i])
            except ValueError:
                continue
            title = line[j + 1:].rstrip('\n')
            rows.append((pid2qid[pid], title, off, pid))
            m += 1
            if a.progress and m % a.progress == 0:
                print(f'  已定位 {m}', flush=True)

    with open(a.out, 'w', encoding='utf-8') as out:
        for qid, title, off, pid in rows:
            out.write(f'{qid}\t{title}\t{off}\t{pid}\n')
    print(f'命中 {len(rows)}/{len(want)} -> {a.out}')


if __name__ == '__main__':
    main()
