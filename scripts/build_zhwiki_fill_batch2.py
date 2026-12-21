#!/usr/bin/env python3
"""把 zhwiki 正文抓取结果与数据库缺口记录组装成回填 JSON。

输入:
  --raw   fetch_zhwiki.py 产出的 jsonl（{title, text}）
  --map   标题映射 tsv:  record_kind<TAB>record_id<TAB>zhwiki_title
  --out   输出 JSON: {events:[{id,summary,detail}], people:[...], entities:[...], works:[...]}

同时做繁简转换（opencc t2s）与扩展 B 区生僻字守卫：
opencc 会把「鮟鱇」转成扩展 B 区生僻字「𩽾𩾌」，需保留原文。
"""
import argparse
import json
import os
import re
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from wikitext_to_text import build, summarize  # noqa: E402

try:
    from opencc import OpenCC
    _cc = OpenCC('t2s')
except Exception:
    _cc = None


def to_simplified(t):
    if not t or _cc is None:
        return t
    c = _cc.convert(t)
    # 扩展 B 区及以上的生僻字守卫：转换结果含非 BMP 字符则保留原文
    if any(ord(ch) > 0xFFFF for ch in c):
        return t
    return c


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--raw', required=True)
    ap.add_argument('--map', required=True)
    ap.add_argument('--out', required=True)
    ap.add_argument('--min-detail', type=int, default=80)
    args = ap.parse_args()

    # 标题 -> 正文
    raw = {}
    with open(args.raw, encoding='utf-8') as f:
        for line in f:
            line = line.strip()
            if not line:
                continue
            try:
                rec = json.loads(line)
            except Exception:
                continue
            raw[rec.get('title', '')] = rec.get('text', '')

    # 记录映射
    want = {}   # zhwiki_title -> [(kind, id)]
    with open(args.map, encoding='utf-8') as f:
        for line in f:
            p = line.rstrip('\n').split('\t')
            if len(p) < 3:
                continue
            kind, rid, title = p[0], p[1], p[2]
            want.setdefault(title, []).append((kind, rid))

    result = {'events': [], 'people': [], 'entities': [], 'works': []}
    n_hit = n_miss = n_short = 0
    for title, targets in want.items():
        text = raw.get(title)
        if not text:
            n_miss += 1
            continue
        lead, sections = build(text)
        summary, detail = summarize(lead, sections)
        summary = to_simplified(summary)
        detail = to_simplified(detail)
        if len(detail) < args.min_detail:
            n_short += 1
            continue
        n_hit += 1
        for kind, rid in targets:
            rid = int(rid)
            if kind == 'events':
                result['events'].append({'id': rid, 'summary': summary, 'detail': detail})
            elif kind == 'people':
                result['people'].append({'id': rid, 'summary': summary, 'detail': detail})
            elif kind == 'entities':
                result['entities'].append({'id': rid, 'detail': detail})
            elif kind == 'works':
                result['works'].append({'id': rid, 'detail': detail})

    with open(args.out, 'w', encoding='utf-8') as o:
        json.dump(result, o, ensure_ascii=False, indent=1)

    print(f'raw titles={len(raw)} mapped titles={len(want)}', flush=True)
    print(f'hit={n_hit} miss={n_miss} short={n_short}', flush=True)
    for k in result:
        print(f'  {k}: {len(result[k])}', flush=True)
    print(f'wrote {args.out}', flush=True)


if __name__ == '__main__':
    main()
