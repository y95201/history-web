#!/usr/bin/env python3
"""从线上数据库导出中找出「本地库没有、线上又缺正文」的记录。

这些记录无法用 QID 匹配到本地内容，需要单独生成文案：
  * events/people/entities -> 按 QID 找到对应维基条目，取正文翻译
  * works                  -> 用线上自带的结构化字段生成诚实的兜底说明

用法:
  python3 scripts/collect_online_only.py --sql <线上导出的 sql 文件>
输出: $ENRICH_WORK/online_only.json
"""
import json
import os
import re

WORK = os.environ.get('ENRICH_WORK', '/tmp')


def split_vals(s):
    out = []
    cur = []
    inq = False
    i = 0
    while i < len(s):
        ch = s[i]
        if inq:
            if ch == '\\':
                cur.append(s[i:i + 2])
                i += 2
                continue
            if ch == "'":
                inq = False
                cur.append(ch)
                i += 1
                continue
            cur.append(ch)
            i += 1
            continue
        if ch == "'":
            inq = True
            cur.append(ch)
            i += 1
            continue
        if ch == ',':
            out.append(''.join(cur).strip())
            cur = []
            i += 1
            continue
        cur.append(ch)
        i += 1
    out.append(''.join(cur).strip())
    return out


def clean(s):
    s = (s or '').strip()
    if s == 'NULL':
        return ''
    if s.startswith("'") and s.endswith("'"):
        s = s[1:-1]
    return s.replace("\\'", "'").replace('\\\\', '\\')


def parse_table(path, table):
    rows = []
    buf = ''
    active = False
    with open(path, encoding='utf-8', errors='replace') as f:
        for line in f:
            if not active:
                if line.startswith(f'INSERT INTO `{table}`'):
                    active = True
                    buf = line[line.index('VALUES ') + 7:]
                continue
            buf += line
            if buf.rstrip().endswith(';'):
                body = buf.rstrip().rstrip(';')
                depth = 0
                start = None
                cur = []
                inq = False
                for i, ch in enumerate(body):
                    if ch == "'":
                        inq = not inq
                    if not inq:
                        if ch == '(':
                            depth += 1
                            if depth == 1:
                                start = i + 1
                                cur = []
                            continue
                        elif ch == ')':
                            depth -= 1
                            if depth == 0:
                                cur.append(body[start:i])
                                rows.append(''.join(cur))
                            continue
                    if depth >= 1:
                        cur.append(ch)
                active = False
                buf = ''
    return [split_vals(r) for r in rows]


def norm(s):
    return re.sub(r'[\s《》"\'’]', '', (s or '')).strip()


def main():
    import argparse
    ap = argparse.ArgumentParser()
    ap.add_argument('--sql', required=True)
    a = ap.parse_args()

    local = json.load(open(os.path.join(WORK, 'local_content.json'), encoding='utf-8'))
    lq = {k: {r['external_id'] for r in local[k] if r.get('external_id')}
          for k in ('events', 'people', 'entities')}
    lname = {k: {norm(r.get('name') or r.get('title')) for r in local[k]}
             for k in ('events', 'people', 'entities', 'works')}
    ltitle_en = {norm(r.get('title_en')) for r in local['works'] if r.get('title_en')}
    ltitle = {norm(r.get('title')) for r in local['works'] if r.get('title')}

    # QID -> enwiki 标题（用于取正文）
    qid2en = {}
    p = os.path.join(WORK, 'en_qid_offset.tsv')
    if os.path.exists(p):
        for line in open(p, encoding='utf-8'):
            f = line.rstrip('\n').split('\t')
            if len(f) > 1:
                qid2en[f[0]] = f[1]

    out = {'events': [], 'people': [], 'entities': [], 'works': []}

    # events / people / entities
    cfg = [('historical_events', 'events', 1, 2, 20, 3),
           ('historical_people', 'people', 1, 2, 23, 6),
           ('political_entities', 'entities', 1, 2, 9, 3)]
    for tbl, kind, eidc, namec, detc, enidx in cfg:
        rows = parse_table(a.sql, tbl)
        for r in rows:
            if len(r) <= detc:
                continue
            if clean(r[detc]):
                continue
            eid = clean(r[eidc])
            nm = clean(r[namec])
            en = clean(r[enidx]) if len(r) > enidx else ''
            if eid and eid in lq[kind]:
                continue
            if norm(nm) in lname[kind]:
                continue
            entry = {'external_id': eid, 'title': nm, 'title_en': en}
            if kind in ('people', 'entities'):
                entry['name'] = nm
            if eid.startswith('wikidata:'):
                q = eid.split(':', 1)[1]
                if q in qid2en:
                    entry['_en_title'] = qid2en[q]
            out[kind].append(entry)

    # works（线上 title 列存的是英文原名）
    rows = parse_table(a.sql, 'historical_works')
    for r in rows:
        if len(r) <= 15:
            continue
        if clean(r[15]):
            continue
        t = clean(r[1])
        te = clean(r[3])
        if norm(t) in ltitle or norm(te) in ltitle_en:
            continue
        entry = {'title': t, 'title_en': te}
        if len(r) > 8:
            entry['created_year'] = clean(r[8]) or None
        if len(r) > 5:
            entry['work_type'] = clean(r[5])
        if len(r) > 13:
            entry['creator_display'] = clean(r[13])
        if len(r) > 14:
            entry['origin_location'] = clean(r[14])
        out['works'].append(entry)

    for k, v in out.items():
        print(f'{k}: {len(v)} 条线上独有')
    path = os.path.join(WORK, 'online_only.json')
    json.dump(out, open(path, 'w', encoding='utf-8'), ensure_ascii=False)
    print('->', path)


if __name__ == '__main__':
    main()
