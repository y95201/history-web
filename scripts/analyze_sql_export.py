#!/usr/bin/env python3
"""统计 MySQL 导出文件里各历史表正文列的缺失情况（处理单行超长 INSERT）。

用法: python3 analyze_sql_export.py <export.sql>
"""
import re
import sys

TARGETS = {
    'historical_events': ('detail', 'summary'),
    'historical_people': ('biography', 'summary'),
    'political_entities': ('description',),
    'historical_works': ('description',),
}

RE_COL = re.compile(r'^\s+`(\w+)`')


def split_values(s):
    """按顶层逗号切分 SQL 值列表（处理引号内的逗号与转义）"""
    out, buf = [], []
    i, n = 0, len(s)
    in_q = False
    while i < n:
        ch = s[i]
        if in_q:
            if ch == '\\' and i + 1 < n:
                buf.append(ch); buf.append(s[i + 1]); i += 2; continue
            if ch == "'":
                in_q = False
            buf.append(ch); i += 1; continue
        if ch == "'":
            in_q = True; buf.append(ch); i += 1; continue
        if ch == ',':
            out.append(''.join(buf).strip()); buf = []; i += 1; continue
        buf.append(ch); i += 1
    if buf:
        out.append(''.join(buf).strip())
    return out


def iter_rows(text):
    """从 SQL 值文本中迭代出每条记录（括号配平扫描）"""
    i, n = 0, len(text)
    while i < n:
        if text[i] != '(':
            i += 1
            continue
        depth = 0
        in_q = False
        j = i
        while j < n:
            ch = text[j]
            if in_q:
                if ch == '\\':
                    j += 2; continue
                if ch == "'":
                    in_q = False
                j += 1; continue
            if ch == "'":
                in_q = True; j += 1; continue
            if ch == '(':
                depth += 1
            elif ch == ')':
                depth -= 1
                if depth == 0:
                    break
            j += 1
        if depth != 0:
            break
        yield text[i + 1:j]
        i = j + 1


def main():
    path = sys.argv[1]
    cols_of = {}
    stats = {}
    cur_table = None
    buf = ''

    with open(path, encoding='utf-8', errors='replace') as f:
        for line in f:
            m = re.match(r'CREATE TABLE `(\w+)`', line)
            if m:
                cur_table = m.group(1)
                cols_of[cur_table] = []
                continue
            if cur_table and cols_of.get(cur_table) is not None:
                cm = RE_COL.match(line)
                if cm:
                    cols_of[cur_table].append(cm.group(1))
                if line.startswith(')'):
                    if cur_table in TARGETS:
                        stats[cur_table] = {'cols': cols_of[cur_table], 'total': 0,
                                             'nulls': {c: 0 for c in TARGETS[cur_table]}}
                    cur_table = None
                continue
            if line.startswith('INSERT INTO `'):
                t = re.match(r'INSERT INTO `(\w+)`', line)
                name = t.group(1) if t else None
                if name in stats:
                    buf = line[line.find('VALUES') + 6:] if 'VALUES' in line else ''
                    # 收集到语句结束（分号）
                    while ';' not in buf and not buf.rstrip().endswith(';'):
                        nxt = f.readline()
                        if not nxt:
                            break
                        buf += nxt
                    st = stats[name]
                    for rec in iter_rows(buf):
                        st['total'] += 1
                        vals = split_values(rec)
                        for c in st['nulls']:
                            if c in st['cols']:
                                idx = st['cols'].index(c)
                                if idx >= len(vals) or vals[idx] in ('NULL', ''):
                                    st['nulls'][c] += 1
                    buf = ''

    for t, st in stats.items():
        parts = ', '.join(f'{c}缺={st["nulls"][c]}' for c in st['nulls'])
        print(f'{t}: total={st["total"]}  {parts}')


if __name__ == '__main__':
    main()
