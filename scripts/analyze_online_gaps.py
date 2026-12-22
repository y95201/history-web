#!/usr/bin/env python3
"""比对「线上缺口」与「本地缺口」，找出需要单独抓取正文的记录。

回填载荷是按本地库的缺口清单装配的。线上库与本地库不是同一份快照：
线上可能有本地根本没有的 QID（本地用自定义 slug 存同一条历史，或版本更旧），
这类记录无法用 QID 匹配到任何本地内容，必须单独抓维基正文。

判定分四类：
  local_gap_qid   本地存在同 QID 记录且本地也已补齐 —— 载荷里有该 QID 的正文，QID 命中
  local_has_qid   本地存在同 QID 记录但本地那条仍缺正文 —— 载荷里没有，需单独抓
  title_only      本地无同 QID，但标题能匹配到本地某条 —— 载荷按标题兜底，内容可能串味
  orphan          本地既无同 QID 也无同名 —— 彻底孤儿，必须单独抓

用法:
  python3 scripts/analyze_online_gaps.py
输出: $ENRICH_WORK/online_gap_analysis.json
"""
import json
import os
import subprocess
import sys

WORK = os.environ.get('ENRICH_WORK', '/tmp')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))


def q(sql, db='myapp'):
    out = subprocess.run(
        ['mysql', '-h127.0.0.1', '-P3306', '-uroot', '-proot', '-N', '-B', db, '-e', sql],
        capture_output=True, text=True)
    if out.returncode != 0:
        print(out.stderr, file=sys.stderr)
        raise SystemExit(1)
    return [line.split('\t') for line in out.stdout.splitlines() if line != '']

def norm(s):
    import re
    return re.sub(r'[\s《》"\'’]', '', (s or '')).strip()


TABLES = [
    # kind, table, 正文列, 主键列(名称/标题), 英文名列, 是否有 summary 列
    ('events', 'historical_events', 'detail', 'title', 'title_en', True),
    ('people', 'historical_people', 'biography', 'name', 'name_en', True),
    ('entities', 'political_entities', 'description', 'name', 'name_en', False),
    ('works', 'historical_works', 'description', 'title', 'title_en', False),
]


def main():
    import argparse
    ap = argparse.ArgumentParser()
    ap.add_argument('--db', default='myapp_online_test', help='线上库（待回填目标）')
    a = ap.parse_args()
    ONLINE_DB = a.db

    local = json.load(open(os.path.join(WORK, 'local_content.json'), encoding='utf-8'))

    # 本地：所有 QID -> 该 QID 记录的正文是否已补齐
    local_qid = {k: {} for k, _, _, _, _, _ in TABLES}
    for kind, table, body_col, _, _, has_sum in TABLES:
        sum_expr = f"CHAR_LENGTH(COALESCE(summary,''))" if has_sum else "0"
        has_eid = kind != 'works'          # historical_works 没有 external_id 列
        eid_expr = "external_id" if has_eid else "''"
        rows = q(f"SELECT {eid_expr}, CHAR_LENGTH(COALESCE({body_col},'')), "
                 f"{sum_expr} FROM {table} "
                 + (f"WHERE external_id IS NOT NULL AND external_id<>''" if has_eid else ""))
        for eid, blen, slen in rows:
            local_qid[kind][eid] = (int(blen or 0) + int(slen or 0))

    # 本地：标题 -> 记录（用于 title_only 判定）
    local_title = {k: {} for k, _, _, _, _, _ in TABLES}
    for kind, table, body_col, name_col, en_col, has_sum in TABLES:
        has_eid = kind != 'works'
        eid_expr = "external_id" if has_eid else "''"
        for r in q(f"SELECT {name_col}, {en_col}, {eid_expr} FROM {table}"):
            nm, en, eid = r[0], r[1], r[2]
            for key in (nm, en):
                if key:
                    local_title[kind].setdefault(norm(key), []).append(eid or '')

    result = {}
    for kind, table, body_col, name_col, en_col, has_sum in TABLES:
        has_eid = kind != 'works'
        eid_expr = "external_id" if has_eid else "''"
        rows = q(f"SELECT id, {eid_expr}, {name_col}, {en_col} FROM {table} "
                 f"WHERE {body_col} IS NULL OR {body_col}=''", db=ONLINE_DB)
        buckets = {'local_gap_qid': [], 'local_has_qid': [], 'title_only': [], 'orphan': []}
        for rid, eid, nm, en in rows:
            eid = eid or ''
            item = {'id': rid, 'external_id': eid, 'name': nm, 'en': en}
            if eid and eid in local_qid[kind]:
                # 本地有同 QID 的记录
                if local_qid[kind][eid] > 0:
                    buckets['local_gap_qid'].append(item)   # 本地已补齐，载荷里有内容
                else:
                    buckets['local_has_qid'].append(item)    # 本地那条也空，需单独抓
                continue
            hit = local_title[kind].get(norm(nm)) or local_title[kind].get(norm(en))
            if hit:
                buckets['title_only'].append(item)
            else:
                buckets['orphan'].append(item)
        result[kind] = buckets
        print(f"{kind}: 线上缺口 {len(rows)}  "
              f"local_gap_qid={len(buckets['local_gap_qid'])} "
              f"local_has_qid={len(buckets['local_has_qid'])} "
              f"title_only={len(buckets['title_only'])} "
              f"orphan={len(buckets['orphan'])}")

    out = os.path.join(WORK, 'online_gap_analysis.json')
    json.dump(result, open(out, 'w', encoding='utf-8'), ensure_ascii=False)
    print('->', out)

    print('\n--- 需单独抓正文（local_has_qid + orphan）---')
    for kind, b in result.items():
        need = b['local_has_qid'] + b['orphan']
        print(f'[{kind}] {len(need)} 条')
        for it in need[:20]:
            print('   ', it['id'], it['external_id'], it['name'], '|', it['en'])


if __name__ == '__main__':
    main()
