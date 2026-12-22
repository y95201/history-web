#!/usr/bin/env python3
"""生成「消歧义页脏数据」的定向修复载荷。

英文维基的消歧义页（disambiguation page）正文是条目清单（如「××可以指：
××（1234年）…××（5678年）」），不是史实叙述。早期管线把它们当正文回填，
导致部分详情页显示成一串名字/年份列表。

取源层已经加了消歧义识别（scripts/wiki_disambig.py），新装配的载荷里这些
记录会自动降级到 Wikidata 元数据或结构化兜底。但**已经写进数据库的旧脏数据
不会被自动修正**（回填命令默认只补空白），所以要用这份定向载荷 + --overwrite
重写它们。

用法:
  python3 scripts/build_disambig_fix_payload.py [--db myapp]
输出: $ENRICH_WORK/fix_disambig.json
"""
import argparse
import json
import os
import re
import subprocess
import sys

WORK = os.environ.get('ENRICH_WORK', '/tmp')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))

# 译文层残留特征（仅用于识别「已经是脏数据」的库内记录）
PAT = re.compile(r'(可以指|可能指|通常指)')

# kind, table, 正文列, 名称列, 英文名列
TABLES = [
    ('events', 'historical_events', 'detail', 'title', 'title_en'),
    ('people', 'historical_people', 'biography', 'name', 'name_en'),
    ('entities', 'political_entities', 'description', 'name', 'name_en'),
    ('works', 'historical_works', 'description', 'title', 'title_en'),
]


def q(sql, db):
    out = subprocess.run(
        ['mysql', '-h127.0.0.1', '-P3306', '-uroot', '-proot', '-N', '-B', db, '-e', sql],
        capture_output=True, text=True)
    if out.returncode != 0:
        print(out.stderr, file=sys.stderr)
        raise SystemExit(1)
    return [line.split('\t') for line in out.stdout.splitlines() if line != '']


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--db', default='myapp', help='要检查/修复的库')
    ap.add_argument('--out', default=None)
    a = ap.parse_args()
    out_path = a.out or os.path.join(WORK, 'fix_disambig.json')

    payload = json.load(open(os.path.join(WORK, 'fill_payload.json'), encoding='utf-8'))
    # 新载荷：QID -> 内容
    fresh = {}
    for kind in ('events', 'people', 'entities', 'works'):
        for e in payload.get(kind, []):
            eid = e.get('external_id')
            if eid:
                fresh[(kind, eid)] = e

    fix = {'events': [], 'people': [], 'entities': [], 'works': []}
    total = 0
    for kind, table, col, name_col, en_col in TABLES:
        has_eid = kind != 'works'          # historical_works 没有 external_id 列
        eid_expr = 'external_id' if has_eid else "''"
        for row in q(f"SELECT id, {eid_expr}, {name_col}, {en_col} FROM {table} "
                     f"WHERE {col} IS NOT NULL AND {col}<>''", a.db):
            rid, eid, title, title_en = row[0], row[1], row[2], row[3]
            body = q(f"SELECT {col} FROM {table} WHERE id={int(rid)}", a.db)
            if not body or not PAT.search(body[0][0][:200]):
                continue
            new = fresh.get((kind, eid))
            if not new or not new.get('detail'):
                continue
            if PAT.search(new['detail'][:200]):
                continue
            entry = {'id': int(rid), 'summary': new['summary'], 'detail': new['detail']}
            if eid and eid.lower() != 'null':
                entry['external_id'] = eid
            # 名称列按表来：events/works 用 title，people/entities 用 name
            entry['title' if kind in ('events', 'works') else 'name'] = title
            if title_en and title_en.lower() != 'null':
                entry['title_en'] = title_en
            fix[kind].append(entry)
            total += 1

    for k, v in fix.items():
        print(f'{k}: {len(v)}')
    print('合计:', total)
    json.dump(fix, open(out_path, 'w', encoding='utf-8'), ensure_ascii=False)
    print('->', out_path)


if __name__ == '__main__':
    main()
