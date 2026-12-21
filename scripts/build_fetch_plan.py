#!/usr/bin/env python3
"""把 sitelink 映射（QID 或 en 标题 -> zhwiki 标题）转成抓取清单 + 记录映射。

输入格式（两种）：
  --map-qid   tsv: qid \t zh_title \t en_title     （QLever 结果）
  --map-en    tsv: en_title \t zh_title             （langlinks 结果）

输出：
  --titles    待抓取的 zhwiki 标题（每行一个）
  --records   记录映射 tsv: kind \t record_id \t zh_title

用法:
  python3 build_fetch_plan.py --records /tmp/gap_records.tsv \
      --map-qid /tmp/qlever_sitelinks.tsv --titles /tmp/titles.txt --out /tmp/plan.tsv
"""
import argparse
import re


def load_qid_map(path):
    m = {}
    if not path:
        return m
    with open(path, encoding='utf-8', errors='replace') as f:
        for line in f:
            p = line.rstrip('\n').split('\t')
            if len(p) >= 2 and p[0] and p[1]:
                m[p[0]] = p[1]
    return m


def load_en_map(path):
    m = {}
    if not path:
        return m
    with open(path, encoding='utf-8', errors='replace') as f:
        for line in f:
            p = line.rstrip('\n').split('\t')
            if len(p) >= 2 and p[0] and p[1]:
                m[p[0].strip()] = p[1].strip()
    return m


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--records', required=True, help='kind\\tid\\tqid_or_en\\ttitle 列表')
    ap.add_argument('--map-qid', default='')
    ap.add_argument('--map-en', default='')
    ap.add_argument('--titles', required=True)
    ap.add_argument('--out', required=True)
    args = ap.parse_args()

    qid_map = load_qid_map(args.map_qid)
    en_map = load_en_map(args.map_en)
    print(f'qid_map={len(qid_map)} en_map={len(en_map)}', flush=True)

    titles = []
    seen = set()
    out_lines = []
    n_qid = n_en = n_miss = 0
    with open(args.records, encoding='utf-8', errors='replace') as f:
        for line in f:
            p = line.rstrip('\n').split('\t')
            if len(p) < 4:
                continue
            kind, rid, key, _title = p[0], p[1], p[2].strip(), p[3]
            zh = None
            if re.match(r'^Q\d+$', key) and key in qid_map:
                zh = qid_map[key]
                n_qid += 1
            elif key and key in en_map:
                zh = en_map[key]
                n_en += 1
            if not zh:
                n_miss += 1
                continue
            if zh not in seen:
                seen.add(zh)
                titles.append(zh)
            out_lines.append(f'{kind}\t{rid}\t{zh}')

    with open(args.titles, 'w', encoding='utf-8') as o:
        for t in titles:
            o.write(t + '\n')
    with open(args.out, 'w', encoding='utf-8') as o:
        for l in out_lines:
            o.write(l + '\n')

    print(f'qid_match={n_qid} en_match={n_en} miss={n_miss}', flush=True)
    print(f'unique titles={len(titles)} records={len(out_lines)}', flush=True)


if __name__ == '__main__':
    main()
