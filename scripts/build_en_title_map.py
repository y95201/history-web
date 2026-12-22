#!/usr/bin/env python3
"""用 enwiki dump 的 page_props + multistream index 建立 缺口QID -> 英文条目标题。

流程：
  1. page_props.sql.gz 给出 (QID -> pageid)
  2. multistream index 给出 (pageid -> 标题, 字节偏移)

输出:
  /tmp/gap_qid_en.tsv   QID \t enwiki 标题
  /tmp/en_extra_title_offset.tsv   标题 \t 偏移   （DB 内 title_en 匹配不到的那些）
"""
import os
import gzip
import json
import re
import sys
import time
WORK = os.environ.get('ENRICH_WORK', '/tmp')

RE_PP = re.compile(r"^\((\d+),'([^']*)','([^']*)'")

GAP_FILES = [
    (WORK + '/gaps.tsv', 1),
    (WORK + '/gaps_people.tsv', 1),
    (WORK + '/gaps_entities.tsv', 1),
]


def load_gap_qids():
    qids = set()
    for path, qcol in GAP_FILES:
        try:
            f = open(path, encoding='utf-8')
        except FileNotFoundError:
            continue
        with f:
            for line in f:
                p = line.rstrip('\n').split('\t')
                if len(p) <= qcol:
                    continue
                eid = p[qcol]
                if eid.startswith('wikidata:'):
                    qids.add(eid.split(':', 1)[1])
    return qids


def main():
    t0 = time.time()
    gap_qids = load_gap_qids()
    print(f'缺口 QID: {len(gap_qids)}', flush=True)

    # 1) QID -> pageid（只保留缺口相关的）
    qid2pid = {}
    with gzip.open(WORK + '/en_page_props.sql.gz', 'rt', encoding='utf-8', errors='replace') as f:
        for line in f:
            if "'wikibase_item'" not in line:
                continue
            m = RE_PP.match(line.rstrip().rstrip(',;'))
            if not m:
                continue
            pid, prop, val = m.group(1), m.group(2), m.group(3)
            if prop != 'wikibase_item' or val not in gap_qids:
                continue
            qid2pid.setdefault(val, pid)
    print(f'QID->pageid: {len(qid2pid)} ({time.time()-t0:.0f}s)', flush=True)

    need_pid = set(qid2pid.values())

    # 2) pageid -> (标题, 偏移)
    pid2 = {}
    with open(WORK + '/en_mirror_index.txt', encoding='utf-8', errors='replace') as f:
        for line in f:
            i = line.find(':')
            j = line.find(':', i + 1)
            if i < 0 or j < 0:
                continue
            pid = line[i + 1:j]
            if pid in need_pid:
                pid2[pid] = (line[j + 1:].rstrip('\n'), int(line[:i]))
    print(f'pageid->标题: {len(pid2)} ({time.time()-t0:.0f}s)', flush=True)

    qid_title = {}
    for qid, pid in qid2pid.items():
        if pid in pid2:
            qid_title[qid] = pid2[pid][0]
    with open(WORK + '/gap_qid_en.tsv', 'w', encoding='utf-8') as out:
        for qid, title in qid_title.items():
            out.write(f'{qid}\t{title}\n')
    print(f'QID->enwiki 标题: {len(qid_title)} / {len(gap_qids)}', flush=True)

    # 3) DB 内 title_en 已匹配的标题集合（不重复抓）
    have = set()
    try:
        with open(WORK + '/en_title_offset.tsv', encoding='utf-8') as f:
            for line in f:
                have.add(line.split('\t', 1)[0])
    except FileNotFoundError:
        pass

    extra = 0
    with open(WORK + '/en_extra_title_offset.tsv', 'w', encoding='utf-8') as out:
        for qid, title in qid_title.items():
            if title in have:
                continue
            out.write(f'{title}\t{pid2[qid2pid[qid]][1]}\n')
            extra += 1
    print(f'新增需抓取标题: {extra}', flush=True)


if __name__ == '__main__':
    main()
