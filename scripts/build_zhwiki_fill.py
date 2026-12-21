#!/usr/bin/env python3
"""把清洗后的 zhwiki 正文打包成回填命令所需的 JSON。

输入:
  --text   wikitext_to_text.py 产出的 JSONL（title -> summary/detail）
  --map    build_todo_titles.py 产出的 {kind: {record_id: title}}
输出:
  --out    {events:[{id,summary,detail}], people:[...], entities:[...], works:[...]}

同时做繁简转换（t2s），沿用 scripts/simplify-titles.py 的生僻字守卫。
"""
import argparse
import json
import re
import sys

try:
    import opencc
except ImportError:
    sys.exit('缺少 opencc，请先执行：pip3 install opencc-python-reimplemented')

CONVERTER = opencc.OpenCC('t2s')
NON_BMP = re.compile(r'[\U00010000-\U0010FFFF]')


def to_simplified(text):
    if not text:
        return text
    conv = CONVERTER.convert(text)
    if NON_BMP.search(conv):
        return text
    return conv


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--text', required=True)
    ap.add_argument('--map', required=True)
    ap.add_argument('--out', required=True)
    ap.add_argument('--min-detail', type=int, default=60)
    args = ap.parse_args()

    texts = {}
    with open(args.text, encoding='utf-8') as f:
        for line in f:
            line = line.strip()
            if not line:
                continue
            rec = json.loads(line)
            texts[rec['title']] = rec

    mapping = json.load(open(args.map, encoding='utf-8'))
    payload = {'events': [], 'people': [], 'entities': [], 'works': []}
    stats = {}

    for kind, items in mapping.items():
        payload.setdefault(kind, [])
        n = 0
        for eid, title in items.items():
            rec = texts.get(title)
            if not rec:
                continue
            summary = to_simplified(rec.get('summary', '')).strip()
            detail = to_simplified(rec.get('detail', '')).strip()
            if len(detail) < args.min_detail:
                continue
            payload[kind].append({'id': int(eid), 'summary': summary, 'detail': detail})
            n += 1
        stats[kind] = n

    print('filled rows:', stats, flush=True)
    with open(args.out, 'w', encoding='utf-8') as f:
        json.dump(payload, f, ensure_ascii=False, indent=1)
    print(f'wrote {args.out}', flush=True)


if __name__ == '__main__':
    main()
