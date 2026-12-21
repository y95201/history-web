#!/usr/bin/env python3
"""为缺失内容的记录构建待抓取的 zhwiki 标题清单（四类实体）。

路径:
  A) QID -> zhwiki 标题（page_props + multistream index 建立的映射）
  B) 记录标题直接命中 zhwiki 索引
  C) 标题去括号/年份后缀后命中

输出:
  --out-titles  待抓标题清单
  --out-map     {"events": {id: title}, "people": {...}, ...}
用法:
  python3 build_todo_titles.py --index index.txt --qidmap qid_title.tsv \
      --gaps all_gaps.json --out-titles todo.txt --out-map map.json
"""
import argparse, json, re


def strip_suffix(t):
    t = re.sub(r'\s*[（(]\s*\d{3,4}年\s*[)）]\s*$', '', t)
    t = re.sub(r'\s*[（(]\s*\d{3,4}\s*[-–]\s*\d{3,4}\s*[)）]\s*$', '', t)
    return t.strip()


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--index', required=True)
    ap.add_argument('--qidmap', required=True)
    ap.add_argument('--gaps', required=True)
    ap.add_argument('--out-titles', required=True)
    ap.add_argument('--out-map', required=True)
    args = ap.parse_args()

    qid2title = {}
    with open(args.qidmap, encoding='utf-8') as f:
        for line in f:
            q, t = line.rstrip('\n').split('\t', 1)
            qid2title[q] = t

    title_off = {}
    with open(args.index, encoding='utf-8', errors='replace') as f:
        for line in f:
            p = line.rstrip('\n').split(':', 2)
            if len(p) == 3:
                try:
                    title_off.setdefault(p[2], int(p[0]))
                except ValueError:
                    pass
    print(f'zhwiki index titles: {len(title_off)}', flush=True)

    gaps = json.load(open(args.gaps, encoding='utf-8'))
    mapping = {k: {} for k in gaps}
    todo = set()
    stats = {k: {'qid': 0, 'title': 0, 'stripped': 0, 'none': 0} for k in gaps}

    for kind, rows in gaps.items():
        for r in rows:
            found = None
            eid = r.get('external_id') or ''
            if eid.startswith('wikidata:'):
                t = qid2title.get(eid.replace('wikidata:', ''))
                if t and t in title_off:
                    found = t
                    stats[kind]['qid'] += 1
            if not found:
                t = (r.get('title') or '').strip()
                if t and t in title_off:
                    found = t
                    stats[kind]['title'] += 1
                else:
                    st = strip_suffix(t)
                    if st and st in title_off:
                        found = st
                        stats[kind]['stripped'] += 1
            if found:
                mapping[kind][str(r['id'])] = found
                todo.add(found)
            else:
                stats[kind]['none'] += 1
        tot = len(rows)
        got = len(mapping[kind])
        print(f'{kind}: {got}/{tot} resolved ({got/tot*100:.1f}%) {stats[kind]}', flush=True)

    print(f'unique titles to fetch: {len(todo)}', flush=True)
    with open(args.out_titles, 'w', encoding='utf-8') as f:
        for t in sorted(todo):
            f.write(t + '\n')
    with open(args.out_map, 'w', encoding='utf-8') as f:
        json.dump(mapping, f, ensure_ascii=False, indent=1)


if __name__ == '__main__':
    main()
