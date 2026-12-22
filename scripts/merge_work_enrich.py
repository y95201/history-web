#!/usr/bin/env python3
"""把著作富化载荷合并进主部署载荷。

线上有 38 条著作的 description 只有 6-9 字（「2009年学术文章」），是结构化字段
拼出来的占位符。本脚本用维基正文（经典名著/建筑）或结构化兜底文案替换它们。

著作表没有 external_id，去重键是「标题 + 创作年份」——同名作品靠年份区分。
"""
import argparse
import json
import re


def norm(s):
    return re.sub(r'\s+', '', (s or '')).strip().lower()


def key_of(entry):
    """去重键。

    著作表没有 external_id，但主载荷里的标题是英文原名，
    而富化载荷里的标题是库里的中文译名，两者对不上。
    所以键要同时容纳「标题」和「英文原名」两种写法。
    """
    title = norm(entry.get('title'))
    en = norm(entry.get('title_en'))
    year = entry.get('created_year')
    if year in (None, '', 'NULL'):
        year = ''
    return ('ty', title, en, str(year))


def alt_keys(entry):
    """一个条目可能对应的所有键（标题/英文原名互换）。"""
    title = norm(entry.get('title'))
    en = norm(entry.get('title_en'))
    year = entry.get('created_year')
    if year in (None, '', 'NULL'):
        year = ''
    out = []
    if title:
        out.append(('ty', title, en, str(year)))
        out.append(('ty', title, '', str(year)))
    if en:
        out.append(('ty', en, en, str(year)))
        out.append(('ty', en, '', str(year)))
    return out


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--base', required=True)
    ap.add_argument('--enrich', required=True)
    ap.add_argument('--out', required=True)
    args = ap.parse_args()

    base = json.load(open(args.base, encoding='utf-8'))
    enrich = json.load(open(args.enrich, encoding='utf-8'))

    works = base.get('works', [])
    idx = {}
    for i, w in enumerate(works):
        for k in alt_keys(w):
            idx.setdefault(k, i)

    replaced = 0
    appended = 0
    for e in enrich.get('works', []):
        hit = None
        for k in alt_keys(e):
            if k in idx:
                hit = idx[k]
                break
        if hit is not None:
            i = hit
            old = works[i]
            merged = dict(old)
            merged['summary'] = e.get('summary') or old.get('summary')
            merged['detail'] = e.get('detail')
            for f in ('title_en', 'created_year'):
                if e.get(f):
                    merged[f] = e[f]
            works[i] = merged
            replaced += 1
        else:
            new = {k2: v for k2, v in e.items() if k2 != '_source'}
            works.append(new)
            for k in alt_keys(e):
                idx.setdefault(k, len(works) - 1)
            appended += 1

    base['works'] = works
    with open(args.out, 'w', encoding='utf-8') as f:
        json.dump(base, f, ensure_ascii=False, indent=1)
    print(f'著作条目：覆盖 {replaced} + 新增 {appended} = {len(works)}')


if __name__ == '__main__':
    main()
