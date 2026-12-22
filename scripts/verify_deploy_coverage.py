#!/usr/bin/env python3
"""用线上数据库导出模拟回填，验证部署载荷的覆盖率。

复刻 history:zhwiki-fill 的定位逻辑：
  external_id(QID) -> 名称/标题(+年份) -> 英文原名 -> id
输出每张表的「线上待补 / 载荷可覆盖 / 仍缺」。

用法:
  python3 scripts/verify_deploy_coverage.py --sql <线上导出的 sql 文件>
"""
import json
import os
import re
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from collect_online_only import parse_table, clean, norm  # noqa: E402

WORK = os.environ.get('ENRICH_WORK', '/tmp')


def main():
    import argparse
    ap = argparse.ArgumentParser()
    ap.add_argument('--sql', required=True)
    ap.add_argument('--payload', default=os.path.join(WORK, 'deploy_payload.json'))
    a = ap.parse_args()

    pay = json.load(open(a.payload, encoding='utf-8'))

    def index(kind):
        by_qid, by_name, by_en, by_id = {}, {}, {}, {}
        for r in pay[kind]:
            if r.get('external_id'):
                by_qid.setdefault(r['external_id'], r)
            nm = norm(r.get('name') or r.get('title'))
            if nm:
                by_name.setdefault(nm, r)
            if r.get('title_en'):
                by_en.setdefault(norm(r['title_en']), r)
            by_id[r.get('id')] = r
        return by_qid, by_name, by_en, by_id

    idx = {k: index(k) for k in ('events', 'people', 'entities', 'works')}

    total_need = total_hit = 0
    # (线上表, 载荷分组, external_id 列, 名称列, 英文名列, 正文列)
    cfg = [('historical_events', 'events', 1, 2, 3, 20),
           ('historical_people', 'people', 1, 2, 6, 23),
           ('political_entities', 'entities', 1, 2, 3, 9),
           ('historical_works', 'works', None, 1, 3, 15)]
    for tbl, kind, eidc, namec, enc, detc in cfg:
        by_qid, by_name, by_en, by_id = idx[kind]
        rows = parse_table(a.sql, tbl)
        need = hit = 0
        missing = []
        for r in rows:
            if len(r) <= detc:
                continue
            if clean(r[detc]):
                continue
            need += 1
            rec = None
            if eidc is not None:
                eid = clean(r[eidc])
                if eid and eid in by_qid:
                    rec = by_qid[eid]
            if rec is None:
                nm = norm(clean(r[namec]))
                if nm in by_name:
                    rec = by_name[nm]
            if rec is None:
                nm = norm(clean(r[enc]) if len(r) > enc else '')
                if nm in by_en:
                    rec = by_en[nm]
            if rec is None:
                missing.append((r[0], clean(r[namec])[:50]))
            else:
                hit += 1
        pct = hit / max(need, 1) * 100
        print(f'{tbl}: 待补 {need} | 载荷可覆盖 {hit} ({pct:.1f}%) | 仍缺 {len(missing)}')
        for m in missing[:5]:
            print('    仍缺:', m)
        total_need += need
        total_hit += hit

    print(f'\n合计: 待补 {total_need} | 可覆盖 {total_hit} '
          f'({total_hit / max(total_need, 1) * 100:.1f}%)')
    return 0 if total_hit == total_need else 1


if __name__ == '__main__':
    sys.exit(main())
